<?php

declare(strict_types=1);

namespace TDPQ\Requests;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- These messages are sent as JSON and shown as text by the script, never written into HTML, so escaping them here would show the escapes.

use TDPQ\Quote\QuoteService;
use TDPQ\Quote\SelectionResolver;
use TDPQ\Quote\UploadedModel;
use TDPQ\Settings;
use TDPQ\Slicer\SlicerUnavailable;

/**
 * Describes a 3D printing request: the same choices as an instant quote, priced by the shop.
 */
final class PrintDescriber implements RequestDescriber
{
    public function __construct(
        private readonly SelectionResolver $selections,
        private readonly QuoteService $quotes,
        private readonly Settings $settings,
    ) {
    }

    public function describe(UploadedModel $model, array $input, int $quantity): RequestDescription
    {
        $selection = $this->selections->resolve($input);
        if ($selection === null) {
            throw new InvalidRequest(__('Those options are no longer available. Reload the page and try again.', 'cad-quote-lite'));
        }
        $details = [
            [__('Material', 'cad-quote-lite'), $selection->material->name . ', ' . $selection->colour->name],
            [__('Quality', 'cad-quote-lite'), trim($selection->profile->name . ' ' . $selection->profile->detail)],
            [__('Strength', 'cad-quote-lite'), $this->settings->strengthName($selection->infillPercent)],
        ];

        // The slicer's price is a starting point for the shop. A part it cannot price is still a valid request.
        try {
            $price = $this->quotes->quote($selection, $quantity)->price;
        } catch (SlicerUnavailable) {
            $price = null;
        }
        return new RequestDescription($details, $price?->lineTotalCents() ?? 0);
    }
}
