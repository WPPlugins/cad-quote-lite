<?php

declare(strict_types=1);

namespace TDPQ\Machines;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- These are the plugin's own tables, which WordPress has no functions for. They are read fresh each time because a price, a stock level or a machine must never be served stale.

use TDPQ\Infrastructure\Schema;
use TDPQ\Pricing\QuantityDiscounts;
use TDPQ\Service;

/**
 * Stores the shop's machines.
 */
final class MachineRepository
{
    /** @return list<Machine> A service's machines that customers can choose, in the shop's order. */
    public function available(string $service): array
    {
        return array_values(array_filter($this->all(), static fn (Machine $machine): bool => $machine->worksFor($service) && $machine->enabled));
    }

    /** The machine a customer chose, or the service's first when they were not asked. Null when it is not on offer. */
    public function choose(string $service, int $id): ?Machine
    {
        $machines = $this->available($service);
        if ($id === 0) {
            return $machines[0] ?? null;
        }
        foreach ($machines as $machine) {
            if ($machine->id === $id) {
                return $machine;
            }
        }
        return null;
    }

    public function find(int $id): ?Machine
    {
        foreach ($this->all() as $machine) {
            if ($machine->id === $id) {
                return $machine;
            }
        }
        return null;
    }

    /** @return list<Machine> Every machine of every service, enabled or not, in the shop's order. */
    public function all(): array
    {
        global $wpdb;
        $rows = $wpdb->get_results($wpdb->prepare('SELECT * FROM %i ORDER BY sort_order, id', Schema::table('machines')), ARRAY_A);
        // A machine of a service this copy of the plugin does not have is left where it is, unread.
        $known = array_filter($rows, static fn (array $row): bool => Service::isValid($row['service']));
        return array_map([self::class, 'toMachine'], array_values($known));
    }

    /** Whether the shop has any machine for a service, offered to customers or not. */
    public function has(string $service): bool
    {
        foreach ($this->all() as $machine) {
            if ($machine->worksFor($service)) {
                return true;
            }
        }
        return false;
    }

    /** Adds a machine when its id is 0, or replaces the one with that id. Returns its id. */
    public function save(Machine $machine): int
    {
        global $wpdb;
        $values = [
            'service' => $machine->service,
            'also_services' => implode(',', $machine->alsoServices),
            'name' => $machine->name,
            'description' => $machine->description,
            'enabled' => (int) $machine->enabled,
            'size_mm' => wp_json_encode($machine->sizeMm),
            'setup_fee_cents' => $machine->setupFeeCents,
            'minimum_unit_price_cents' => $machine->minimumUnitPriceCents,
            'extra_costs' => wp_json_encode(array_map(static fn (ExtraCost $cost): array => $cost->toArray(), $machine->extraCosts)),
            'material_ids' => $machine->materialIds === null ? null : wp_json_encode($machine->materialIds),
            'printer_preset' => $machine->printerPreset,
            'max_thickness_mm' => $machine->maxThicknessMm,
            'order_fee_cents' => $machine->orderFeeCents,
            'quantity_discounts' => $machine->quantityDiscounts === null ? null : wp_json_encode($machine->quantityDiscounts),
            'min_side_mm' => $machine->minSideMm,
            'round_bed' => (int) $machine->round,
            'infills' => $machine->infills === null ? null : wp_json_encode($machine->infills),
            'default_infill' => $machine->defaultInfill,
            'group_name' => $machine->group,
            'extras' => wp_json_encode($machine->extras),
        ];
        if ($machine->id === 0) {
            $values['sort_order'] = 1 + (int) $wpdb->get_var($wpdb->prepare('SELECT MAX(sort_order) FROM %i', Schema::table('machines')));
            $wpdb->insert(Schema::table('machines'), $values);
            return (int) $wpdb->insert_id;
        }
        $wpdb->update(Schema::table('machines'), $values, ['id' => $machine->id]);
        return $machine->id;
    }

    /** @param list<int> $ids Machine ids in the order they should be shown. */
    public function reorder(array $ids): void
    {
        global $wpdb;
        foreach (array_values($ids) as $position => $id) {
            $wpdb->update(Schema::table('machines'), ['sort_order' => $position], ['id' => $id]);
        }
    }

    public function delete(int $id): void
    {
        global $wpdb;
        $wpdb->delete(Schema::table('machines'), ['id' => $id]);
    }

    /** @param array<string, string|null> $row */
    private static function toMachine(array $row): Machine
    {
        $costs = array_map(
            static fn (array $cost): ExtraCost => new ExtraCost((string) $cost['label'], (int) $cost['cents'], (string) $cost['per']),
            (array) json_decode((string) $row['extra_costs'], true),
        );
        $infills = ($row['infills'] ?? null) === null ? null : array_values(array_map('intval', (array) json_decode($row['infills'], true)));
        $default = ($row['default_infill'] ?? null) === null ? null : (int) $row['default_infill'];
        return new Machine(
            (int) $row['id'],
            (string) $row['service'],
            (string) $row['name'],
            (string) $row['description'],
            (bool) $row['enabled'],
            array_map('floatval', array_pad((array) json_decode((string) $row['size_mm'], true), 3, 0)),
            (int) $row['setup_fee_cents'],
            (int) $row['minimum_unit_price_cents'],
            array_values($costs),
            $row['material_ids'] === null ? null : array_map('intval', (array) json_decode($row['material_ids'], true)),
            (string) $row['printer_preset'],
            (float) $row['max_thickness_mm'],
            $row['order_fee_cents'] === null ? null : (int) $row['order_fee_cents'],
            $row['quantity_discounts'] === null ? null : QuantityDiscounts::fromRows(QuantityDiscounts::toRows((array) json_decode($row['quantity_discounts'], true))),
            array_values(array_filter(explode(',', (string) ($row['also_services'] ?? '')))),
            (float) ($row['min_side_mm'] ?? 0),
            ! empty($row['round_bed']),
            $infills,
            // A starting strength the machine no longer offers is forgotten, not refused.
            $default !== null && ($infills === null || in_array($default, $infills, true)) ? $default : null,
            (string) ($row['group_name'] ?? ''),
            array_filter((array) json_decode((string) ($row['extras'] ?? ''), true), 'is_array'),
        );
    }
}
