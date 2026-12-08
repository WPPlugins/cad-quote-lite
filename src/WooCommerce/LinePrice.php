<?php

declare(strict_types=1);

namespace TDPQ\WooCommerce;

use TDPQ\Rest\PricePresenter;
use WC_Cart;

/**
 * Gives a cart line the price worked out for it, and tells the customer when that is not the price they last saw.
 *
 * A line is priced again from the shop's rates every time the cart is totalled, so a shop that changes a rate
 * changes the price of what is already in a customer's cart. Without a word that reads as a mistake, or worse.
 * Each line remembers the quantity and price it was last given. The same quantity at a different price is the
 * shop's doing and is said; a different quantity is the customer's own, with its own price, and is not.
 */
final class LinePrice
{
    /** Where a cart line keeps the quantity and price it was last given. */
    private const SEEN = 'tdpq_priced';

    /** @var (callable(array<string, mixed>): (int|null))|null What gives the price a line was promised. See holdWith(). */
    private static $held = null;

    /**
     * Lets a line keep a price it was promised, whatever the shop's rates have done since. Every line is asked about
     * before it is given the price just worked out: an answer in cents is the price it gets, and null leaves it that one.
     *
     * @param callable(array<string, mixed>): (int|null) $held Given the cart line as WooCommerce holds it.
     */
    public static function holdWith(callable $held): void
    {
        self::$held = $held;
    }

    /**
     * @param array<string, mixed> $line The cart line as WooCommerce holds it.
     * @param string               $name What the customer knows the line by, such as its file name.
     */
    public static function set(WC_Cart $cart, string $key, array $line, int $unitCents, string $name): void
    {
        $unitCents = (self::$held === null ? null : (self::$held)($line)) ?? $unitCents;
        $line['data']->set_price($unitCents / 100);
        $quantity = (int) $line['quantity'];
        $seen = is_array($line[self::SEEN] ?? null) ? $line[self::SEEN] : null;
        if (self::hasChanged($seen, $quantity, $unitCents)) {
            CartNotices::say(sprintf(
                /* translators: 1: a file or template name, 2: the price it had, 3: the price it has now */
                __('The price of "%1$s" has changed since you added it to your cart: it was %2$s each and is now %3$s each.', 'cad-quote-lite'),
                $name,
                PricePresenter::money((int) $seen['cents']),
                PricePresenter::money($unitCents),
            ));
        }
        $cart->cart_contents[$key][self::SEEN] = ['quantity' => $quantity, 'cents' => $unitCents];
    }

    /**
     * Whether a line costs something other than the customer last saw for the same quantity.
     *
     * @param array<string, mixed>|null $seen The quantity and price the line was last given, or null for a line that has never had one.
     */
    public static function hasChanged(?array $seen, int $quantity, int $unitCents): bool
    {
        return $seen !== null && (int) ($seen['quantity'] ?? 0) === $quantity && (int) ($seen['cents'] ?? $unitCents) !== $unitCents;
    }
}
