<?php

declare(strict_types=1);

namespace TDPQ\Jobs;

use TDPQ\Admin\AdminController;
use WC_Order;

/**
 * Job cards: a page per job that the workshop prints and keeps with the part while it is made.
 * Each card says what to make, how many, for which order, and has boxes to tick off as it goes.
 *
 * They open from a button on the order screen, from the bulk actions on the orders list, and from the
 * plugin's own list of recent quotes. Only shop managers can open them.
 */
final class JobCards
{
    private const ACTION = 'tdpq_job_cards';
    /** The name WordPress knows the page's stylesheet and script by. */
    private const ASSETS = 'tdpq-job-cards';
    private const BULK_ACTION = 'tdpq_print_job_cards';
    private const MAX_ORDERS = 50;

    public function __construct(private readonly JobFinder $finder)
    {
    }

    public function register(): void
    {
        add_action('admin_post_' . self::ACTION, [$this, 'show']);
        add_action('woocommerce_order_item_add_action_buttons', [$this, 'orderButton']);
        // The orders list has two addresses, depending on how the shop stores its orders.
        foreach (['woocommerce_page_wc-orders', 'edit-shop_order'] as $screen) {
            add_filter('bulk_actions-' . $screen, [$this, 'offerBulkAction']);
            add_filter('handle_bulk_actions-' . $screen, [$this, 'handleBulkAction'], 10, 3);
        }
    }

    /**
     * A link that opens the job cards for some orders. It only works for a signed-in shop manager.
     *
     * @param list<int> $orderIds
     */
    public static function url(array $orderIds): string
    {
        return add_query_arg(
            ['action' => self::ACTION, 'orders' => implode(',', $orderIds), '_wpnonce' => wp_create_nonce(self::ACTION)],
            admin_url('admin-post.php'),
        );
    }

    public function orderButton(WC_Order $order): void
    {
        if ($this->finder->jobsIn($order) === []) {
            return;
        }
        printf(
            '<a class="button" href="%s" target="_blank" rel="noopener">%s</a>',
            esc_url(self::url([$order->get_id()])),
            esc_html__('Print job cards', 'cad-quote-lite'),
        );
    }

    /**
     * @param array<string, string> $actions
     * @return array<string, string>
     */
    public function offerBulkAction(array $actions): array
    {
        $actions[self::BULK_ACTION] = __('Print job cards', 'cad-quote-lite');
        return $actions;
    }

    /**
     * @param mixed $redirect Where WordPress would go next.
     * @param mixed $action   The bulk action chosen.
     * @param mixed $ids      The orders ticked.
     * @return mixed The job cards for those orders, or the incoming address for any other action.
     */
    public function handleBulkAction($redirect, $action, $ids)
    {
        return $action === self::BULK_ACTION ? self::url(array_map('intval', (array) $ids)) : $redirect;
    }

    public function show(): void
    {
        if (! current_user_can(AdminController::CAPABILITY)) {
            wp_die(esc_html__('You are not allowed to see job cards.', 'cad-quote-lite'), '', ['response' => 403]);
        }
        check_admin_referer(self::ACTION);

        $ids = array_slice(array_filter(array_map('intval', explode(',', sanitize_text_field(wp_unslash((string) ($_GET['orders'] ?? '')))))), 0, self::MAX_ORDERS);
        $cards = '';
        foreach ($ids as $id) {
            $order = wc_get_order($id);
            foreach ($order instanceof WC_Order ? $this->finder->jobsIn($order) : [] as $job) {
                $cards .= self::card($order, $job);
            }
        }
        if ($cards === '') {
            wp_die(esc_html__('There is nothing to make in the orders chosen.', 'cad-quote-lite'), '', ['response' => 404]);
        }

        nocache_headers();
        header('Content-Type: text/html; charset=utf-8');
        // The page is complete in itself: no theme or admin styles, so it prints the same everywhere.
        // Its own stylesheet and script are registered and printed through WordPress, like any other page's.
        wp_register_style(self::ASSETS, plugins_url('assets/build/job-cards.css', TDPQ_FILE), [], TDPQ_VERSION);
        wp_register_script(self::ASSETS, plugins_url('assets/build/job-cards.js', TDPQ_FILE), [], TDPQ_VERSION, ['in_footer' => true]);
        echo '<!doctype html><html lang="' . esc_attr(get_bloginfo('language')) . '"><head><meta charset="utf-8">'
            . '<meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex">'
            . '<title>' . esc_html__('Job cards', 'cad-quote-lite') . '</title>';
        wp_print_styles([self::ASSETS]);
        echo '</head><body><p class="toolbar"><button type="button">' . esc_html__('Print', 'cad-quote-lite') . '</button></p>';
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Every value is escaped where each card is built, in card().
        echo $cards;
        wp_print_scripts([self::ASSETS]);
        echo '</body></html>';
        exit;
    }

    private static function card(WC_Order $order, Job $job): string
    {
        $rows = '';
        foreach ($job->details as $label => $value) {
            $rows .= sprintf('<tr><th>%s</th><td>%s</td></tr>', esc_html($label), esc_html($value));
        }
        $steps = '';
        // The steps a job goes through, each with a box to tick.
        foreach ([__('Made', 'cad-quote-lite'), __('Finished and cleaned up', 'cad-quote-lite'), __('Checked', 'cad-quote-lite'), __('Packed', 'cad-quote-lite')] as $step) {
            $steps .= '<li><span class="box"></span>' . esc_html($step) . '</li>';
        }
        $customer = trim($order->get_formatted_shipping_full_name()) ?: trim($order->get_formatted_billing_full_name());
        $created = $order->get_date_created();

        return '<section class="card">'
            . '<header><div><p class="label">' . esc_html__('Job', 'cad-quote-lite') . '</p><p class="number">' . esc_html($job->number) . '</p></div>'
            . '<div class="quantity"><p class="label">' . esc_html__('Quantity', 'cad-quote-lite') . '</p><p class="number">' . esc_html((string) $job->quantity) . '</p></div></header>'
            . '<div class="body">'
            . ($job->picture !== '' ? '<img class="picture" alt="" src="' . esc_attr($job->picture) . '">' : '')
            . '<div class="facts"><h1>' . esc_html($job->title) . '</h1><table>' . $rows . '</table>'
            . ($job->estimate !== '' ? '<p class="estimate">' . esc_html($job->estimate) . '</p>' : '') . '</div></div>'
            . '<table class="order"><tr><th>' . esc_html__('Order', 'cad-quote-lite') . '</th><td>#' . esc_html($order->get_order_number()) . '</td>'
            . '<th>' . esc_html__('Ordered', 'cad-quote-lite') . '</th><td>' . esc_html($created ? wc_format_datetime($created) : '') . '</td></tr>'
            . '<tr><th>' . esc_html__('Customer', 'cad-quote-lite') . '</th><td>' . esc_html($customer) . '</td>'
            . '<th>' . esc_html__('Delivery', 'cad-quote-lite') . '</th><td>' . esc_html($order->get_shipping_method()) . '</td></tr></table>'
            . ($order->get_customer_note() !== '' ? '<p class="note"><strong>' . esc_html__('Customer note:', 'cad-quote-lite') . '</strong> ' . esc_html($order->get_customer_note()) . '</p>' : '')
            . '<ul class="steps">' . $steps . '</ul>'
            . '<p class="lines"><span>' . esc_html__('Made by', 'cad-quote-lite') . '</span><span>' . esc_html__('Date', 'cad-quote-lite') . '</span><span>' . esc_html__('Notes', 'cad-quote-lite') . '</span></p>'
            . '</section>';
    }

}
