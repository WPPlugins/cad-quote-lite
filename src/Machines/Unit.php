<?php

declare(strict_types=1);

namespace TDPQ\Machines;

use TDPQ\Service;

/**
 * The things an extra cost can be charged per. Each service measures different things about a job,
 * so each offers its own list. These are 3D printing's; a module's services bring theirs.
 */
final class Unit
{
    public const PART = 'part';
    public const PRINT_HOUR = 'hour';
    public const GRAM = 'gram';
    public const CM3_BOX = 'cm3_box';

    public const OF_PRINTING = [self::PART, self::PRINT_HOUR, self::GRAM, self::CM3_BOX];

    /**
     * Everything a machine that does several services can charge per, each unit once.
     *
     * @param list<string> $services
     * @return list<string>
     */
    public static function forServices(array $services): array
    {
        return array_values(array_unique(array_merge(...array_map([Service::class, 'units'], $services))));
    }

    /** A unit as a shop owner reads it after "per". */
    public static function label(string $unit): string
    {
        return match ($unit) {
            self::PART => __('part', 'cad-quote-lite'),
            self::PRINT_HOUR => __('hour of printing', 'cad-quote-lite'),
            self::GRAM => __('gram of material', 'cad-quote-lite'),
            self::CM3_BOX => __('cm³ of the space the part takes up', 'cad-quote-lite'),
            default => Service::unitLabel($unit) ?? $unit,
        };
    }
}
