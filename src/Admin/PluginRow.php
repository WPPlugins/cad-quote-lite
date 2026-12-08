<?php

declare(strict_types=1);

namespace TDPQ\Admin;

/**
 * The plugin's row on the Plugins screen: a link to its own screen beside Deactivate, and links to its
 * documentation and to support in the line under its description.
 */
final class PluginRow
{
    /** The names the two links are kept under in the line's list, for anything that adds links around them. */
    public const DOCUMENTATION = 'tdpq-documentation';
    public const SUPPORT = 'tdpq-support';

    public const DOCUMENTATION_URL = 'https://www.bxprecision.com.au/cad-quote-docs';

    /** @param string $pluginFile The plugin as WordPress names it, such as "cad-quote/cad-quote.php". */
    public function __construct(private readonly string $pluginFile)
    {
    }

    public function register(): void
    {
        add_filter('plugin_action_links_' . $this->pluginFile, static fn (array $links): array => [
            'tdpq-settings' => sprintf('<a href="%s">%s</a>', esc_url(AdminPage::url()), esc_html__('Settings', 'cad-quote-lite')),
            ...$links,
        ]);
        add_filter('plugin_row_meta', [$this, 'addLinks'], 10, 2);
    }

    /**
     * @param array<int|string, string> $links What is already in the line under the plugin's description.
     * @return array<int|string, string>
     */
    public function addLinks(array $links, string $pluginFile): array
    {
        if ($pluginFile !== $this->pluginFile) {
            return $links;
        }
        return $links + [
            self::DOCUMENTATION => self::link(self::DOCUMENTATION_URL, __('Documentation', 'cad-quote-lite')),
            // Support is a tab of the plugin's own screen, with what to send and who to send it to.
            self::SUPPORT => sprintf('<a href="%s">%s</a>', esc_url(AdminPage::url(AdminPage::SUPPORT_TAB)), esc_html__('Support', 'cad-quote-lite')),
        ];
    }

    /** A link that leaves the site, so it opens in a new tab. */
    public static function link(string $url, string $text): string
    {
        return sprintf('<a href="%s" target="_blank" rel="noopener">%s</a>', esc_url($url), esc_html($text));
    }
}
