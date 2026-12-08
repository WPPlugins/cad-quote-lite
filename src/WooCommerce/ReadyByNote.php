<?php

declare(strict_types=1);

namespace TDPQ\WooCommerce;

use TDPQ\Turnaround\Turnaround;
use WC_Order_Item_Product;

/**
 * Keeps with an order line the day its work is due to be ready, as that stood when the order was placed.
 * The customer sees it on the order and the workshop on the job card. The turnaround's name is kept
 * with the customer's other choices.
 */
final class ReadyByNote
{
    /** @param Turnaround|null $turnaround The one the line was ordered with, or null where the shop offers none. */
    public static function addTo(WC_Order_Item_Product $item, ?Turnaround $turnaround): void
    {
        if ($turnaround !== null) {
            // An order is read long after it is placed, so the date is written out in full, the way the site writes dates.
            $item->add_meta_data(__('Ready by', 'cad-quote-lite'), wp_date((string) get_option('date_format'), $turnaround->readyBy->getTimestamp()));
        }
    }
}
