<?php

declare(strict_types=1);

namespace TDPQ\Quote;

use TDPQ\Machines\Unit;
use TDPQ\Pricing\PriceBreakdown;
use TDPQ\Pricing\PriceCalculator;
use TDPQ\Pricing\PricingPolicy;
use TDPQ\Pricing\PricingRules;
use TDPQ\Pricing\SliceEstimate;
use TDPQ\Service;
use TDPQ\Settings;

/**
 * Prices a model: gets its print estimate and applies the shop's rates for the chosen machine, material and quality.
 * This is the only place a price is produced, for the quote page and the cart alike.
 */
final class QuoteService
{
    private const SECONDS_PER_HOUR = 3600;
    private const MM3_PER_CM3 = 1000;

    public function __construct(
        private readonly EstimateService $estimates,
        private readonly ShapeEstimator $shapes,
        private readonly PriceCalculator $calculator,
        private readonly Settings $settings,
        private readonly PricingPolicy $policy,
    ) {
    }

    /**
     * @param Shape|null $shape What the browser measured of the model. With it, a quote that is still being
     *                          sliced carries a rough price to show in the meantime.
     * @param bool $start Whether to start slicing where nothing has been sliced yet. See EstimateService::estimate.
     */
    public function quote(Selection $selection, int $quantity, ?Shape $shape = null, bool $start = true): Quote
    {
        $estimate = $this->estimates->estimate($selection->model, $selection->profile, $selection->material, $selection->infillPercent, $selection->machine, $start);
        if ($estimate->slice === null) {
            $guessing = $estimate->status === Estimate::PENDING && $shape !== null;
            return new Quote($estimate, null, $guessing ? $this->guess($selection, $shape, $quantity) : null);
        }
        if ($selection->machine->isTooSmall($estimate->sizeMm)) {
            $tooSmall = sprintf(
                /* translators: %s: a length in millimetres */
                __('This model is too small for this printer. Every side must be at least %s mm.', 'cad-quote-lite'),
                number_format_i18n($selection->machine->minSideMm, 1),
            );
            return new Quote(new Estimate(Estimate::FAILED, null, $tooSmall, $estimate->sizeMm), null);
        }
        return new Quote($estimate, $this->price($selection, $estimate->slice, $estimate->sizeMm, $quantity));
    }

    private function guess(Selection $selection, Shape $shape, int $quantity): Guess
    {
        $slice = $this->shapes->estimate($shape, $selection->profile, $selection->material, $selection->infillPercent);
        return new Guess($slice, $this->price($selection, $slice, $shape->sizeMm, $quantity));
    }

    /** @param array{float, float, float} $sizeMm */
    private function price(Selection $selection, SliceEstimate $slice, array $sizeMm, int $quantity): PriceBreakdown
    {
        $rules = new PricingRules(
            $selection->material->priceCentsPerKg + $selection->profile->materialSurchargeCentsPerKg,
            $selection->profile->machineCentsPerHour,
            // The machine and the quality level can each carry a setup fee and a minimum: the fees add up, the higher minimum applies.
            $selection->profile->setupFeeCents + $selection->machine->setupFeeCents,
            max($selection->profile->minimumUnitPriceCents, $selection->machine->minimumUnitPriceCents),
            $this->policy->discountsFor(Service::PRINT, $selection->machine),
            $this->settings->setupDiscountable(),
            $this->settings->roundingCents(),
            $selection->turnaround,
        );
        $extraCents = $selection->machine->extraCentsFor(self::measures($slice, $sizeMm));
        return $this->calculator->calculate($slice, $rules, $quantity, $extraCents);
    }

    /**
     * What a machine's extra costs can be charged per, for one printed part.
     *
     * @param array{float, float, float} $sizeMm
     * @return array<string, float>
     */
    private static function measures(SliceEstimate $slice, array $sizeMm): array
    {
        return [
            Unit::PART => 1.0,
            Unit::PRINT_HOUR => $slice->printTimeSeconds / self::SECONDS_PER_HOUR,
            Unit::GRAM => $slice->filamentGrams,
            Unit::CM3_BOX => array_product($sizeMm) / self::MM3_PER_CM3,
        ];
    }
}
