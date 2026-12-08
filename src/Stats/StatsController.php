<?php

declare(strict_types=1);

namespace TDPQ\Stats;

use Automattic\WooCommerce\Utilities\OrderUtil;
use DateTimeImmutable;
use TDPQ\Admin\AdminController;
use TDPQ\Infrastructure\ShopTime;
use TDPQ\Jobs\JobCards;
use TDPQ\Rest\QuoteController;
use TDPQ\WooCommerce\OrderFiles;
use WP_REST_Request;
use WP_REST_Response;

/**
 * The API behind the Stats tab. Every route needs the WooCommerce shop manager capability.
 *
 *   GET /tdpq/v1/admin/stats/summary   the funnel, totals, per-day chart and breakdowns for a period
 *   GET /tdpq/v1/admin/stats/quotes    a page of the period's log rows, newest first
 *   GET /tdpq/v1/admin/stats/export    the period's log rows as a CSV download
 *
 * All three take days = 7, 30, 90 or 365.
 */
final class StatsController
{
    private const PER_PAGE = 20;
    private const MAX_PER_PAGE = 100;

    public function __construct(private readonly StatsQuery $query)
    {
    }

    public function register(): void
    {
        $days = ['type' => 'integer', 'enum' => Period::LENGTHS, 'default' => Period::DEFAULT_LENGTH];
        $route = function (string $path, string $handler, array $args = []) use ($days): void {
            register_rest_route(QuoteController::NAMESPACE, '/admin/stats' . $path, [
                'methods' => 'GET',
                'callback' => [$this, $handler],
                'permission_callback' => static fn (): bool => current_user_can(AdminController::CAPABILITY),
                'args' => ['days' => $days, ...$args],
            ]);
        };
        $route('/summary', 'summary');
        $route('/quotes', 'quotes', [
            'page' => ['type' => 'integer', 'minimum' => 1, 'default' => 1],
            'per_page' => ['type' => 'integer', 'minimum' => 1, 'maximum' => self::MAX_PER_PAGE, 'default' => self::PER_PAGE],
        ]);
        $route('/export', 'export');
    }

    public function summary(WP_REST_Request $request): WP_REST_Response
    {
        $period = self::period($request);

        $stoppedAt = [];
        $quotedCents = $orderedCents = $failed = 0;
        foreach ($this->query->totalsByStage($period) as $row) {
            $stoppedAt[$row['stage']] = (int) $row['models'];
            $quotedCents += (int) $row['quoted_cents'];
            $orderedCents += (int) $row['ordered_cents'];
            $failed += (int) $row['failed'];
        }
        $funnel = new Funnel($stoppedAt);
        $orders = $funnel->reached[Stage::ORDERED];

        return new WP_REST_Response([
            'days' => $period->days,
            'funnel' => $funnel->reached,
            'rates' => $funnel->rates(),
            'quotedValueCents' => $quotedCents,
            'revenueCents' => $orderedCents,
            'averageOrderedCents' => $orders > 0 ? (int) round($orderedCents / $orders) : null,
            'failed' => $failed,
            'series' => DailySeries::fill($period, $this->query->quarterHours($period)),
            'materials' => $this->query->materials($period),
            'qualities' => $this->query->qualities($period),
            'fileTypes' => $this->query->fileTypes($period),
        ]);
    }

    public function quotes(WP_REST_Request $request): WP_REST_Response
    {
        $period = self::period($request);
        $perPage = (int) $request['per_page'];
        $page = (int) $request['page'];
        $total = $this->query->countRows($period);

        return new WP_REST_Response([
            'page' => $page,
            'pages' => max(1, (int) ceil($total / $perPage)),
            'total' => $total,
            'rows' => array_map([self::class, 'present'], $this->query->rows($period, $perPage, ($page - 1) * $perPage)),
        ]);
    }

    /** Writes the CSV straight to the browser a row at a time, then ends the request so REST adds nothing after it. */
    public function export(WP_REST_Request $request): void
    {
        $period = self::period($request);
        if (! headers_sent()) {
            nocache_headers();
            header('Content-Type: text/csv; charset=utf-8');
            header(sprintf('Content-Disposition: attachment; filename="cad-quotes-%d-days-%s.csv"', $period->days, wp_date('Y-m-d')));
            header('X-Content-Type-Options: nosniff');
        }

        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Not a file: the response itself, which fputcsv() needs as a stream.
        $output = fopen('php://output', 'w');
        $write = static fn (array $cells) => fputcsv($output, CsvCell::escapeRow($cells), ',', '"', '');
        $write([
            __('Uploaded', 'cad-quote-lite'),
            __('File', 'cad-quote-lite'),
            __('File type', 'cad-quote-lite'),
            __('File size (bytes)', 'cad-quote-lite'),
            __('Material', 'cad-quote-lite'),
            __('Colour', 'cad-quote-lite'),
            __('Quality, thickness or size', 'cad-quote-lite'),
            __('Infill (%)', 'cad-quote-lite'),
            __('Quoted quantity', 'cad-quote-lite'),
            __('Filament per part (g)', 'cad-quote-lite'),
            __('Print time per part (s)', 'cad-quote-lite'),
            __('Quoted unit price', 'cad-quote-lite'),
            __('Stage', 'cad-quote-lite'),
            __('Order', 'cad-quote-lite'),
            __('Ordered quantity', 'cad-quote-lite'),
            __('Order line total', 'cad-quote-lite'),
            __('Quote failed', 'cad-quote-lite'),
            __('Failure reason', 'cad-quote-lite'),
        ]);
        foreach ($this->query->eachRow($period) as $row) {
            $quoted = $row['stage'] !== Stage::UPLOADED;
            $ordered = $row['stage'] === Stage::ORDERED;
            $write([
                ShopTime::format($row['created_at'], 'Y-m-d H:i'),
                $row['file_name'],
                $row['file_extension'],
                (int) $row['file_size_bytes'],
                $row['material_name'],
                $row['colour_name'],
                $row['quality_name'],
                $quoted ? (int) $row['infill_percent'] : '',
                $quoted ? (int) $row['quantity'] : '',
                $quoted ? (float) $row['filament_grams'] : '',
                $quoted ? (int) $row['print_time_seconds'] : '',
                $quoted ? self::decimal((int) $row['unit_price_cents']) : '',
                $row['stage'],
                $ordered ? (int) $row['order_id'] : '',
                $ordered ? (int) $row['ordered_quantity'] : '',
                $ordered ? self::decimal((int) $row['ordered_total_cents']) : '',
                $row['failed'] === '1' ? __('Yes', 'cad-quote-lite') : '',
                $row['failure_reason'],
            ]);
        }
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Closes the response stream opened above.
        fclose($output);
        exit;
    }

    /** The route's schema has already limited days to the allowed lengths. */
    private static function period(WP_REST_Request $request): Period
    {
        return new Period((int) $request['days'], new DateTimeImmutable('now'), wp_timezone());
    }

    /**
     * @param array<string, string> $row
     * @return array<string, mixed>
     */
    private static function present(array $row): array
    {
        $quoted = $row['stage'] !== Stage::UPLOADED;
        $orderId = (int) $row['order_id'];
        return [
            'id' => (int) $row['id'],
            'date' => ShopTime::date($row['created_at']),
            'time' => ShopTime::time($row['created_at']),
            'fileName' => $row['file_name'],
            // Plates made from a template have no uploaded file to hand back; the shop opens their production files from the order.
            'downloadUrl' => $row['file_stored'] === '1' && $row['file_extension'] !== '' ? OrderFiles::downloadUrl($row['model_token']) : null,
            'material' => $row['material_name'],
            'colour' => $row['colour_name'],
            'quality' => $row['quality_name'],
            'quantity' => $quoted ? (int) $row['quantity'] : null,
            'unitPriceCents' => $quoted ? (int) $row['unit_price_cents'] : null,
            'stage' => $row['stage'],
            'failed' => $row['failed'] === '1',
            'failureReason' => $row['failure_reason'],
            'orderId' => $orderId ?: null,
            'orderUrl' => $orderId ? OrderUtil::get_order_admin_edit_url($orderId) : null,
            'jobCardsUrl' => $orderId ? JobCards::url([$orderId]) : null,
            'orderedQuantity' => $orderId ? (int) $row['ordered_quantity'] : null,
            'orderedTotalCents' => $orderId ? (int) $row['ordered_total_cents'] : null,
        ];
    }

    /** Cents as a plain decimal number, which every spreadsheet reads the same way. */
    private static function decimal(int $cents): string
    {
        return number_format($cents / 100, 2, '.', '');
    }
}
