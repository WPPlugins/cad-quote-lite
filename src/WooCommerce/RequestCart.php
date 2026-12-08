<?php

declare(strict_types=1);

namespace TDPQ\WooCommerce;

use TDPQ\Requests\QuoteRequest;
use TDPQ\Requests\RequestRepository;
use WC_Cart;
use WC_Order;
use WC_Order_Item_Product;

/**
 * Lets a customer pay for work the shop priced by hand.
 *
 * The link in the customer's email puts the work in their cart at the shop's price. The cart line stores
 * only which request it is for; the price is read from the request every time the cart is totalled, so
 * it is always the shop's figure and stops being payable when the quote expires.
 */
final class RequestCart
{
    public const KEY = 'tdpq_request';
    public const REQUEST_META = '_tdpq_request';
    private const QUERY = 'tdpq_quote';

    public function __construct(private readonly RequestRepository $requests)
    {
    }

    public function register(): void
    {
        add_action('template_redirect', [$this, 'followPayLink']);
        add_action('woocommerce_before_calculate_totals', [$this, 'priceLines']);
        add_filter('woocommerce_get_item_data', [$this, 'lineDetails'], 10, 2);
        add_action('woocommerce_checkout_create_order_line_item', [$this, 'copyToOrder'], 10, 3);
        add_action('woocommerce_checkout_order_processed', [$this, 'markOrdered'], 10, 3);
        add_action('woocommerce_store_api_checkout_order_processed', [$this, 'markOrdered']);
        add_filter('woocommerce_order_item_display_meta_value', [$this, 'asText'], 10, 3);
    }

    /**
     * Shows what is kept with a quoted job as the text it is, on the order screen, in emails and on job cards:
     * the customer's notes and the shop's message are never read as HTML.
     * Untyped because other plugins filter and call this hook with loosely typed values.
     *
     * @param mixed $shown
     * @param mixed $meta
     * @param mixed $item
     * @return mixed
     */
    public function asText($shown, $meta, $item)
    {
        $isQuoted = $item instanceof WC_Order_Item_Product && $item->get_meta(self::REQUEST_META) !== '';
        return $isQuoted && is_string($meta->value ?? null) ? esc_html($meta->value) : $shown;
    }

    /** The link a customer follows to accept a quote. */
    public static function payUrl(QuoteRequest $request): string
    {
        return add_query_arg(self::QUERY, $request->token, home_url('/'));
    }

    public function followPayLink(): void
    {
        // A customer arrives here from a link in an email, so there is no form and no nonce. The long random token in the
        // link is what says who they are, and following it only puts the quoted work in their own cart.
        // phpcs:disable WordPress.Security.NonceVerification.Recommended
        if (! isset($_GET[self::QUERY])) {
            return;
        }
        $request = $this->requests->findByToken(sanitize_text_field(wp_unslash((string) $_GET[self::QUERY])));
        // phpcs:enable WordPress.Security.NonceVerification.Recommended
        if ($request === null || ! $request->canBePaid(time())) {
            // A visitor who arrives with an empty cart has no session yet, and the explanation would be lost on the way to the cart.
            SessionCart::remember();
            CartNotices::say(self::whyNotPayable($request));
        } elseif (! $this->inCart($request)) {
            WC()->cart->add_to_cart(HiddenProduct::id(HiddenProduct::QUOTED, __('Quoted work', 'cad-quote-lite')), 1, 0, [], [self::KEY => ['token' => $request->token, 'file' => $request->fileName]]);
        }
        wp_safe_redirect(wc_get_cart_url());
        exit;
    }

    public function priceLines(WC_Cart $cart): void
    {
        foreach (CartLines::each($cart) as $key => $line) {
            if (! isset($line[self::KEY])) {
                continue;
            }
            $request = $this->requests->findByToken((string) $line[self::KEY]['token']);
            if ($request === null || ! $request->canBePaid(time())) {
                CartNotices::removed($cart, $key, self::whyNotPayable($request));
                continue;
            }
            // The shop priced the whole quantity as one job, so it is sold as one line that cannot be multiplied.
            $line['data']->set_sold_individually(true);
            $line['data']->set_price($request->totalCents / 100);
            $line['data']->set_name(sprintf(
                /* translators: %s: the uploaded file name */
                __('Quoted work: %s', 'cad-quote-lite'),
                $request->fileName,
            ));
        }
    }

    /**
     * Adds what was quoted under the cart line.
     * Untyped because other plugins filter and call this hook with loosely typed values.
     *
     * @param mixed $details
     * @param mixed $line
     * @return mixed
     */
    public function lineDetails($details, $line)
    {
        if (! is_array($details) || ! is_array($line) || ! isset($line[self::KEY])) {
            return $details;
        }
        $request = $this->requests->findByToken((string) $line[self::KEY]['token']);
        foreach ($request === null ? [] : self::describe($request) as [$label, $value]) {
            // The cart prints these as HTML, and notes are whatever the customer typed, so they are escaped here.
            $details[] = ['key' => $label, 'value' => esc_html($value)];
        }
        return $details;
    }

    /** @param array<string, mixed> $line */
    public function copyToOrder(WC_Order_Item_Product $item, string $cartKey, array $line): void
    {
        if (! isset($line[self::KEY])) {
            return;
        }
        $request = $this->requests->findByToken((string) $line[self::KEY]['token']);
        if ($request === null) {
            return;
        }
        foreach (self::describe($request) as [$label, $value]) {
            $item->add_meta_data($label, $value);
        }
        if ($request->hasFile()) {
            $item->add_meta_data(OrderFiles::MODEL_META, $request->modelToken);
        }
        $item->add_meta_data(self::REQUEST_META, $request->token);
    }

    /**
     * Untyped because WooCommerce and other plugins fire these hooks with an id, an order, or neither.
     *
     * @param mixed $orderOrId
     * @param mixed $posted Unused.
     * @param mixed $order
     */
    public function markOrdered($orderOrId, $posted = null, $order = null): void
    {
        $order = $order instanceof WC_Order ? $order : ($orderOrId instanceof WC_Order ? $orderOrId : wc_get_order($orderOrId));
        if (! $order instanceof WC_Order) {
            return;
        }
        foreach ($order->get_items() as $item) {
            $token = (string) $item->get_meta(self::REQUEST_META);
            if ($token !== '') {
                $this->requests->markOrdered($token, $order->get_id());
            }
        }
    }

    private function inCart(QuoteRequest $request): bool
    {
        foreach (WC()->cart->get_cart() as $line) {
            if (($line[self::KEY]['token'] ?? null) === $request->token) {
                return true;
            }
        }
        return false;
    }

    private static function whyNotPayable(?QuoteRequest $request): string
    {
        if ($request?->status === QuoteRequest::ORDERED) {
            return __('This quote has already been paid for.', 'cad-quote-lite');
        }
        if ($request?->status === QuoteRequest::DECLINED) {
            return __('We were not able to take this job on, so there is nothing to pay. Ask us for a new quote if your plans have changed.', 'cad-quote-lite');
        }
        if ($request?->hasExpired(time())) {
            return __('This quote has expired, so it can no longer be paid for. Ask us for a new one and we will price the job again.', 'cad-quote-lite');
        }
        if ($request === null) {
            return __('That link to pay for a quote is not one of ours. Follow the whole link from our email, or ask us for a new quote.', 'cad-quote-lite');
        }
        return __('This quote is not ready to be paid for yet. We will email you when it is.', 'cad-quote-lite');
    }

    /** @return list<array{0: string, 1: string}> */
    private static function describe(QuoteRequest $request): array
    {
        $subject = [$request->hasFile() ? __('File', 'cad-quote-lite') : __('Job', 'cad-quote-lite'), $request->fileName];
        // What the customer asked for in their own words and what the shop answered are part of the job, so they
        // go with it to the cart, the order, its emails and the job card.
        $said = array_filter([
            [__('Notes', 'cad-quote-lite'), $request->notes],
            [__('Message with the quote', 'cad-quote-lite'), $request->shopMessage],
        ], static fn (array $row): bool => $row[1] !== '');
        return [$subject, ...$request->details, [__('Quantity', 'cad-quote-lite'), (string) $request->quantity], ...$said];
    }
}
