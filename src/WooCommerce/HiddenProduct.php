<?php

declare(strict_types=1);

namespace TDPQ\WooCommerce;

use WC_Product_Simple;

/**
 * The hidden WooCommerce products that quoted work is sold as, one per kind of sale.
 * Their own price is zero; each cart line carries what the customer asked for and is priced from that.
 */
final class HiddenProduct
{
    public const PRINT = 'print';
    /** Work the shop priced by hand in answer to a quote request. */
    public const QUOTED = 'quoted';

    /** Every kind's id is kept in an option whose name starts with this. */
    private const OPTION = 'tdpq_product_id';

    /** @param string $name What the product is called, used when it has to be created. */
    public static function id(string $kind, string $name): int
    {
        // The print product keeps the option name it had before there were other kinds.
        $option = $kind === self::PRINT ? self::OPTION : self::OPTION . '_' . $kind;
        $id = (int) get_option($option);
        if ($id > 0 && wc_get_product($id)) {
            return $id;
        }

        $product = new WC_Product_Simple();
        $product->set_name($name);
        $product->set_status('publish');
        $product->set_catalog_visibility('hidden');
        $product->set_regular_price('0');
        $id = $product->save();
        update_option($option, $id);
        return $id;
    }

    /**
     * Whether a product is one of the hidden ones, which must never be bought from its own product page.
     * It goes by the stored options, so a product made by a part of the plugin that is no longer installed is still guarded.
     */
    public static function isAny(int $productId): bool
    {
        foreach (wp_load_alloptions() as $option => $id) {
            if (str_starts_with((string) $option, self::OPTION) && $productId === (int) $id) {
                return true;
            }
        }
        return false;
    }
}
