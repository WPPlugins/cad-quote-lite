<?php

declare(strict_types=1);

namespace TDPQ\WooCommerce;

use TDPQ\Infrastructure\ShopTime;
use TDPQ\Saved\SavedQuote;
use TDPQ\Saved\SavedQuoteRepository;
use WC_Cart;
use WC_Order;
use WC_Order_Item_Product;

/**
 * Sells a saved quote at the price it was saved at, for as long as that price is held.
 *
 * A cart line that came from a saved quote names it. Every cart prices its lines again from the shop's rates
 * each time the cart is totalled, so the shop raising a rate would otherwise raise a price it promised to hold.
 * While the hold lasts such a line is given the saved price, and the quantity it was quoted for: another quantity
 * is another price, which is a new quote. Once the hold ends, or the quote is ordered, the line is priced like any other.
 */
final class HeldPrice
{
    /** Where a cart line names the saved quote it came from. */
    public const KEY = 'tdpq_held';
    public const QUOTE_META = '_tdpq_saved_quote';

    /** @var array<string, SavedQuote|null> The quotes looked up in this request, by token. A cart is totalled several times in one. */
    private array $found = [];

    public function __construct(private readonly SavedQuoteRepository $quotes)
    {
    }

    public function register(): void
    {
        LinePrice::holdWith(fn (array $line): ?int => $this->heldQuote($line)?->unitCents);
        // Before the carts price their lines, so that they price the quantity that was quoted.
        add_action('woocommerce_before_calculate_totals', [$this, 'keepQuantities'], 5);
        add_filter('woocommerce_get_item_data', [$this, 'lineDetails'], 20, 2);
        add_filter('woocommerce_store_api_product_quantity_editable', [$this, 'quantityIsEditable'], 10, 3);
        add_filter('woocommerce_cart_item_quantity', [$this, 'quantityBox'], 10, 3);
        add_action('woocommerce_checkout_create_order_line_item', [$this, 'copyToOrder'], 10, 3);
        // The classic checkout passes the order id first and the order third; the block checkout passes only the order.
        add_action('woocommerce_checkout_order_processed', [$this, 'markOrdered'], 10, 3);
        add_action('woocommerce_store_api_checkout_order_processed', [$this, 'markOrdered']);
    }

    /**
     * What a cart line carries to be sold at a saved quote's price.
     *
     * @return array<string, string>
     */
    public static function mark(SavedQuote $quote): array
    {
        return [self::KEY => $quote->token];
    }

    public function keepQuantities(WC_Cart $cart): void
    {
        foreach (CartLines::each($cart) as $key => $line) {
            $quote = $this->heldQuote($line);
            if ($quote !== null && (int) $line['quantity'] !== $quote->quantity) {
                $cart->set_quantity($key, $quote->quantity, false);
            }
        }
    }

    /**
     * Says under the cart line until when its price is held.
     * Untyped because other plugins filter and call this hook with loosely typed values.
     *
     * @param mixed $details
     * @param mixed $line
     * @return mixed
     */
    public function lineDetails($details, $line)
    {
        $quote = is_array($details) && is_array($line) ? $this->heldQuote($line) : null;
        if ($quote !== null) {
            $details[] = ['key' => __('Price held until', 'cad-quote-lite'), 'value' => esc_html(ShopTime::date($quote->expiresAt))];
        }
        return $details;
    }

    /**
     * Whether the block cart lets the customer change a line's quantity. Not while its price is held: the price was for that many.
     * Untyped because WooCommerce and other plugins fire this hook with loosely typed values.
     *
     * @param mixed $editable
     * @param mixed $product Unused.
     * @param mixed $line    The cart line, or nothing when a product is asked about outside a cart.
     * @return mixed
     */
    public function quantityIsEditable($editable, $product = null, $line = null)
    {
        return is_array($line) && $this->heldQuote($line) !== null ? false : $editable;
    }

    /**
     * The same for the shortcode cart, which is handed the quantity box to print: the number alone takes its place.
     *
     * @param mixed $box
     * @param mixed $cartKey
     * @param mixed $line
     * @return mixed
     */
    public function quantityBox($box, $cartKey = null, $line = null)
    {
        return is_array($line) && $this->heldQuote($line) !== null ? esc_html((string) (int) $line['quantity']) : $box;
    }

    /** @param array<string, mixed> $line */
    public function copyToOrder(WC_Order_Item_Product $item, string $cartKey, array $line): void
    {
        $quote = $this->heldQuote($line);
        if ($quote !== null) {
            $item->add_meta_data(self::QUOTE_META, $quote->token);
        }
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
            $token = (string) $item->get_meta(self::QUOTE_META);
            if ($token !== '') {
                $this->quotes->markOrdered($token, $order->get_id());
            }
        }
    }

    /**
     * The saved quote a cart line is sold at the price of, or null for any other line and once the hold has ended.
     *
     * @param array<string, mixed> $line
     */
    private function heldQuote(array $line): ?SavedQuote
    {
        $token = $line[self::KEY] ?? null;
        if (! is_string($token)) {
            return null;
        }
        if (! array_key_exists($token, $this->found)) {
            $this->found[$token] = $this->quotes->findByToken($token);
        }
        return $this->found[$token]?->isHeld(time()) ? $this->found[$token] : null;
    }
}
