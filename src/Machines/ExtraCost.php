<?php

declare(strict_types=1);

namespace TDPQ\Machines;

use InvalidArgumentException;

/**
 * One extra charge a shop adds for work done on a machine, such as power per hour or handling per part.
 * It is an amount of money for each unit of something the plugin measures about the job.
 */
final class ExtraCost
{
    public function __construct(
        public readonly string $label,
        public readonly int $cents,
        /** What the amount is charged per; one of the units in Unit. */
        public readonly string $per,
    ) {
        if (trim($label) === '') {
            throw new InvalidArgumentException('Each extra cost needs a name.');
        }
        if ($cents < 0) {
            throw new InvalidArgumentException('Prices cannot be negative.');
        }
    }

    /**
     * What this charge comes to for one part.
     *
     * @param array<string, float> $measures Unit => how much of it one part takes.
     */
    public function centsFor(array $measures): float
    {
        return $this->cents * ($measures[$this->per] ?? 0.0);
    }

    /** @return array{label: string, cents: int, per: string} */
    public function toArray(): array
    {
        return ['label' => $this->label, 'cents' => $this->cents, 'per' => $this->per];
    }
}
