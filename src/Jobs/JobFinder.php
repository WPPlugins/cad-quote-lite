<?php

declare(strict_types=1);

namespace TDPQ\Jobs;

use TDPQ\Quote\ModelStore;
use TDPQ\Requests\RequestRepository;
use TDPQ\WooCommerce\OrderFiles;
use TDPQ\WooCommerce\RequestCart;
use WC_Order;
use WC_Order_Item_Product;

/**
 * Picks out of an order the lines the workshop has to make, leaving ordinary shop products aside.
 */
final class JobFinder
{
    public function __construct(
        private readonly ModelStore $models,
        private readonly RequestRepository $requests,
    ) {
    }

    /** @return list<Job> */
    public function jobsIn(WC_Order $order): array
    {
        $jobs = [];
        foreach ($order->get_items() as $item) {
            if (! $item instanceof WC_Order_Item_Product || ! self::isJob($item)) {
                continue;
            }
            $request = $this->requests->findByToken((string) $item->get_meta(RequestCart::REQUEST_META));
            $details = [];
            foreach ($item->get_formatted_meta_data('_') as $meta) {
                $details[wp_strip_all_tags($meta->display_key)] = wp_strip_all_tags($meta->display_value);
            }
            $jobs[] = new Job(
                $order->get_order_number() . '-' . (count($jobs) + 1),
                $item->get_name(),
                // Work quoted by hand is sold as one line whatever the quantity, so the real figure is the request's.
                $request?->quantity ?? (int) $item->get_quantity(),
                $details,
                self::estimate($item),
                $request !== null && $request->thumbnail !== '' ? $request->thumbnail : $this->models->pictureOf((string) $item->get_meta(OrderFiles::MODEL_META)),
            );
        }
        return $jobs;
    }

    public static function isJob(WC_Order_Item_Product $item): bool
    {
        return $item->get_meta(OrderFiles::MODEL_META) !== '' || $item->get_meta(RequestCart::REQUEST_META) !== '';
    }

    private static function estimate(WC_Order_Item_Product $item): string
    {
        return trim(self::figures($item) . ' ' . $item->get_meta(OrderFiles::NOTE_META));
    }

    /** What the plugin worked out per part, in words, or an empty string. */
    private static function figures(WC_Order_Item_Product $item): string
    {
        $grams = (float) $item->get_meta(OrderFiles::GRAMS_META);
        $seconds = (int) $item->get_meta(OrderFiles::SECONDS_META);
        if ($seconds <= 0) {
            return '';
        }
        if ($grams <= 0) {
            /* translators: %s: a length of time, such as "1 h 5 min" */
            return sprintf(__('Per part: %s on the machine.', 'cad-quote-lite'), OrderFiles::duration($seconds));
        }
        return sprintf(
            /* translators: 1: weight in grams, 2: hours, 3: minutes */
            __('Per part: %1$s g of filament, %2$d h %3$d min of printing.', 'cad-quote-lite'),
            number_format_i18n($grams, 1),
            intdiv($seconds, HOUR_IN_SECONDS),
            intdiv($seconds % HOUR_IN_SECONDS, MINUTE_IN_SECONDS),
        );
    }
}
