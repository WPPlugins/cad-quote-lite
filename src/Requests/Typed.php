<?php

declare(strict_types=1);

namespace TDPQ\Requests;

/**
 * What a person typed into a box of several lines, kept exactly: the notes on a quote request, and the
 * shop's message back.
 *
 * It is plain text and is escaped wherever it is shown, so nothing is taken out of it here. Taking out
 * what looks like markup would turn "bore <0.05 mm, wall >2 mm" into "bore 2 mm", which is a different job.
 */
final class Typed
{
    /** The text with its line breaks, without control characters, no longer than `$most` characters. */
    public static function lines(mixed $typed, int $most): string
    {
        $text = str_replace(["\r\n", "\r"], "\n", is_scalar($typed) ? (string) $typed : '');
        // Text that is not valid UTF-8 cannot be stored or shown, and comes back as nothing.
        $text = preg_replace('/[\x00-\x09\x0B-\x1F\x7F]+/u', ' ', $text) ?? '';
        return mb_substr(trim($text), 0, $most);
    }
}
