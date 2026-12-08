<?php

declare(strict_types=1);

namespace TDPQ\Quote;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- These are the plugin's own tables, which WordPress has no functions for. They are read fresh each time because a price, a stock level or a machine must never be served stale.

use TDPQ\Catalog\Material;
use TDPQ\Catalog\PrintProfile;
use TDPQ\Infrastructure\Schema;
use TDPQ\Machines\Machine;
use TDPQ\Pricing\SliceEstimate;
use TDPQ\Settings;
use TDPQ\Slicer\SliceJob;
use TDPQ\Slicer\SlicerClient;
use TDPQ\Slicer\SlicerJobNotFound;

/**
 * Gets a print estimate for a model, slicing it once per combination of options and remembering the answer.
 *
 * Slicing takes seconds to minutes, so the first call starts a job and returns "pending";
 * calling again checks on it. Colour and quantity do not affect the estimate, so they are not part of it.
 * Whether the part is turned the way up that needs least support does, so an estimate is kept for each.
 */
final class EstimateService
{
    public function __construct(
        private readonly SlicerClient $slicer,
        private readonly Settings $settings,
    ) {
    }

    /**
     * @param Machine $machine The printer the quality level is set up for, which the slicer works out print time for.
     * @param bool $start Whether to start slicing where nothing has been sliced yet. False only looks,
     *                    for a customer who is still choosing and may never want this combination.
     */
    public function estimate(UploadedModel $model, PrintProfile $profile, Material $material, int $infillPercent, Machine $machine, bool $start = true): Estimate
    {
        global $wpdb;
        $table = Schema::table('estimates');
        $orient = $this->settings->orientParts();
        $row = $wpdb->get_row($wpdb->prepare(
            'SELECT * FROM %i WHERE model_id = %d AND profile_id = %d AND infill_percent = %d AND filament_preset = %s AND oriented = %d',
            $table,
            $model->id,
            $profile->id,
            $infillPercent,
            $material->filamentPreset,
            (int) $orient,
        ), ARRAY_A);

        if ($row === null) {
            if (! $start) {
                return new Estimate(Estimate::PENDING);
            }
            $wpdb->insert($table, [
                'model_id' => $model->id,
                'profile_id' => $profile->id,
                'filament_preset' => $material->filamentPreset,
                'infill_percent' => $infillPercent,
                'oriented' => (int) $orient,
                'status' => Estimate::PENDING,
                'slicer_job_id' => $this->submit($model, $profile, $material, $infillPercent, $machine),
                'created_at' => current_time('mysql', true),
            ]);
            return new Estimate(Estimate::PENDING);
        }

        if ($row['status'] === Estimate::READY) {
            return new Estimate(
                Estimate::READY,
                new SliceEstimate((float) $row['filament_grams'], (int) $row['print_time_seconds']),
                '',
                [(float) $row['size_x_mm'], (float) $row['size_y_mm'], (float) $row['size_z_mm']],
                SliceJob::rotation(json_decode((string) $row['rotation'], true)),
            );
        }
        try {
            $job = $this->slicer->fetch($row['slicer_job_id']);
        } catch (SlicerJobNotFound) {
            $jobId = $this->submit($model, $profile, $material, $infillPercent, $machine);
            $wpdb->update($table, ['slicer_job_id' => $jobId], ['id' => $row['id']]);
            return new Estimate(Estimate::PENDING);
        }

        if ($job->isPending()) {
            return new Estimate(Estimate::PENDING);
        }
        if ($job->estimate === null) {
            // Failures are not remembered, so a fixed setting or a recovered service is picked up on the next try.
            $wpdb->delete($table, ['id' => $row['id']]);
            wc_get_logger()->error(
                sprintf('Slicing failed for model %d (%s, %s): %s', $model->id, $profile->processPreset, $material->filamentPreset, $job->error),
                ['source' => 'cad-quote'],
            );
            return new Estimate(Estimate::FAILED, null, self::customerMessage((string) $job->error));
        }

        $wpdb->update($table, [
            'status' => Estimate::READY,
            'filament_grams' => $job->estimate->filamentGrams,
            'print_time_seconds' => $job->estimate->printTimeSeconds,
            'size_x_mm' => $job->sizeMm[0],
            'size_y_mm' => $job->sizeMm[1],
            'size_z_mm' => $job->sizeMm[2],
            'rotation' => $job->rotation === null ? '' : (string) wp_json_encode($job->rotation),
        ], ['id' => $row['id']]);
        return new Estimate(Estimate::READY, $job->estimate, '', $job->sizeMm, $job->rotation);
    }

    private function submit(UploadedModel $model, PrintProfile $profile, Material $material, int $infillPercent, Machine $machine): string
    {
        return $this->slicer->submit($model->path, $model->extension(), [
            'machine' => $machine->printerPreset,
            'process' => $profile->processPreset,
            'filament' => $material->filamentPreset,
            // Supports are always allowed: the slicer only adds them where the part needs them.
            'overrides' => ['infillPercent' => $infillPercent, 'supports' => true],
            // A service from before parts were turned ignores this, and slices the part as drawn.
            'orient' => $this->settings->orientParts(),
        ]);
    }

    /** Turns the slicer's wording into something a customer can act on. */
    private static function customerMessage(string $slicerError): string
    {
        if (str_contains($slicerError, 'no object fully inside')) {
            return __('This model is too big for the printer. Try a smaller size.', 'cad-quote-lite');
        }
        return __("We couldn't prepare this model for printing. The file may be damaged, so try exporting it again.", 'cad-quote-lite');
    }
}
