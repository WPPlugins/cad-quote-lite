<?php

declare(strict_types=1);

namespace TDPQ\Frontend;

use TDPQ\Catalog\CatalogRepository;
use TDPQ\Catalog\Colour;
use TDPQ\Catalog\PrintProfile;
use TDPQ\Rest\PricePresenter;
use TDPQ\Rest\QuoteController;
use TDPQ\Rest\TurnaroundPresenter;
use TDPQ\Service;
use TDPQ\Settings;

/**
 * The customer quote form, placed with the [cad_quote] shortcode or the block in QuoteBlock.
 * PHP renders an empty container carrying the shop's catalogue; the script in assets/ builds the page inside it.
 */
final class QuotePage
{
    public const SHORTCODE = 'cad_quote';
    /** The shortcode from when the plugin was called 3D Print & Quote. Pages that use it keep working. */
    public const OLD_SHORTCODE = '3d_print_quote';
    private const HANDLE = 'tdpq-quote';

    /**
     * @param array<string, callable(string): (array<string, mixed>|null)> $forms By service: what builds the form settings of a
     *        service a module adds, or answers null while it is not set up far enough to quote for.
     * @param list<callable(): array<string, string>> $moduleText What gives the strings those forms show.
     */
    public function __construct(
        private readonly CatalogRepository $catalog,
        private readonly Settings $settings,
        private readonly MachineOptions $machines,
        private readonly array $forms,
        private readonly array $moduleText,
        private readonly SavedQuotePage $saved,
    ) {
    }

    public function register(): void
    {
        foreach ([self::SHORTCODE, self::OLD_SHORTCODE] as $shortcode) {
            add_shortcode($shortcode, fn ($attributes): string => $this->render((string) (((array) $attributes)['service'] ?? '')));
        }
    }

    /**
     * @param string $onlyService Show just this service's form, such as "print". Empty shows every service
     *                            the shop offers, with tabs to choose between them.
     */
    public function render(string $onlyService = ''): string
    {
        $forms = $this->forms();
        if ($onlyService !== '') {
            $forms = array_intersect_key($forms, [$onlyService => true]);
        }
        if ($forms === []) {
            return current_user_can('manage_options')
                ? '<p>' . esc_html__('Nothing can be quoted yet. Finish the setup steps under CAD Quote in the admin menu.', 'cad-quote-lite') . '</p>'
                : '';
        }

        $appearance = $this->settings->appearance();
        $assets = plugins_url('assets/build/', TDPQ_FILE);
        wp_enqueue_style(self::HANDLE, $assets . 'quote.css', [], TDPQ_VERSION);
        if ($appearance->customCss() !== '') {
            wp_add_inline_style(self::HANDLE, $appearance->customCss());
        }
        wp_enqueue_script_module(self::HANDLE, $assets . 'quote.js', [], TDPQ_VERSION);

        return sprintf(
            '<div class="%s" style="--tdpq-accent:%s;--tdpq-on-accent:%s" data-config="%s"></div>',
            esc_attr($appearance->classes()),
            esc_attr($appearance->accent()),
            esc_attr($appearance->onAccent()),
            esc_attr(wp_json_encode($this->config($forms, $appearance))),
        );
    }

    /**
     * The form settings of each service the shop offers and has set up far enough to quote for.
     *
     * @return array<string, array<string, mixed>> Keyed by service, in the order customers see them.
     */
    private function forms(): array
    {
        $forms = [];
        foreach ($this->settings->services() as $service) {
            $form = $service === Service::PRINT ? $this->printForm() : ($this->forms[$service])($service);
            if ($form !== null) {
                $forms[$service] = $form;
            }
        }
        return $forms;
    }

    /** @return array<string, mixed>|null */
    private function printForm(): ?array
    {
        $materials = $this->catalog->orderableMaterials();
        $profiles = $this->catalog->profiles();
        // A printer can only be chosen once it has a quality level and a material to print in.
        $machines = array_values(array_filter(
            $this->machines->for(Service::PRINT),
            static function (array $machine) use ($materials, $profiles): bool {
                $hasProfile = array_filter($profiles, static fn (PrintProfile $profile): bool => $profile->machineId === $machine['id']) !== [];
                $hasMaterial = $machine['materialIds'] === null || array_intersect($machine['materialIds'], array_keys($materials)) !== [];
                return $hasProfile && $hasMaterial;
            },
        ));
        if ($machines === []) {
            return null;
        }

        $materialConfig = [];
        foreach ($materials as $id => $material) {
            $materialConfig[] = [
                'id' => $id,
                'name' => $material->name,
                'description' => $material->description,
                'colours' => array_map(
                    static fn (Colour $colour): array => ['name' => $colour->name, 'hex' => $colour->hex, 'inStock' => $colour->inStock],
                    $material->colours,
                ),
            ];
        }

        $profileConfig = [];
        foreach ($profiles as $profile) {
            $profileConfig[] = [
                'id' => $profile->id,
                'name' => $profile->name,
                'detail' => $profile->detail,
                'machineId' => $profile->machineId,
            ];
        }

        return [
            'extensions' => Service::extensions(Service::PRINT),
            'machines' => $machines,
            'materials' => $materialConfig,
            'profiles' => $profileConfig,
            'strengths' => $this->settings->strengths(),
            // Whether prints are bought at the price shown, by asking the shop, or either; see Settings.
            'checkout' => $this->settings->printCheckout(),
        ];
    }

    /**
     * @param array<string, array<string, mixed>> $forms
     * @return array<string, mixed> What every form shares, then each service's own settings under its name.
     */
    private function config(array $forms, Appearance $appearance): array
    {
        $services = [];
        foreach (array_keys($forms) as $service) {
            $services[] = ['id' => $service, 'label' => Service::label($service), 'testing' => $this->settings->isTesting($service)];
        }
        $user = wp_get_current_user();

        return $forms + [
            'services' => $services,
            // Filled in for signed-in customers, so they do not type what the shop already knows.
            // The saved quote a customer's emailed link names, shown in place of the empty form. Null on an ordinary visit.
            'saved' => $this->saved->forForm(),
            'customer' => ['name' => $user->exists() ? $user->display_name : '', 'email' => $user->exists() ? $user->user_email : ''],
            'api' => rest_url(QuoteController::NAMESPACE),
            // Only signed-in visitors need this: it is what keeps their requests tied to their account and cart.
            // Guests are left without one so that cached copies of the page keep working.
            'nonce' => is_user_logged_in() ? wp_create_nonce('wp_rest') : null,
            'maxUploadBytes' => $this->settings->maxUploadBytes(),
            'money' => PricePresenter::format(),
            // Empty for a shop that offers none, and then no form asks.
            // The form shows these until its first quote, which brings them again, fresh (see TurnaroundPresenter).
            'turnarounds' => TurnaroundPresenter::present($this->settings->turnarounds()),
            'show' => [
                'figures' => $appearance->figures(),
                'breakdown' => $appearance->toggle('showBreakdown'),
                'bed' => $appearance->toggle('showBed'),
                'autoRotate' => $appearance->toggle('autoRotate'),
            ],
            'copy' => [
                'heading' => $appearance->text('heading'),
                'intro' => $appearance->text('intro'),
                'note' => $appearance->text('note'),
            ],
            'text' => array_merge(self::text(), ...array_map(static fn (callable $text): array => $text(), $this->moduleText)),
        ];
    }

    /** @return array<string, string> Every string the page shows for 3D printing and for every service alike, so translations live in PHP. */
    private static function text(): array
    {
        return [
            'dropTitle' => __('Upload your 3D model', 'cad-quote-lite'),
            /* translators: %s: the largest file accepted, such as "50 MB" */
            'dropHint' => __('Drag a file here or choose one. Up to %s.', 'cad-quote-lite'),
            'chooseFile' => __('Choose a file', 'cad-quote-lite'),
            'uploadAnother' => __('Upload a different file', 'cad-quote-lite'),
            'accepted' => __('Accepted files', 'cad-quote-lite'),
            'preparing' => __('Uploading your model…', 'cad-quote-lite'),
            'adding' => __('Adding…', 'cad-quote-lite'),
            'addedToCart' => __('Added to your cart', 'cad-quote-lite'),
            'viewCart' => __('View cart', 'cad-quote-lite'),
            'quoteAnother' => __('Quote another part', 'cad-quote-lite'),
            'resetView' => __('Reset view', 'cad-quote-lite'),
            'rotateHint' => __('Drag to rotate', 'cad-quote-lite'),
            'previewLabel' => __('A 3D view of your part', 'cad-quote-lite'),
            'priceDetails' => __('How this price is made up', 'cad-quote-lite'),
            'total' => __('Total', 'cad-quote-lite'),
            /* translators: 1: a quantity, 2: a percentage */
            'tier' => __('%1$s+ save %2$s%%', 'cad-quote-lite'),
            'yourPart' => __('Your part', 'cad-quote-lite'),
            'uploading' => __('Uploading…', 'cad-quote-lite'),
            /* translators: %s: the largest file accepted, such as "50 MB" */
            'tooLarge' => __('That file is too large. The limit is %s.', 'cad-quote-lite'),
            'unreadable' => __("We couldn't read that file. Try exporting it again.", 'cad-quote-lite'),
            /* translators: %s: the model's size, such as "40 × 20 × 10 mm" */
            'unitsMm' => __('Read as %s.', 'cad-quote-lite'),
            /* translators: %s: the model's size, such as "4 × 2 × 1 mm" */
            'unitsTiny' => __('Read as %s, which is very small. Was it drawn in inches?', 'cad-quote-lite'),
            /* translators: %s: the model's size after converting from inches, such as "102 × 51 × 25 mm" */
            'unitsInches' => __('Taken as inches: %s.', 'cad-quote-lite'),
            'unitsToInches' => __('My file is in inches', 'cad-quote-lite'),
            'unitsToMm' => __('It is in millimetres', 'cad-quote-lite'),
            'partTiny' => __('Very small. Was it drawn in inches?', 'cad-quote-lite'),
            'partGaps' => __('Has gaps in its surface', 'cad-quote-lite'),
            'laidFlat' => __('Shown the way up it prints best, with the least support.', 'cad-quote-lite'),
            'modelGaps' => __('This model has gaps in its surface, so its weight and price may be off. Repair it in your CAD program or slicer for an exact price.', 'cad-quote-lite'),
            'networkError' => __("Couldn't reach the shop. Check your connection and try again.", 'cad-quote-lite'),
            'noPreview' => __("The 3D preview isn't available in this browser. Your quote isn't affected.", 'cad-quote-lite'),
            'fits' => __('Fits printer', 'cad-quote-lite'),
            'tooBig' => __('Too big for the printer', 'cad-quote-lite'),
            /* translators: %s: a length in millimetres */
            'tooSmall' => __('Too small for the printer: every side must be at least %s mm', 'cad-quote-lite'),
            'tooSmallShort' => __('Too small for the printer', 'cad-quote-lite'),
            'size' => __('Size', 'cad-quote-lite'),
            'volume' => __('Volume', 'cad-quote-lite'),
            'weight' => __('Weight', 'cad-quote-lite'),
            'printTime' => __('Print time', 'cad-quote-lite'),
            'material' => __('Material', 'cad-quote-lite'),
            'machine' => __('Machine', 'cad-quote-lite'),
            'colour' => __('Colour', 'cad-quote-lite'),
            'outOfStock' => __('out of stock', 'cad-quote-lite'),
            'quality' => __('Quality', 'cad-quote-lite'),
            'strength' => __('Strength', 'cad-quote-lite'),
            'quantity' => __('Quantity', 'cad-quote-lite'),
            'decrease' => __('Decrease quantity', 'cad-quote-lite'),
            'increase' => __('Increase quantity', 'cad-quote-lite'),
            'machineTime' => __('Machine time', 'cad-quote-lite'),
            'setup' => __('Setup', 'cad-quote-lite'),
            /* translators: %s: a percentage */
            'discount' => __('Quantity discount %s%%', 'cad-quote-lite'),
            'minimum' => __('Minimum charge', 'cad-quote-lite'),
            'price' => __('Price', 'cad-quote-lite'),
            /* translators: %s: a price */
            'each' => __('%s each', 'cad-quote-lite'),
            'calculating' => __('Working out your price…', 'cad-quote-lite'),
            'guess' => __('Estimate', 'cad-quote-lite'),
            'confirming' => __('Checking the exact price…', 'cad-quote-lite'),
            /* translators: %s: a price, a weight or a length of time that is only an estimate. Read out by screen readers where the screen shows a tilde. */
            'about' => __('About %s', 'cad-quote-lite'),
            'addToCart' => __('Add to cart', 'cad-quote-lite'),
            /* translators: 1: a quantity, 2: a percentage */
            'discountHint' => __('Order %1$s or more and save %2$s%%', 'cad-quote-lite'),
            /* translators: 1: hours, 2: minutes */
            'hours' => __('%1$s h %2$s min', 'cad-quote-lite'),
            /* translators: %s: a number of minutes */
            'minutes' => __('%s min', 'cad-quote-lite'),
            /* translators: %s: a list of file types such as "STL, OBJ, 3MF" */
            'wrongTypes' => __('Upload one of these file types: %s.', 'cad-quote-lite'),
            'rounding' => __('Rounding', 'cad-quote-lite'),
            /* translators: %s: the name of a service, such as "3D printing" */
            'testingNotice' => __('%s is being tested. Only you and other shop managers can see it; customers cannot.', 'cad-quote-lite'),
            /* translators: %s: a price */
            'orderFeeNote' => __('Plus a startup cost of %s, charged once per order.', 'cad-quote-lite'),
            'requestInstead' => __('Something special? Ask us for a quote', 'cad-quote-lite'),
            'backToPrice' => __('Back to the price', 'cad-quote-lite'),
            'notes' => __('Anything we should know', 'cad-quote-lite'),
            'notesHint' => __('Deadlines, how the part is used, anything not in the file.', 'cad-quote-lite'),
            'yourName' => __('Your name', 'cad-quote-lite'),
            'yourEmail' => __('Your email', 'cad-quote-lite'),
            'sendRequest' => __('Request a quote', 'cad-quote-lite'),
            'requestNote' => __('We will email you a price. There is nothing to pay until you accept it.', 'cad-quote-lite'),
            'requestSentTitle' => __('Request sent', 'cad-quote-lite'),
            'requestSentBody' => __('Thanks. We will look at your file and email you a price.', 'cad-quote-lite'),
            'turnaround' => __('Turnaround', 'cad-quote-lite'),
            /* translators: %s: a date, such as "Tue 8 Dec" */
            'readyBy' => __('Ready by %s', 'cad-quote-lite'),
        ] + self::partsText() + SavedQuotePage::text();
    }

    /**
     * @return array<string, string> What a form that takes several files says about them: each file is a part of the quote.
     *         A number of parts is always written after a colon, never as "3 parts", so no string needs a plural.
     */
    private static function partsText(): array
    {
        return [
            'chooseFiles' => __('Choose files', 'cad-quote-lite'),
            /* translators: %s: the largest file accepted, such as "50 MB" */
            'dropHintSeveral' => __('Drag files here or choose them. Up to %s each.', 'cad-quote-lite'),
            /* translators: 1: the name of a file, 2: what is wrong with it, as a sentence */
            'fileProblem' => __('%1$s: %2$s', 'cad-quote-lite'),
            /* translators: 1: the most parts one quote takes, 2: the names of the files that were not taken */
            'partsFull' => __('A quote takes up to %1$s parts. Left out: %2$s. Add these parts to your cart, then quote the rest.', 'cad-quote-lite'),
            'partsTitle' => __('Parts', 'cad-quote-lite'),
            'partsLabel' => __('Parts in this quote', 'cad-quote-lite'),
            'partsAdd' => __('Add files', 'cad-quote-lite'),
            'partsAddAnother' => __('Add another file', 'cad-quote-lite'),
            'partsShare' => __('Use these choices for every part', 'cad-quote-lite'),
            'partsShared' => __('Every part now has the choices of the part on show. Each is being priced again.', 'cad-quote-lite'),
            'partsRemove' => __('Remove', 'cad-quote-lite'),
            /* translators: %s: the name of a file */
            'partsRemoveNamed' => __('Remove %s', 'cad-quote-lite'),
            /* translators: 1: a quantity, 2: the price of one, such as "$6.20" */
            'partsEach' => __('%1$s × %2$s', 'cad-quote-lite'),
            'partsInCart' => __('In your cart', 'cad-quote-lite'),
            /* translators: %s: a quantity */
            'partsQuantity' => __('Quantity: %s', 'cad-quote-lite'),
            /* translators: %s: the names of the files just added */
            'partsAddedFiles' => __('Added to the quote: %s', 'cad-quote-lite'),
            /* translators: %s: the name of a file */
            'partsShowing' => __('Showing %s. Its options follow.', 'cad-quote-lite'),
            /* translators: %s: the name of a file */
            'partsRemoved' => __('Removed %s', 'cad-quote-lite'),
            /* translators: %s: a number of parts */
            'partsCount' => __('Parts: %s', 'cad-quote-lite'),
            /* translators: %s: a number of parts */
            'partsLeftOut' => __('Parts left out: %s. The list of parts says why.', 'cad-quote-lite'),
            'partsAddAll' => __('Add all to cart', 'cad-quote-lite'),
            /* translators: 1: which part is being added, counting from 1, 2: how many are being added */
            'partsAdding' => __('Adding %1$s of %2$s…', 'cad-quote-lite'),
            /* translators: %s: a number of parts */
            'partsAdded' => __('Parts in your cart: %s', 'cad-quote-lite'),
            /* translators: %s: the name of a file */
            'partsAskingAbout' => __('This request is for %s. Each other part is asked about on its own.', 'cad-quote-lite'),
            'partsEmailQuote' => __("Email this part's quote", 'cad-quote-lite'),
            'partsEmailQuoteHint' => __('We will hold the price of this part and email you a link to come back to it. A saved quote holds one part.', 'cad-quote-lite'),
        ];
    }
}
