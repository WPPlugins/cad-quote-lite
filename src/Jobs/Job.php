<?php

declare(strict_types=1);

namespace TDPQ\Jobs;

/**
 * One thing the workshop has to make for an order: a part, in a quantity, with what the customer chose.
 */
final class Job
{
    /**
     * @param string                $number   The order number and the job's place in it, such as "1042-2".
     * @param array<string, string> $details  Label => value, as chosen by the customer or quoted by the shop.
     * @param string                $estimate What the plugin worked out per part, in words, or an empty string.
     * @param string                $picture  A small picture of the part as a data address, or an empty string.
     */
    public function __construct(
        public readonly string $number,
        public readonly string $title,
        public readonly int $quantity,
        public readonly array $details,
        public readonly string $estimate,
        public readonly string $picture,
    ) {
    }
}
