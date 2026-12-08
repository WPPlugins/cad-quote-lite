<?php

declare(strict_types=1);

namespace TDPQ\Saved;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- These messages are sent as JSON and shown as text by the script, never written into HTML, so escaping them here would show the escapes.

use TDPQ\Quote\ModelStore;
use TDPQ\Quote\Quantity;
use TDPQ\Quote\QuoteService;
use TDPQ\Quote\Selection;
use TDPQ\Quote\SelectionResolver;
use TDPQ\Service;
use TDPQ\Settings;
use TDPQ\Slicer\SlicerUnavailable;
use TDPQ\WooCommerce\PrintCart;

/**
 * Saves quotes for 3D printing.
 */
final class PrintSaver implements Saver
{
    public const KIND = 'print';

    public function __construct(
        private readonly SelectionResolver $selections,
        private readonly QuoteService $quotes,
        private readonly PrintCart $cart,
        private readonly ModelStore $models,
        private readonly Settings $settings,
    ) {
    }

    public function offer(array $input): Offer
    {
        $selection = $this->settings->printIsByRequestOnly() ? null : $this->selections->resolve($input);
        $quantity = (int) ($input['quantity'] ?? 0);
        $unitCents = $selection === null || $quantity < 1 || $quantity > Quantity::MAX ? null : $this->unitCents($selection, $quantity);
        if ($unitCents === null) {
            throw new CannotSave(__('That price can no longer be given as chosen. Reload the page and try again.', 'cad-quote-lite'));
        }
        $choice = $this->cart->choiceOf($selection);
        return new Offer(Service::PRINT, $selection->model->token, $selection->model->originalName, $choice, Offer::pairs(PrintCart::describe($choice)), $quantity, $unitCents, [$selection->model->token]);
    }

    public function stillOffers(SavedQuote $quote): bool
    {
        $selection = $this->selections->resolve($quote->choice);
        return $selection !== null && $this->unitCents($selection, $quote->quantity) !== null;
    }

    public function addToCart(SavedQuote $quote, array $mark): bool
    {
        $selection = $this->selections->resolve($quote->choice);
        return $selection !== null && $this->unitCents($selection, $quote->quantity) !== null && $this->cart->add($selection, $quote->quantity, $mark);
    }

    public function forForm(SavedQuote $quote): ?array
    {
        $model = $this->models->find($quote->modelToken);
        if ($model === null || ! is_readable($model->path)) {
            return null;
        }
        return ['upload' => ['model' => $model->token, 'name' => $model->originalName], 'choice' => $quote->choice, 'quantity' => $quote->quantity];
    }

    /** What one part costs now, or null when the selection cannot be priced on the spot. */
    private function unitCents(Selection $selection, int $quantity): ?int
    {
        try {
            return $this->quotes->quote($selection, $quantity)->price?->unitPriceCents;
        } catch (SlicerUnavailable) {
            return null;
        }
    }
}
