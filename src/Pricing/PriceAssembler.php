<?php

declare(strict_types=1);

namespace TDPQ\Pricing;

use InvalidArgumentException;

/**
 * Turns what a part costs to make into what one copy sells for, the same way for every service:
 * adds the setup fee, takes off the quantity discount, raises the result to the minimum, adds or takes off
 * what the chosen turnaround does, and rounds it.
 */
final class PriceAssembler
{
    /**
     * @param int $materialCents What one copy uses in material.
     * @param int $machineCents  What one copy costs in machine work.
     */
    public function assemble(int $materialCents, int $machineCents, PricingRules $rules, int $quantity): PriceBreakdown
    {
        if ($quantity < 1) {
            throw new InvalidArgumentException('Quantity must be at least 1.');
        }

        $setupCents = (int) round($rules->setupFeeCents / $quantity);
        $discountPercent = $rules->discountPercentFor($quantity);
        $discountable = $materialCents + $machineCents + ($rules->setupDiscountable ? $setupCents : 0);
        $discountCents = (int) round($discountable * $discountPercent / 100);
        $discountedCents = $materialCents + $machineCents + $setupCents - $discountCents;
        $minimumTopUpCents = max(0, $rules->minimumUnitPriceCents - $discountedCents);

        // The turnaround's percent is of what the customer would otherwise pay for the part: after the discount and the minimum.
        $turnaroundCents = (int) round(($discountedCents + $minimumTopUpCents) * ($rules->turnaround?->percent ?? 0) / 100);
        $beforeRounding = $discountedCents + $minimumTopUpCents + $turnaroundCents;
        $unitPriceCents = (int) (round($beforeRounding / $rules->roundToCents) * $rules->roundToCents);

        return new PriceBreakdown(
            quantity: $quantity,
            materialCents: $materialCents,
            machineCents: $machineCents,
            setupCents: $setupCents,
            discountPercent: $discountPercent,
            discountCents: $discountCents,
            minimumTopUpCents: $minimumTopUpCents,
            unitPriceCents: $unitPriceCents,
            roundingCents: $unitPriceCents - $beforeRounding,
            turnaroundCents: $turnaroundCents,
            turnaround: $rules->turnaround,
        );
    }
}
