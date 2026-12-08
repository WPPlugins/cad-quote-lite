<?php

declare(strict_types=1);

namespace TDPQ\Rest;

use TDPQ\Pricing\PriceBreakdown;

/**
 * Turns a price into the text a customer reads, formatted the way the shop's WooCommerce currency settings say to.
 */
final class PricePresenter
{
    /** @return array<string, mixed> */
    public static function present(PriceBreakdown $price): array
    {
        return [
            'quantity' => $price->quantity,
            'material' => self::money($price->materialCents),
            'machine' => self::money($price->machineCents),
            'setup' => $price->setupCents > 0 ? self::money($price->setupCents) : null,
            'discountPercent' => $price->discountPercent,
            'discount' => $price->discountCents > 0 ? self::money($price->discountCents) : null,
            'minimumTopUp' => $price->minimumTopUpCents > 0 ? self::money($price->minimumTopUpCents) : null,
            // Said in so many words, since the form offers a saving for ordering more that the minimum then takes back.
            'minimumNote' => $price->minimumTopUpCents > 0 && $price->discountPercent > 0
                ? __('This part is already at our lowest price for one part, so ordering more does not lower it further.', 'cad-quote-lite')
                : null,
            // Its own line, named after the turnaround chosen, such as "Express turnaround +25%". One that leaves the price alone has no line.
            'turnaround' => $price->turnaround === null || $price->turnaround->percent === 0 ? null : [
                /* translators: 1: the name of a turnaround, such as "Express", 2: what it does to the price, such as "+25%" */
                'label' => sprintf(__('%1$s turnaround %2$s', 'cad-quote-lite'), $price->turnaround->name, $price->turnaround->percentLabel()),
                'amount' => self::signed($price->turnaroundCents),
            ],
            'rounding' => $price->roundingCents === 0 ? null : self::signed($price->roundingCents),
            'unit' => self::money($price->unitPriceCents),
            'total' => self::money($price->lineTotalCents()),
            // As a number too, for the form to add up the parts of a quote: every other amount here is text.
            'totalCents' => $price->lineTotalCents(),
        ];
    }

    /**
     * How the shop writes money, for the quote form to write the total of several parts the way money() writes each price.
     *
     * @return array{symbol: string, pattern: string, decimals: int, decimalSeparator: string, thousandSeparator: string}
     */
    public static function format(): array
    {
        return [
            'symbol' => html_entity_decode(get_woocommerce_currency_symbol(), ENT_QUOTES, 'UTF-8'),
            // Where the symbol (%1$s) goes beside the number (%2$s), such as "%1$s%2$s" for "$12.50".
            'pattern' => html_entity_decode(get_woocommerce_price_format(), ENT_QUOTES, 'UTF-8'),
            'decimals' => wc_get_price_decimals(),
            'decimalSeparator' => wc_get_price_decimal_separator(),
            'thousandSeparator' => wc_get_price_thousand_separator(),
        ];
    }

    /** Formats cents with a minus sign in front when negative, so a price rounded down or a slower turnaround reads as an amount taken off. */
    private static function signed(int $cents): string
    {
        return ($cents < 0 ? '−' : '') . self::money(abs($cents));
    }

    /** Formats cents to the nearest whole unit of currency, such as "$13", for a price that is only a guess. */
    public static function rough(int $cents): string
    {
        return html_entity_decode(wp_strip_all_tags(wc_price(round($cents / 100), ['decimals' => 0])), ENT_QUOTES, 'UTF-8');
    }

    /** Formats cents as plain text, such as "$12.50". */
    public static function money(int $cents): string
    {
        return html_entity_decode(wp_strip_all_tags(wc_price($cents / 100)), ENT_QUOTES, 'UTF-8');
    }
}
