<?php

declare(strict_types=1);

namespace TDPQ\WooCommerce;

use TDPQ\Admin\AdminController;
use TDPQ\Quote\ModelStore;
use WC_Order_Item;

/**
 * Gives the shop what it needs to print an ordered part: the customer's file and the estimate it was priced on.
 * Both appear under the line item on the order screen. The file is only ever served to shop managers.
 */
final class OrderFiles
{
    public const MODEL_META = '_tdpq_model';
    public const GRAMS_META = '_tdpq_grams';
    public const SECONDS_META = '_tdpq_print_seconds';
    /** Something for the workshop about how the line is to be made, shown to the shop on the order and the job card and never to the customer. */
    public const NOTE_META = '_tdpq_workshop_note';
    private const ACTION = 'tdpq_download_model';

    /**
     * @param list<string> $hiddenMeta Order line details that modules keep and show in their own way.
     * @param list<callable(WC_Order_Item, string): (array{string, string}|null)> $fileLinks Each may answer with the address
     *        and label of what the shop opens for a line in place of the uploaded file, given the line and its file's token.
     */
    public function __construct(
        private readonly ModelStore $models,
        private readonly array $hiddenMeta,
        private readonly array $fileLinks,
    ) {
    }

    public function register(): void
    {
        add_action('woocommerce_after_order_itemmeta', [$this, 'showOnOrder'], 10, 2);
        // These are shown in readable form by showOnOrder, so keep the raw values off the order screen.
        add_filter(
            'woocommerce_hidden_order_itemmeta',
            fn (array $hidden): array => [...$hidden, self::MODEL_META, self::GRAMS_META, self::SECONDS_META, self::NOTE_META, RequestCart::REQUEST_META, ...$this->hiddenMeta],
        );
        add_action('admin_post_' . self::ACTION, [$this, 'download']);
    }

    public function showOnOrder(int $itemId, WC_Order_Item $item): void
    {
        $token = (string) $item->get_meta(self::MODEL_META);
        if ($token === '') {
            return;
        }

        $grams = (float) $item->get_meta(self::GRAMS_META);
        $seconds = (int) $item->get_meta(self::SECONDS_META);
        if ($grams <= 0 && $seconds > 0) {
            // Work with no material weighed out has only its time on the machine.
            printf('<p class="description">%s</p>', esc_html(sprintf(
                /* translators: %s: a length of time, such as "1 h 5 min" */
                __('Estimated per part: %s on the machine.', 'cad-quote-lite'),
                self::duration($seconds),
            )));
        }
        $note = (string) $item->get_meta(self::NOTE_META);
        if ($note !== '') {
            printf('<p class="description">%s</p>', esc_html($note));
        }
        if ($grams > 0 && $seconds > 0) {
            printf(
                '<p class="description">%s</p>',
                esc_html(sprintf(
                    /* translators: 1: weight in grams, 2: hours, 3: minutes */
                    __('Estimated per part: %1$s g of filament, %2$d h %3$d min of printing.', 'cad-quote-lite'),
                    number_format_i18n($grams, 1),
                    intdiv($seconds, HOUR_IN_SECONDS),
                    intdiv($seconds % HOUR_IN_SECONDS, MINUTE_IN_SECONDS),
                )),
            );
        }

        if ($this->models->find($token) === null) {
            printf('<p class="description">%s</p>', esc_html__('The customer\'s file is no longer stored.', 'cad-quote-lite'));
            return;
        }
        foreach ($this->fileLinks as $linkFor) {
            $link = $linkFor($item, $token);
            if ($link !== null) {
                printf('<p><a class="button button-small" href="%s" target="_blank">%s</a></p>', esc_url($link[0]), esc_html($link[1]));
                return;
            }
        }
        printf('<p><a class="button button-small" href="%s">%s</a></p>', esc_url(self::downloadUrl($token)), esc_html__('Download the customer\'s file', 'cad-quote-lite'));
    }

    /** A length of time as a shop reads it: "1 h 5 min", "12 min", or "40 s" for anything under a minute. */
    public static function duration(int $seconds): string
    {
        if ($seconds < MINUTE_IN_SECONDS) {
            /* translators: %d: a number of seconds */
            return sprintf(__('%d s', 'cad-quote-lite'), $seconds);
        }
        $minutes = (int) round($seconds / MINUTE_IN_SECONDS);
        return $minutes < 60
            /* translators: %d: a number of minutes */
            ? sprintf(__('%d min', 'cad-quote-lite'), $minutes)
            /* translators: 1: hours, 2: minutes */
            : sprintf(__('%1$d h %2$d min', 'cad-quote-lite'), intdiv($minutes, 60), $minutes % 60);
    }

    /** A link that downloads an uploaded file. It only works for a signed-in shop manager. */
    public static function downloadUrl(string $token): string
    {
        // Built as a plain address, since it is also sent to the admin screen as data; HTML output escapes it itself.
        return add_query_arg(
            ['action' => self::ACTION, 'model' => $token, '_wpnonce' => wp_create_nonce(self::ACTION)],
            admin_url('admin-post.php'),
        );
    }

    public function download(): void
    {
        if (! current_user_can(AdminController::CAPABILITY)) {
            wp_die(esc_html__('You are not allowed to download this file.', 'cad-quote-lite'), '', ['response' => 403]);
        }
        check_admin_referer(self::ACTION);

        $model = $this->models->find(sanitize_text_field(wp_unslash((string) ($_GET['model'] ?? ''))));
        if ($model === null || ! is_readable($model->path)) {
            wp_die(esc_html__('The customer\'s file is no longer stored.', 'cad-quote-lite'), '', ['response' => 404]);
        }

        nocache_headers();
        header('Content-Type: application/octet-stream');
        header('Content-Disposition: attachment; filename="' . $model->originalName . '"');
        header('Content-Length: ' . filesize($model->path));
        header('X-Content-Type-Options: nosniff');
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile -- Streams the customer's own file to a shop manager without holding it all in memory.
        readfile($model->path);
        exit;
    }
}
