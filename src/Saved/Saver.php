<?php

declare(strict_types=1);

namespace TDPQ\Saved;

/**
 * What one kind of instantly priced work does for saved quotes: prices what a quote form sent, and later
 * puts the saved work in the cart or back into its form.
 */
interface Saver
{
    /**
     * @param array<string, mixed> $input What the quote form sent: the same as it sends to price the work.
     * @throws CannotSave When the choices are not something the shop sells at a price right now.
     */
    public function offer(array $input): Offer;

    /** Whether the shop still offers everything that was chosen, so the work can be ordered as it was quoted. */
    public function stillOffers(SavedQuote $quote): bool;

    /**
     * Puts the work in the visitor's cart as it was quoted.
     *
     * @param array<string, mixed> $mark What the cart line carries besides the choices; see HeldPrice.
     * @return bool False when it could not be added, such as when a choice has been withdrawn.
     */
    public function addToCart(SavedQuote $quote, array $mark): bool;

    /**
     * What the quote form needs to open on the same work, for the customer to change something or to price it afresh.
     *
     * @return array<string, mixed>|null Null when the file it was priced from is no longer stored.
     */
    public function forForm(SavedQuote $quote): ?array;
}
