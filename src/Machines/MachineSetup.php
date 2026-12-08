<?php

declare(strict_types=1);

namespace TDPQ\Machines;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- These are the plugin's own tables, which WordPress has no functions for. They are read fresh each time because a price, a stock level or a machine must never be served stale.

use TDPQ\Infrastructure\Schema;
use TDPQ\Service;
use TDPQ\Settings;

/**
 * Gives a shop that was set up before machines existed the printer it was already using, so nothing
 * changes for its customers. A new shop adds its own machines from the setup checklist.
 */
final class MachineSetup
{
    public function __construct(
        private readonly MachineRepository $machines,
        private readonly Settings $settings,
    ) {
    }

    public function carryOver(): void
    {
        $printer = $this->settings->earlierPrinterPreset();
        if ($printer !== '' && ! $this->machines->has(Service::PRINT)) {
            $name = trim(substr($printer, (int) strpos($printer, '/') + 1)) ?: __('3D printer', 'cad-quote-lite');
            $this->machines->save(new Machine(0, Service::PRINT, $name, sizeMm: $this->settings->earlierBedMm(), printerPreset: $printer));
        }
        // Quality levels made before machines existed all belong to that one printer.
        $first = $this->machines->available(Service::PRINT)[0] ?? null;
        if ($first !== null) {
            global $wpdb;
            $wpdb->update(Schema::table('profiles'), ['machine_id' => $first->id], ['machine_id' => 0]);
        }
    }
}
