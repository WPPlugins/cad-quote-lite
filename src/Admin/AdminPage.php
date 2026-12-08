<?php

declare(strict_types=1);

namespace TDPQ\Admin;

use TDPQ\Frontend\QuotePage;
use TDPQ\Rest\QuoteController;
use TDPQ\Service;

/**
 * The plugin's admin screen. PHP renders an empty container; the script in assets/ builds the screen inside it.
 */
final class AdminPage
{
    private const SLUG = 'cad-quote';
    private const FIRST_TAB = 'stats';
    public const SUPPORT_TAB = 'support';
    /**
     * The menu's icon: a part drawn as a cube, since the plugin quotes more than printing. It is an SVG written
     * out as a data address, which is the form WordPress recolours to match the menu.
     */
    private const ICON = 'data:image/svg+xml;base64,PHN2ZyB4bWxucz0iaHR0cDovL3d3dy53My5vcmcvMjAwMC9zdmciIHZpZXdCb3g9IjAgMCAyMCAyMCI+PHBhdGggZmlsbD0iYmxhY2siIGQ9Ik0xMCAxLjYgMTcuMiA1LjcgMTAgOS44IDIuOCA1Ljd6TTIuMiA2LjlsNy4yIDQuMXY3LjZsLTcuMi00LjF6TTE3LjggNi45djcuNmwtNy4yIDQuMVYxMXoiLz48L3N2Zz4=';

    /**
     * @param array<string, mixed> $moduleConfig What modules pass to their own parts of the screen.
     * @param array<string, callable(): string> $tabNames By service: what gives the name on its tab, where that is shorter than the service's own.
     */
    public function __construct(
        private readonly array $moduleConfig,
        private readonly array $tabNames,
    ) {
    }

    public function register(): void
    {
        add_action('admin_menu', [$this, 'addMenu']);
    }

    /** The address of the admin screen, opened on one of its tabs when one is named. */
    public static function url(string $tab = self::FIRST_TAB): string
    {
        return admin_url(self::tabSlug($tab) === self::SLUG ? 'admin.php?page=' . self::SLUG : self::tabSlug($tab));
    }

    public function addMenu(): void
    {
        $hook = add_menu_page(
            __('CAD Quote', 'cad-quote-lite'),
            __('CAD Quote', 'cad-quote-lite'),
            AdminController::CAPABILITY,
            self::SLUG,
            [$this, 'render'],
            self::ICON,
            56,
        );
        add_action('admin_print_styles-' . $hook, [$this, 'enqueue']);

        // Each tab of the screen is also an entry under the menu, as other plugins' screens are. An entry
        // opens the one screen with its tab named in the address, which the script reads.
        foreach ($this->tabs() as $tab => $title) {
            add_submenu_page(self::SLUG, $title, $title, AdminController::CAPABILITY, self::tabSlug($tab), $tab === self::FIRST_TAB ? [$this, 'render'] : '');
        }
        add_filter('submenu_file', [$this, 'currentTab']);
    }

    /** @return array<string, string> The screen's tabs as id => name, in the order and with the names the screen shows them. */
    private function tabs(): array
    {
        $tabs = [self::FIRST_TAB => __('Stats', 'cad-quote-lite'), 'requests' => __('Requests', 'cad-quote-lite')];
        foreach (Service::all() as $service) {
            $tabs[$service] = isset($this->tabNames[$service]) ? ($this->tabNames[$service])() : Service::label($service);
        }
        return $tabs + ['general' => __('General', 'cad-quote-lite'), self::SUPPORT_TAB => __('Support', 'cad-quote-lite')];
    }

    /** What WordPress knows a tab's menu entry by. The first tab is the screen itself. */
    private static function tabSlug(string $tab): string
    {
        return $tab === self::FIRST_TAB ? self::SLUG : 'admin.php?page=' . self::SLUG . '&tab=' . $tab;
    }

    /**
     * Tells WordPress which menu entry to mark when the screen is opened on a tab.
     *
     * @param string|null $submenuFile
     */
    public function currentTab($submenuFile)
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Reading which tab to mark changes nothing.
        $tab = isset($_GET['tab']) ? sanitize_key(wp_unslash($_GET['tab'])) : '';
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $onScreen = isset($_GET['page']) && $_GET['page'] === self::SLUG;
        return $onScreen && isset($this->tabs()[$tab]) ? self::tabSlug($tab) : $submenuFile;
    }

    public function enqueue(): void
    {
        $assets = plugins_url('assets/build/', TDPQ_FILE);
        wp_enqueue_style('tdpq-admin', $assets . 'admin.css', [], TDPQ_VERSION);
        wp_enqueue_script_module('tdpq-admin', $assets . 'admin.js', [], TDPQ_VERSION);
    }

    public function render(): void
    {
        $config = $this->moduleConfig + [
            'api' => rest_url(QuoteController::NAMESPACE . '/admin'),
            'nonce' => wp_create_nonce('wp_rest'),
            'currencySymbol' => html_entity_decode(get_woocommerce_currency_symbol(), ENT_QUOTES, 'UTF-8'),
            'shortcode' => '[' . QuotePage::SHORTCODE . ']',
            'support' => SupportDetails::toArray(),
        ];
        printf(
            '<div class="wrap"><h1>%s</h1><div id="tdpq-admin" data-config="%s"></div></div>',
            esc_html__('CAD Quote', 'cad-quote-lite'),
            esc_attr(wp_json_encode($config)),
        );
    }
}
