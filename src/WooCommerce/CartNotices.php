<?php

declare(strict_types=1);

namespace TDPQ\WooCommerce;

use WC_Cart;
use WP_Error;

/**
 * Tells a customer what has happened to their cart behind their back: a line that can no longer be sold as chosen
 * was taken out, or a link to pay for a quote could not be followed.
 *
 * What there is to say is queued as a WooCommerce notice, which the shortcode cart and checkout print. The block cart
 * and checkout never print queued notices: they only show what the Store API reports as wrong with the cart. So when
 * the Store API asks, what is still waiting is handed to it and taken out of the queue. Either way the customer is
 * told once, and a customer who was about to pay is told before the order is placed.
 */
final class CartNotices
{
    /** Marks a queued notice as one of these, so no other plugin's notice is ever moved. */
    private const MARK = 'tdpq_cart_notice';

    public function register(): void
    {
        add_action('woocommerce_store_api_cart_errors', [$this, 'tellBlocks']);
    }

    /** Takes a line out of the cart and says why. */
    public static function removed(WC_Cart $cart, string $key, string $reason): void
    {
        $cart->remove_cart_item($key);
        self::say($reason);
    }

    public static function say(string $words): void
    {
        wc_add_notice($words, 'notice', [self::MARK => true]);
    }

    /**
     * Untyped because WooCommerce and other plugins fire this hook with loosely typed values.
     *
     * @param mixed $errors
     */
    public function tellBlocks($errors): void
    {
        if (! $errors instanceof WP_Error) {
            return;
        }
        $queued = wc_get_notices();
        foreach ($queued['notice'] ?? [] as $position => $notice) {
            if (! empty($notice['data'][self::MARK])) {
                // Each under a code of its own, because the block cart shows only one of the errors that share a code.
                $errors->add(self::MARK . '_' . $position, wp_strip_all_tags((string) $notice['notice']));
                unset($queued['notice'][$position]);
            }
        }
        if ($errors->has_errors()) {
            wc_set_notices(array_filter($queued));
        }
    }
}
