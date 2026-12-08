<?php

declare(strict_types=1);

namespace TDPQ\Turnaround;

use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;

/**
 * Works out the day a job is ready: a number of the shop's working days on from today.
 * It is the day the work is finished, not the day it is delivered.
 */
final class ReadyBy
{
    private const NOON = 12;

    /**
     * @param list<int>    $workingWeekdays The days of the week the shop works, from 1 for Monday to 7 for Sunday.
     * @param DateTimeZone $timezone        The shop's, which decides what day "today" is.
     */
    public function __construct(
        private readonly array $workingWeekdays,
        private readonly DateTimeZone $timezone,
    ) {
        if (array_intersect($workingWeekdays, range(1, 7)) === []) {
            throw new InvalidArgumentException('A shop works at least one day of the week.');
        }
    }

    /**
     * Counts working days on from today, leaving out the days the shop does not work. None at all means
     * today, or the next working day when the shop is closed today.
     *
     * @param DateTimeImmutable $now Any moment of today.
     * @return DateTimeImmutable Noon on the day in the shop's timezone, so that a clock change never tips it into the day before or after.
     */
    public function date(DateTimeImmutable $now, int $workingDays): DateTimeImmutable
    {
        $day = $now->setTimezone($this->timezone)->setTime(self::NOON, 0);
        $left = $workingDays;
        while ($left > 0 || ! $this->works($day)) {
            $day = $day->modify('+1 day');
            $left -= $this->works($day) ? 1 : 0;
        }
        return $day;
    }

    private function works(DateTimeImmutable $day): bool
    {
        return in_array((int) $day->format('N'), $this->workingWeekdays, true);
    }
}
