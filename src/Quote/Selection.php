<?php

declare(strict_types=1);

namespace TDPQ\Quote;

use TDPQ\Catalog\Colour;
use TDPQ\Catalog\Material;
use TDPQ\Catalog\PrintProfile;
use TDPQ\Machines\Machine;
use TDPQ\Turnaround\Turnaround;

/**
 * Everything a customer chose for one part, checked against the shop's current catalogue.
 */
final class Selection
{
    public function __construct(
        public readonly UploadedModel $model,
        public readonly int $materialId,
        public readonly Material $material,
        public readonly Colour $colour,
        public readonly PrintProfile $profile,
        public readonly int $infillPercent,
        public readonly Machine $machine,
        /** Null for a shop that offers no turnarounds. */
        public readonly ?Turnaround $turnaround,
    ) {
    }
}
