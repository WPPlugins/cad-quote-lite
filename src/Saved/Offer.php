<?php

declare(strict_types=1);

namespace TDPQ\Saved;

/**
 * What a customer chose, checked against what the shop offers and priced as the quote form priced it:
 * everything about a saved quote that its kind of work knows.
 */
final class Offer
{
    /**
     * @param array<string, mixed>              $choice  What the customer chose, as a cart line carries it.
     * @param list<array{0: string, 1: string}> $details Label and value pairs, as the quote form names the choices.
     * @param list<string>                      $files   The tokens of every upload the work is made from.
     */
    public function __construct(
        public readonly string $service,
        public readonly string $modelToken,
        public readonly string $fileName,
        public readonly array $choice,
        public readonly array $details,
        public readonly int $quantity,
        public readonly int $unitCents,
        public readonly array $files,
    ) {
    }

    /**
     * The pairs of a cart line's details, which are kept as label => value.
     *
     * @param array<string, string> $described
     * @return list<array{0: string, 1: string}>
     */
    public static function pairs(array $described): array
    {
        // A label that is all digits comes back from PHP as a number, so both are written out as text.
        return array_map(static fn (int|string $label, string $value): array => [(string) $label, $value], array_keys($described), array_values($described));
    }
}
