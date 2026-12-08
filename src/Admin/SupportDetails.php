<?php

declare(strict_types=1);

namespace TDPQ\Admin;

/**
 * What the Support tab shows: where to read about the plugin, who to write to, and the facts about this
 * site that the first reply to any question would otherwise have to ask for.
 *
 * Nothing here is sent anywhere. The shop owner copies it, or opens an email with it written in, and
 * decides what to send.
 */
final class SupportDetails
{
    public const EMAIL = 'brett@bxprecision.com.au';

    /** @return array{email: string, documentation: string, site: list<array{string, string}>} */
    public static function toArray(): array
    {
        $theme = wp_get_theme();
        return [
            'email' => self::EMAIL,
            'documentation' => PluginRow::DOCUMENTATION_URL,
            'site' => [
                [__('Plugin', 'cad-quote-lite'), get_plugin_data(TDPQ_FILE, false, false)['Name'] . ' ' . TDPQ_VERSION],
                [__('WordPress', 'cad-quote-lite'), get_bloginfo('version')],
                [__('WooCommerce', 'cad-quote-lite'), defined('WC_VERSION') ? WC_VERSION : __('not active', 'cad-quote-lite')],
                [__('PHP', 'cad-quote-lite'), PHP_VERSION],
                [__('Theme', 'cad-quote-lite'), $theme->get('Name') . ' ' . $theme->get('Version')],
                [__('Language', 'cad-quote-lite'), get_locale()],
                [__('Site', 'cad-quote-lite'), home_url()],
            ],
        ];
    }
}
