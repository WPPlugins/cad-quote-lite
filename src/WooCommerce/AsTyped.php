<?php

declare(strict_types=1);

namespace TDPQ\WooCommerce;

/**
 * Text that has to be read on an order exactly as it was typed, because it is what gets made: the wording
 * on a plate and what a code on it holds. The workshop checks the plate against it.
 *
 * Escaping it is not enough. WooCommerce turns anything on an order line that looks like a web or email
 * address into a link, and rewrites it on the way: "www.example.com" gains "http://" in front, and an
 * address with ">" after it comes out as "&gt;". It does so when the order is shown and again in emails.
 * It looks for "://", "www.", "ftp." and "@" inside one run of text, so an empty element is put at each of
 * those. It cannot be seen, it is gone wherever tags are taken out (job cards, plain-text emails), and it
 * leaves WooCommerce nothing to make a link of.
 */
final class AsTyped
{
    private const NOTHING = '<span></span>';
    private const WHERE_A_LINK_STARTS = '~(?=://)|(?<=www|ftp)(?=\.)|(?=@)~i';

    /** The text as HTML that shows every character of it, for a place where WooCommerce prints order line details. */
    public static function html(string $typed): string
    {
        return (string) preg_replace(self::WHERE_A_LINK_STARTS, self::NOTHING, htmlspecialchars($typed, ENT_QUOTES, 'UTF-8'));
    }
}
