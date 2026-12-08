<?php

declare(strict_types=1);

namespace TDPQ\Quote;

use TDPQ\Catalog\CatalogRepository;
use TDPQ\Machines\MachineRepository;
use TDPQ\Service;
use TDPQ\Settings;

/**
 * Turns the ids a browser sent into a checked selection, or nothing when any part of it
 * is not something the shop currently sells.
 */
final class SelectionResolver
{
    public function __construct(
        private readonly ModelStore $models,
        private readonly CatalogRepository $catalog,
        private readonly Settings $settings,
        private readonly MachineRepository $machines,
    ) {
    }

    /** @param array{model?: mixed, machine?: mixed, material?: mixed, colour?: mixed, profile?: mixed, infill?: mixed, turnaround?: mixed} $choice */
    public function resolve(array $choice): ?Selection
    {
        // A service that is off, or still being tested by the shop, takes no work from anyone else.
        if (! $this->settings->offers(Service::PRINT)) {
            return null;
        }
        $model = $this->models->find((string) ($choice['model'] ?? ''));
        // A shop with one printer never asks which, so no machine in the choice means its first.
        $machine = $this->machines->choose(Service::PRINT, (int) ($choice['machine'] ?? 0));
        $materialId = (int) ($choice['material'] ?? 0);
        $material = $this->catalog->findOrderableMaterial($materialId);
        $profile = $this->catalog->findProfile((int) ($choice['profile'] ?? 0));
        $colour = $material?->findColour((string) ($choice['colour'] ?? ''));
        $infill = (int) ($choice['infill'] ?? -1);
        // A shop that offers turnarounds starts every part on its first, so none in the choice means that one.
        $turnarounds = $this->settings->turnarounds();
        $turnaroundId = (string) ($choice['turnaround'] ?? '');

        if ($model === null || $model->service !== Service::PRINT || $machine === null || $material === null || $profile === null
            || $colour === null || ! $colour->inStock || ! $this->settings->allowsInfill($infill) || ! $machine->offersInfill($infill)
            // A quality level is set up for one printer, and a printer may only take some materials.
            || $profile->machineId !== $machine->id || ! $machine->takesMaterial($materialId)
            || ! $turnarounds->offers($turnaroundId)) {
            return null;
        }
        return new Selection($model, $materialId, $material, $colour, $profile, $infill, $machine, $turnarounds->choose($turnaroundId));
    }
}
