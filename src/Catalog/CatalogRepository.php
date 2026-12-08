<?php

declare(strict_types=1);

namespace TDPQ\Catalog;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- These are the plugin's own tables, which WordPress has no functions for. They are read fresh each time because a price, a stock level or a machine must never be served stale.

use TDPQ\Infrastructure\Schema;

/**
 * Stores the materials and print profiles a shop has set up.
 */
final class CatalogRepository
{
    /** @return array<int, Material> Orderable materials keyed by id, in display order. */
    public function orderableMaterials(): array
    {
        $materials = [];
        foreach ($this->materialRows() as $row) {
            $material = self::toMaterial($row);
            if ($material->isOrderable()) {
                $materials[(int) $row['id']] = $material;
            }
        }
        return $materials;
    }

    public function findOrderableMaterial(int $id): ?Material
    {
        return $this->orderableMaterials()[$id] ?? null;
    }

    /** @return list<PrintProfile> Enabled profiles in display order. */
    public function profiles(): array
    {
        $enabled = array_filter($this->profileRows(), static fn (array $row): bool => (bool) $row['enabled']);
        return array_map([self::class, 'toProfile'], array_values($enabled));
    }

    public function findProfile(int $id): ?PrintProfile
    {
        foreach ($this->profiles() as $profile) {
            if ($profile->id === $id) {
                return $profile;
            }
        }
        return null;
    }

    /** @return list<int> The ids of every quality level set up for a machine, enabled or not. */
    public function profileIdsFor(int $machineId): array
    {
        $rows = array_filter($this->profileRows(), static fn (array $row): bool => (int) $row['machine_id'] === $machineId);
        return array_map(static fn (array $row): int => (int) $row['id'], array_values($rows));
    }

    /** @return list<array<string, mixed>> Every material, enabled or not, as the admin screen edits it. */
    public function materialsForAdmin(): array
    {
        return array_map(static function (array $row): array {
            $material = self::toMaterial($row);
            return [
                'id' => (int) $row['id'],
                'name' => $material->name,
                'description' => $material->description,
                'priceCentsPerKg' => $material->priceCentsPerKg,
                'filamentPreset' => $material->filamentPreset,
                'enabled' => $material->enabled,
                'colours' => array_map(
                    static fn (Colour $colour): array => ['name' => $colour->name, 'hex' => $colour->hex, 'inStock' => $colour->inStock],
                    $material->colours,
                ),
            ];
        }, $this->materialRows());
    }

    /** @return list<array<string, mixed>> Every profile, enabled or not, as the admin screen edits it. */
    public function profilesForAdmin(): array
    {
        return array_map(static fn (array $row): array => [
            'id' => (int) $row['id'],
            'name' => $row['name'],
            'detail' => $row['detail'],
            'processPreset' => $row['process_preset'],
            'machineCentsPerHour' => (int) $row['machine_cents_per_hour'],
            'setupFeeCents' => (int) $row['setup_fee_cents'],
            'minimumUnitPriceCents' => (int) $row['minimum_unit_price_cents'],
            'materialSurchargeCentsPerKg' => (int) $row['material_surcharge_cents_per_kg'],
            'machineId' => (int) $row['machine_id'],
            'enabled' => (bool) $row['enabled'],
        ], $this->profileRows());
    }

    /** Adds a material, or replaces the one with the given id. */
    public function saveMaterial(?int $id, Material $material): void
    {
        $this->save('materials', $id, [
            'name' => $material->name,
            'description' => $material->description,
            'price_cents_per_kg' => $material->priceCentsPerKg,
            'filament_preset' => $material->filamentPreset,
            'colours' => wp_json_encode(array_map(
                static fn (Colour $colour): array => ['name' => $colour->name, 'hex' => $colour->hex, 'inStock' => $colour->inStock],
                $material->colours,
            )),
            'enabled' => (int) $material->enabled,
        ]);
    }

    /** Adds a profile, or replaces the one with the given id. The id on the profile itself is ignored. */
    public function saveProfile(?int $id, PrintProfile $profile, bool $enabled): void
    {
        $this->save('profiles', $id, [
            'name' => $profile->name,
            'detail' => $profile->detail,
            'process_preset' => $profile->processPreset,
            'machine_cents_per_hour' => $profile->machineCentsPerHour,
            'setup_fee_cents' => $profile->setupFeeCents,
            'minimum_unit_price_cents' => $profile->minimumUnitPriceCents,
            'material_surcharge_cents_per_kg' => $profile->materialSurchargeCentsPerKg,
            'machine_id' => $profile->machineId,
            'enabled' => (int) $enabled,
        ]);
    }

    /** @param list<int> $ids Material ids in the order they should be shown. */
    public function reorderMaterials(array $ids): void
    {
        $this->reorder('materials', $ids);
    }

    /** @param list<int> $ids Profile ids in the order they should be shown. */
    public function reorderProfiles(array $ids): void
    {
        $this->reorder('profiles', $ids);
    }

    public function deleteMaterial(int $id): void
    {
        global $wpdb;
        $wpdb->delete(Schema::table('materials'), ['id' => $id]);
    }

    public function deleteProfile(int $id): void
    {
        global $wpdb;
        $wpdb->delete(Schema::table('profiles'), ['id' => $id]);
    }

    /** @param list<int> $ids */
    private function reorder(string $table, array $ids): void
    {
        global $wpdb;
        foreach (array_values($ids) as $position => $id) {
            $wpdb->update(Schema::table($table), ['sort_order' => $position], ['id' => (int) $id]);
        }
    }

    /** @param array<string, mixed> $values */
    private function save(string $table, ?int $id, array $values): void
    {
        global $wpdb;
        if ($id === null) {
            $next = (int) $wpdb->get_var($wpdb->prepare('SELECT COALESCE(MAX(sort_order), -1) + 1 FROM %i', Schema::table($table)));
            $wpdb->insert(Schema::table($table), $values + ['sort_order' => $next]);
        } else {
            $wpdb->update(Schema::table($table), $values, ['id' => $id]);
        }
    }

    /** @return list<array<string, string>> */
    private function materialRows(): array
    {
        global $wpdb;
        return $wpdb->get_results($wpdb->prepare('SELECT * FROM %i ORDER BY sort_order, id', Schema::table('materials')), ARRAY_A);
    }

    /** @return list<array<string, string>> */
    private function profileRows(): array
    {
        global $wpdb;
        return $wpdb->get_results($wpdb->prepare('SELECT * FROM %i ORDER BY sort_order, id', Schema::table('profiles')), ARRAY_A);
    }

    /** @param array<string, string> $row */
    private static function toMaterial(array $row): Material
    {
        $colours = array_map(
            static fn (array $colour): Colour => new Colour($colour['name'], $colour['hex'], (bool) ($colour['inStock'] ?? true)),
            json_decode($row['colours'], true) ?: [],
        );

        return new Material(
            $row['name'],
            (int) $row['price_cents_per_kg'],
            $row['filament_preset'],
            $colours,
            $row['description'],
            (bool) $row['enabled'],
        );
    }

    /** @param array<string, string> $row */
    private static function toProfile(array $row): PrintProfile
    {
        return new PrintProfile(
            (int) $row['id'],
            $row['name'],
            $row['detail'],
            $row['process_preset'],
            (int) $row['machine_cents_per_hour'],
            (int) $row['setup_fee_cents'],
            (int) $row['minimum_unit_price_cents'],
            (int) $row['material_surcharge_cents_per_kg'],
            (int) $row['machine_id'],
        );
    }
}
