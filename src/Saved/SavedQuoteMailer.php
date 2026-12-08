<?php

declare(strict_types=1);

namespace TDPQ\Saved;

use TDPQ\Frontend\SavedQuotePage;
use TDPQ\Infrastructure\ShopTime;
use TDPQ\Rest\PricePresenter;
use TDPQ\Rest\SavedQuoteController;

/**
 * Sends the emails around a saved quote: the quote itself when the customer asks for it, and one reminder
 * before its price lapses. They go out in the shop's WooCommerce email design, like the emails about quote requests.
 */
final class SavedQuoteMailer
{
    private const PICTURE_WIDTH = 240;

    /** @return bool Whether the site's mailer took the email. */
    public function sendQuote(SavedQuote $quote): bool
    {
        $body = '<p>' . esc_html(self::greeting($quote) . ' ' . sprintf(
            /* translators: %s: the name of the shop */
            __('Here is the quote you asked for from %s.', 'cad-quote-lite'),
            self::shopName(),
        )) . '</p>' . self::picture($quote) . self::summary($quote)
            . '<p>' . esc_html(sprintf(
                /* translators: %s: a date */
                __('This price is held until %s. It is before any tax and delivery.', 'cad-quote-lite'),
                ShopTime::date($quote->expiresAt),
            )) . '</p>' . self::button($quote);

        /* translators: %s: the name of an uploaded file or of a plate */
        return $this->send($quote->customerEmail, sprintf(__('Your quote for %s', 'cad-quote-lite'), $quote->fileName), __('Your quote', 'cad-quote-lite'), $body);
    }

    /** @return bool Whether the site's mailer took the email. */
    public function sendReminder(SavedQuote $quote): bool
    {
        $body = '<p>' . esc_html(self::greeting($quote) . ' ' . sprintf(
            /* translators: 1: the name of the shop, 2: a date */
            __('The price on your quote from %1$s is held until %2$s. After that it would need pricing again.', 'cad-quote-lite'),
            self::shopName(),
            ShopTime::date($quote->expiresAt),
        )) . '</p>' . self::picture($quote) . self::summary($quote) . self::button($quote)
            . sprintf('<p><small><a href="%s">%s</a></small></p>', esc_url(SavedQuotePage::stopReminderUrl($quote)), esc_html__('Do not remind me', 'cad-quote-lite'));

        /* translators: %s: the name of an uploaded file or of a plate */
        return $this->send($quote->customerEmail, sprintf(__('The price on your quote for %s lapses soon', 'cad-quote-lite'), $quote->fileName), __('Your quote', 'cad-quote-lite'), $body);
    }

    private static function greeting(SavedQuote $quote): string
    {
        /* translators: %s: customer name */
        return $quote->customerName === '' ? __('Hello.', 'cad-quote-lite') : sprintf(__('Hi %s.', 'cad-quote-lite'), $quote->customerName);
    }

    private static function shopName(): string
    {
        return wp_specialchars_decode(get_bloginfo('name'), ENT_QUOTES);
    }

    /** The form's picture of the part. It is linked, not attached, because most email programs show no picture written into the email itself. */
    private static function picture(SavedQuote $quote): string
    {
        return $quote->thumbnail === '' ? '' : sprintf(
            '<p><img src="%s" width="%d" alt="%s" style="max-width:100%%;height:auto;border:1px solid #e5e7eb;border-radius:4px;"></p>',
            esc_url(SavedQuoteController::pictureUrl($quote)),
            self::PICTURE_WIDTH,
            esc_attr__('A picture of your part', 'cad-quote-lite'),
        );
    }

    /** What was quoted, as a table: the choices as the quote form names them, then how many and what they cost. */
    private static function summary(SavedQuote $quote): string
    {
        $rows = [
            ...$quote->details,
            [__('Quantity', 'cad-quote-lite'), number_format_i18n($quote->quantity)],
            [__('Price each', 'cad-quote-lite'), PricePresenter::money($quote->unitCents)],
        ];
        $html = '';
        foreach ($rows as [$label, $value]) {
            $html .= sprintf('<tr><th style="text-align:left;vertical-align:top;padding:4px 12px 4px 0;">%s</th><td style="padding:4px 0;">%s</td></tr>', esc_html($label), esc_html($value));
        }
        $html .= sprintf(
            '<tr><th style="text-align:left;vertical-align:top;padding:8px 12px 4px 0;border-top:1px solid #e5e7eb;">%s</th><td style="padding:8px 0 4px;border-top:1px solid #e5e7eb;"><strong>%s</strong></td></tr>',
            esc_html__('Total', 'cad-quote-lite'),
            esc_html(PricePresenter::money($quote->totalCents)),
        );
        return '<table cellspacing="0" cellpadding="0" style="margin:0 0 16px;">' . $html . '</table>';
    }

    /** The one thing to do with the email, drawn as a button in the colour the shop gave its WooCommerce emails. */
    private static function button(SavedQuote $quote): string
    {
        $colour = sanitize_hex_color((string) get_option('woocommerce_email_base_color')) ?: '#7f54b3';
        return sprintf(
            '<p style="margin:24px 0;"><a href="%s" style="display:inline-block;padding:12px 24px;border-radius:4px;background-color:%s;color:%s;font-weight:bold;text-decoration:none;">%s</a></p>',
            esc_url(SavedQuotePage::url($quote)),
            esc_attr($colour),
            esc_attr(wc_light_or_dark($colour, '#202020', '#ffffff')),
            esc_html__('Open this quote', 'cad-quote-lite'),
        );
    }

    private function send(string $to, string $subject, string $heading, string $body): bool
    {
        $mailer = WC()->mailer();
        return (bool) $mailer->send($to, sprintf('[%s] %s', self::shopName(), $subject), $mailer->wrap_message($heading, $body));
    }
}
