<?php

declare(strict_types=1);

namespace TDPQ\WooCommerce;

use TDPQ\Machines\Machine;
use TDPQ\Machines\MachineRepository;
use TDPQ\Pricing\PricingPolicy;
use TDPQ\Service;
use TDPQ\Settings;
use WC_Cart;

/**
 * Adds startup costs to an order: a charge made once per order, not per part.
 *
 * Every line of instantly priced work falls under one startup cost: its machine's own, its service's
 * own, or the shop's. Each different one in the cart is charged once, so an order made on two machines
 * with their own startup costs pays both, and one made entirely under the shop's pays that once.
 * Work the shop priced by hand has everything in its quoted price and adds none.
 */
final class OrderFee
{
    /**
     * @param list<callable(array<string, mixed>): (array{string, ?Machine}|null)> $lineWork Each tells the service and machine
     *        of the cart lines one module sells, and answers null for any other line.
     */
    public function __construct(
        private readonly Settings $settings,
        private readonly PricingPolicy $policy,
        private readonly MachineRepository $machines,
        private readonly array $lineWork,
    ) {
    }

    public function register(): void
    {
        add_action('woocommerce_cart_calculate_fees', [$this, 'add']);
    }

    public function add(WC_Cart $cart): void
    {
        $costs = [];
        foreach ($cart->get_cart() as $line) {
            $work = $this->workOf($line);
            if ($work !== null) {
                $cost = $this->policy->startupCostFor(...$work);
                $costs[$cost->key] = $cost;
            }
        }
        foreach ($costs as $cost) {
            if ($cost->cents > 0) {
                $cart->add_fee($cost->label, $cost->cents / 100, $this->settings->orderFeeTaxable());
            }
        }
    }

    /**
     * The service a cart line is for and the machine it is made on, or null for a line that is not instantly priced work.
     *
     * @param array<string, mixed> $line
     * @return array{string, ?Machine}|null
     */
    private function workOf(array $line): ?array
    {
        if (isset($line[PrintCart::KEY])) {
            return [Service::PRINT, $this->machines->find((int) ($line[PrintCart::KEY]['machine'] ?? 0))];
        }
        foreach ($this->lineWork as $workOf) {
            $work = $workOf($line);
            if ($work !== null) {
                return $work;
            }
        }
        return null;
    }
}
