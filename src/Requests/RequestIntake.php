<?php

declare(strict_types=1);

namespace TDPQ\Requests;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- These messages are sent as JSON and shown as text by the script, never written into HTML, so escaping them here would show the escapes.

use TDPQ\Quote\ModelStore;
use TDPQ\Quote\Quantity;
use TDPQ\Quote\Thumbnail;
use TDPQ\Settings;

/**
 * Takes a customer's request for a hand-made quote: checks it, describes it in words the shop and the
 * customer will both read, stores it and tells the shop.
 */
final class RequestIntake
{
    private const MAX_NOTES_LENGTH = 2000;
    private const MAX_NAME_LENGTH = 100;

    /** @param array<string, RequestDescriber> $describers Keyed by service. */
    public function __construct(
        private readonly ModelStore $models,
        private readonly RequestRepository $requests,
        private readonly RequestMailer $mailer,
        private readonly Settings $settings,
        private readonly array $describers,
    ) {
    }

    /**
     * @param array<string, mixed> $input
     * @throws InvalidRequest
     */
    public function accept(array $input): QuoteRequest
    {
        $model = $this->models->find((string) ($input['model'] ?? ''));
        if ($model === null || ! $this->settings->takesRequestsFor($model->service)) {
            throw new InvalidRequest(__('Upload your file again, then send the request.', 'cad-quote-lite'));
        }
        $quantity = (int) ($input['quantity'] ?? 0);
        if ($quantity < 1 || $quantity > Quantity::MAX) {
            throw new InvalidRequest(__('Enter how many you need.', 'cad-quote-lite'));
        }
        [$name, $email] = self::contact($input['name'] ?? '', $input['email'] ?? '');
        $notes = Typed::lines($input['notes'] ?? '', self::MAX_NOTES_LENGTH);

        $description = $this->describers[$model->service]->describe($model, $input, $quantity);
        // The shop sets this price by hand, so the turnaround asked for changes nothing here. It is told to the shop with the rest.
        $turnaroundId = (string) ($input['turnaround'] ?? '');
        $turnaround = $turnaroundId === '' ? null : $this->settings->turnarounds()->choose($turnaroundId);
        if ($turnaround !== null) {
            $description = new RequestDescription([...$description->details, [__('Turnaround', 'cad-quote-lite'), $turnaround->name]], $description->estimateCents);
        }
        $request = $this->requests->create($model, $description, $quantity, $notes, $name, $email, Thumbnail::clean($input['thumbnail'] ?? ''));
        // Kept with the upload as well, so the cart and the order show it the same way as any other part.
        $this->models->savePicture($model, $input['thumbnail'] ?? '');
        $this->mailer->tellShop($request);
        return $request;
    }

    /**
     * A name and a working email address, or a refusal.
     *
     * @return array{string, string}
     * @throws InvalidRequest
     */
    public static function contact(mixed $name, mixed $email): array
    {
        $name = sanitize_text_field((string) $name);
        $email = sanitize_email((string) $email);
        if ($name === '' || mb_strlen($name) > self::MAX_NAME_LENGTH || ! is_email($email)) {
            throw new InvalidRequest(__('Enter a name and a working email address, so the quote can be sent.', 'cad-quote-lite'));
        }
        return [$name, $email];
    }
}
