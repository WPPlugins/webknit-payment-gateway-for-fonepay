<?php

/**
 * Plugin Name: Webknit Payment Gateway for Fonepay
 * Plugin URI: https://webknitdigital.com/products/webknit-payment-gateway-for-fonepay/
 * Description: Enables Fonepay as a payment gateway in WooCommerce for Nepal.
 * Version: 1.0.3
 * Requires at least: 6.0
 * Requires PHP: 7.4
 * Author: Webknit Digital
 * Author URI: https://webknitdigital.com
 * Requires Plugins: woocommerce
 * Text Domain: webknit-payment-gateway-for-fonepay
 * Domain Path: /languages
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 *
 * WC requires at least: 7.0
 * WC tested up to: 11.3
 *
 * @package Webknit_Payment_Gateway_For_Fonepay
 */

if (!defined('ABSPATH')) {
    exit;
}

// Make sure we don't expose any info if called directly
if (!function_exists('add_action')) {
    die('Nice try. Nothing to grep here.');
}

add_action(
    'before_woocommerce_init',
    function () {
        if (class_exists(\Automattic\WooCommerce\Utilities\FeaturesUtil::class)) {
            \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility(
                'custom_order_tables',
                __FILE__,
                true
            );
            \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility(
                'cart_checkout_blocks',
                __FILE__,
                true
            );
        }
    }
);

define('WEBKNIT_WOO_FONEPAY_VERSION', '1.0.3');
define('WEBKNIT_WOO_FONEPAY_PLUGIN_NAME', 'Webknit Payment Gateway for Fonepay');
define('WEBKNIT_WOO_FONEPAY_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('WEBKNIT_WOO_FONEPAY_PLUGIN_URL', plugin_dir_url(__FILE__));
define('WEBKNIT_WOO_FONEPAY_PLUGIN_PATH', basename(__DIR__) . '/' . basename(__FILE__));

require_once WEBKNIT_WOO_FONEPAY_PLUGIN_DIR . 'vendor/autoload.php';

register_activation_hook(__FILE__, ['Webknit\\WooFonepayIntegration\\Inc\\FonepayConflictGuard', 'onActivate']);

add_action('plugins_loaded', ['Webknit\\WooFonepayIntegration\\Inc\\FonepayConflictGuard', 'init']);
add_action('plugins_loaded', ['Webknit\\WooFonepayIntegration\\Inc\\FonepayIntegration', 'init']);
add_action('plugins_loaded', ['Webknit\\WooFonepayIntegration\\Inc\\Admin\\FonepayOrderMetaBox', 'init']);
add_action('plugins_loaded', ['Webknit\\WooFonepayIntegration\\Inc\\Admin\\FonepayTransactionReportPage', 'init']);
