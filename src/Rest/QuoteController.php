<?php

declare(strict_types=1);

namespace TDPQ\Rest;

use TDPQ\Pricing\SliceEstimate;
use TDPQ\Quote\Estimate;
use TDPQ\Quote\InvalidUpload;
use TDPQ\Quote\ModelStore;
use TDPQ\Quote\Quantity;
use TDPQ\Quote\Quote;
use TDPQ\Quote\QuoteService;
use TDPQ\Quote\SelectionResolver;
use TDPQ\Quote\Shape;
use TDPQ\Quote\UploadedModel;
use TDPQ\Service;
use TDPQ\Settings;
use TDPQ\Slicer\SlicerUnavailable;
use TDPQ\Stats\QuoteLog;
use TDPQ\WooCommerce\PrintCart;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

/**
 * The quote page's API. Every route is open to guests, because visitors get quotes before they have an account.
 *
 *   POST /tdpq/v1/models   upload a file for a service, get back a token for it (and whatever its service reads from it)
 *   POST /tdpq/v1/quotes   price a model with chosen options; call again while the status is "pending"
 *   POST /tdpq/v1/cart     put a priced model in the WooCommerce cart
 */
final class QuoteController
{
    public const NAMESPACE = 'tdpq/v1';

    /**
     * @param array<string, callable(UploadedModel): array<string, mixed>> $uploadReaders By service: what reads a new upload and
     *        adds to the answer, refusing a file it cannot use with InvalidUpload.
     */
    public function __construct(
        private readonly ModelStore $models,
        private readonly SelectionResolver $selections,
        private readonly QuoteService $quotes,
        private readonly PrintCart $cart,
        private readonly RateLimiter $uploadLimiter,
        private readonly QuoteLog $log,
        private readonly Settings $settings,
        private readonly array $uploadReaders,
    ) {
    }

    public function register(): void
    {
        register_rest_route(self::NAMESPACE, '/models', [
            'methods' => 'POST',
            'callback' => [$this, 'uploadModel'],
            'permission_callback' => '__return_true',
        ]);
        // Anyone may ask for a price. Only a shop that sells 3D prints at the instant price lets anyone buy at it.
        $routes = [
            '/quotes' => ['quote', '__return_true'],
            '/cart' => ['addToCart', [$this, 'cartIsOpen']],
        ];
        foreach ($routes as $route => [$method, $permission]) {
            register_rest_route(self::NAMESPACE, $route, [
                'methods' => 'POST',
                'callback' => [$this, $method],
                'permission_callback' => $permission,
                'args' => [
                    // What the browser measured of the model, for a rough price while the slicer works. Only quotes read it.
                    'shape' => ['type' => 'object', 'required' => false],
                    // True while the customer is still choosing: answers from what is already known and starts no slicing.
                    'hold' => ['type' => 'boolean', 'required' => false],
                    'model' => ['type' => 'string', 'required' => true],
                    'machine' => ['type' => 'integer', 'required' => false],
                    'material' => ['type' => 'integer', 'required' => true],
                    'colour' => ['type' => 'string', 'required' => true],
                    'profile' => ['type' => 'integer', 'required' => true],
                    'infill' => ['type' => 'integer', 'required' => true],
                    'turnaround' => ['type' => 'string', 'required' => false],
                    'quantity' => ['type' => 'integer', 'required' => true, 'minimum' => 1, 'maximum' => Quantity::MAX],
                ],
            ]);
        }
    }

    public function uploadModel(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        if (! $this->uploadLimiter->allow()) {
            return new WP_Error('tdpq_too_many_uploads', __("You've uploaded a lot of models. Try again in a little while.", 'cad-quote-lite'), ['status' => 429]);
        }
        $service = (string) ($request['service'] ?? Service::PRINT);
        if (! Service::isValid($service) || ! $this->settings->offers($service)) {
            return new WP_Error('tdpq_invalid_upload', __('That service is not available.', 'cad-quote-lite'), ['status' => 400]);
        }
        try {
            $model = $this->models->save($request->get_file_params()['model'] ?? null, $service);
        } catch (InvalidUpload $invalid) {
            return new WP_Error('tdpq_invalid_upload', $invalid->getMessage(), ['status' => 400]);
        }

        $response = ['model' => $model->token, 'name' => $model->originalName];
        if (isset($this->uploadReaders[$service])) {
            try {
                $response += ($this->uploadReaders[$service])($model);
            } catch (InvalidUpload $unusable) {
                $this->models->discard($model);
                return new WP_Error('tdpq_invalid_upload', $unusable->getMessage(), ['status' => 400]);
            }
        }
        $this->log->uploaded($model);
        return new WP_REST_Response($response, 201);
    }

    public function quote(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $selection = $this->selections->resolve($request->get_params());
        if ($selection === null) {
            return self::unavailableOptions();
        }
        try {
            $quote = $this->quotes->quote($selection, (int) $request['quantity'], Shape::fromRequest($request['shape']), ! $request['hold']);
        } catch (SlicerUnavailable $unavailable) {
            $this->log->failed($selection->model, 'The slicing service could not be reached.');
            return self::slicerUnavailable($unavailable);
        }
        if ($quote->estimate->status === Estimate::FAILED) {
            $this->log->failed($selection->model, $quote->estimate->error);
        } else {
            $this->log->quoted($selection, $quote);
        }
        return new WP_REST_Response($this->present($quote));
    }

    /** Whether a priced print may go in the cart: not while the shop prices every 3D printing job itself. */
    public function cartIsOpen(): bool|WP_Error
    {
        if ($this->settings->printIsByRequestOnly()) {
            return new WP_Error('tdpq_request_only', __('This shop prices every 3D printing job itself. Send a quote request to order.', 'cad-quote-lite'), ['status' => 403]);
        }
        return true;
    }

    public function addToCart(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $selection = $this->selections->resolve($request->get_params());
        if ($selection === null) {
            return self::unavailableOptions();
        }
        try {
            $quote = $this->quotes->quote($selection, (int) $request['quantity']);
        } catch (SlicerUnavailable $unavailable) {
            return self::slicerUnavailable($unavailable);
        }
        if ($quote->price === null || ! $this->cart->add($selection, (int) $request['quantity'])) {
            return new WP_Error('tdpq_not_ready', __("That couldn't be added to your cart. Try again.", 'cad-quote-lite'), ['status' => 409]);
        }
        $this->models->savePicture($selection->model, $request['thumbnail'] ?? '');
        $this->log->carted($selection, $quote);
        return new WP_REST_Response(['cartUrl' => wc_get_cart_url()], 201);
    }

    private static function unavailableOptions(): WP_Error
    {
        return new WP_Error('tdpq_invalid_quote', __('Those options are no longer available. Reload the page and try again.', 'cad-quote-lite'), ['status' => 400]);
    }

    private static function slicerUnavailable(SlicerUnavailable $unavailable): WP_Error
    {
        wc_get_logger()->error($unavailable->getMessage(), ['source' => 'cad-quote']);
        return new WP_Error('tdpq_slicer_unavailable', __("We can't work out a price right now. Try again in a few minutes.", 'cad-quote-lite'), ['status' => 503]);
    }

    /** @return array<string, mixed> */
    /**
     * The slicer's weight and print time, each only where the shop shows it to customers. One it keeps to itself
     * is not sent at all, since what reaches the browser can be read there whether or not the form shows it.
     *
     * An object even when it holds neither, so the browser is always sent the same shape.
     */
    private function figures(SliceEstimate $slice): object
    {
        $appearance = $this->settings->appearance();
        return (object) array_filter([
            'grams' => $appearance->shows('weight') ? $slice->filamentGrams : null,
            'printTimeSeconds' => $appearance->shows('printTime') ? $slice->printTimeSeconds : null,
        ], static fn (mixed $figure): bool => $figure !== null);
    }

    private function present(Quote $quote): array
    {
        // Where the shop prices every job itself, the plugin's price is the shop's to see and nobody else's.
        $priced = $this->settings->showsPrintPrice();

        return [
            'status' => $quote->estimate->status,
            'error' => $quote->estimate->error,
            'estimate' => $quote->estimate->slice === null ? null : $this->figures($quote->estimate->slice),
            // How the part was turned to be sliced, so the preview can show it that way up. Null when it was left as drawn.
            'rotation' => $quote->estimate->rotation,
            'price' => $quote->price === null || ! $priced ? null : PricePresenter::present($quote->price),
            // A rough answer to show until the real one arrives. Never sent where the real price would not be.
            'guess' => $quote->guess === null || ! $priced ? null : [
                'estimate' => $this->figures($quote->guess->slice),
                'total' => PricePresenter::rough($quote->guess->price->lineTotalCents()),
            ],
            'turnarounds' => TurnaroundPresenter::present($this->settings->turnarounds()),
        ];
    }
}
