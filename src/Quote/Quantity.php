<?php

declare(strict_types=1);

namespace TDPQ\Quote;

/**
 * How many of one part can be quoted, requested or ordered at a time.
 *
 * It is the most WooCommerce's cart takes of one line, so a quantity that was quoted can always be bought.
 * The quote form holds its quantity boxes to the same number (MAX_QUANTITY in assets/src/ui.js).
 */
final class Quantity
{
    public const MAX = 9999;
}
