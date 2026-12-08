<?php

declare(strict_types=1);

namespace TDPQ\Pricing;

use InvalidArgumentException;
use TDPQ\Turnaround\Turnaround;

/**
 * The shop's rates for one quote: the chosen material and print profile, plus shop-wide discounts and the turnaround chosen.
 * All money is in whole cents so results are exact.
 */
final class PricingRules
{
    /**
     * @param array<int, float> $quantityDiscounts Minimum quantity => percent off, for example [5 => 10.0, 20 => 15.0].
     */
    public function __construct(
        public readonly int $materialCentsPerKg,
        public readonly int $machineCentsPerHour,
        public readonly int $setupFeeCents = 0,
        public readonly int $minimumUnitPriceCents = 0,
        public readonly array $quantityDiscounts = [],
        /** Whether quantity discounts also come off the setup fee, or only off material and machine cost. */
        public readonly bool $setupDiscountable = true,
        /** Prices are rounded to the nearest multiple of this: 1 for the cent, 5 for five cents, 100 for the dollar. */
        public readonly int $roundToCents = 1,
        /** The turnaround the customer chose, whose percent goes on the price of each part. Null for a shop that offers none. */
        public readonly ?Turnaround $turnaround = null,
    ) {
        if ($roundToCents < 1) {
            throw new InvalidArgumentException('Prices are rounded to at least one cent.');
        }
        foreach ([$materialCentsPerKg, $machineCentsPerHour, $setupFeeCents, $minimumUnitPriceCents] as $amount) {
            if ($amount < 0) {
                throw new InvalidArgumentException('Prices cannot be negative.');
            }
        }
        foreach ($quantityDiscounts as $minimumQuantity => $percent) {
            if ($minimumQuantity < 1 || $percent < 0.0 || $percent > 100.0) {
                throw new InvalidArgumentException('Quantity discounts need a quantity of 1 or more and a percent from 0 to 100.');
            }
        }
    }

    /** The percent off earned by ordering this many copies. */
    public function discountPercentFor(int $quantity): float
    {
        $percent = 0.0;
        $bestQuantity = 0;
        foreach ($this->quantityDiscounts as $minimumQuantity => $tierPercent) {
            if ($minimumQuantity <= $quantity && $minimumQuantity > $bestQuantity) {
                $bestQuantity = $minimumQuantity;
                $percent = (float) $tierPercent;
            }
        }
        return $percent;
    }
}
