<?php
/**
 * Plugin Name:       CAD Quote Lite: 3D Printing Price Calculator and Quotes for WooCommerce
 * Description:       Instant quotes for 3D printing, sold through WooCommerce. Customers upload a model, see a price worked out from a real slice, and buy it.
 * Version:           0.19.5
 * Requires at least: 6.5
 * Requires PHP:      8.1
 * Requires Plugins:  woocommerce
 * WC requires at least: 9.0
 * WC tested up to:    11.3
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       cad-quote-lite
 */

declare(strict_types=1);

if (! defined('ABSPATH')) {
    exit;
}

// The full version of CAD Quote does everything this edition does. Where both are switched on, it runs and this one stands aside.
if (defined('TDPQ_VERSION') || in_array('cad-quote/cad-quote.php', (array) get_option('active_plugins', []), true)) {
    return;
}

const TDPQ_VERSION = '0.19.5';
const TDPQ_FILE = __FILE__;

require_once __DIR__ . '/vendor/autoload.php';

// The free edition: the base, and a pointer to the full version.
TDPQ\Plugin::boot(__FILE__, [new TDPQ\Lite\FullVersion()]);
