<?php

declare(strict_types=1);

namespace TDPQ\Infrastructure;

use TDPQ\Machines\MachineRepository;
use TDPQ\Machines\MachineSetup;
use TDPQ\Module;
use TDPQ\Settings;

/**
 * Creates and upgrades the plugin's database tables.
 */
final class Schema
{
    private const VERSION = '15';
    private const VERSION_OPTION = 'tdpq_schema_version';

    public static function table(string $name): string
    {
        global $wpdb;
        return $wpdb->prefix . 'tdpq_' . $name;
    }

    /** @param list<Module> $modules Each adds its own tables to the base's. */
    public static function install(array $modules): void
    {
        // A module's version is part of what is stored, so adding one to a site creates its tables.
        $version = implode('+', array_filter([self::VERSION, ...array_map(static fn (Module $module): string => $module->schemaVersion(), $modules)]));
        if (get_option(self::VERSION_OPTION) === $version) {
            return;
        }

        global $wpdb;
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $charset = $wpdb->get_charset_collate();

        dbDelta('CREATE TABLE ' . self::table('materials') . " (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            name varchar(100) NOT NULL,
            description text NOT NULL,
            price_cents_per_kg int(10) unsigned NOT NULL,
            filament_preset varchar(191) NOT NULL,
            colours longtext NOT NULL,
            enabled tinyint(1) NOT NULL DEFAULT 1,
            sort_order int(11) NOT NULL DEFAULT 0,
            PRIMARY KEY  (id)
        ) $charset;");

        dbDelta('CREATE TABLE ' . self::table('profiles') . " (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            name varchar(100) NOT NULL,
            detail varchar(100) NOT NULL DEFAULT '',
            process_preset varchar(191) NOT NULL,
            machine_cents_per_hour int(10) unsigned NOT NULL,
            setup_fee_cents int(10) unsigned NOT NULL DEFAULT 0,
            minimum_unit_price_cents int(10) unsigned NOT NULL DEFAULT 0,
            material_surcharge_cents_per_kg int(10) unsigned NOT NULL DEFAULT 0,
            machine_id bigint(20) unsigned NOT NULL DEFAULT 0,
            enabled tinyint(1) NOT NULL DEFAULT 1,
            sort_order int(11) NOT NULL DEFAULT 0,
            PRIMARY KEY  (id)
        ) $charset;");

        // The machines the shop makes things on, for every service. Lists are kept as JSON.
        dbDelta('CREATE TABLE ' . self::table('machines') . " (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            service varchar(10) NOT NULL,
            also_services varchar(60) NOT NULL DEFAULT '',
            name varchar(100) NOT NULL,
            description varchar(255) NOT NULL DEFAULT '',
            enabled tinyint(1) NOT NULL DEFAULT 1,
            size_mm varchar(100) NOT NULL DEFAULT '[0,0,0]',
            setup_fee_cents int(10) unsigned NOT NULL DEFAULT 0,
            minimum_unit_price_cents int(10) unsigned NOT NULL DEFAULT 0,
            extra_costs longtext NOT NULL,
            material_ids longtext DEFAULT NULL,
            printer_preset varchar(191) NOT NULL DEFAULT '',
            max_thickness_mm decimal(6,2) NOT NULL DEFAULT 0,
            order_fee_cents int(10) unsigned DEFAULT NULL,
            quantity_discounts longtext DEFAULT NULL,
            min_side_mm decimal(8,2) NOT NULL DEFAULT 0,
            round_bed tinyint(1) NOT NULL DEFAULT 0,
            infills longtext DEFAULT NULL,
            default_infill smallint(5) unsigned DEFAULT NULL,
            group_name varchar(100) NOT NULL DEFAULT '',
            extras longtext DEFAULT NULL,
            sort_order int(11) NOT NULL DEFAULT 0,
            PRIMARY KEY  (id),
            KEY service (service)
        ) $charset;");

        dbDelta('CREATE TABLE ' . self::table('models') . " (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            token char(32) NOT NULL,
            original_name varchar(255) NOT NULL,
            stored_name varchar(64) NOT NULL,
            size_bytes bigint(20) unsigned NOT NULL,
            service varchar(10) NOT NULL DEFAULT 'print',
            thumbnail mediumtext DEFAULT NULL,
            created_at datetime NOT NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY token (token)
        ) $charset;");

        // Work a customer asked the shop to price by hand. It copies names instead of pointing at
        // catalogue rows, so a request still reads correctly after the catalogue changes.
        dbDelta('CREATE TABLE ' . self::table('requests') . " (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            token char(32) NOT NULL,
            service varchar(10) NOT NULL,
            model_id bigint(20) unsigned NOT NULL,
            model_token char(32) NOT NULL,
            file_name varchar(255) NOT NULL,
            details longtext NOT NULL,
            quantity int(10) unsigned NOT NULL,
            notes text NOT NULL,
            customer_name varchar(100) NOT NULL,
            customer_email varchar(191) NOT NULL,
            status varchar(10) NOT NULL DEFAULT 'new',
            total_cents bigint(20) unsigned NOT NULL DEFAULT 0,
            shop_message text NOT NULL,
            created_at datetime NOT NULL,
            answered_at datetime DEFAULT NULL,
            expires_at datetime DEFAULT NULL,
            order_id bigint(20) unsigned NOT NULL DEFAULT 0,
            estimate_cents bigint(20) unsigned NOT NULL DEFAULT 0,
            thumbnail mediumtext NOT NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY token (token),
            KEY status (status, created_at)
        ) $charset;");

        // Prices customers asked to be emailed, each held until a date. Like a request, it copies names instead of
        // pointing at catalogue rows. The choices are kept as the cart keeps them, so the work can be ordered as quoted.
        dbDelta('CREATE TABLE ' . self::table('saved_quotes') . " (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            token char(32) NOT NULL,
            kind varchar(10) NOT NULL,
            service varchar(10) NOT NULL,
            model_token varchar(32) NOT NULL DEFAULT '',
            file_name varchar(255) NOT NULL,
            choice longtext NOT NULL,
            details longtext NOT NULL,
            files text NOT NULL,
            quantity int(10) unsigned NOT NULL,
            unit_cents bigint(20) unsigned NOT NULL,
            total_cents bigint(20) unsigned NOT NULL,
            thumbnail mediumtext NOT NULL,
            customer_email varchar(191) NOT NULL,
            customer_name varchar(100) NOT NULL DEFAULT '',
            page_url varchar(255) NOT NULL DEFAULT '',
            created_at datetime NOT NULL,
            expires_at datetime NOT NULL,
            order_id bigint(20) unsigned NOT NULL DEFAULT 0,
            reminded_at datetime DEFAULT NULL,
            remind tinyint(1) NOT NULL DEFAULT 1,
            PRIMARY KEY  (id),
            UNIQUE KEY token (token),
            KEY customer_email (customer_email),
            KEY expires_at (expires_at)
        ) $charset;");

        dbDelta('CREATE TABLE ' . self::table('estimates') . " (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            model_id bigint(20) unsigned NOT NULL,
            profile_id bigint(20) unsigned NOT NULL,
            filament_preset varchar(191) NOT NULL,
            infill_percent tinyint(3) unsigned NOT NULL,
            status varchar(10) NOT NULL,
            slicer_job_id char(36) NOT NULL DEFAULT '',
            filament_grams decimal(10,2) NOT NULL DEFAULT 0,
            print_time_seconds int(10) unsigned NOT NULL DEFAULT 0,
            size_x_mm decimal(8,2) NOT NULL DEFAULT 0,
            size_y_mm decimal(8,2) NOT NULL DEFAULT 0,
            size_z_mm decimal(8,2) NOT NULL DEFAULT 0,
            oriented tinyint(1) NOT NULL DEFAULT 0,
            rotation varchar(255) NOT NULL DEFAULT '',
            created_at datetime NOT NULL,
            PRIMARY KEY  (id),
            KEY lookup (model_id, profile_id, infill_percent)
        ) $charset;");

        // One row per uploaded model, kept as history after the model itself is cleaned up, so it copies
        // names instead of pointing at catalogue rows and has no foreign key to the models table.
        dbDelta('CREATE TABLE ' . self::table('quote_log') . " (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            model_id bigint(20) unsigned NOT NULL,
            model_token char(32) NOT NULL,
            created_at datetime NOT NULL,
            updated_at datetime NOT NULL,
            file_name varchar(255) NOT NULL,
            file_extension varchar(10) NOT NULL,
            file_size_bytes bigint(20) unsigned NOT NULL DEFAULT 0,
            material_name varchar(100) NOT NULL DEFAULT '',
            colour_name varchar(100) NOT NULL DEFAULT '',
            quality_name varchar(201) NOT NULL DEFAULT '',
            infill_percent tinyint(3) unsigned NOT NULL DEFAULT 0,
            quantity int(10) unsigned NOT NULL DEFAULT 0,
            filament_grams decimal(10,2) NOT NULL DEFAULT 0,
            print_time_seconds int(10) unsigned NOT NULL DEFAULT 0,
            unit_price_cents bigint(20) unsigned NOT NULL DEFAULT 0,
            stage varchar(10) NOT NULL DEFAULT 'uploaded',
            order_id bigint(20) unsigned NOT NULL DEFAULT 0,
            ordered_quantity int(10) unsigned NOT NULL DEFAULT 0,
            ordered_total_cents bigint(20) unsigned NOT NULL DEFAULT 0,
            failed tinyint(1) NOT NULL DEFAULT 0,
            failure_reason varchar(191) NOT NULL DEFAULT '',
            PRIMARY KEY  (id),
            UNIQUE KEY model_token (model_token),
            KEY created_at (created_at)
        ) $charset;");

        // Modules come first: theirs leave stored machines in a state the machine rules accept.
        foreach ($modules as $module) {
            $module->install();
        }
        (new MachineSetup(new MachineRepository(), new Settings()))->carryOver();

        update_option(self::VERSION_OPTION, $version);
    }
}
