<?php
/**
 * Runs when the plugin is deleted from the Plugins screen.
 *
 * Nothing is removed unless the shop ticked "Delete all data when the plugin is deleted" in settings,
 * so reinstalling or switching versions never loses a catalogue or the files behind existing orders.
 */

declare(strict_types=1);

if (! defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

/** Removes the plugin's tables, settings and stored uploads, when the shop asked for that. */
function tdpq_delete_everything(): void
{
    $settings = get_option('tdpq_settings', []);
    if (empty($settings['delete_data_on_uninstall'])) {
        return;
    }

    global $wpdb;
    // phpcs:disable WordPress.DB.DirectDatabaseQuery -- Removing the plugin's own tables and options is what the shop asked for, once, with nothing to cache.
    foreach ($wpdb->get_col($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($wpdb->prefix . 'tdpq_') . '%')) as $table) {
        $wpdb->query($wpdb->prepare('DROP TABLE IF EXISTS %i', $table));
    }
    $wpdb->query($wpdb->prepare('DELETE FROM %i WHERE option_name LIKE %s OR option_name LIKE %s', $wpdb->options, 'tdpq\_%', '\_transient%\_tdpq\_%'));
    // phpcs:enable WordPress.DB.DirectDatabaseQuery
    wp_clear_scheduled_hook('tdpq_cleanup');
    wp_clear_scheduled_hook('tdpq_quote_reminders');

    // The folder of uploads goes with everything in it.
    require_once ABSPATH . 'wp-admin/includes/file.php';
    global $wp_filesystem;
    if (WP_Filesystem()) {
        $wp_filesystem->rmdir(wp_upload_dir()['basedir'] . '/tdpq-models', true);
    }
}

tdpq_delete_everything();
