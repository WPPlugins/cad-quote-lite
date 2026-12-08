<?php

declare(strict_types=1);

namespace TDPQ\Stats;

use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;

/**
 * A reporting period: the last N calendar days in the shop's timezone, today included.
 *
 * Days are the shop's days, not UTC days, so "today" on the chart matches the owner's clock.
 */
final class Period
{
    public const LENGTHS = [7, 30, 90, 365];
    public const DEFAULT_LENGTH = 30;

    /** Midnight, shop time, at the start of the first day. */
    public readonly DateTimeImmutable $firstDay;

    public function __construct(public readonly int $days, DateTimeImmutable $now, DateTimeZone $shopTimezone)
    {
        if (! in_array($days, self::LENGTHS, true)) {
            throw new InvalidArgumentException('A period is 7, 30, 90 or 365 days.');
        }
        $this->firstDay = $now->setTimezone($shopTimezone)->setTime(0, 0)->modify('-' . ($days - 1) . ' days');
    }

    /** The start of the period as the log stores times: a UTC "Y-m-d H:i:s" string. */
    public function startUtc(): string
    {
        return $this->firstDay->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
    }
}
