<?php

declare(strict_types=1);

namespace TDPQ\Pricing;

/**
 * Prices one copy of a 3D printed part.
 *
 * material  = filament grams x material price per kg
 * machine   = print hours x machine rate, plus the machine's own extra costs
 * Setup fee, quantity discount, minimum price and rounding are then applied by PriceAssembler.
 */
final class PriceCalculator
{
    private const GRAMS_PER_KG = 1000;
    private const SECONDS_PER_HOUR = 3600;

    /** @param float $extraCents What the machine's extra costs come to for one part. */
    public function calculate(SliceEstimate $estimate, PricingRules $rules, int $quantity = 1, float $extraCents = 0.0): PriceBreakdown
    {
        return (new PriceAssembler())->assemble(
            (int) round($estimate->filamentGrams * $rules->materialCentsPerKg / self::GRAMS_PER_KG),
            (int) round($estimate->printTimeSeconds * $rules->machineCentsPerHour / self::SECONDS_PER_HOUR + $extraCents),
            $rules,
            $quantity,
        );
    }
}
