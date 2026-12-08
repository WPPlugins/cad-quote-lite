<?php

declare(strict_types=1);

namespace TDPQ\Turnaround;

use DateTimeImmutable;

/**
 * One of the turnarounds a shop offers: how soon the work is ready and what that does to the price.
 */
final class Turnaround
{
    /**
     * @param string            $id          Tells one option from another on a cart line. Never shown.
     * @param int               $workingDays How many of the shop's working days the work takes.
     * @param int               $percent     What it adds to the price of each part, or takes off when negative.
     * @param DateTimeImmutable $readyBy     The day work ordered now would be ready.
     */
    public function __construct(
        public readonly string $id,
        public readonly string $name,
        public readonly int $workingDays,
        public readonly int $percent,
        public readonly DateTimeImmutable $readyBy,
    ) {
    }

    /** What it does to the price as a customer reads it, such as "+25%" or "−10%", or nothing when the price stays as it is. */
    public function percentLabel(): string
    {
        return $this->percent === 0 ? '' : ($this->percent > 0 ? '+' : '−') . abs($this->percent) . '%';
    }
}
