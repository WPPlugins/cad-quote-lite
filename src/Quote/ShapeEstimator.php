<?php

declare(strict_types=1);

namespace TDPQ\Quote;

use TDPQ\Catalog\Material;
use TDPQ\Catalog\PrintProfile;
use TDPQ\Pricing\SliceEstimate;

/**
 * Guesses what the slicer will say about a part from its shape alone, in no time at all.
 *
 * A printed part is a skin of solid plastic about a millimetre thick around an inside that is only partly
 * filled. So the plastic used is the skin (surface area x thickness) plus the chosen share of what is left,
 * and the time is what it takes to lay each of those down, plus a little for every layer.
 *
 * The numbers were fitted to 188 real slices of 21 shapes, from thin-walled boxes to solid blocks, on a
 * Bambu Lab P1S at 0.12 to 0.2 mm layers and 20 to 100% infill: dev/estimate-calibration has the slices and
 * the script that fits them. Against those it is typically 4% out on weight and 13% on print time. It knows
 * nothing of supports or of how fiddly a part is, so a part that needs supports comes out about a fifth
 * quicker than it prints, and a thick-walled tube up to half. It was not fitted to any other make of printer.
 * That is why its answer is only ever shown as a guess and replaced by the slicer's.
 */
final class ShapeEstimator
{
    /** How deep the solid skin of a part goes: its walls, its top and its bottom. */
    private const SKIN_MM = 1.0;

    /** Seconds to lay a cubic millimetre of skin: a part that grows with thinner layers, and a part that does not. */
    private const SKIN_SECONDS_PER_MM3_PER_LAYER_MM = 0.0045;
    private const SKIN_SECONDS_PER_MM3 = 0.038;

    /** The same for infill, which goes down faster. */
    private const INFILL_SECONDS_PER_MM3_PER_LAYER_MM = 0.0035;
    private const INFILL_SECONDS_PER_MM3 = 0.042;

    /** What every layer costs whatever is on it: the moves between its parts and the change to the next. */
    private const SECONDS_PER_LAYER = 3.5;

    /** The layer height taken for a quality level whose slicer preset does not say. */
    private const USUAL_LAYER_MM = 0.2;

    /**
     * Kinds of filament by what their slicer preset is called, with grams per cubic centimetre and how much
     * longer they take to print than plain PLA. The first name found in the preset wins, so the more particular come first.
     *
     * @var array<string, array{float, float}>
     */
    private const FILAMENTS = [
        'PLA-CF' => [1.22, 1.2],
        'Silk' => [1.32, 1.15],
        'Marble' => [1.22, 1.15],
        'Wood' => [1.21, 1.0],
        'Metal' => [1.25, 1.0],
        'PETG' => [1.25, 1.5],
        'ABS' => [1.04, 1.45],
        'TPU' => [1.22, 2.95],
        'PLA' => [1.26, 1.0],
    ];

    /** Plain PLA, for a filament none of the names fit. */
    private const USUAL_FILAMENT = [1.26, 1.0];

    public function estimate(Shape $shape, PrintProfile $profile, Material $material, int $infillPercent): SliceEstimate
    {
        $layerMm = self::layerHeightMm($profile->processPreset);
        [$density, $slowness] = self::filament($material->filamentPreset);

        $skinMm3 = min($shape->volumeMm3, $shape->areaMm2 * self::SKIN_MM);
        $infillMm3 = ($shape->volumeMm3 - $skinMm3) * $infillPercent / 100;

        $grams = ($skinMm3 + $infillMm3) / 1000 * $density;
        $seconds = $slowness * (
            $shape->sizeMm[2] / $layerMm * self::SECONDS_PER_LAYER
            + $skinMm3 * (self::SKIN_SECONDS_PER_MM3_PER_LAYER_MM / $layerMm + self::SKIN_SECONDS_PER_MM3)
            + $infillMm3 * (self::INFILL_SECONDS_PER_MM3_PER_LAYER_MM / $layerMm + self::INFILL_SECONDS_PER_MM3)
        );

        return new SliceEstimate(max(0.01, round($grams, 2)), max(1, (int) round($seconds)));
    }

    /** Slicer presets are named for their layer height, as in "0.20mm Standard @BBL X1C". */
    private static function layerHeightMm(string $processPreset): float
    {
        if (preg_match('/(\d+(?:\.\d+)?)\s*mm/i', $processPreset, $found) === 1 && (float) $found[1] > 0.0 && (float) $found[1] <= 1.0) {
            return (float) $found[1];
        }
        return self::USUAL_LAYER_MM;
    }

    /** @return array{float, float} Grams per cubic centimetre, and time against plain PLA. */
    private static function filament(string $filamentPreset): array
    {
        foreach (self::FILAMENTS as $name => $filament) {
            if (stripos($filamentPreset, $name) !== false) {
                return $filament;
            }
        }
        return self::USUAL_FILAMENT;
    }
}
