<?php

declare(strict_types=1);

namespace TDPQ\Stats;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- These are the plugin's own tables, which WordPress has no functions for. They are read fresh each time because a price, a stock level or a machine must never be served stale.

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- These messages are sent as JSON and shown as text by the script, never written into HTML, so escaping them here would show the escapes.

use RuntimeException;
use Throwable;
use TDPQ\Infrastructure\Schema;
use TDPQ\Pricing\PriceBreakdown;
use TDPQ\Quote\Quote;
use TDPQ\Quote\Selection;
use TDPQ\Quote\UploadedModel;

/**
 * Keeps one row per uploaded model, recording how far it got towards an order. This is what the Stats screen reads.
 *
 * Rows hold names rather than catalogue ids and are keyed by the model's token rather than joined to its file,
 * so the history stays readable after materials are renamed and after old uploads are cleaned up.
 * Nothing about the visitor is stored: no IP address, no cookie, no user id.
 *
 * Every method is safe to call from the quote and checkout paths: a failure here is written to the
 * error log and never reaches the customer.
 */
final class QuoteLog
{
    private const REASON_LENGTH = 191;

    public function uploaded(UploadedModel $model): void
    {
        $this->safely(fn () => $this->insertIfMissing($model));
    }

    /** A price was shown. Call for every ready quote: the row follows the customer's latest choices. */
    public function quoted(Selection $selection, Quote $quote): void
    {
        $this->safely(fn () => $this->recordChoices(Stage::QUOTED, $selection, $quote));
    }

    public function carted(Selection $selection, Quote $quote): void
    {
        $this->safely(fn () => $this->recordChoices(Stage::CARTED, $selection, $quote));
    }

    /**
     * A price for work that is not a print was shown, or put in the cart: `$stage` says which.
     * `$detail` is kept where a print keeps its quality level, such as a thickness, and `$seconds` where a print
     * keeps its print time: the estimated time on the machine for one, or 0 when there is none.
     */
    public function priced(string $stage, UploadedModel $model, string $materialName, string $detail, PriceBreakdown $price, int $seconds = 0): void
    {
        $this->safely(fn () => $this->recordPrice($stage, $model, $materialName, $detail, $price, $seconds));
    }

    /** No price could be produced. Only models that have never had a quote are marked, so one bad option cannot undo a good quote. */
    public function failed(UploadedModel $model, string $reason): void
    {
        $this->safely(function () use ($model, $reason): void {
            global $wpdb;
            $this->insertIfMissing($model);
            $this->run($wpdb->prepare(
                'UPDATE %i SET failed = 1, failure_reason = %s, updated_at = %s WHERE model_token = %s AND stage = %s',
                Schema::table('quote_log'),
                mb_substr($reason, 0, self::REASON_LENGTH),
                current_time('mysql', true),
                $model->token,
                Stage::UPLOADED,
            ));
        });
    }

    /**
     * The model was bought. The quantity and total are what the order line actually holds, kept apart from
     * the quoted quantity and price because a customer can change the quantity in the cart after quoting.
     * Recording the same order twice changes nothing; a later order for the same model adds to both.
     *
     * Work the shop priced by hand was never quoted on the spot, so its row has no quoted quantity or price. What was
     * ordered stands in for them, or the Stats screen would show a paid job as none of a part at $0.00.
     */
    public function ordered(string $modelToken, int $orderId, int $quantity, int $lineTotalCents): void
    {
        $this->safely(function () use ($modelToken, $orderId, $quantity, $lineTotalCents): void {
            global $wpdb;
            // MySQL assigns left to right, so the sums are worked out while order_id still holds the previous order.
            $this->run($wpdb->prepare(
                'UPDATE %i SET
                    unit_price_cents = IF(quantity = 0, %d, unit_price_cents),
                    quantity = IF(quantity = 0, %d, quantity),
                    ordered_quantity = IF(order_id = %d, %d, ordered_quantity + %d),
                    ordered_total_cents = IF(order_id = %d, %d, ordered_total_cents + %d),
                    order_id = %d, stage = %s, failed = 0, failure_reason = %s, updated_at = %s
                 WHERE model_token = %s',
                Schema::table('quote_log'),
                (int) round($lineTotalCents / max(1, $quantity)),
                $quantity,
                $orderId,
                $quantity,
                $quantity,
                $orderId,
                $lineTotalCents,
                $lineTotalCents,
                $orderId,
                Stage::ORDERED,
                '',
                current_time('mysql', true),
                $modelToken,
            ));
        });
    }

    /** The version of recordChoices() for work that is not a print: the same stage rules, with fewer columns. */
    private function recordPrice(string $stage, UploadedModel $model, string $materialName, string $detail, PriceBreakdown $price, int $seconds): void
    {
        global $wpdb;
        $this->insertIfMissing($model);

        // The stages in order, as a list of placeholders: a row only moves up to a stage it has not passed.
        $stages = implode(', ', array_fill(0, count(Stage::ORDER), '%s'));
        // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- $stages holds placeholders only, one per value passed.
        $this->run($wpdb->prepare(
            "UPDATE %i SET
                material_name = %s, quality_name = %s, quantity = %d, print_time_seconds = %d, unit_price_cents = %d,
                stage = %s, failed = 0, failure_reason = %s, updated_at = %s
             WHERE model_token = %s AND FIELD(stage, $stages) <= FIELD(%s, $stages)",
            Schema::table('quote_log'),
            $materialName,
            $detail,
            $price->quantity,
            $seconds,
            $price->unitPriceCents,
            $stage,
            '',
            current_time('mysql', true),
            // The row's token, then the stages to find its own in, then the new stage and the stages to find that in.
            ...[$model->token, ...Stage::ORDER, $stage, ...Stage::ORDER],
        ));
        // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
    }

    /**
     * Stores the choices and price behind a quote, and moves the row up to the given stage.
     * A row that has already gone further is left alone, which is what stops a stage moving backwards
     * and keeps an ordered row showing what was ordered rather than what was looked at afterwards.
     */
    private function recordChoices(string $stage, Selection $selection, Quote $quote): void
    {
        if ($quote->price === null || $quote->estimate->slice === null) {
            return;
        }
        global $wpdb;
        $this->insertIfMissing($selection->model);

        // The stages in order, as a list of placeholders: a row only moves up to a stage it has not passed.
        $stages = implode(', ', array_fill(0, count(Stage::ORDER), '%s'));
        // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- $stages holds placeholders only, one per value passed.
        $this->run($wpdb->prepare(
            "UPDATE %i SET
                material_name = %s, colour_name = %s, quality_name = %s, infill_percent = %d, quantity = %d,
                filament_grams = %f, print_time_seconds = %d, unit_price_cents = %d,
                stage = %s, failed = 0, failure_reason = %s, updated_at = %s
             WHERE model_token = %s AND FIELD(stage, $stages) <= FIELD(%s, $stages)",
            Schema::table('quote_log'),
            $selection->material->name,
            $selection->colour->name,
            trim($selection->profile->name . ' ' . $selection->profile->detail),
            $selection->infillPercent,
            $quote->price->quantity,
            $quote->estimate->slice->filamentGrams,
            $quote->estimate->slice->printTimeSeconds,
            $quote->price->unitPriceCents,
            $stage,
            '',
            current_time('mysql', true),
            // The row's token, then the stages to find its own in, then the new stage and the stages to find that in.
            ...[$selection->model->token, ...Stage::ORDER, $stage, ...Stage::ORDER],
        ));
        // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
    }

    /**
     * Models uploaded before the log existed get their row the first time something happens to them.
     * The existence check keeps the common case, where the row is there, from using up an id on every quote;
     * IGNORE covers two requests for a new model arriving together.
     */
    private function insertIfMissing(UploadedModel $model): void
    {
        global $wpdb;
        $table = Schema::table('quote_log');
        $now = current_time('mysql', true);
        $this->run($wpdb->prepare(
            'INSERT IGNORE INTO %i
                (model_id, model_token, created_at, updated_at, file_name, file_extension, file_size_bytes, stage)
             SELECT %d, %s, %s, %s, %s, %s, %d, %s FROM DUAL
             WHERE NOT EXISTS (SELECT 1 FROM %i WHERE model_token = %s)',
            $table,
            $model->id,
            $model->token,
            $now,
            $now,
            $model->originalName,
            $model->extension(),
            is_file($model->path) ? (int) filesize($model->path) : 0,
            Stage::UPLOADED,
            $table,
            $model->token,
        ));
    }

    /** @param string $sql A statement already made safe by wpdb::prepare(). */
    private function run(string $sql): void
    {
        global $wpdb;
        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Every caller passes what wpdb::prepare() returned.
        if ($wpdb->query($sql) === false) {
            throw new RuntimeException($wpdb->last_error);
        }
    }

    /** @param callable(): void $record */
    private function safely(callable $record): void
    {
        try {
            $record();
        } catch (Throwable $problem) {
            wc_get_logger()->error('Could not update the quote log: ' . $problem->getMessage(), ['source' => 'cad-quote']);
        }
    }
}
