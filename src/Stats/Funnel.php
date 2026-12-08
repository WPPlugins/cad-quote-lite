<?php

declare(strict_types=1);

namespace TDPQ\Stats;

/**
 * Turns "how many models stopped at each stage" into a funnel: how many reached each stage, and what share moved on.
 *
 * A model that was ordered was also uploaded, quoted and added to the cart,
 * so each count includes every later stage and the counts can never increase along the funnel.
 */
final class Funnel
{
    /** @var array<string, int> Stage => models that reached it. */
    public readonly array $reached;

    /** @param array<string, int> $stoppedAt Stage => models whose furthest stage it is. Unknown stages are ignored. */
    public function __construct(array $stoppedAt)
    {
        $reached = [];
        $running = 0;
        foreach (array_reverse(Stage::ORDER) as $stage) {
            $running += max(0, (int) ($stoppedAt[$stage] ?? 0));
            $reached[$stage] = $running;
        }
        $this->reached = array_reverse($reached, true);
    }

    /**
     * @return array<string, float|null> Percentages to one decimal place: each stage after the first as a share of
     *                                   the stage before it, plus "overall" for uploads that became orders.
     *                                   Null where there is nothing to divide by.
     */
    public function rates(): array
    {
        $rates = [];
        $previous = null;
        foreach ($this->reached as $stage => $count) {
            if ($previous !== null) {
                $rates[$stage] = self::percent($count, $previous);
            }
            $previous = $count;
        }
        $rates['overall'] = self::percent($this->reached[Stage::ORDERED], $this->reached[Stage::UPLOADED]);
        return $rates;
    }

    public static function percent(int $part, int $whole): ?float
    {
        return $whole > 0 ? round($part / $whole * 100, 1) : null;
    }
}
