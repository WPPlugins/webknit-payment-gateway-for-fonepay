<?php

namespace Webknit\WooFonepayIntegration\Inc\Admin;

use Automattic\WooCommerce\Utilities\OrderUtil;
use Webknit\WooFonepayIntegration\Inc\Gateway\FonepayGateway;
use WP_List_Table;

defined('ABSPATH') || exit;

if (!class_exists('WP_List_Table')) {
    require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

/**
 * List table of orders paid via Fonepay, shown under WooCommerce > Fonepay Transactions.
 */
#[\AllowDynamicProperties]
class FonepayTransactionReport extends WP_List_Table
{
    public function __construct()
    {
        parent::__construct(
            [
                'singular' => __('Fonepay Transaction', 'webknit-payment-gateway-for-fonepay'),
                'plural'   => __('Fonepay Transactions', 'webknit-payment-gateway-for-fonepay'),
                'ajax'     => false,
            ]
        );
    }

    /**
     * @param \WC_Order $item
     * @param string    $column_name
     * @return string
     */
    public function column_default($item, $column_name)
    {
        switch ($column_name) {
            case 'order_id':
                return $item->get_id();
            case 'reference':
                return method_exists($item, 'get_order_key') ? $item->get_order_key() : 'N/A';
            case 'status':
                return ucfirst($item->get_status());
            case 'transaction_id':
                return $item->get_transaction_id();
            case 'created_at':
                return $item->get_date_created() ? $item->get_date_created()->date('F j, Y, g:i A') : '';
            case 'action':
                return wp_kses_post('<a href="' . esc_url($item->get_edit_order_url()) . '">' . esc_html__('View order', 'webknit-payment-gateway-for-fonepay') . '</a>');
            default:
                return '';
        }
    }

    /**
     * @param \WC_Order $item
     * @return string
     */
    public function column_amount($item)
    {
        return $item->get_currency() . ' ' . number_format($item->get_total(), 2);
    }

    public function get_sortable_columns()
    {
        return [
            'order_id'   => ['order_id', false],
            'amount'     => ['amount', false],
            'created_at' => ['created_at', false],
        ];
    }

    public function get_columns()
    {
        return [
            'order_id'       => __('Order ID', 'webknit-payment-gateway-for-fonepay'),
            'reference'      => __('Order Key', 'webknit-payment-gateway-for-fonepay'),
            'amount'         => __('Amount', 'webknit-payment-gateway-for-fonepay'),
            'status'         => __('Status', 'webknit-payment-gateway-for-fonepay'),
            'transaction_id' => __('Transaction ID', 'webknit-payment-gateway-for-fonepay'),
            'created_at'     => __('Created At', 'webknit-payment-gateway-for-fonepay'),
            'action'         => __('Action', 'webknit-payment-gateway-for-fonepay'),
        ];
    }

    public function prepare_items()
    {
        $orders   = $this->fetchOrders();
        usort($orders, [$this, 'usortReorder']);

        $per_page     = $this->get_items_per_page('fonepay_transactions_per_page', 20);
        $current_page = $this->get_pagenum();

        $this->_column_headers = $this->get_column_info();
        $this->items = array_slice($orders, ($current_page - 1) * $per_page, $per_page);

        $this->set_pagination_args(
            [
                'total_items' => count($orders),
                'per_page'    => $per_page,
            ]
        );
    }

    /**
     * @param \WC_Order $a
     * @param \WC_Order $b
     * @return int
     */
    public function usortReorder($a, $b)
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only list sorting, same as WP_List_Table core sorting args.
        $orderby = isset($_GET['orderby']) ? sanitize_text_field(wp_unslash($_GET['orderby'])) : '';
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- see note above.
        $order   = isset($_GET['order']) ? sanitize_text_field(wp_unslash($_GET['order'])) : 'desc';

        switch ($orderby) {
            case 'order_id':
                $result = $this->intCmp($a->get_id(), $b->get_id());
                break;
            case 'amount':
                $result = $this->intCmp($a->get_total(), $b->get_total());
                break;
            case 'created_at':
            default:
                $result = strcmp((string) $a->get_date_created(), (string) $b->get_date_created());
                break;
        }

        return ('asc' === $order) ? $result : -$result;
    }

    /**
     * Orders paid via Fonepay, optionally filtered by the search box (order key).
     *
     * @return \WC_Order[]
     */
    public function fetchOrders()
    {
        $args = [
            'status'       => array_keys(wc_get_order_statuses()),
            'payment_method' => FonepayGateway::ID,
        ];

        if (!OrderUtil::custom_orders_table_usage_is_enabled()) {
            unset($args['payment_method']);
            // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- legacy (non-HPOS) fallback only; wc_get_orders() has no other way to filter by payment method on the CPT data store.
            $args['meta_key']     = '_payment_method';
            // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- see note above.
            $args['meta_value']   = FonepayGateway::ID;
            $args['meta_compare'] = '=';
        }

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only search filter, same as WP_List_Table core search box.
        $search = isset($_REQUEST['s']) ? sanitize_text_field(wp_unslash($_REQUEST['s'])) : '';

        if ('' !== $search) {
            if (OrderUtil::custom_orders_table_usage_is_enabled()) {
                $args['field_query'] = [
                    [
                        'field' => 'order_key',
                        'value' => $search,
                    ],
                ];
            } else {
                $args['order_key'] = $search;
            }
        }

        return wc_get_orders($args);
    }

    private function intCmp($a, $b)
    {
        return (int) $a <=> (int) $b;
    }

    /**
     * Screen options callback, wired via the load-{hook} action.
     */
    public function addScreenOptions()
    {
        add_screen_option(
            'per_page',
            [
                'label'   => __('Number of transactions per page', 'webknit-payment-gateway-for-fonepay'),
                'default' => 20,
                'option'  => 'fonepay_transactions_per_page',
            ]
        );
    }

    /**
     * Render the admin page.
     */
    public function render()
    {
        $this->prepare_items();

        echo '<div class="wrap">';
        echo '<h1>' . esc_html__('Fonepay Transactions', 'webknit-payment-gateway-for-fonepay') . '</h1>';
        echo '<form method="post">';
        $this->search_box(__('Search by order key', 'webknit-payment-gateway-for-fonepay'), 'fonepay-transaction-search');
        $this->display();
        echo '</form>';
        echo '</div>';
    }
}
