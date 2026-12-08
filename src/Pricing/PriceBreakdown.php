<?php

declare(strict_types=1);

namespace TDPQ\Pricing;

use TDPQ\Turnaround\Turnaround;

/**
 * An itemised price for one copy of a part at a given quantity, in whole cents.
 *
 * unitPriceCents always equals materialCents + machineCents + setupCents - discountCents + minimumTopUpCents
 * + turnaroundCents + roundingCents, so the lines shown to a customer add up to the price they pay.
 */
final class PriceBreakdown
{
    public function __construct(
        public readonly int $quantity,
        public readonly int $materialCents,
        public readonly int $machineCents,
        public readonly int $setupCents,
        public readonly float $discountPercent,
        public readonly int $discountCents,
        public readonly int $minimumTopUpCents,
        public readonly int $unitPriceCents,
        /** What rounding the price added (or, when negative, took off). Zero for a shop that rounds to the cent. */
        public readonly int $roundingCents = 0,
        /** What the chosen turnaround added (or, when negative, took off). Zero where there is none. */
        public readonly int $turnaroundCents = 0,
        /** The turnaround that amount is for, so the line can be named after it. */
        public readonly ?Turnaround $turnaround = null,
    ) {
    }

    public function lineTotalCents(): int
    {
        return $this->unitPriceCents * $this->quantity;
    }
}
