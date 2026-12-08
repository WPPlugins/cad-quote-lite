<?php

declare(strict_types=1);

namespace TDPQ\Quote;

/**
 * What the customer's browser measured of a model: enough to guess at a print before the slicer has answered.
 *
 * The browser's word is only ever used for a price shown as a guess. Nothing is sold on it.
 */
final class Shape
{
    /** A metre across. Nothing a desktop printer makes is bigger, so anything past it is a mistake or mischief. */
    private const MAX_SIDE_MM = 1000.0;

    /** @param array{float, float, float} $sizeMm Width, depth and height of the box around the model. */
    private function __construct(
        public readonly float $volumeMm3,
        public readonly float $areaMm2,
        public readonly array $sizeMm,
    ) {
    }

    /** Reads the measurements a quote request carries, or returns null where there are none that make sense. */
    public static function fromRequest(mixed $raw): ?self
    {
        if (! is_array($raw) || ! is_array($raw['sizeMm'] ?? null) || count($raw['sizeMm']) !== 3) {
            return null;
        }
        $sizeMm = array_map(self::measure(...), array_values($raw['sizeMm']));
        $volumeMm3 = self::measure($raw['volumeMm3'] ?? null);
        $areaMm2 = self::measure($raw['areaMm2'] ?? null);
        if ($volumeMm3 === null || $areaMm2 === null || in_array(null, $sizeMm, true) || max($sizeMm) > self::MAX_SIDE_MM) {
            return null;
        }
        // A solid cannot hold more than the box around it. A mesh with gaps can claim to, and then the guess is worthless.
        if ($volumeMm3 > array_product($sizeMm)) {
            return null;
        }
        return new self($volumeMm3, $areaMm2, $sizeMm);
    }

    private static function measure(mixed $value): ?float
    {
        return is_numeric($value) && is_finite((float) $value) && (float) $value > 0.0 ? (float) $value : null;
    }
}
