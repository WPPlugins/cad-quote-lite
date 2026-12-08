<?php

declare(strict_types=1);

namespace TDPQ\Catalog;

/**
 * A quality level customers can choose, such as "Standard 0.16 mm": which slicer process it prints with
 * and what machine time costs at that level.
 */
final class PrintProfile
{
    public function __construct(
        public readonly int $id,
        public readonly string $name,
        public readonly string $detail,
        public readonly string $processPreset,
        public readonly int $machineCentsPerHour,
        public readonly int $setupFeeCents,
        public readonly int $minimumUnitPriceCents,
        /** Added to the material's price for prints at this quality, for shops that charge more for finer work. */
        public readonly int $materialSurchargeCentsPerKg = 0,
        /** The printer this quality level is set up for. Its slicer process only works on that printer. */
        public readonly int $machineId = 0,
    ) {
    }
}
