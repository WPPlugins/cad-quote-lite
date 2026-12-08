<?php

declare(strict_types=1);

namespace TDPQ\Stats;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- These are the plugin's own tables, which WordPress has no functions for. They are read fresh each time because a price, a stock level or a machine must never be served stale.

use TDPQ\Infrastructure\Schema;

/**
 * Reads the quote log for the Stats screen. A period covers the models uploaded in it, and everything
 * reported about a model (its quote, its order) is counted against the day it was uploaded,
 * so every figure on the screen describes the same set of models and they always add up.
 */
final class StatsQuery
{
    private const BREAKDOWN_LIMIT = 10;

    /**
     * @return array<int, array{stage: string, models: string, quoted_cents: string, ordered_cents: string, failed: string}>
     *         One entry per stage that models stopped at.
     */
    public function totalsByStage(Period $period): array
    {
        global $wpdb;
        return $wpdb->get_results($wpdb->prepare(
            'SELECT stage, COUNT(*) AS models, SUM(unit_price_cents * quantity) AS quoted_cents,
                    SUM(ordered_total_cents) AS ordered_cents, SUM(failed) AS failed
             FROM %i WHERE created_at >= %s GROUP BY stage',
            Schema::table('quote_log'),
            $period->startUtc(),
        ), ARRAY_A);
    }

    /**
     * Uploads, and how many of them were ordered, per quarter hour of UTC time. Quarter hours are the largest
     * slices that fit inside a calendar day in every timezone, which lets days be built for the shop's own.
     *
     * @return array<int, array{slot: string, uploads: string, orders: string}>
     */
    public function quarterHours(Period $period): array
    {
        global $wpdb;
        return $wpdb->get_results($wpdb->prepare(
            "SELECT CONCAT(DATE_FORMAT(created_at, '%%Y-%%m-%%d %%H:'), LPAD(FLOOR(MINUTE(created_at) / 15) * 15, 2, '0'), ':00') AS slot,
                    COUNT(*) AS uploads, SUM(stage = %s) AS orders
             FROM %i WHERE created_at >= %s GROUP BY slot",
            Stage::ORDERED,
            Schema::table('quote_log'),
            $period->startUtc(),
        ), ARRAY_A);
    }

    /** @return array<int, array{name: string, count: int, orders: int}> Materials that were quoted, most quoted first. */
    public function materials(Period $period): array
    {
        return $this->breakdown($period, 'material_name', true);
    }

    /** @return array<int, array{name: string, count: int, orders: int}> Quality levels that were quoted, most quoted first. */
    public function qualities(Period $period): array
    {
        return $this->breakdown($period, 'quality_name', true);
    }

    /** @return array<int, array{name: string, count: int, orders: int}> File types that were uploaded, most uploaded first. */
    public function fileTypes(Period $period): array
    {
        // Plates made from a template are in the log with no file type, since nothing was uploaded for them.
        return array_values(array_filter($this->breakdown($period, 'file_extension', false), static fn (array $type): bool => $type['name'] !== ''));
    }

    public function countRows(Period $period): int
    {
        global $wpdb;
        return (int) $wpdb->get_var($wpdb->prepare(
            'SELECT COUNT(*) FROM %i WHERE created_at >= %s',
            Schema::table('quote_log'),
            $period->startUtc(),
        ));
    }

    /** @return array<int, array<string, string>> Log rows, newest first. */
    public function rows(Period $period, int $limit, int $offset): array
    {
        global $wpdb;
        return $wpdb->get_results($wpdb->prepare(
            // file_stored says whether the uploaded file is still kept, since old uploads are cleaned up and the log is not.
            'SELECT log.*, models.id IS NOT NULL AS file_stored FROM %i log
             LEFT JOIN %i models ON models.token = log.model_token
             WHERE log.created_at >= %s ORDER BY log.id DESC LIMIT %d OFFSET %d',
            Schema::table('quote_log'),
            Schema::table('models'),
            $period->startUtc(),
            $limit,
            $offset,
        ), ARRAY_A);
    }

    /**
     * Every log row in the period, newest first, read a batch at a time so an export never holds the whole log in memory.
     *
     * @return iterable<array<string, string>>
     */
    public function eachRow(Period $period, int $batchSize = 500): iterable
    {
        global $wpdb;
        $beforeId = PHP_INT_MAX;
        do {
            $batch = $wpdb->get_results($wpdb->prepare(
                'SELECT * FROM %i WHERE created_at >= %s AND id < %d ORDER BY id DESC LIMIT %d',
                Schema::table('quote_log'),
                $period->startUtc(),
                $beforeId,
                $batchSize,
            ), ARRAY_A);
            foreach ($batch as $row) {
                $beforeId = (int) $row['id'];
                yield $row;
            }
        } while (count($batch) === $batchSize);
    }

    /**
     * @param string $column     One of this class's own column names, never request input.
     * @param bool   $quotedOnly Leave out models that never got a quote, which have no material or quality.
     * @return array<int, array{name: string, count: int, orders: int}>
     */
    private function breakdown(Period $period, string $column, bool $quotedOnly): array
    {
        global $wpdb;
        $rows = $wpdb->get_results($wpdb->prepare(
            'SELECT %i AS name, COUNT(*) AS count, SUM(stage = %s) AS orders
             FROM %i WHERE created_at >= %s AND stage <> %s
             GROUP BY name ORDER BY count DESC, name ASC LIMIT %d',
            $column,
            Stage::ORDERED,
            Schema::table('quote_log'),
            $period->startUtc(),
            $quotedOnly ? Stage::UPLOADED : '',
            self::BREAKDOWN_LIMIT,
        ), ARRAY_A);

        return array_map(
            static fn (array $row): array => ['name' => $row['name'], 'count' => (int) $row['count'], 'orders' => (int) $row['orders']],
            $rows,
        );
    }
}
