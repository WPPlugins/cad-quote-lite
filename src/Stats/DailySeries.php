<?php

declare(strict_types=1);

namespace TDPQ\Stats;

use DateTimeImmutable;
use DateTimeZone;

/**
 * Builds the per-day chart data for a period: one entry for every day, including days when nothing happened.
 */
final class DailySeries
{
    /**
     * @param array<int, array{slot: string, uploads: int|string, orders: int|string}> $slots Counts per slice of
     *        UTC time, each slice named by its start as "Y-m-d H:i:s". Slices must be short enough to sit inside
     *        one shop day; quarter hours are, for every timezone in use.
     * @return array<int, array{date: string, uploads: int, orders: int}> Oldest day first, dates in shop time.
     */
    public static function fill(Period $period, array $slots): array
    {
        $timezone = $period->firstDay->getTimezone();
        $utc = new DateTimeZone('UTC');

        $days = [];
        for ($offset = 0; $offset < $period->days; $offset++) {
            $date = $period->firstDay->modify("+$offset days")->format('Y-m-d');
            $days[$date] = ['date' => $date, 'uploads' => 0, 'orders' => 0];
        }

        foreach ($slots as $slot) {
            $date = (new DateTimeImmutable($slot['slot'], $utc))->setTimezone($timezone)->format('Y-m-d');
            if (isset($days[$date])) {
                $days[$date]['uploads'] += (int) $slot['uploads'];
                $days[$date]['orders'] += (int) $slot['orders'];
            }
        }
        return array_values($days);
    }
}
