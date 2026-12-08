<?php

declare(strict_types=1);

namespace TDPQ\Admin;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- These messages are sent as JSON and shown as text by the script, never written into HTML, so escaping them here would show the escapes.

use InvalidArgumentException;

/**
 * A number the shop owner typed into the admin screen, read for storing.
 *
 * One outside what is allowed is refused, with a message that names the box it was typed into and says
 * what is allowed there. It is never changed to the nearest number that fits, because the screen would
 * then say "Saved" over something the owner did not type.
 */
final class Entered
{
    /** The most any one price or fee can be, in cents: a million in the shop's currency. Every column that holds money has room for it. */
    public const MOST_CENTS = 100_000_000;

    /**
     * @param string $name What the box is called on the screen.
     * @throws InvalidArgumentException With a message for the shop owner.
     */
    public static function whole(mixed $value, string $name, int $least, int $most): int
    {
        $number = self::number($value, $name);
        if ($number !== floor($number)) {
            throw new InvalidArgumentException(sprintf('%s must be a whole number. You entered %s.', $name, self::plain($number)));
        }
        if ($number < $least || $number > $most) {
            throw new InvalidArgumentException(sprintf('%s must be between %s and %s. You entered %s.', $name, number_format($least), number_format($most), self::plain($number)));
        }
        return (int) $number;
    }

    /**
     * @param string $name   What the box is called on the screen.
     * @param int    $places How many decimal places are kept.
     * @throws InvalidArgumentException With a message for the shop owner.
     */
    public static function decimal(mixed $value, string $name, float $least, float $most, int $places = 2): float
    {
        $number = self::number($value, $name);
        if ($number < $least || $number > $most) {
            throw new InvalidArgumentException(sprintf('%s must be between %s and %s. You entered %s.', $name, self::plain($least), self::plain($most), self::plain($number)));
        }
        return round($number, $places);
    }

    /**
     * An amount of money, which the screen sends in cents.
     *
     * @param string $name What the box is called on the screen.
     * @throws InvalidArgumentException With a message for the shop owner, in whole units of the currency.
     */
    public static function cents(mixed $value, string $name, int $most = self::MOST_CENTS): int
    {
        $cents = round(self::number($value, $name));
        if ($cents < 0 || $cents > $most) {
            throw new InvalidArgumentException(sprintf('%s must be between 0.00 and %s. You entered %s.', $name, number_format($most / 100, 2), number_format($cents / 100, 2)));
        }
        return (int) $cents;
    }

    private static function number(mixed $value, string $name): float
    {
        if (! is_numeric($value) || ! is_finite((float) $value)) {
            throw new InvalidArgumentException(sprintf('%s must be a number.', $name));
        }
        return (float) $value;
    }

    /** A number as a person writes it: thousands apart, and no decimals it does not need. */
    private static function plain(float $number): string
    {
        return rtrim(rtrim(number_format($number, 3), '0'), '.');
    }
}
