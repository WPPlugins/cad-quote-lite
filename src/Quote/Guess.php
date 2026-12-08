<?php

declare(strict_types=1);

namespace TDPQ\Quote;

use TDPQ\Pricing\PriceBreakdown;
use TDPQ\Pricing\SliceEstimate;

/**
 * A rough print estimate worked out from a model's shape, and what it would cost at the shop's rates.
 * It is shown while the slicer works and is never what a customer is charged.
 */
final class Guess
{
    public function __construct(
        public readonly SliceEstimate $slice,
        public readonly PriceBreakdown $price,
    ) {
    }
}
