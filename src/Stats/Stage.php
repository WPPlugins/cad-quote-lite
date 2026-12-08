<?php

declare(strict_types=1);

namespace TDPQ\Stats;

/**
 * How far an uploaded model got towards becoming an order. Stages only ever move forwards.
 */
final class Stage
{
    public const UPLOADED = 'uploaded';
    public const QUOTED = 'quoted';
    public const CARTED = 'carted';
    public const ORDERED = 'ordered';

    /** Every stage, earliest first. */
    public const ORDER = [self::UPLOADED, self::QUOTED, self::CARTED, self::ORDERED];
}
