<?php

declare(strict_types=1);

namespace TDPQ\Lite;

use TDPQ\Admin\PluginRow;
use TDPQ\Base;
use TDPQ\Module;

/**
 * Tells the owner of a shop running the free edition that there is a full version, with one link on the
 * plugin's row of the Plugins screen. The plugin's own screen says so in one line, on its General tab.
 * It adds no service, no screen, no menu entry and no notice.
 */
final class FullVersion implements Module
{
    private const URL = 'https://www.bxprecision.com.au/cad-quote';

    public function addServices(): void
    {
    }

    public function schemaVersion(): string
    {
        return '';
    }

    public function install(): void
    {
    }

    public function start(Base $base): void
    {
        // Last beside the row's other links, after the one to the plugin's own screen that every copy has.
        add_filter('plugin_action_links_' . plugin_basename(TDPQ_FILE), static fn (array $links): array => [
            ...$links,
            'tdpq-full-version' => PluginRow::link(self::URL, __('Full version', 'cad-quote-lite')),
        ], 11);
    }
}
