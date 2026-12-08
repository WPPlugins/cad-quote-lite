<?php

declare(strict_types=1);

namespace TDPQ\Quote;

use TDPQ\Pricing\PriceBreakdown;

/**
 * A print estimate plus, once the estimate is ready, the price for the quantity asked for.
 *
 * While the slicer is still working, `guess` may hold a rough estimate and price to show in the meantime.
 */
final class Quote
{
    public function __construct(
        public readonly Estimate $estimate,
        public readonly ?PriceBreakdown $price,
        public readonly ?Guess $guess = null,
    ) {
    }
}
