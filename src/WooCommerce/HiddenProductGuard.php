<?php

declare(strict_types=1);

namespace TDPQ\WooCommerce;

/**
 * Keeps the hidden products out of the cart unless they arrive through a quote.
 * Their own price is zero, so buying one from its product page would be a free order.
 */
final class HiddenProductGuard
{
    /** @param list<string> $cartKeys The cart line keys that mark a line as having come from a quote. */
    public function __construct(private readonly array $cartKeys)
    {
    }

    public function register(): void
    {
        add_filter('woocommerce_add_to_cart_validation', [$this, 'check'], 10, 6);
    }

    /**
     * Parameters are untyped because other plugins filter and call this hook with loosely typed values.
     *
     * @param mixed $passed
     * @param mixed $productId
     * @param mixed $quantity
     * @param mixed $variationId
     * @param mixed $variations
     * @param mixed $itemData
     * @return mixed The incoming verdict, or false when a hidden product is being added without a quote.
     */
    public function check($passed, $productId, $quantity = 1, $variationId = 0, $variations = [], $itemData = [])
    {
        if (! HiddenProduct::isAny((int) $productId)) {
            return $passed;
        }
        $fromQuote = is_array($itemData) && array_intersect($this->cartKeys, array_keys($itemData)) !== [];
        return $fromQuote ? $passed : false;
    }
}
