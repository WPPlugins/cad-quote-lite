<?php

declare(strict_types=1);

namespace TDPQ\Admin;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- These messages are sent as JSON and shown as text by the script, never written into HTML, so escaping them here would show the escapes.

use InvalidArgumentException;
use TDPQ\Catalog\CatalogRepository;
use TDPQ\Catalog\Colour;
use TDPQ\Catalog\Material;
use TDPQ\Catalog\PrintProfile;
use TDPQ\Frontend\QuoteBlock;
use TDPQ\Frontend\QuotePage;
use TDPQ\Hosted\Subscription;
use TDPQ\Machines\MachineRepository;
use TDPQ\Quote\ModelStore;
use TDPQ\Rest\QuoteController;
use TDPQ\Service;
use TDPQ\Settings;
use TDPQ\Slicer\HttpSlicerClient;
use TDPQ\Slicer\SlicerClient;
use TDPQ\Slicer\SlicerUnavailable;
use WP_Error;
use WP_Post;
use WP_REST_Request;
use WP_REST_Response;

/**
 * The API behind the admin screen. Every route needs the WooCommerce shop manager capability.
 * Each write returns the full, fresh state so the screen always shows what was actually saved.
 */
final class AdminController
{
    public const CAPABILITY = 'manage_woocommerce';

    private const EXPOSURE_CACHE = 'tdpq_uploads_exposed';

    public function __construct(
        private readonly CatalogRepository $catalog,
        private readonly Settings $settings,
        private readonly SlicerClient $slicer,
        private readonly ModelStore $models,
        private readonly Subscription $subscription,
        private readonly MachineRepository $machines,
    ) {
    }

    public function register(): void
    {
        $route = function (string $path, string $methods, string $handler): void {
            register_rest_route(QuoteController::NAMESPACE, '/admin' . $path, [
                'methods' => $methods,
                'callback' => [$this, $handler],
                'permission_callback' => static fn (): bool => current_user_can(self::CAPABILITY),
            ]);
        };
        $route('/state', 'GET', 'state');
        $route('/settings', 'POST', 'saveSettings');
        $route('/quote-page', 'POST', 'createQuotePage');
        $route('/quote-page/publish', 'POST', 'publishQuotePage');
        $route('/uploads-check', 'POST', 'recheckUploads');
        $route('/presets', 'GET', 'presets');
        $route('/slicer-stats', 'GET', 'slicerStats');
        $route('/materials', 'POST', 'saveMaterial');
        $route('/materials/order', 'POST', 'reorderMaterials');
        $route('/materials/(?P<id>\d+)', 'DELETE', 'deleteMaterial');
        $route('/profiles/order', 'POST', 'reorderProfiles');
        $route('/profiles', 'POST', 'saveProfile');
        $route('/profiles/(?P<id>\d+)', 'DELETE', 'deleteProfile');
    }

    public function state(): WP_REST_Response
    {
        // A shop owner coming back from checkout lands here, so this is where a paid subscription is connected.
        $wasPending = $this->subscription->isPending();
        $subscriptionProblem = $this->subscription->finishPending();

        return new WP_REST_Response([
            'subscription' => [
                'pending' => $this->subscription->isPending(),
                'hosted' => $this->subscription->isHosted(),
                'justConnected' => $wasPending && ! $this->subscription->isPending() && $subscriptionProblem === null,
                'problem' => $subscriptionProblem,
            ],
            'settings' => $this->settings->forAdmin(),
            'materials' => $this->catalog->materialsForAdmin(),
            'profiles' => $this->catalog->profilesForAdmin(),
            'account' => $this->account(),
            'quotePage' => $this->quotePage(),
            'uploads' => ['exposed' => $this->uploadsExposed(), 'path' => $this->models->publicPath()],
        ]);
    }

    /**
     * The slicing plan behind the saved key, or the reason it cannot be used.
     *
     * @return array<string, mixed>|null Null when no service address has been entered yet.
     */
    private function account(): ?array
    {
        if ($this->settings->slicerUrl() === '') {
            return null;
        }
        try {
            // Settings may have just changed in this request, so ask with what is saved now.
            return (new HttpSlicerClient($this->settings->slicerUrl(), $this->settings->slicerApiKey()))->account();
        } catch (SlicerUnavailable $unavailable) {
            return ['problem' => $unavailable->getMessage()];
        }
    }

    /**
     * Creates a page holding the quote form, unless one already exists.
     * It starts out private, which only people who run the site can see, so the shop can try the form
     * before any customer finds it.
     */
    public function createQuotePage(): WP_REST_Response
    {
        if ($this->quotePage() === null) {
            wp_insert_post([
                'post_type' => 'page',
                'post_status' => 'private',
                'post_title' => __('Get a quote', 'cad-quote-lite'),
                'post_content' => '<!-- wp:group {"align":"wide"} --><div class="wp-block-group alignwide"><!-- wp:shortcode -->['
                    . QuotePage::SHORTCODE . ']<!-- /wp:shortcode --></div><!-- /wp:group -->',
            ]);
        }
        return $this->state();
    }

    /** Opens the quote page to customers. */
    public function publishQuotePage(): WP_REST_Response
    {
        $page = $this->quotePagePost();
        if ($page !== null && $page->post_status !== 'publish') {
            wp_update_post(['ID' => $page->ID, 'post_status' => 'publish']);
        }
        return $this->state();
    }

    public function recheckUploads(): WP_REST_Response
    {
        delete_transient(self::EXPOSURE_CACHE);
        return $this->state();
    }

    /** @return array{title: string, status: string, viewUrl: string, editUrl: string}|null The first page that shows the quote form. */
    private function quotePage(): ?array
    {
        $page = $this->quotePagePost();
        if ($page === null) {
            return null;
        }
        return [
            // The title comes ready for HTML, and the screen shows it as plain text.
            'title' => html_entity_decode(get_the_title($page), ENT_QUOTES, 'UTF-8'),
            'status' => $page->post_status,
            'viewUrl' => (string) get_permalink($page),
            'editUrl' => (string) get_edit_post_link($page, 'raw'),
        ];
    }

    private function quotePagePost(): ?WP_Post
    {
        // The form can be on a page as either shortcode or as the block.
        $pages = [];
        foreach (['[' . QuotePage::SHORTCODE, '[' . QuotePage::OLD_SHORTCODE, '<!-- wp:' . QuoteBlock::NAME] as $marker) {
            $pages = array_merge($pages, get_posts([
                'post_type' => 'page',
                'post_status' => ['publish', 'private', 'draft'],
                's' => $marker,
                'search_columns' => ['post_content'],
                'numberposts' => 1,
                'orderby' => 'ID',
                'order' => 'ASC',
            ]));
        }
        usort($pages, static fn (WP_Post $a, WP_Post $b): int => $a->ID <=> $b->ID);
        return $pages[0] ?? null;
    }

    /** Whether uploaded models can be downloaded by anyone. Checked at most once a day, as it makes a web request. */
    private function uploadsExposed(): ?bool
    {
        $cached = get_transient(self::EXPOSURE_CACHE);
        if (is_array($cached)) {
            return $cached['exposed'];
        }
        $exposed = $this->models->isPubliclyReadable();
        set_transient(self::EXPOSURE_CACHE, ['exposed' => $exposed], DAY_IN_SECONDS);
        return $exposed;
    }

    public function saveSettings(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        try {
            $this->settings->save((array) $request->get_json_params());
        } catch (InvalidArgumentException $invalid) {
            return new WP_Error('tdpq_invalid_settings', $invalid->getMessage(), ['status' => 400]);
        }
        return $this->state();
    }

    /** Lists preset vendors, or one vendor's presets with ?vendor=, straight from the slicing service. */
    public function presets(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        try {
            $vendor = $request['vendor'];
            return new WP_REST_Response($this->slicer->presets($vendor === null ? null : (string) $vendor));
        } catch (SlicerUnavailable $unavailable) {
            return new WP_Error('tdpq_slicer_unavailable', $unavailable->getMessage(), ['status' => 502]);
        }
    }

    /**
     * How the shop's own slicing service is doing, for the Slicer page. The hosted service is shared by many shops,
     * so it keeps its machine to itself: a shop on it is told so rather than shown nothing.
     */
    public function slicerStats(): WP_REST_Response|WP_Error
    {
        if ($this->settings->slicerUrl() === '') {
            return new WP_REST_Response(['available' => false, 'reason' => 'notConnected']);
        }
        if ($this->subscription->isHosted()) {
            return new WP_REST_Response(['available' => false, 'reason' => 'hosted']);
        }
        try {
            $stats = $this->slicer->stats();
        } catch (SlicerUnavailable $unavailable) {
            return new WP_Error('tdpq_slicer_unavailable', $unavailable->getMessage(), ['status' => 502]);
        }
        return new WP_REST_Response($stats === null ? ['available' => false, 'reason' => 'unsupported'] : ['available' => true] + $stats);
    }

    public function saveMaterial(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $input = (array) $request->get_json_params();
        try {
            $material = new Material(
                sanitize_text_field((string) ($input['name'] ?? '')),
                self::centsPerKg($input['priceCentsPerKg'] ?? 0, __('Price', 'cad-quote-lite')),
                sanitize_text_field((string) ($input['filamentPreset'] ?? '')),
                array_map(
                    static fn (array $colour): Colour => new Colour(
                        sanitize_text_field((string) ($colour['name'] ?? '')),
                        (string) ($colour['hex'] ?? ''),
                        ! empty($colour['inStock']),
                    ),
                    array_values((array) ($input['colours'] ?? [])),
                ),
                sanitize_textarea_field((string) ($input['description'] ?? '')),
                ! empty($input['enabled']),
            );
        } catch (InvalidArgumentException $invalid) {
            return new WP_Error('tdpq_invalid_material', $invalid->getMessage(), ['status' => 400]);
        }

        $this->catalog->saveMaterial(self::idFrom($input), $material);
        return $this->state();
    }

    public function saveProfile(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $input = (array) $request->get_json_params();
        try {
            $profile = new PrintProfile(
                0,
                sanitize_text_field((string) ($input['name'] ?? '')),
                sanitize_text_field((string) ($input['detail'] ?? '')),
                sanitize_text_field((string) ($input['processPreset'] ?? '')),
                Entered::cents($input['machineCentsPerHour'] ?? 0, __('Machine time per hour', 'cad-quote-lite')),
                Entered::cents($input['setupFeeCents'] ?? 0, __('Setup fee per order line', 'cad-quote-lite')),
                Entered::cents($input['minimumUnitPriceCents'] ?? 0, __('Minimum price per part', 'cad-quote-lite')),
                self::centsPerKg($input['materialSurchargeCentsPerKg'] ?? 0, __('Extra material charge', 'cad-quote-lite')),
                (int) ($input['machineId'] ?? 0),
            );
        } catch (InvalidArgumentException $invalid) {
            return new WP_Error('tdpq_invalid_profile', $invalid->getMessage(), ['status' => 400]);
        }
        if ($profile->name === '' || $profile->processPreset === '') {
            return new WP_Error('tdpq_invalid_profile', __('A quality level needs a name and a slicer process.', 'cad-quote-lite'), ['status' => 400]);
        }
        if ($this->machines->find($profile->machineId)?->service !== Service::PRINT) {
            return new WP_Error('tdpq_invalid_profile', __('Choose which printer this quality level is for.', 'cad-quote-lite'), ['status' => 400]);
        }

        $this->catalog->saveProfile(self::idFrom($input), $profile, ! empty($input['enabled']));
        return $this->state();
    }

    public function reorderMaterials(WP_REST_Request $request): WP_REST_Response
    {
        $this->catalog->reorderMaterials(array_map('intval', (array) ($request->get_json_params()['ids'] ?? [])));
        return $this->state();
    }

    public function reorderProfiles(WP_REST_Request $request): WP_REST_Response
    {
        $this->catalog->reorderProfiles(array_map('intval', (array) ($request->get_json_params()['ids'] ?? [])));
        return $this->state();
    }

    public function deleteMaterial(WP_REST_Request $request): WP_REST_Response
    {
        $this->catalog->deleteMaterial((int) $request['id']);
        return $this->state();
    }

    public function deleteProfile(WP_REST_Request $request): WP_REST_Response
    {
        $this->catalog->deleteProfile((int) $request['id']);
        return $this->state();
    }

    /**
     * A price the screen shows per gram and sends in cents per kilogram, so what is allowed is said per gram.
     *
     * @throws InvalidArgumentException With a message for the shop owner.
     */
    private static function centsPerKg(mixed $value, string $name): int
    {
        if (! is_numeric($value) || $value < 0 || $value > Entered::MOST_CENTS) {
            /* translators: %s: what the box is called on the screen, such as "Price" */
            throw new InvalidArgumentException(sprintf(__('%s must be between 0 and 1,000 per gram.', 'cad-quote-lite'), $name));
        }
        return (int) round((float) $value);
    }

    /** @param array<string, mixed> $input */
    private static function idFrom(array $input): ?int
    {
        return empty($input['id']) ? null : (int) $input['id'];
    }
}
