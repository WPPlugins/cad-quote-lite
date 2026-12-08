<?php

declare(strict_types=1);

namespace TDPQ\WooCommerce;

use TDPQ\Quote\Estimate;
use TDPQ\Quote\QuoteService;
use TDPQ\Quote\Selection;
use TDPQ\Quote\SelectionResolver;
use TDPQ\Settings;
use TDPQ\Slicer\SlicerUnavailable;
use WC_Cart;
use WC_Order_Item_Product;
use WC_Product;

/**
 * Sells quoted prints through the WooCommerce cart.
 *
 * A cart line stores only what the customer chose. Its price is worked out again from those choices
 * every time the cart is totalled, so it follows quantity changes and can never be set by the browser.
 */
final class PrintCart
{
    public const KEY = 'tdpq';

    public function __construct(
        private readonly SelectionResolver $selections,
        private readonly QuoteService $quotes,
        private readonly Settings $settings,
    ) {
    }

    public function register(): void
    {
        add_action('woocommerce_before_calculate_totals', [$this, 'priceLines']);
        add_filter('woocommerce_get_item_data', [$this, 'lineDetails'], 10, 2);
        add_action('woocommerce_checkout_create_order_line_item', [$this, 'copyToOrder'], 10, 3);
    }

    /** @param array<string, mixed> $mark What else the line carries, such as the saved quote whose price it is held at. */
    public function add(Selection $selection, int $quantity, array $mark = []): bool
    {
        $added = SessionCart::open()->add_to_cart(HiddenProduct::id(HiddenProduct::PRINT, __('3D print', 'cad-quote-lite')), $quantity, 0, [], [self::KEY => $this->choiceOf($selection)] + $mark);
        if ($added) {
            SessionCart::remember();
        }
        return (bool) $added;
    }

    /**
     * What a cart line keeps of a selection: the ids it is priced from again, and the names as they stood.
     *
     * @return array<string, mixed>
     */
    public function choiceOf(Selection $selection): array
    {
        return [
            'model' => $selection->model->token,
            'file' => $selection->model->originalName,
            'machine' => $selection->machine->id,
            'machineName' => $selection->machine->name,
            'material' => $selection->materialId,
            'materialName' => $selection->material->name,
            'colour' => $selection->colour->name,
            'profile' => $selection->profile->id,
            'profileName' => trim($selection->profile->name . ' ' . $selection->profile->detail),
            'infill' => $selection->infillPercent,
            'turnaround' => $selection->turnaround?->id,
            'turnaroundName' => $selection->turnaround?->name,
            'strengthName' => $this->settings->strengthName($selection->infillPercent),
        ];
    }

    public function priceLines(WC_Cart $cart): void
    {
        foreach (CartLines::each($cart) as $key => $line) {
            if (! isset($line[self::KEY])) {
                continue;
            }
            if ($this->settings->printIsByRequestOnly()) {
                // The shop now prices every job itself, so nothing is sold at the price worked out here.
                CartNotices::removed($cart, $key, sprintf(
                    /* translators: %s: the uploaded file name */
                    __('"%s" was removed from your cart because 3D printing is now priced by request. Send a quote request to order it.', 'cad-quote-lite'),
                    $line[self::KEY]['file'],
                ));
                continue;
            }
            $selection = $this->selections->resolve($line[self::KEY]);
            try {
                $quote = $selection === null ? null : $this->quotes->quote($selection, (int) $line['quantity']);
            } catch (SlicerUnavailable) {
                $quote = null;
            }
            if ($quote?->price === null || $quote->estimate->slice === null) {
                // The material, colour, profile or turnaround has been withdrawn, or its estimate is gone: it cannot be sold as chosen.
                CartNotices::removed($cart, $key, sprintf(
                    /* translators: %s: the uploaded file name */
                    __('"%s" was removed from your cart because its options are no longer available. Get a new quote to order it.', 'cad-quote-lite'),
                    $line[self::KEY]['file'],
                ));
                continue;
            }
            LinePrice::set($cart, $key, $line, $quote->price->unitPriceCents, (string) $line[self::KEY]['file']);
            self::setShippingSize($line['data'], $quote->estimate);
        }
    }

    /** Gives the line its real weight and size, so shipping methods that price by either can work. */
    private static function setShippingSize(WC_Product $product, Estimate $estimate): void
    {
        $product->set_weight(wc_get_weight($estimate->slice->filamentGrams, get_option('woocommerce_weight_unit'), 'g'));

        [$width, $depth, $height] = array_map(
            static fn (float $millimetres): float => (float) wc_get_dimension($millimetres, get_option('woocommerce_dimension_unit'), 'mm'),
            $estimate->sizeMm,
        );
        if ($width > 0 && $depth > 0 && $height > 0) {
            $product->set_length(max($width, $depth));
            $product->set_width(min($width, $depth));
            $product->set_height($height);
        }
    }

    /**
     * Adds the customer's choices under the cart line.
     * Untyped because other plugins filter and call this hook with loosely typed values.
     *
     * @param mixed $details
     * @param mixed $line
     * @return mixed
     */
    public function lineDetails($details, $line)
    {
        if (! is_array($details) || ! is_array($line) || ! isset($line[self::KEY])) {
            return $details;
        }
        foreach (self::describe($line[self::KEY]) as $label => $value) {
            $details[] = ['key' => $label, 'value' => $value];
        }
        return $details;
    }

    /** @param array<string, mixed> $line */
    public function copyToOrder(WC_Order_Item_Product $item, string $cartKey, array $line): void
    {
        if (! isset($line[self::KEY])) {
            return;
        }
        foreach (self::describe($line[self::KEY]) as $label => $value) {
            $item->add_meta_data($label, $value);
        }
        $item->add_meta_data(OrderFiles::MODEL_META, $line[self::KEY]['model']);

        // Keep what the price was based on with the order, for the shop to see when printing.
        $selection = $this->selections->resolve($line[self::KEY]);
        $slice = $selection === null ? null : $this->quotes->quote($selection, (int) $line['quantity'])->estimate->slice;
        if ($slice !== null) {
            $item->add_meta_data(OrderFiles::GRAMS_META, $slice->filamentGrams);
            $item->add_meta_data(OrderFiles::SECONDS_META, $slice->printTimeSeconds);
        }
        ReadyByNote::addTo($item, $selection?->turnaround);
    }

    /**
     * @param array<string, mixed> $choice
     * @return array<string, string> Label => value, as shown to the customer and the shop.
     */
    public static function describe(array $choice): array
    {
        return array_filter([
            __('File', 'cad-quote-lite') => $choice['file'],
            // Lines added before machines existed have no machine recorded, and show none.
            __('Machine', 'cad-quote-lite') => (string) ($choice['machineName'] ?? ''),
            __('Material', 'cad-quote-lite') => $choice['materialName'] . ', ' . $choice['colour'],
            __('Quality', 'cad-quote-lite') => $choice['profileName'],
            // Under the word the quote form asked it by. Lines added before the strength's name was kept show the infill alone.
            __('Strength', 'cad-quote-lite') => (string) ($choice['strengthName'] ?? $choice['infill'] . '%'),
            // Only a shop that offers turnarounds has one to show.
            __('Turnaround', 'cad-quote-lite') => (string) ($choice['turnaroundName'] ?? ''),
        ]);
    }
}
