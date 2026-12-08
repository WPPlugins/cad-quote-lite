<?php

declare(strict_types=1);

namespace TDPQ\Rest;

use TDPQ\Infrastructure\ShopTime;
use TDPQ\Quote\ModelStore;
use TDPQ\Saved\CannotSave;
use TDPQ\Saved\SavedQuote;
use TDPQ\Saved\SavedQuoteIntake;
use TDPQ\Saved\SavedQuoteRepository;
use TDPQ\Saved\Saver;
use TDPQ\Settings;
use TDPQ\WooCommerce\HeldPrice;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

/**
 * The quote form's API for saved quotes. Open to guests, like the rest of the quote form. Everything about
 * one quote is asked for by its long random token, which only the customer it was emailed to and the shop have.
 *
 *   POST /tdpq/v1/saved-quotes                     email the price being shown, and hold it
 *   POST /tdpq/v1/saved-quotes/<token>/cart        put the saved work in the cart at its held price
 *   GET  /tdpq/v1/saved-quotes/<token>/form        what the quote form needs to open on the same work
 *   GET  /tdpq/v1/saved-quotes/<token>/files/<n>   one of the files it was priced from, for the form to show
 *   GET  /tdpq/v1/saved-quotes/<token>/picture     the form's picture of the part, for the email
 */
final class SavedQuoteController
{
    private const ROUTE = '/saved-quotes';
    private const ONE = self::ROUTE . '/(?P<token>[0-9a-f]{32})';
    /** One visitor can have a quote emailed to one address this often. The emails go to whatever address is typed, so it is kept low. */
    private const TO_ONE_ADDRESS_PER_HOUR = 3;

    /** @param array<string, Saver> $savers By the kind of work each saves. */
    public function __construct(
        private readonly SavedQuoteIntake $intake,
        private readonly SavedQuoteRepository $quotes,
        private readonly ModelStore $models,
        private readonly RateLimiter $limiter,
        private readonly Settings $settings,
        private readonly array $savers,
    ) {
    }

    public function register(): void
    {
        $route = function (string $path, string $methods, string $handler): void {
            register_rest_route(QuoteController::NAMESPACE, $path, [
                'methods' => $methods,
                'callback' => [$this, $handler],
                'permission_callback' => '__return_true',
            ]);
        };
        $route(self::ROUTE, 'POST', 'create');
        $route(self::ONE . '/cart', 'POST', 'addToCart');
        $route(self::ONE . '/form', 'GET', 'form');
        $route(self::ONE . '/files/(?P<file>\d+)', 'GET', 'file');
        $route(self::ONE . '/picture', 'GET', 'picture');
    }

    /** Where the picture of a saved quote's part is served from. */
    public static function pictureUrl(SavedQuote $quote): string
    {
        return rest_url(QuoteController::NAMESPACE . self::ROUTE . '/' . $quote->token . '/picture');
    }

    public function create(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $sent = ['sent' => true, 'heldUntil' => ShopTime::date(SavedQuote::heldUntil(time(), $this->settings->quoteValidDays()))];
        // A field people never see or fill in. Programs that fill in every field give themselves away.
        if ((string) ($request['website'] ?? '') !== '') {
            return new WP_REST_Response($sent, 201);
        }
        // Counted for the visitor and again for the address, so nobody can be sent email after email by a stranger.
        $toThisAddress = new RateLimiter('quote_to_' . substr(md5(strtolower(trim((string) ($request['email'] ?? '')))), 0, 16), self::TO_ONE_ADDRESS_PER_HOUR, HOUR_IN_SECONDS);
        if (! $this->limiter->allow() || ! $toThisAddress->allow()) {
            return new WP_Error('tdpq_too_many_requests', __("You've asked for a lot of quotes by email. Try again in a little while.", 'cad-quote-lite'), ['status' => 429]);
        }
        try {
            $this->intake->accept($request->get_params());
        } catch (CannotSave $refused) {
            return new WP_Error('tdpq_cannot_save', $refused->getMessage(), ['status' => 400]);
        }
        return new WP_REST_Response($sent, 201);
    }

    public function addToCart(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $quote = $this->quotes->findByToken((string) $request['token']);
        if ($quote === null || ! isset($this->savers[$quote->kind])) {
            return self::notFound();
        }
        if (! $quote->isHeld(time())) {
            return new WP_Error('tdpq_not_held', $quote->state(time()) === SavedQuote::ORDERED
                ? __('This quote has already been ordered.', 'cad-quote-lite')
                : __('The price of this quote is no longer held. Get a fresh quote to order it.', 'cad-quote-lite'), ['status' => 409]);
        }
        if (! $this->savers[$quote->kind]->addToCart($quote, HeldPrice::mark($quote))) {
            return new WP_Error('tdpq_withdrawn', __('Something you chose is no longer offered, so this quote cannot be ordered as it is. Get a fresh quote to order it.', 'cad-quote-lite'), ['status' => 409]);
        }
        return new WP_REST_Response(['cartUrl' => wc_get_cart_url()], 201);
    }

    public function form(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $quote = $this->quotes->findByToken((string) $request['token']);
        $form = $quote === null ? null : ($this->savers[$quote->kind] ?? null)?->forForm($quote);
        return $form === null ? self::notFound() : new WP_REST_Response($form);
    }

    /** Sends one of the customer's own files back to them, then ends the request so nothing is added after it. */
    public function file(WP_REST_Request $request): WP_Error
    {
        $quote = $this->quotes->findByToken((string) $request['token']);
        $model = $this->models->find($quote?->files[(int) $request['file']] ?? '');
        if ($model === null || ! is_readable($model->path)) {
            return self::notFound();
        }
        nocache_headers();
        header('Content-Type: application/octet-stream');
        header('Content-Length: ' . filesize($model->path));
        header('X-Content-Type-Options: nosniff');
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile -- Streams the customer's own file back to them without holding it all in memory.
        readfile($model->path);
        exit;
    }

    /** Sends the picture itself, then ends the request so nothing is added after it. */
    public function picture(WP_REST_Request $request): WP_Error
    {
        $picture = (string) $this->quotes->findByToken((string) $request['token'])?->thumbnail;
        if (preg_match('#^data:(image/(?:png|jpeg));base64,(.+)$#', $picture, $parts) !== 1) {
            return self::notFound();
        }
        header('Content-Type: ' . $parts[1]);
        header('Cache-Control: private, max-age=86400');
        header('X-Content-Type-Options: nosniff');
        echo base64_decode($parts[2]); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- image bytes, checked when stored.
        exit;
    }

    private static function notFound(): WP_Error
    {
        return new WP_Error('tdpq_not_found', __('That quote is no longer stored. Upload your file again for a new one.', 'cad-quote-lite'), ['status' => 404]);
    }
}
