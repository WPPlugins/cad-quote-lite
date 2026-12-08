<?php

declare(strict_types=1);

namespace TDPQ;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- These messages are sent as JSON and shown as text by the script, never written into HTML, so escaping them here would show the escapes.

use DateTimeImmutable;
use InvalidArgumentException;
use TDPQ\Admin\Entered;
use TDPQ\Frontend\Appearance;
use TDPQ\Pricing\QuantityDiscounts;
use TDPQ\Turnaround\Turnarounds;

/**
 * Shop-wide settings, stored as one option.
 */
final class Settings
{
    public const OPTION = 'tdpq_settings';

    private const DEFAULTS = [
        'slicer_url' => '',
        'slicer_api_key' => '',
        'max_upload_mb' => 50,
        'keep_uploads_days' => 30,
        'delete_data_on_uninstall' => false,
        'orient_parts' => true,
        'appearance' => [],
        'strengths' => [
            ['label' => 'Standard', 'infill' => 20],
            ['label' => 'Strong', 'infill' => 50],
            ['label' => 'Very strong', 'infill' => 80],
            ['label' => 'Solid', 'infill' => 100],
        ],
        'quantity_discounts' => [],
        'services' => [Service::PRINT => true],
        'testing' => [],
        'quote_valid_days' => 14,
        'quote_reminders' => true,
        'quote_reminder_days' => 2,
        'pricing' => [
            'order_fee_cents' => 0,
            'order_fee_taxable' => true,
            'setup_discountable' => true,
            'rounding_cents' => 1,
            'print_checkout' => self::CHECKOUT_INSTANT,
        ],
        'turnaround' => Turnarounds::DEFAULTS,
    ];

    /** Who can see a service while it is being tested: the same people who can use the plugin's admin screen. */
    private const TESTER_CAPABILITY = 'manage_woocommerce';

    /** How a 3D print is sold: at the price shown, at that price or by asking, or only by asking. */
    public const CHECKOUT_INSTANT = 'instant';
    public const CHECKOUT_EITHER = 'either';
    public const CHECKOUT_REQUEST = 'request';

    private const CHECKOUTS = [self::CHECKOUT_INSTANT, self::CHECKOUT_EITHER, self::CHECKOUT_REQUEST];
    private const ROUNDINGS = [1, 5, 10, 50, 100];


    /**
     * The settings modules keep here, by the name each is stored and sent under.
     *
     * @var array<string, array{default: mixed, clean: callable(mixed): mixed}>
     */
    private static array $sections = [];

    /** @var array<string, mixed> */
    private array $values;

    /**
     * Gives a module a setting of its own, saved and sent to the admin screen with the rest.
     *
     * @param mixed                  $default What it holds until the shop saves one.
     * @param callable(mixed): mixed $clean   Makes what the admin screen sent safe to store.
     */
    public static function addSection(string $name, mixed $default, callable $clean): void
    {
        self::$sections[$name] = ['default' => $default, 'clean' => $clean];
    }

    /** What is stored under a name: a module's setting, or one kept from an earlier version. Null when there is nothing. */
    public function section(string $name): mixed
    {
        return $this->values[$name] ?? self::$sections[$name]['default'] ?? null;
    }

    public function __construct()
    {
        $stored = get_option(self::OPTION, []);
        $this->values = array_merge(self::DEFAULTS, is_array($stored) ? $stored : []);
    }

    public function slicerUrl(): string
    {
        return untrailingslashit((string) $this->values['slicer_url']);
    }

    public function slicerApiKey(): string
    {
        return (string) $this->values['slicer_api_key'];
    }

    /**
     * The printer a shop chose when there was one printer per shop, kept in settings.
     * Printers are machines now; this is only read once, to carry that printer over.
     */
    public function earlierPrinterPreset(): string
    {
        return (string) ($this->values['printer_preset'] ?? '');
    }

    /** @return array{float, float, float} That printer's build volume. */
    public function earlierBedMm(): array
    {
        return array_map('floatval', array_slice(array_pad((array) ($this->values['bed_mm'] ?? []), 3, 0), 0, 3));
    }

    public function maxUploadMb(): int
    {
        return (int) $this->values['max_upload_mb'];
    }

    public function maxUploadBytes(): int
    {
        return min($this->maxUploadMb() * MB_IN_BYTES, wp_max_upload_size());
    }

    /** How long an upload that never became an order is kept before it is deleted. */
    public function keepUploadsDays(): int
    {
        return max(1, (int) $this->values['keep_uploads_days']);
    }

    /** Whether the slicer turns each part the way up that needs least support before quoting it. */
    public function orientParts(): bool
    {
        return (bool) $this->values['orient_parts'];
    }

    /** Whether removing the plugin should also remove its tables, settings and stored uploads. */
    public function deleteDataOnUninstall(): bool
    {
        return (bool) $this->values['delete_data_on_uninstall'];
    }

    public function appearance(): Appearance
    {
        // Sites set up before appearance options existed stored these two values at the top level.
        $legacy = array_filter([
            'accent' => $this->values['accent_colour'] ?? null,
            'showBreakdown' => $this->values['show_breakdown'] ?? null,
        ], static fn (mixed $value): bool => $value !== null);

        return Appearance::from(array_merge($legacy, (array) $this->values['appearance']));
    }

    /** @return list<array{label: string, infill: int}> */
    public function strengths(): array
    {
        return array_map(
            static fn (array $strength): array => ['label' => (string) $strength['label'], 'infill' => (int) $strength['infill']],
            array_values((array) $this->values['strengths']),
        );
    }

    /**
     * A strength as the customer chose it on the quote form, such as "Standard (20%)": the shop's name for it with
     * the infill it stands for, which is what the workshop prints by. The infill alone if the shop no longer lists it.
     */
    public function strengthName(int $infillPercent): string
    {
        foreach ($this->strengths() as $strength) {
            if ($strength['infill'] === $infillPercent) {
                return sprintf('%s (%d%%)', $strength['label'], $infillPercent);
            }
        }
        return $infillPercent . '%';
    }

    public function allowsInfill(int $percent): bool
    {
        return in_array($percent, array_column($this->strengths(), 'infill'), true);
    }

    /** @return array<int, float> Minimum quantity => percent off. */
    public function quantityDiscounts(): array
    {
        $discounts = [];
        foreach ((array) $this->values['quantity_discounts'] as $quantity => $percent) {
            $discounts[(int) $quantity] = (float) $percent;
        }
        ksort($discounts);
        return $discounts;
    }

    /** Whether the shop has switched a service on at all, tested or not. */
    public function hasSwitchedOn(string $service): bool
    {
        return ! empty(((array) $this->values['services'])[$service]);
    }

    /**
     * Whether a service is being tried out: switched on, but shown only to shop managers, so the shop
     * can set it up and place test quotes before any customer sees it.
     */
    public function isTesting(string $service): bool
    {
        return $this->hasSwitchedOn($service) && ! empty(((array) $this->values['testing'])[$service]);
    }

    /**
     * Whether a service is open to whoever is looking right now: everyone, or shop managers only while it is being tested.
     * Testing is open to the shop's own staff whatever else is true, so a shop can try a service before it may offer it.
     * A live service the shop may not offer at the moment is open to nobody.
     */
    public function offers(string $service): bool
    {
        if (! $this->hasSwitchedOn($service)) {
            return false;
        }
        return $this->isTesting($service) ? current_user_can(self::TESTER_CAPABILITY) : Service::mayBeOffered($service);
    }

    /** @return list<string> The services the shop offers, in the order customers see them. */
    public function services(): array
    {
        return array_values(array_filter(Service::all(), fn (string $service): bool => $this->offers($service)));
    }

    /** @return array<int, float>|null A service's own quantity discounts, or null when it uses the shop's. */
    public function serviceDiscounts(string $service): ?array
    {
        $own = $this->servicePricing($service)['quantity_discounts'] ?? null;
        return is_array($own) ? QuantityDiscounts::fromRows(QuantityDiscounts::toRows($own)) : null;
    }

    /** A service's own startup cost per order, or null when it uses the shop's. */
    public function serviceOrderFeeCents(string $service): ?int
    {
        $own = $this->servicePricing($service)['order_fee_cents'] ?? null;
        return $own === null ? null : (int) $own;
    }

    /** @return array<string, mixed> */
    private function servicePricing(string $service): array
    {
        return (array) (((array) ($this->values['service_pricing'] ?? []))[$service] ?? []);
    }

    /** The shop's fee charged once on any order holding instantly priced work, however many parts are in it. */
    public function orderFeeCents(): int
    {
        return (int) $this->pricing('order_fee_cents');
    }

    public function orderFeeTaxable(): bool
    {
        return (bool) $this->pricing('order_fee_taxable');
    }

    /** Whether quantity discounts also come off setup fees. */
    public function setupDiscountable(): bool
    {
        return (bool) $this->pricing('setup_discountable');
    }

    /** Prices are rounded to the nearest multiple of this many cents. */
    public function roundingCents(): int
    {
        return max(1, (int) $this->pricing('rounding_cents'));
    }

    /** One of the CHECKOUT_ constants. */
    public function printCheckout(): string
    {
        return (string) $this->pricing('print_checkout');
    }

    /**
     * Whether 3D printing is sold only by quote request: the shop prices every job, and nobody but the
     * shop is shown the plugin's price or may buy at it.
     */
    public function printIsByRequestOnly(): bool
    {
        return $this->printCheckout() === self::CHECKOUT_REQUEST;
    }

    /** Whether the person asking may be shown the plugin's price for 3D printing: anyone, unless the shop prices every job itself. */
    public function showsPrintPrice(): bool
    {
        return ! $this->printIsByRequestOnly() || current_user_can(self::TESTER_CAPABILITY);
    }

    /** Whether customers can ask the shop to price this service's work by hand. */
    public function takesRequestsFor(string $service): bool
    {
        return $this->offers($service) && ($service !== Service::PRINT || $this->printCheckout() !== self::CHECKOUT_INSTANT);
    }

    /** One pricing setting, falling back to its default for sites saved before it existed. */
    private function pricing(string $name): mixed
    {
        return ((array) $this->values['pricing'])[$name] ?? self::DEFAULTS['pricing'][$name];
    }

    /** The turnarounds the shop offers, each with the day work ordered now would be ready. */
    public function turnarounds(): Turnarounds
    {
        return Turnarounds::from((array) $this->values['turnaround'], new DateTimeImmutable(), wp_timezone());
    }

    /** How many days a customer has to accept a price the shop sent them, and how long a price they saved is held. */
    public function quoteValidDays(): int
    {
        return (int) $this->values['quote_valid_days'];
    }

    /**
     * How many days before a saved quote's price lapses the customer is reminded of it, once.
     * Null for a shop that has switched reminders off.
     */
    public function quoteReminderDays(): ?int
    {
        return empty($this->values['quote_reminders']) ? null : max(1, (int) $this->values['quote_reminder_days']);
    }

    /**
     * Cleans and stores settings sent from the admin screen.
     * A blank API key means "keep the one already saved", because the screen never receives the key back.
     * A number outside what its box allows is refused, and then nothing at all is stored.
     *
     * @param array<string, mixed> $input
     * @throws InvalidArgumentException With a message for the shop owner that names the box.
     */
    public function save(array $input): void
    {
        $strengths = [];
        foreach ((array) ($input['strengths'] ?? []) as $strength) {
            $label = sanitize_text_field((string) ($strength['label'] ?? ''));
            if ($label === '') {
                throw new InvalidArgumentException(__('Each strength option needs a name. Type one, or remove the row.', 'cad-quote-lite'));
            }
            /* translators: %s: the name of a strength option, such as "Strong" */
            $strengths[] = ['label' => $label, 'infill' => Entered::whole($strength['infill'] ?? null, sprintf(__('The infill of "%s"', 'cad-quote-lite'), $label), 0, 100)];
        }
        // Said, not put right: with every row removed the shop's own list used to come back as the usual four under "Saved".
        if ($strengths === []) {
            throw new InvalidArgumentException(__('Strength options: customers need at least one to choose from. Add one, then save.', 'cad-quote-lite'));
        }

        $discounts = QuantityDiscounts::fromInput($input['quantityDiscounts'] ?? [], __('Quantity discounts', 'cad-quote-lite'));
        // Each rule a service has of its own; a rule left out or null means the shop's applies.
        $servicePricing = [];
        foreach (Service::priced() as $service) {
            $own = (array) (((array) ($input['servicePricing'] ?? []))[$service] ?? []);
            $servicePricing[$service] = [
                /* translators: %s: the name of a service, such as "Laser cutting" */
                'order_fee_cents' => isset($own['orderFeeCents']) ? Entered::cents($own['orderFeeCents'], sprintf(__('The startup cost per order of %s', 'cad-quote-lite'), Service::label($service))) : null,
                /* translators: %s: the name of a service, such as "Laser cutting" */
                'quantity_discounts' => isset($own['quantityDiscounts']) ? QuantityDiscounts::fromInput($own['quantityDiscounts'], sprintf(__('The quantity discounts of %s', 'cad-quote-lite'), Service::label($service))) : null,
            ];
        }

        // What is stored for a service this copy of the plugin does not have is kept as it is.
        $services = [];
        $testing = [];
        foreach (Service::all() as $service) {
            $services[$service] = ! empty($input['services'][$service]);
            $testing[$service] = ! empty($input['testing'][$service]);
        }
        $offersSomething = in_array(true, $services, true);
        $sections = [];
        foreach (self::$sections as $name => $section) {
            $sections[$name] = ($section['clean'])($input[$name] ?? null);
        }

        $pricing = (array) ($input['pricing'] ?? []);
        $rounding = (int) ($pricing['roundingCents'] ?? 1);
        $checkout = (string) ($pricing['printCheckout'] ?? self::CHECKOUT_INSTANT);

        $apiKey = sanitize_text_field((string) ($input['slicerApiKey'] ?? ''));
        // Anything else stored, such as the setting of a module this copy of the plugin does not have, is kept as it is.
        $this->values = $sections + [
            'slicer_url' => self::webAddress((string) ($input['slicerUrl'] ?? '')),
            'slicer_api_key' => $apiKey !== '' ? $apiKey : $this->slicerApiKey(),
            'max_upload_mb' => Entered::whole($input['maxUploadMb'] ?? self::DEFAULTS['max_upload_mb'], __('Largest upload (MB)', 'cad-quote-lite'), 1, 1024),
            'keep_uploads_days' => Entered::whole($input['keepUploadsDays'] ?? self::DEFAULTS['keep_uploads_days'], __('Keep unordered uploads for (days)', 'cad-quote-lite'), 1, 3650),
            'delete_data_on_uninstall' => ! empty($input['deleteDataOnUninstall']),
            'orient_parts' => ! empty($input['orientParts']),
            'appearance' => Appearance::from($input['appearance'] ?? [])->toArray(),
            'strengths' => $strengths,
            'quantity_discounts' => $discounts,
            'service_pricing' => $servicePricing + (array) ($this->values['service_pricing'] ?? []),
            // A shop that offers nothing has no quote form, so at least 3D printing stays on.
            'services' => ($offersSomething ? $services : self::DEFAULTS['services'] + $services) + (array) $this->values['services'],
            'testing' => $testing + (array) $this->values['testing'],
            'quote_valid_days' => Entered::whole($input['quoteValidDays'] ?? self::DEFAULTS['quote_valid_days'], __('Your price stays open for (days)', 'cad-quote-lite'), 1, 365),
            'quote_reminders' => ! empty($input['quoteReminders']),
            'quote_reminder_days' => Entered::whole($input['quoteReminderDays'] ?? self::DEFAULTS['quote_reminder_days'], __('Remind customers of a saved quote (days before its price lapses)', 'cad-quote-lite'), 1, 365),
            'pricing' => [
                'order_fee_cents' => Entered::cents($pricing['orderFeeCents'] ?? 0, __('Startup cost per order', 'cad-quote-lite')),
                'order_fee_taxable' => ! empty($pricing['orderFeeTaxable']),
                'setup_discountable' => ! empty($pricing['setupDiscountable']),
                'rounding_cents' => in_array($rounding, self::ROUNDINGS, true) ? $rounding : 1,
                'print_checkout' => in_array($checkout, self::CHECKOUTS, true) ? $checkout : self::CHECKOUT_INSTANT,
            ],
            'turnaround' => Turnarounds::clean($input['turnaround'] ?? null),
        ] + $this->values;
        update_option(self::OPTION, $this->values);
    }

    /**
     * The slicing service's address as the shop owner typed it, or '' for none. Something that is not a web
     * address is refused, not tidied into one: "not a url" would otherwise be stored as "http://not%20a%20url".
     *
     * @throws InvalidArgumentException With a message for the shop owner.
     */
    private static function webAddress(string $typed): string
    {
        $typed = trim($typed);
        if ($typed === '') {
            return '';
        }
        $parts = wp_parse_url($typed);
        if (preg_match('/\s/', $typed) === 1 || ! in_array($parts['scheme'] ?? '', ['http', 'https'], true) || empty($parts['host'])) {
            throw new InvalidArgumentException(__('The Address of the slicing service is not a web address. It starts with http:// or https://, such as https://slicer.example.com.', 'cad-quote-lite'));
        }
        return esc_url_raw($typed);
    }

    /** Points the plugin at a slicing service, leaving every other setting as it is. */
    public function connectSlicer(string $url, string $apiKey): void
    {
        $this->values['slicer_url'] = esc_url_raw($url);
        $this->values['slicer_api_key'] = $apiKey;
        update_option(self::OPTION, $this->values);
    }

    /** @return array<string, mixed> Settings as the admin screen edits them. The API key itself is never included. */
    public function forAdmin(): array
    {
        $servicePricing = [];
        foreach (Service::priced() as $service) {
            $own = $this->serviceDiscounts($service);
            $servicePricing[$service] = [
                'orderFeeCents' => $this->serviceOrderFeeCents($service),
                'quantityDiscounts' => $own === null ? null : QuantityDiscounts::toRows($own),
            ];
        }
        $sections = [];
        foreach (array_keys(self::$sections) as $name) {
            $sections[$name] = $this->section($name);
        }
        return $sections + [
            'slicerUrl' => $this->slicerUrl(),
            'hasSlicerApiKey' => $this->slicerApiKey() !== '',
            'maxUploadMb' => $this->maxUploadMb(),
            'keepUploadsDays' => $this->keepUploadsDays(),
            'deleteDataOnUninstall' => $this->deleteDataOnUninstall(),
            'orientParts' => $this->orientParts(),
            'appearance' => $this->appearance()->toArray(),
            'strengths' => $this->strengths(),
            'quantityDiscounts' => QuantityDiscounts::toRows($this->quantityDiscounts()),
            'servicePricing' => $servicePricing,
            'services' => array_map(fn (string $service): bool => $this->hasSwitchedOn($service), array_combine(Service::all(), Service::all())),
            'testing' => array_map(fn (string $service): bool => ! empty(((array) $this->values['testing'])[$service]), array_combine(Service::all(), Service::all())),
            'quoteValidDays' => $this->quoteValidDays(),
            'quoteReminders' => ! empty($this->values['quote_reminders']),
            'quoteReminderDays' => max(1, (int) $this->values['quote_reminder_days']),
            'pricing' => [
                'orderFeeCents' => $this->orderFeeCents(),
                'orderFeeTaxable' => $this->orderFeeTaxable(),
                'setupDiscountable' => $this->setupDiscountable(),
                'roundingCents' => $this->roundingCents(),
                'printCheckout' => $this->printCheckout(),
            ],
            'turnaround' => (array) $this->values['turnaround'],
        ];
    }
}
