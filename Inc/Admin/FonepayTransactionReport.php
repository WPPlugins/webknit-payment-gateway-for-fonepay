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
        $per_page     = $this->get_items_per_page('fonepay_transactions_per_page', 20);
        $current_page = $this->get_pagenum();
        $result       = $this->fetchOrders($per_page, $current_page);

        // A page past the end (e.g. searching from page 2, which keeps the page
        // number) returns nothing, not even the total. Show the last page instead.
        if (empty($result->orders) && $current_page > 1) {
            $result = $this->fetchOrders($per_page, 1);

            if ($result->max_num_pages > 1) {
                $result = $this->fetchOrders($per_page, $result->max_num_pages);
            }
        }

        $this->_column_headers = $this->get_column_info();
        $this->items = $result->orders;

        $this->set_pagination_args(
            [
                'total_items' => $result->total,
                'per_page'    => $per_page,
            ]
        );
    }

    /**
     * One page of orders paid via Fonepay, sorted by the selected column and
     * optionally filtered by the search box (order key).
     *
     * @param int $per_page     Orders per page.
     * @param int $current_page Page number, starting at 1.
     * @return \stdClass Object with `orders` (\WC_Order[]), `total` and `max_num_pages`.
     */
    public function fetchOrders($per_page, $current_page)
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only list sorting, same as WP_List_Table core sorting args.
        $orderby = isset($_GET['orderby']) ? sanitize_text_field(wp_unslash($_GET['orderby'])) : '';
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- see note above.
        $order   = isset($_GET['order']) ? sanitize_text_field(wp_unslash($_GET['order'])) : '';

        // Order ID is added as a second sort key so orders with the same
        // amount or date keep a stable order and don't repeat across pages.
        $orderby_map = [
            'order_id'   => 'ID',
            'amount'     => 'total ID',
            'created_at' => 'date ID',
        ];

        // The CPT data store maps payment_method to a meta query on _payment_method itself.
        $args = [
            'status'         => array_keys(wc_get_order_statuses()),
            'payment_method' => FonepayGateway::ID,
            'limit'          => $per_page,
            'page'           => $current_page,
            'paginate'       => true,
            'orderby'        => $orderby_map[$orderby] ?? 'date ID',
            'order'          => ('asc' === strtolower($order)) ? 'ASC' : 'DESC',
        ];

        // The CPT data store only recognises 'total' on its own, so sort by the
        // _order_total meta directly there (the same way it does for 'total').
        if ('amount' === $orderby && !OrderUtil::custom_orders_table_usage_is_enabled()) {
            $args['orderby']   = 'meta_value_num ID';
            // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- legacy (non-HPOS) sorting by amount only.
            $args['meta_key']  = '_order_total';
            $args['meta_type'] = 'DECIMAL(10,' . wc_get_price_decimals() . ')';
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
        // GET keeps the search term in the URL, so paging and sorting links keep it.
        echo '<form method="get">';
        echo '<input type="hidden" name="page" value="fonepay-transactions" />';
        $this->search_box(__('Search by order key', 'webknit-payment-gateway-for-fonepay'), 'fonepay-transaction-search');
        $this->display();
        echo '</form>';
        echo '</div>';
    }
}
