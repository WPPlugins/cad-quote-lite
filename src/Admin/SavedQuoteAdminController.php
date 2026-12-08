<?php

declare(strict_types=1);

namespace TDPQ\Admin;

use TDPQ\Frontend\SavedQuotePage;
use TDPQ\Infrastructure\ShopTime;
use TDPQ\Rest\PricePresenter;
use TDPQ\Rest\QuoteController;
use Closure;
use TDPQ\Saved\SavedQuote;
use TDPQ\Saved\Saver;
use TDPQ\Saved\SavedQuoteRepository;
use TDPQ\Service;
use WP_REST_Response;

/**
 * The admin screen's list of saved quotes: the prices customers asked to be emailed, and what became of each.
 * Shop managers only, and read-only: a saved quote is the customer's to order or to let lapse.
 */
final class SavedQuoteAdminController
{
    /** @param Closure(): array<string, Saver> $savers What gives the savers by the kind of work each saves, asked for when the list is, since modules add theirs late. */
    public function __construct(
        private readonly SavedQuoteRepository $quotes,
        private readonly Closure $savers,
    ) {
    }

    public function register(): void
    {
        register_rest_route(QuoteController::NAMESPACE, '/admin/saved-quotes', [
            'methods' => 'GET',
            'callback' => [$this, 'index'],
            'permission_callback' => static fn (): bool => current_user_can(AdminController::CAPABILITY),
        ]);
    }

    public function index(): WP_REST_Response
    {
        $quotes = array_map([$this, 'present'], $this->quotes->recent());
        // A quote that can no longer be made is not one the shop is waiting on, so it is not counted as open.
        $withdrawn = count(array_filter($quotes, static fn (array $quote): bool => $quote['state'] === SavedQuotePage::WITHDRAWN));
        return new WP_REST_Response(['open' => max(0, $this->quotes->countOpen() - $withdrawn), 'quotes' => $quotes]);
    }

    /** @return array<string, mixed> */
    private function present(SavedQuote $quote): array
    {
        $state = $quote->state(time());
        // As the customer's own page says it: still held, but a choice in it has since been withdrawn.
        if ($state === SavedQuote::OPEN && ! (($this->savers)()[$quote->kind] ?? null)?->stillOffers($quote)) {
            $state = SavedQuotePage::WITHDRAWN;
        }
        return [
            'id' => $quote->id,
            'state' => $state,
            'service' => Service::label($quote->service),
            'fileName' => $quote->fileName,
            'thumbnail' => $quote->thumbnail !== '' ? $quote->thumbnail : null,
            'details' => $quote->details,
            'quantity' => $quote->quantity,
            'unit' => PricePresenter::money($quote->unitCents),
            'total' => PricePresenter::money($quote->totalCents),
            'customerName' => $quote->customerName,
            'customerEmail' => $quote->customerEmail,
            // As the shop reads them, in the site's timezone and date format, like every other date on the screen.
            'savedOn' => ShopTime::date($quote->createdAt),
            'heldUntil' => ShopTime::date($quote->expiresAt),
            'reminded' => $quote->remindedAt !== null,
            // The same page the customer's email opens.
            'pageUrl' => SavedQuotePage::url($quote),
            'orderUrl' => $quote->orderId > 0 ? admin_url('admin.php?page=wc-orders&action=edit&id=' . $quote->orderId) : null,
        ];
    }
}
