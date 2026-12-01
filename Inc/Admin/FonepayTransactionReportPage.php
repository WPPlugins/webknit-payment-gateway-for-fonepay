<?php

namespace Webknit\WooFonepayIntegration\Inc\Admin;

defined('ABSPATH') || exit;

/**
 * Registers the "Fonepay Transactions" submenu page under WooCommerce.
 */
class FonepayTransactionReportPage
{
    /**
     * @var FonepayTransactionReport
     */
    protected static $table;

    public static function init()
    {
        add_action('admin_menu', [__CLASS__, 'registerSubmenuPage']);
        add_filter('set_screen_option_fonepay_transactions_per_page', [__CLASS__, 'savePerPageOption'], 10, 3);
    }

    /**
     * Allow WordPress to save the "Number of transactions per page" screen
     * option. Custom screen options are discarded unless a filter returns the
     * value to store.
     *
     * @param mixed  $screen_option Value to save, false to skip saving.
     * @param string $option        Option name.
     * @param mixed  $value         Submitted value.
     * @return int|false
     */
    public static function savePerPageOption($screen_option, $option, $value)
    {
        $value = (int) $value;

        // Same 1-999 range WordPress uses for its own per-page screen options.
        return ($value >= 1 && $value <= 999) ? $value : false;
    }

    public static function registerSubmenuPage()
    {
        self::$table = new FonepayTransactionReport();

        $hook = add_submenu_page(
            'woocommerce',
            __('Fonepay Transactions', 'webknit-payment-gateway-for-fonepay'),
            __('Fonepay Transactions', 'webknit-payment-gateway-for-fonepay'),
            'manage_woocommerce',
            'fonepay-transactions',
            [__CLASS__, 'renderPage']
        );

        add_action("load-$hook", [self::$table, 'addScreenOptions']);
        add_action("load-$hook", [__CLASS__, 'removeNonceArgs']);
    }

    /**
     * The list table adds nonce fields to its form, which end up in the URL
     * now that it submits with GET. Redirect without them, as WordPress does
     * for its own list screens.
     */
    public static function removeNonceArgs()
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only checks whether to clean up the URL; nothing is changed.
        if (empty($_GET['_wp_http_referer'])) {
            return;
        }

        $request_uri = isset($_SERVER['REQUEST_URI']) ? esc_url_raw(wp_unslash($_SERVER['REQUEST_URI'])) : '';

        wp_safe_redirect(remove_query_arg(['_wp_http_referer', '_wpnonce'], $request_uri));

        exit;
    }

    public static function renderPage()
    {
        self::$table->render();
    }
}
