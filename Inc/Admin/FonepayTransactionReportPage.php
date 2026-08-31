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
    }

    public static function renderPage()
    {
        self::$table->render();
    }
}
