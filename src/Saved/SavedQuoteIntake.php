<?php

declare(strict_types=1);

namespace TDPQ\Saved;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- These messages are sent as JSON and shown as text by the script, never written into HTML, so escaping them here would show the escapes.

use TDPQ\Quote\ModelStore;
use TDPQ\Quote\Thumbnail;
use TDPQ\Settings;

/**
 * Takes a customer's wish to be emailed the price they are looking at: prices their choices again, since a
 * browser's word for a price is never taken, stores the quote with that price held, and emails it to them.
 */
final class SavedQuoteIntake
{
    private const MAX_NAME_LENGTH = 100;
    private const MAX_ADDRESS_LENGTH = 255;

    /** @param array<string, Saver> $savers By the kind of work each saves. */
    public function __construct(
        private readonly SavedQuoteRepository $quotes,
        private readonly SavedQuoteMailer $mailer,
        private readonly ModelStore $models,
        private readonly Settings $settings,
        private readonly array $savers,
    ) {
    }

    /**
     * @param array<string, mixed> $input The choices as the quote form sends them for a price, with the kind of work,
     *                                    an email address, and optionally a name, the form's picture and the page it is on.
     * @throws CannotSave
     */
    public function accept(array $input): SavedQuote
    {
        $email = sanitize_email(is_scalar($input['email'] ?? null) ? (string) $input['email'] : '');
        if (! is_email($email)) {
            throw new CannotSave(__('Enter a working email address, so the quote can be sent.', 'cad-quote-lite'));
        }
        $saver = $this->savers[is_string($input['kind'] ?? null) ? $input['kind'] : ''] ?? null;
        if ($saver === null) {
            throw new CannotSave(__('That price can no longer be given as chosen. Reload the page and try again.', 'cad-quote-lite'));
        }
        $offer = $saver->offer($input);

        $quote = $this->quotes->create(
            (string) $input['kind'],
            $offer,
            Thumbnail::clean($input['thumbnail'] ?? ''),
            $email,
            mb_substr(sanitize_text_field(is_scalar($input['name'] ?? null) ? (string) $input['name'] : ''), 0, self::MAX_NAME_LENGTH),
            self::page($input['page'] ?? ''),
            $this->settings->quoteValidDays(),
        );
        // Kept with the upload as well, so the cart and the order show it the same way as any other part.
        $model = $this->models->find($offer->modelToken);
        if ($model !== null) {
            $this->models->savePicture($model, $input['thumbnail'] ?? '');
        }
        if (! $this->mailer->sendQuote($quote)) {
            throw new CannotSave(__('Your quote could not be emailed just now. Try again in a little while.', 'cad-quote-lite'));
        }
        return $quote;
    }

    /**
     * The address of the page the quote form is on, where the customer's link will open, or an empty string.
     * It comes from the browser, so it is only taken when it is on this site, and without anything after the page's own address.
     */
    private static function page(mixed $address): string
    {
        $address = (string) strtok(is_string($address) ? $address : '', '?#');
        $onThisSite = wp_validate_redirect(esc_url_raw($address), '');
        return strlen($onThisSite) <= self::MAX_ADDRESS_LENGTH ? $onThisSite : '';
    }
}
