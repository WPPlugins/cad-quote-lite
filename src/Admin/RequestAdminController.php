<?php

declare(strict_types=1);

namespace TDPQ\Admin;

use InvalidArgumentException;
use TDPQ\Infrastructure\ShopTime;
use TDPQ\Quote\Quantity;
use TDPQ\Requests\InvalidRequest;
use TDPQ\Requests\QuoteRequest;
use TDPQ\Requests\RequestIntake;
use TDPQ\Requests\RequestMailer;
use TDPQ\Requests\RequestRepository;
use TDPQ\Requests\Typed;
use TDPQ\Rest\PricePresenter;
use TDPQ\Rest\QuoteController;
use TDPQ\Service;
use TDPQ\Settings;
use TDPQ\WooCommerce\OrderFiles;
use TDPQ\WooCommerce\RequestCart;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

/**
 * The admin screen's inbox of quote requests: read them, send a price, or turn them down.
 * Shop managers only. Each change returns the fresh list.
 */
final class RequestAdminController
{
    private const MAX_MESSAGE_LENGTH = 2000;
    private const MAX_TITLE_LENGTH = 150;

    public function __construct(
        private readonly RequestRepository $requests,
        private readonly RequestMailer $mailer,
        private readonly Settings $settings,
    ) {
    }

    public function register(): void
    {
        $route = function (string $path, string $methods, string $handler): void {
            register_rest_route(QuoteController::NAMESPACE, '/admin/requests' . $path, [
                'methods' => $methods,
                'callback' => [$this, $handler],
                'permission_callback' => static fn (): bool => current_user_can(AdminController::CAPABILITY),
            ]);
        };
        $route('', 'GET', 'index');
        $route('', 'POST', 'createByHand');
        $route('/(?P<id>\d+)/quote', 'POST', 'quote');
        $route('/(?P<id>\d+)/decline', 'POST', 'decline');
    }

    public function index(): WP_REST_Response
    {
        return new WP_REST_Response([
            'waiting' => $this->requests->countWaiting(),
            'requests' => array_map([$this, 'present'], $this->requests->recent()),
        ]);
    }

    /**
     * The inbox after an answer was saved, saying when its email did not go out. The answer stands either
     * way, so the shop can pass the price on another way instead of believing the customer has it.
     */
    private function answered(bool $emailed): WP_REST_Response
    {
        $inbox = $this->index();
        $inbox->set_data($inbox->get_data() + ['emailFailed' => ! $emailed]);
        return $inbox;
    }

    /** Writes a quote for work agreed some other way, and emails the customer the link to pay for it. */
    public function createByHand(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $input = (array) $request->get_json_params();
        $title = sanitize_text_field((string) ($input['title'] ?? ''));
        try {
            [$name, $email] = RequestIntake::contact($input['customerName'] ?? '', $input['customerEmail'] ?? '');
            $quantity = Entered::whole($input['quantity'] ?? 1, __('Quantity', 'cad-quote-lite'), 1, Quantity::MAX);
            $totalCents = self::price($input, $quantity);
        } catch (InvalidRequest | InvalidArgumentException $invalid) {
            return new WP_Error('tdpq_invalid_request', $invalid->getMessage(), ['status' => 400]);
        }
        if ($title === '' || mb_strlen($title) > self::MAX_TITLE_LENGTH || $totalCents < 1) {
            return new WP_Error('tdpq_invalid_request', __('A quote needs a short name for the job, a quantity and a price.', 'cad-quote-lite'), ['status' => 400]);
        }

        $description = Typed::lines($input['description'] ?? '', self::MAX_MESSAGE_LENGTH);
        $created = $this->requests->createByHand($title, $description, $quantity, $name, $email);
        $this->requests->quote($created->id, $totalCents, self::message($request), $this->settings->quoteValidDays());
        return $this->answered($this->mailer->sendQuote($this->requests->find($created->id)));
    }

    public function quote(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $found = $this->answerable((int) $request['id']);
        if ($found instanceof WP_Error) {
            return $found;
        }
        try {
            $totalCents = self::price((array) $request->get_json_params(), $found->quantity);
        } catch (InvalidArgumentException $invalid) {
            return new WP_Error('tdpq_invalid_request', $invalid->getMessage(), ['status' => 400]);
        }
        if ($totalCents < 1) {
            return new WP_Error('tdpq_invalid_request', __('Enter a price for the whole quantity.', 'cad-quote-lite'), ['status' => 400]);
        }
        $this->requests->quote($found->id, $totalCents, self::message($request), $this->settings->quoteValidDays());
        return $this->answered($this->mailer->sendQuote($this->requests->find($found->id)));
    }

    public function decline(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $found = $this->answerable((int) $request['id']);
        if ($found instanceof WP_Error) {
            return $found;
        }
        $this->requests->decline($found->id, self::message($request));
        return $this->answered($this->mailer->sendDecline($this->requests->find($found->id)));
    }

    /** A request the shop can still answer: one that exists and has not been paid for. A quote can be sent again with a new price. */
    private function answerable(int $id): QuoteRequest|WP_Error
    {
        $request = $this->requests->find($id);
        if ($request === null) {
            return new WP_Error('tdpq_not_found', __('That request no longer exists.', 'cad-quote-lite'), ['status' => 404]);
        }
        if ($request->status === QuoteRequest::ORDERED) {
            return new WP_Error('tdpq_already_paid', __('That request has already been paid for.', 'cad-quote-lite'), ['status' => 409]);
        }
        return $request;
    }

    /**
     * The price the shop typed for the whole quantity, in cents. One that is not a price a quote can carry is
     * refused by the name its box has on the screen, which says how many parts it is for.
     *
     * @param array<string, mixed> $input
     * @throws InvalidArgumentException With a message for the shop owner.
     */
    private static function price(array $input, int $quantity): int
    {
        /* translators: %s: a number of parts */
        $box = $quantity === 1 ? __('Price', 'cad-quote-lite') : sprintf(__('Price for all %s', 'cad-quote-lite'), $quantity);
        return Entered::cents($input['totalCents'] ?? 0, $box);
    }

    private static function message(WP_REST_Request $request): string
    {
        return Typed::lines($request->get_json_params()['message'] ?? '', self::MAX_MESSAGE_LENGTH);
    }

    /** @return array<string, mixed> */
    private function present(QuoteRequest $request): array
    {
        return [
            'id' => $request->id,
            'service' => Service::label($request->service),
            'fileName' => $request->fileName,
            'downloadUrl' => $request->hasFile() ? OrderFiles::downloadUrl($request->modelToken) : null,
            'thumbnail' => $request->thumbnail !== '' ? $request->thumbnail : null,
            'estimateCents' => $request->estimateCents,
            'estimate' => $request->estimateCents > 0 ? PricePresenter::money($request->estimateCents) : null,
            'details' => $request->details,
            'quantity' => $request->quantity,
            'notes' => $request->notes,
            'customerName' => $request->customerName,
            'customerEmail' => $request->customerEmail,
            'status' => $request->hasExpired(time()) ? 'expired' : $request->status,
            'totalCents' => $request->totalCents,
            'total' => $request->totalCents > 0 ? PricePresenter::money($request->totalCents) : null,
            'shopMessage' => $request->shopMessage,
            'createdAt' => $request->createdAt,
            'expiresAt' => $request->expiresAt,
            // The same two as the shop reads them, in the site's timezone and date format, as the Stats tab and the emails write dates.
            'createdOn' => ShopTime::date($request->createdAt),
            'expiresOn' => $request->expiresAt === null ? null : ShopTime::date($request->expiresAt),
            // The same link the customer was emailed, for the shop to pass on another way if the email went astray.
            'payUrl' => $request->canBePaid(time()) ? RequestCart::payUrl($request) : null,
            'orderUrl' => $request->orderId > 0 ? admin_url('admin.php?page=wc-orders&action=edit&id=' . $request->orderId) : null,
        ];
    }
}
