<?php

declare(strict_types=1);

namespace TDPQ\Infrastructure;

use DateTimeImmutable;
use DateTimeZone;

/**
 * Writes a time the plugin stored, which is always in UTC, as the shop reads it: in the site's own
 * timezone and its own date and time formats, from Settings > General.
 *
 * Every screen that shows a date goes through here, so the same moment reads the same on all of them.
 * A date formatted in the browser instead follows the computer it is read on, and can be a day out.
 */
final class ShopTime
{
    /** @param string $utc "YYYY-MM-DD HH:MM:SS" */
    public static function date(string $utc): string
    {
        return self::format($utc, (string) get_option('date_format'));
    }

    /** @param string $utc "YYYY-MM-DD HH:MM:SS" */
    public static function time(string $utc): string
    {
        return self::format($utc, (string) get_option('time_format'));
    }

    /**
     * @param string $utc    "YYYY-MM-DD HH:MM:SS"
     * @param string $format As PHP's date() takes it.
     */
    public static function format(string $utc, string $format): string
    {
        return (string) wp_date($format, (new DateTimeImmutable($utc, new DateTimeZone('UTC')))->getTimestamp());
    }
}
