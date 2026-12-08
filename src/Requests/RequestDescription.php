<?php

declare(strict_types=1);

namespace TDPQ\Requests;

/**
 * What a customer asked for, put into words, with the plugin's own price for it where it can work one out.
 */
final class RequestDescription
{
    /**
     * @param list<array{0: string, 1: string}> $details       Label and value pairs.
     * @param int                               $estimateCents The plugin's price for the whole quantity, or 0 when it has none.
     */
    public function __construct(
        public readonly array $details,
        public readonly int $estimateCents = 0,
    ) {
    }
}
