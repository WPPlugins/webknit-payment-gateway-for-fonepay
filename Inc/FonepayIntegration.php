<?php

namespace Webknit\WooFonepayIntegration\Inc;

use Automattic\WooCommerce\Blocks\Payments\Integrations\AbstractPaymentMethodType;
use Webknit\WooFonepayIntegration\Inc\Blocks\FonepayBlocksIntegration;
use Webknit\WooFonepayIntegration\Inc\Gateway\FonepayGateway;

defined('ABSPATH') || exit;

/**
 * Wires the Fonepay gateway into WooCommerce.
 */
class FonepayIntegration
{
    public static function init()
    {
        if (defined('WC_VERSION')) {
            add_filter('woocommerce_payment_gateways', [__CLASS__, 'addGateway']);
            add_filter(
                'plugin_action_links_' . WEBKNIT_WOO_FONEPAY_PLUGIN_PATH,
                [__CLASS__, 'pluginActionLinks']
            );
            add_action('woocommerce_blocks_loaded', [__CLASS__, 'registerBlocksIntegration']);
        } else {
            add_action('admin_notices', [__CLASS__, 'woocommerceMissingNotice']);
        }
    }

    /**
     * Register the Cart/Checkout blocks payment method integration.
     */
    public static function registerBlocksIntegration()
    {
        if (!class_exists(AbstractPaymentMethodType::class)) {
            return;
        }

        add_action(
            'woocommerce_blocks_payment_method_type_registration',
            function ($registry) {
                $registry->register(new FonepayBlocksIntegration());
            }
        );
    }

    /**
     * Add the gateway to WooCommerce.
     *
     * @param  array $methods WooCommerce payment methods.
     * @return array          Payment methods with Fonepay.
     */
    public static function addGateway($methods)
    {
        $methods[] = FonepayGateway::class;

        return $methods;
    }

    /**
     * Display action links in the Plugins list table.
     *
     * @param  array $actions Plugin Action links.
     * @return array
     */
    public static function pluginActionLinks($actions)
    {
        $new_actions = [
            'settings' => '<a href="' . admin_url('admin.php?page=wc-settings&tab=checkout&section=fonepay') . '" aria-label="' . esc_attr(__('View Fonepay settings', 'webknit-payment-gateway-for-fonepay')) . '">' . __('Settings', 'webknit-payment-gateway-for-fonepay') . '</a>',
        ];

        return array_merge($new_actions, $actions);
    }

    /**
     * WooCommerce fallback notice.
     */
    public static function woocommerceMissingNotice()
    {
        /* translators: %s: WooCommerce with a link to the plugin page */
        echo '<div class="error notice is-dismissible"><p>' . sprintf(esc_html__('Webknit Payment Gateway for Fonepay requires %s to be installed and active.', 'webknit-payment-gateway-for-fonepay'), '<a href="https://woocommerce.com/woocommerce/" target="_blank">' . esc_html__('WooCommerce', 'webknit-payment-gateway-for-fonepay') . '</a>') . '</p></div>';
    }
}
