<?php

declare(strict_types=1);

namespace TDPQ\Pricing;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- These messages are sent as JSON and shown as text by the script, never written into HTML, so escaping them here would show the escapes.

use InvalidArgumentException;

/**
 * Quantity discounts as they travel between the admin screen and storage.
 * The screen edits them as rows; everything else keeps them as "at least this many" => "percent off".
 */
final class QuantityDiscounts
{
    /** The most parts a discount can start at. Nobody orders more of one part than this. */
    private const MOST_QUANTITY = 1_000_000;

    /**
     * The discounts a shop owner typed in, refused if any row could not be applied. A row is never
     * left out to make the rest fit, because the screen would then say "Saved" with a discount missing.
     *
     * @param mixed  $rows A list of ['quantity' => ..., 'percent' => ...] as the admin screen sends it.
     * @param string $name Whose discounts they are, to begin the message with, such as "Quantity discounts".
     * @return array<int, float> Minimum quantity => percent off, smallest quantity first.
     * @throws InvalidArgumentException With a message for the shop owner that says which row is wrong.
     */
    public static function fromInput(mixed $rows, string $name): array
    {
        $discounts = [];
        foreach ((array) $rows as $row) {
            $quantity = ((array) $row)['quantity'] ?? null;
            $percent = ((array) $row)['percent'] ?? null;
            $typed = sprintf('%s: "%s or more: %s%% off" cannot be saved.', $name, is_scalar($quantity) ? $quantity : '', is_scalar($percent) ? $percent : '');
            if (! is_numeric($quantity) || (float) $quantity !== floor((float) $quantity) || $quantity < 2 || $quantity > self::MOST_QUANTITY) {
                throw new InvalidArgumentException(sprintf('%s The quantity must be a whole number between 2 and %s.', $typed, number_format(self::MOST_QUANTITY)));
            }
            if (! is_numeric($percent) || $percent <= 0 || $percent > 100) {
                throw new InvalidArgumentException($typed . ' The percentage must be more than 0 and at most 100.');
            }
            if (isset($discounts[(int) $quantity])) {
                throw new InvalidArgumentException(sprintf('%s: %d or more is listed twice. Each quantity can have one discount.', $name, $quantity));
            }
            $discounts[(int) $quantity] = round((float) $percent, 2);
        }
        ksort($discounts);
        return $discounts;
    }

    /**
     * @param mixed $rows A list of ['quantity' => ..., 'percent' => ...] as it was stored.
     * @return array<int, float> Minimum quantity => percent off, smallest quantity first. Rows that make no sense are dropped.
     */
    public static function fromRows(mixed $rows): array
    {
        $discounts = [];
        foreach ((array) $rows as $row) {
            $quantity = (int) (((array) $row)['quantity'] ?? 0);
            $percent = (float) (((array) $row)['percent'] ?? 0);
            if ($quantity >= 2 && $percent > 0 && $percent <= 100) {
                $discounts[$quantity] = $percent;
            }
        }
        ksort($discounts);
        return $discounts;
    }

    /**
     * @param array<int|string, float|int|string> $discounts
     * @return list<array{quantity: int, percent: float}>
     */
    public static function toRows(array $discounts): array
    {
        $rows = [];
        foreach ($discounts as $quantity => $percent) {
            $rows[] = ['quantity' => (int) $quantity, 'percent' => (float) $percent];
        }
        return $rows;
    }
}
