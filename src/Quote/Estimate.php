<?php

declare(strict_types=1);

namespace TDPQ\Quote;

use TDPQ\Pricing\SliceEstimate;

/**
 * What we know so far about printing one model with one set of options.
 */
final class Estimate
{
    public const PENDING = 'pending';
    public const READY = 'ready';
    public const FAILED = 'failed';

    public function __construct(
        public readonly string $status,
        public readonly ?SliceEstimate $slice = null,
        public readonly string $error = '',
        /** @var array{float, float, float} Width, depth and height of the part as printed, in millimetres. */
        public readonly array $sizeMm = [0.0, 0.0, 0.0],
        /** @var list<list<float>>|null How the slicer turned the part before slicing it, as rows of a 3 x 3 matrix; null when it was left as drawn. */
        public readonly ?array $rotation = null,
    ) {
    }
}
