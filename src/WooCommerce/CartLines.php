<?php

declare(strict_types=1);

namespace TDPQ\WooCommerce;

use Generator;
use WC_Cart;

/**
 * Walks a cart's lines while lines may be removed along the way.
 *
 * Removing a line makes WooCommerce total the cart again at once, and that runs every cart's pricing on what is left,
 * which may remove other lines. A list of the lines taken before the walk then names lines that are gone, and writing
 * to one of them makes a line with no product, which stops WooCommerce with a fatal error the next time it is totalled.
 */
final class CartLines
{
    /** @return Generator<string, array<string, mixed>> Each line as the cart holds it when it is reached, and only if it is still there. */
    public static function each(WC_Cart $cart): Generator
    {
        foreach (array_keys($cart->get_cart()) as $key) {
            if (isset($cart->cart_contents[$key])) {
                yield $key => $cart->cart_contents[$key];
            }
        }
    }
}
