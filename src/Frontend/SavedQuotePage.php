<?php

declare(strict_types=1);

namespace TDPQ\Frontend;

use TDPQ\Infrastructure\ShopTime;
use TDPQ\Quote\ModelStore;
use TDPQ\Rest\PricePresenter;
use TDPQ\Saved\SavedQuote;
use TDPQ\Saved\SavedQuoteRepository;
use TDPQ\Saved\Saver;
use TDPQ\Service;

/**
 * What the link in a customer's quote email opens: the quote page, with the saved quote shown in place of
 * the empty form. The link carries the quote's long random token, which is what says whose it is.
 */
final class SavedQuotePage
{
    private const QUERY = 'tdpq_saved';
    private const REMINDER_QUERY = 'tdpq_remind';
    /** Something the customer chose is no longer offered, so the quote cannot be ordered as it stands. */
    public const WITHDRAWN = 'withdrawn';
    /** The link names no quote the shop holds. */
    private const UNKNOWN = 'unknown';

    /** @param array<string, Saver> $savers By the kind of work each saves. */
    public function __construct(
        private readonly SavedQuoteRepository $quotes,
        private readonly ModelStore $models,
        private readonly array $savers,
    ) {
    }

    public function register(): void
    {
        add_action('template_redirect', [$this, 'stopReminder']);
    }

    /** The link a customer follows back to their quote: the page they saved it on, or the home page when that is not known. */
    public static function url(SavedQuote $quote): string
    {
        return add_query_arg(self::QUERY, $quote->token, $quote->pageUrl !== '' ? $quote->pageUrl : home_url('/'));
    }

    /** The link in a reminder that says not to send another. */
    public static function stopReminderUrl(SavedQuote $quote): string
    {
        return add_query_arg(self::REMINDER_QUERY, 'off', self::url($quote));
    }

    /** Follows the "Do not remind me" link of an email. The page then opens on the quote as usual, and says so. */
    public function stopReminder(): void
    {
        $quote = self::asksToStop() ? $this->quotes->findByToken(self::token()) : null;
        if ($quote !== null) {
            $this->quotes->stopReminder($quote);
        }
    }

    /**
     * The saved quote the visitor's link names, as the quote form's script shows it. Null on an ordinary visit.
     *
     * @return array<string, mixed>|null
     */
    public function forForm(): ?array
    {
        if (self::token() === '') {
            return null;
        }
        $quote = $this->quotes->findByToken(self::token());
        $saver = $quote === null ? null : $this->savers[$quote->kind] ?? null;
        if ($quote === null || $saver === null) {
            return ['state' => self::UNKNOWN];
        }
        $state = $quote->state(time());
        return [
            'token' => $quote->token,
            'state' => $state === SavedQuote::OPEN && ! $saver->stillOffers($quote) ? self::WITHDRAWN : $state,
            'service' => $quote->service,
            'serviceLabel' => Service::label($quote->service),
            'fileName' => $quote->fileName,
            'picture' => $quote->thumbnail !== '' ? $quote->thumbnail : null,
            'details' => $quote->details,
            'quantity' => number_format_i18n($quote->quantity),
            'unit' => PricePresenter::money($quote->unitCents),
            'total' => PricePresenter::money($quote->totalCents),
            // In the site's timezone and date format, as the email wrote it.
            'heldUntil' => ShopTime::date($quote->expiresAt),
            // Whether the form can open on the same work: every file it was priced from is still stored.
            'hasFiles' => array_filter($quote->files, fn (string $token): bool => $this->models->find($token) === null) === [],
            'reminderStopped' => self::asksToStop(),
        ];
    }

    /** @return array<string, string> The strings the quote form shows around saving a quote and opening a saved one. */
    public static function text(): array
    {
        return [
            'emailQuote' => __('Email me this quote', 'cad-quote-lite'),
            'emailQuoteHint' => __('We will hold this price and email you a link to come back to it.', 'cad-quote-lite'),
            'emailQuoteName' => __('Your name (optional)', 'cad-quote-lite'),
            'emailQuoteSend' => __('Send my quote', 'cad-quote-lite'),
            'emailQuoteCancel' => __('Not now', 'cad-quote-lite'),
            /* translators: %s: a date */
            'emailQuoteSent' => __('We have emailed your quote. This price is held until %s.', 'cad-quote-lite'),
            'savedTitle' => __('Your saved quote', 'cad-quote-lite'),
            'savedPicture' => __('A picture of your part', 'cad-quote-lite'),
            'savedEach' => __('Price each', 'cad-quote-lite'),
            /* translators: %s: a date */
            'savedHeldUntil' => __('This price is held until %s. It is before any tax and delivery.', 'cad-quote-lite'),
            'savedChange' => __('Change something', 'cad-quote-lite'),
            'savedChangeHint' => __('A different quantity or choice is a new price, worked out at our prices today.', 'cad-quote-lite'),
            /* translators: %s: a date */
            'savedLapsed' => __('This price was held until %s and has lapsed.', 'cad-quote-lite'),
            'savedWithdrawn' => __('Something you chose is no longer offered, so this quote cannot be ordered as it is.', 'cad-quote-lite'),
            'savedOrdered' => __('This quote has been ordered. Thank you.', 'cad-quote-lite'),
            'savedUnknown' => __('That link is not to a quote we hold. Follow the whole link from our email, or start a new quote.', 'cad-quote-lite'),
            'savedFresh' => __('Get a fresh quote', 'cad-quote-lite'),
            'savedNoFile' => __('Your file is no longer stored, so a new quote starts with uploading it again.', 'cad-quote-lite'),
            'savedNew' => __('Start a new quote', 'cad-quote-lite'),
            'savedOpening' => __('Opening your quote…', 'cad-quote-lite'),
            'savedReminderStopped' => __('We will not send a reminder about this quote.', 'cad-quote-lite'),
        ];
    }

    // A customer arrives here from a link in an email, so there is no form and no nonce. The long random token in the
    // link is what says who they are, and following it only shows them their own quote, or stops its one reminder.
    // phpcs:disable WordPress.Security.NonceVerification.Recommended
    private static function token(): string
    {
        return isset($_GET[self::QUERY]) ? sanitize_text_field(wp_unslash((string) $_GET[self::QUERY])) : '';
    }

    private static function asksToStop(): bool
    {
        return self::token() !== '' && isset($_GET[self::REMINDER_QUERY]) && sanitize_text_field(wp_unslash((string) $_GET[self::REMINDER_QUERY])) === 'off';
    }
    // phpcs:enable WordPress.Security.NonceVerification.Recommended
}
