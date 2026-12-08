<?php

declare(strict_types=1);

namespace TDPQ\Pricing;

use InvalidArgumentException;

/**
 * What the slicer says one copy of a part will consume.
 */
final class SliceEstimate
{
    public function __construct(
        public readonly float $filamentGrams,
        public readonly int $printTimeSeconds,
    ) {
        if ($filamentGrams <= 0.0 || $printTimeSeconds <= 0) {
            throw new InvalidArgumentException('A slice estimate needs positive filament and print time.');
        }
    }
}
