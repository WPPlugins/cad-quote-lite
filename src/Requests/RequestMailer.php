<?php

declare(strict_types=1);

namespace TDPQ\Requests;

use TDPQ\Admin\AdminPage;
use TDPQ\Infrastructure\ShopTime;
use TDPQ\Rest\PricePresenter;
use TDPQ\Service;
use TDPQ\WooCommerce\RequestCart;

/**
 * Sends the emails around a quote request: one to the shop when a request arrives, and one to the
 * customer when the shop answers. They go out in the shop's WooCommerce email design.
 */
final class RequestMailer
{
    public function tellShop(QuoteRequest $request): void
    {
        /** Lets a shop send request notices somewhere other than the site's admin address. */
        $recipient = (string) apply_filters('tdpq_request_recipient', get_option('admin_email'));
        $body = '<p>' . esc_html(sprintf(
            /* translators: 1: customer name, 2: customer email, 3: service name */
            __('%1$s (%2$s) has asked for a quote for %3$s.', 'cad-quote-lite'),
            $request->customerName,
            $request->customerEmail,
            Service::label($request->service),
        )) . '</p>' . self::summary($request)
            . sprintf('<p><a href="%s">%s</a></p>', esc_url(AdminPage::url('requests')), esc_html__('Open the request to price it', 'cad-quote-lite'));

        $this->send(
            $recipient,
            /* translators: %s: customer name */
            sprintf(__('New quote request from %s', 'cad-quote-lite'), $request->customerName),
            __('New quote request', 'cad-quote-lite'),
            $body,
        );
    }

    /** @return bool Whether the site's mailer took the email. */
    public function sendQuote(QuoteRequest $request): bool
    {
        // In the site's timezone, as the shop's own screen writes it, so the customer and the shop read the same day.
        $expires = $request->expiresAt === null ? '' : ShopTime::date($request->expiresAt);
        $body = '<p>' . esc_html(sprintf(
            // A quote the shop wrote for work agreed some other way was never requested through the site.
            $request->service === Service::BY_HAND
                /* translators: %s: customer name */
                ? __('Hi %s, here is our price for the work we discussed.', 'cad-quote-lite')
                /* translators: %s: customer name */
                : __('Hi %s, thanks for your request. Here is our price.', 'cad-quote-lite'),
            $request->customerName,
        )) . '</p>' . self::summary($request)
            . '<p><strong>' . esc_html(sprintf(
                /* translators: %s: a price such as "$120.00" */
                __('Price: %s, before any tax and delivery.', 'cad-quote-lite'),
                PricePresenter::money($request->totalCents),
            )) . '</strong></p>'
            . self::message($request)
            . sprintf('<p><a href="%s">%s</a></p>', esc_url(RequestCart::payUrl($request)), esc_html__('Accept and pay', 'cad-quote-lite'))
            . '<p>' . esc_html(sprintf(
                /* translators: %s: a date */
                __('This price is held until %s.', 'cad-quote-lite'),
                $expires,
            )) . '</p>';

        return $this->send($request->customerEmail, __('Your quote is ready', 'cad-quote-lite'), __('Your quote is ready', 'cad-quote-lite'), $body);
    }

    /** @return bool Whether the site's mailer took the email. */
    public function sendDecline(QuoteRequest $request): bool
    {
        $body = '<p>' . esc_html(sprintf(
            /* translators: %s: customer name */
            __("Hi %s, thanks for your request. We're sorry, but this isn't something we can make for you.", 'cad-quote-lite'),
            $request->customerName,
        )) . '</p>' . self::message($request) . self::summary($request);

        return $this->send($request->customerEmail, __('About your quote request', 'cad-quote-lite'), __('About your quote request', 'cad-quote-lite'), $body);
    }

    /** What was asked for, as a table: the same lines the shop sees. */
    private static function summary(QuoteRequest $request): string
    {
        $rows = [[$request->hasFile() ? __('File', 'cad-quote-lite') : __('Job', 'cad-quote-lite'), $request->fileName], ...$request->details, [__('Quantity', 'cad-quote-lite'), (string) $request->quantity]];
        if ($request->notes !== '') {
            $rows[] = [__('Notes', 'cad-quote-lite'), $request->notes];
        }
        $html = '';
        foreach ($rows as [$label, $value]) {
            $html .= sprintf('<tr><th style="text-align:left;vertical-align:top;padding:4px 12px 4px 0;">%s</th><td style="padding:4px 0;">%s</td></tr>', esc_html($label), nl2br(esc_html($value)));
        }
        return '<table cellspacing="0" cellpadding="0" style="margin:0 0 16px;">' . $html . '</table>';
    }

    private static function message(QuoteRequest $request): string
    {
        return $request->shopMessage === '' ? '' : '<p>' . nl2br(esc_html($request->shopMessage)) . '</p>';
    }

    private function send(string $to, string $subject, string $heading, string $body): bool
    {
        $mailer = WC()->mailer();
        return (bool) $mailer->send($to, sprintf('[%s] %s', wp_specialchars_decode(get_bloginfo('name'), ENT_QUOTES), $subject), $mailer->wrap_message($heading, $body));
    }
}
