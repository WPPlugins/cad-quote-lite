<?php

declare(strict_types=1);

namespace TDPQ\WooCommerce;

use WC_Cart;

/**
 * Gives the quote form's requests the visitor's own cart, with what is already in it.
 *
 * WooCommerce only sets up a cart for ordinary page loads. The quote form talks to the shop through the
 * REST API, where there is none until it is asked for, and where a cart that has just been set up starts
 * out empty until its contents are read back from the visitor's session. Skipping that step makes each
 * new part replace the cart instead of joining it.
 */
final class SessionCart
{
    public static function open(): WC_Cart
    {
        if (WC()->cart === null) {
            wc_load_cart();
        }
        // Reading the cart is what makes WooCommerce fetch its contents from the session.
        WC()->cart->get_cart();
        return WC()->cart;
    }

    /** Makes sure a visitor who had no session until now is given one, so the cart is still theirs on the next page. */
    public static function remember(): void
    {
        if (! WC()->session->has_session()) {
            WC()->session->set_customer_session_cookie(true);
        }
    }
}
