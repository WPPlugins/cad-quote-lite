<?php

declare(strict_types=1);

namespace TDPQ\Rest;

use TDPQ\Turnaround\Turnaround;
use TDPQ\Turnaround\Turnarounds;

/**
 * Turns the shop's turnarounds into what the quote form shows on its tiles: each one's name, what it does
 * to the price and the day it would be ready.
 *
 * The quote page carries them, and so does every quote. A page can sit in a cache for days, and its
 * ready-by dates with it, while a quote is always worked out now. So the form shows the page's dates
 * only until its first quote comes back.
 */
final class TurnaroundPresenter
{
    /** @return list<array{id: string, name: string, percent: string, readyBy: string}> Empty for a shop that offers none. */
    public static function present(Turnarounds $turnarounds): array
    {
        return array_map(
            static fn (Turnaround $turnaround): array => [
                'id' => $turnaround->id,
                'name' => $turnaround->name,
                'percent' => $turnaround->percentLabel(),
                /* translators: how the day a job is ready is written on the quote form, such as "Tue 8 Dec". See https://www.php.net/manual/datetime.format.php */
                'readyBy' => wp_date(__('D j M', 'cad-quote-lite'), $turnaround->readyBy->getTimestamp()),
            ],
            $turnarounds->all(),
        );
    }
}
