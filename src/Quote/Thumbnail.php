<?php

declare(strict_types=1);

namespace TDPQ\Quote;

/**
 * The small picture the quote form takes of a part, which the shop sees beside requests and on job cards.
 */
final class Thumbnail
{
    /** A picture is a few tens of kilobytes; anything much larger is not one of ours. */
    private const MAX_LENGTH = 300000;

    /**
     * Returns the picture only if it is exactly what the quote form sends: a small PNG or JPEG written out
     * as text. Anything else comes back as an empty string, so a bad picture never stops a quote or an order.
     */
    public static function clean(mixed $picture): string
    {
        $isPicture = is_string($picture)
            && strlen($picture) <= self::MAX_LENGTH
            && preg_match('#^data:image/(png|jpeg);base64,[A-Za-z0-9+/]+={0,2}$#', $picture) === 1;
        return $isPicture ? $picture : '';
    }
}
