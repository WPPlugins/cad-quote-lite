<?php

declare(strict_types=1);

namespace TDPQ\Saved;

use TDPQ\Infrastructure\ShopTime;
use TDPQ\Rest\PricePresenter;
use TDPQ\Service;

/**
 * Puts saved quotes among the personal data a site can export or erase for one person, under Tools in
 * WordPress. A saved quote holds an email address and perhaps a name, and is found by that address.
 */
final class PersonalData
{
    private const ID = 'cad-quote-saved-quotes';

    public function __construct(private readonly SavedQuoteRepository $quotes)
    {
    }

    public function register(): void
    {
        add_filter('wp_privacy_personal_data_exporters', fn (array $exporters): array => $exporters + [
            self::ID => ['exporter_friendly_name' => __('Saved quotes', 'cad-quote-lite'), 'callback' => [$this, 'export']],
        ]);
        add_filter('wp_privacy_personal_data_erasers', fn (array $erasers): array => $erasers + [
            self::ID => ['eraser_friendly_name' => __('Saved quotes', 'cad-quote-lite'), 'callback' => [$this, 'erase']],
        ]);
    }

    /**
     * Untyped because WordPress calls it with loosely typed values.
     *
     * @param mixed $email
     * @return array{data: list<array<string, mixed>>, done: bool}
     */
    public function export($email): array
    {
        $data = [];
        foreach ($this->quotes->ofCustomer((string) $email) as $quote) {
            $rows = [
                [__('Email address', 'cad-quote-lite'), $quote->customerEmail],
                [__('Name', 'cad-quote-lite'), $quote->customerName],
                [__('Service', 'cad-quote-lite'), Service::label($quote->service)],
                ...$quote->details,
                [__('Quantity', 'cad-quote-lite'), (string) $quote->quantity],
                [__('Total', 'cad-quote-lite'), PricePresenter::money($quote->totalCents)],
                [__('Saved on', 'cad-quote-lite'), ShopTime::date($quote->createdAt)],
                [__('Price held until', 'cad-quote-lite'), ShopTime::date($quote->expiresAt)],
            ];
            $data[] = [
                'group_id' => self::ID,
                'group_label' => __('Saved quotes', 'cad-quote-lite'),
                'item_id' => 'saved-quote-' . $quote->id,
                'data' => array_map(static fn (array $row): array => ['name' => $row[0], 'value' => $row[1]], array_values(array_filter($rows, static fn (array $row): bool => $row[1] !== ''))),
            ];
        }
        return ['data' => $data, 'done' => true];
    }

    /**
     * Untyped because WordPress calls it with loosely typed values.
     *
     * @param mixed $email
     * @return array{items_removed: int, items_retained: bool, messages: list<string>, done: bool}
     */
    public function erase($email): array
    {
        // An order placed from a saved quote keeps its own record of what was bought, which WooCommerce erases or keeps by its own rules.
        return ['items_removed' => $this->quotes->eraseCustomer((string) $email), 'items_retained' => false, 'messages' => [], 'done' => true];
    }
}
