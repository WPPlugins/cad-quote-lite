<?php

declare(strict_types=1);

namespace TDPQ\Pricing;

/**
 * A charge made once per order, and whose it is: the shop's, a service's own or a machine's own.
 * An order is charged each different one once, however many of its lines it covers.
 */
final class StartupCost
{
    /**
     * @param string $key   Tells one startup cost from another, such as "shop", "service:print" or "machine:4".
     * @param string $label What it is called on the order.
     */
    public function __construct(
        public readonly string $key,
        public readonly string $label,
        public readonly int $cents,
    ) {
    }
}
