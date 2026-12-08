<?php

declare(strict_types=1);

namespace TDPQ\Stats;

use Throwable;
use TDPQ\Requests\RequestRepository;
use TDPQ\WooCommerce\OrderFiles;
use TDPQ\WooCommerce\RequestCart;
use WC_Order;
use WC_Order_Item_Product;

/**
 * Marks models as ordered in the quote log when a customer places an order.
 *
 * It listens after checkout has saved the order rather than while lines are being built, because only then
 * does the order have an id and each line its final total. Lines are matched to models through the
 * model token PrintCart stores on them.
 */
final class OrderRecorder
{
    public function __construct(
        private readonly QuoteLog $log,
        private readonly RequestRepository $requests,
    ) {
    }

    public function register(): void
    {
        // The classic checkout passes the order id first and the order third; the block checkout passes only the order.
        add_action('woocommerce_checkout_order_processed', [$this, 'record'], 10, 3);
        add_action('woocommerce_store_api_checkout_order_processed', [$this, 'record']);
    }

    /**
     * Untyped because WooCommerce and other plugins fire these hooks with an id, an order, or neither.
     *
     * @param mixed $orderOrId
     * @param mixed $posted Unused.
     * @param mixed $order
     */
    public function record($orderOrId, $posted = null, $order = null): void
    {
        try {
            $order = $order instanceof WC_Order ? $order : ($orderOrId instanceof WC_Order ? $orderOrId : wc_get_order($orderOrId));
            if (! $order instanceof WC_Order) {
                return;
            }
            foreach ($this->linesByModel($order) as $token => $line) {
                $this->log->ordered((string) $token, $order->get_id(), $line['quantity'], $line['cents']);
            }
        } catch (Throwable $problem) {
            // Statistics must never stand between a customer and their order.
            wc_get_logger()->error('Could not record an order in the quote log: ' . $problem->getMessage(), ['source' => 'cad-quote']);
        }
    }

    /**
     * The same model can be on an order more than once, in different materials, so its lines are added together.
     *
     * @return array<string, array{quantity: int, cents: int}> Keyed by model token.
     */
    private function linesByModel(WC_Order $order): array
    {
        $lines = [];
        foreach ($order->get_items() as $item) {
            $token = $item instanceof WC_Order_Item_Product ? (string) $item->get_meta(OrderFiles::MODEL_META) : '';
            if ($token === '') {
                continue;
            }
            $lines[$token] ??= ['quantity' => 0, 'cents' => 0];
            // Work the shop priced by hand is sold as one line whatever the quantity, so the real figure is the request's.
            $request = $this->requests->findByToken((string) $item->get_meta(RequestCart::REQUEST_META));
            $lines[$token]['quantity'] += $request?->quantity ?? (int) $item->get_quantity();
            // The line total is what was charged for the line: after coupons, before tax.
            $lines[$token]['cents'] += (int) round((float) $item->get_total() * 100);
        }
        return $lines;
    }
}
