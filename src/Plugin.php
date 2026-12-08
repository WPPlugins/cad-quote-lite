<?php

declare(strict_types=1);

namespace TDPQ;

use Automattic\WooCommerce\Utilities\FeaturesUtil;
use TDPQ\Admin\AdminController;
use TDPQ\Admin\AdminPage;
use TDPQ\Admin\MachineAdminController;
use TDPQ\Admin\PluginRow;
use TDPQ\Admin\RequestAdminController;
use TDPQ\Admin\SavedQuoteAdminController;
use TDPQ\Catalog\CatalogRepository;
use TDPQ\Frontend\MachineOptions;
use TDPQ\Frontend\QuoteBlock;
use TDPQ\Frontend\QuotePage;
use TDPQ\Frontend\SavedQuotePage;
use TDPQ\Hosted\HostedService;
use TDPQ\Hosted\Subscription;
use TDPQ\Hosted\SubscriptionController;
use TDPQ\Infrastructure\Schema;
use TDPQ\Jobs\JobCards;
use TDPQ\Jobs\JobFinder;
use TDPQ\Machines\MachineRepository;
use TDPQ\Pricing\PriceCalculator;
use TDPQ\Pricing\PricingPolicy;
use TDPQ\Quote\EstimateService;
use TDPQ\Quote\ModelStore;
use TDPQ\Quote\QuoteService;
use TDPQ\Quote\SelectionResolver;
use TDPQ\Quote\ShapeEstimator;
use TDPQ\Requests\PrintDescriber;
use TDPQ\Requests\RequestIntake;
use TDPQ\Requests\RequestMailer;
use TDPQ\Requests\RequestRepository;
use TDPQ\Rest\QuoteController;
use TDPQ\Rest\RateLimiter;
use TDPQ\Rest\RequestController;
use TDPQ\Rest\SavedQuoteController;
use TDPQ\Saved\PersonalData;
use TDPQ\Saved\PrintSaver;
use TDPQ\Saved\Reminders;
use TDPQ\Saved\SavedQuoteIntake;
use TDPQ\Saved\SavedQuoteMailer;
use TDPQ\Saved\SavedQuoteRepository;
use TDPQ\Slicer\HttpSlicerClient;
use TDPQ\Stats\OrderRecorder;
use TDPQ\Stats\QuoteLog;
use TDPQ\Stats\StatsController;
use TDPQ\Stats\StatsQuery;
use TDPQ\WooCommerce\CartNotices;
use TDPQ\WooCommerce\HeldPrice;
use TDPQ\WooCommerce\HiddenProductGuard;
use TDPQ\WooCommerce\OrderFee;
use TDPQ\WooCommerce\OrderFiles;
use TDPQ\WooCommerce\PartPictures;
use TDPQ\WooCommerce\PrintCart;
use TDPQ\WooCommerce\RequestCart;

/**
 * Builds the plugin's objects and connects them to WordPress.
 *
 * The base quotes 3D printing. Modules add other services to it: the base builds what every service
 * shares, lets each module start, then builds the parts that take what the modules added.
 */
final class Plugin
{
    /**
     * Uploads one visitor's address may make in an hour. A quote takes up to twenty files (MAX_PARTS in the quote form), and
     * a customer may send an assembly, correct some files and send it again, so this allows six full quotes: enough that
     * nobody quoting in earnest meets it, while still capping what one address can store and have sliced in an hour.
     */
    private const UPLOADS_PER_HOUR = 120;
    private const REQUESTS_PER_HOUR = 10;
    private const SAVED_QUOTES_PER_HOUR = 20;
    private const CLEANUP_HOOK = 'tdpq_cleanup';

    /** @var list<Module> */
    private static array $modules = [];

    /** @param list<Module> $modules The modules this copy of the plugin is installed with. */
    public static function boot(string $pluginFile, array $modules = []): void
    {
        self::$modules = $modules;
        foreach ($modules as $module) {
            $module->addServices();
        }
        register_activation_hook($pluginFile, static fn () => Schema::install(self::$modules));
        register_deactivation_hook($pluginFile, static function (): void {
            wp_clear_scheduled_hook(self::CLEANUP_HOOK);
            wp_clear_scheduled_hook(Reminders::HOOK);
        });
        add_action('plugins_loaded', [self::class, 'start']);
        add_action('before_woocommerce_init', static function () use ($pluginFile): void {
            // Orders are only touched through WooCommerce's own objects, so both storage and checkout styles work.
            if (class_exists(FeaturesUtil::class)) {
                FeaturesUtil::declare_compatibility('custom_order_tables', $pluginFile, true);
                FeaturesUtil::declare_compatibility('cart_checkout_blocks', $pluginFile, true);
            }
        });
    }

    public static function start(): void
    {
        if (! class_exists('WooCommerce')) {
            return;
        }
        Schema::install(self::$modules);

        $settings = new Settings();
        $catalog = new CatalogRepository();
        $models = new ModelStore($settings);
        $slicer = new HttpSlicerClient($settings->slicerUrl(), $settings->slicerApiKey());
        $machines = new MachineRepository();
        $selections = new SelectionResolver($models, $catalog, $settings, $machines);
        $policy = new PricingPolicy($settings);
        $quotes = new QuoteService(
            new EstimateService($slicer, $settings),
            new ShapeEstimator(),
            new PriceCalculator(),
            $settings,
            $policy,
        );
        $cart = new PrintCart($selections, $quotes, $settings);
        $cart->register();
        $log = new QuoteLog();
        $requests = new RequestRepository();
        $requestMailer = new RequestMailer();
        (new RequestCart($requests))->register();
        (new CartNotices())->register();
        $savedQuotes = new SavedQuoteRepository();
        $savedQuoteMailer = new SavedQuoteMailer();
        (new HeldPrice($savedQuotes))->register();
        (new PersonalData($savedQuotes))->register();
        // The files of a quote whose price is still held are kept, as those of an order are.
        $models->keepWhile([$savedQuotes, 'filesInUse']);

        $base = new Base($settings, $models, $machines, new MachineOptions($machines, $policy), $policy, $log);
        $base->describers[Service::PRINT] = new PrintDescriber($selections, $quotes, $settings);
        $base->savers[PrintSaver::KIND] = new PrintSaver($selections, $quotes, $cart, $models, $settings);
        // Asked for the savers when reminders run, since the modules add theirs after this.
        (new Reminders($savedQuotes, $savedQuoteMailer, $settings, static fn (): array => $base->savers))->register();
        $base->cartKeys[] = PrintCart::KEY;
        $base->hiddenOrderMeta[] = HeldPrice::QUOTE_META;
        foreach (self::$modules as $module) {
            $module->start($base);
        }

        (new OrderFiles($models, $base->hiddenOrderMeta, $base->fileLinks))->register();
        (new HiddenProductGuard([...$base->cartKeys, RequestCart::KEY]))->register();
        (new OrderFee($settings, $policy, $machines, $base->lineWork))->register();
        (new JobCards(new JobFinder($models, $requests)))->register();
        (new PartPictures($models, $requests, $base->cartKeys))->register();
        (new OrderRecorder($log, $requests))->register();

        // Uploads that never became an order are removed after a while, so the server does not fill up.
        add_action(self::CLEANUP_HOOK, static fn () => $models->purgeUnordered($settings->keepUploadsDays()));
        // A saved quote nobody ordered is kept as long again after its price lapsed, then goes the same way.
        add_action(self::CLEANUP_HOOK, static fn () => $savedQuotes->purgeLapsed($settings->keepUploadsDays()));
        if (! wp_next_scheduled(self::CLEANUP_HOOK)) {
            wp_schedule_event(time() + HOUR_IN_SECONDS, 'daily', self::CLEANUP_HOOK);
        }

        $controller = new QuoteController(
            $models,
            $selections,
            $quotes,
            $cart,
            // Per visitor address. Sites with many customers behind one address can raise it with this filter.
            new RateLimiter('upload', (int) apply_filters('tdpq_uploads_per_hour', self::UPLOADS_PER_HOUR), HOUR_IN_SECONDS),
            $log,
            $settings,
            $base->uploadReaders,
        );
        add_action('rest_api_init', [$controller, 'register']);
        add_action('rest_api_init', [
            new RequestController(
                new RequestIntake($models, $requests, $requestMailer, $settings, $base->describers),
                new RateLimiter('request', (int) apply_filters('tdpq_requests_per_hour', self::REQUESTS_PER_HOUR), HOUR_IN_SECONDS),
            ),
            'register',
        ]);

        add_action('rest_api_init', [
            new SavedQuoteController(
                new SavedQuoteIntake($savedQuotes, $savedQuoteMailer, $models, $settings, $base->savers),
                $savedQuotes,
                $models,
                new RateLimiter('saved_quote', (int) apply_filters('tdpq_saved_quotes_per_hour', self::SAVED_QUOTES_PER_HOUR), HOUR_IN_SECONDS),
                $settings,
                $base->savers,
            ),
            'register',
        ]);

        $savedQuotePage = new SavedQuotePage($savedQuotes, $models, $base->savers);
        $savedQuotePage->register();
        $quotePage = new QuotePage($catalog, $settings, $base->machineOptions, $base->forms, $base->formText, $savedQuotePage);
        $quotePage->register();
        (new QuoteBlock($quotePage))->register();

        $hosted = new HostedService(HostedService::address());
        $subscription = new Subscription($hosted, $settings);
        $admin = new AdminController($catalog, $settings, $slicer, $models, $subscription, $machines);
        add_action('rest_api_init', [$admin, 'register']);
        add_action('rest_api_init', [new SubscriptionController($hosted, $subscription), 'register']);
        add_action('rest_api_init', [new StatsController(new StatsQuery()), 'register']);
        add_action('rest_api_init', [new MachineAdminController($machines, $catalog), 'register']);
        add_action('rest_api_init', [new RequestAdminController($requests, $requestMailer, $settings), 'register']);
        add_action('rest_api_init', [new SavedQuoteAdminController($savedQuotes, static fn (): array => $base->savers), 'register']);
        (new AdminPage($base->adminConfig, $base->tabNames))->register();
        (new PluginRow(plugin_basename(TDPQ_FILE)))->register();
    }
}
