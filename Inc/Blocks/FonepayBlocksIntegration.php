<?php

namespace Webknit\WooFonepayIntegration\Inc\Blocks;

use Automattic\WooCommerce\Blocks\Payments\Integrations\AbstractPaymentMethodType;
use Webknit\WooFonepayIntegration\Inc\Gateway\FonepayGateway;

defined('ABSPATH') || exit;

/**
 * Registers Fonepay as a payment method for the WooCommerce Cart/Checkout blocks.
 */
class FonepayBlocksIntegration extends AbstractPaymentMethodType
{
    protected $name = FonepayGateway::ID;

    /**
     * Load the gateway's settings into $this->settings so get_setting()
     * (inherited from AbstractPaymentMethodType) works if ever used.
     */
    public function initialize()
    {
        $this->settings = get_option('woocommerce_' . FonepayGateway::ID . '_settings', []);
    }

    /**
     * Whether the gateway should be offered in the block checkout.
     * Delegates to FonepayGateway::is_available() so enabled/disabled and
     * the NPR-currency gating stay identical between the classic and
     * block checkouts.
     *
     * @return bool
     */
    public function is_active()
    {
        $gateway = $this->getGateway();

        return $gateway && $gateway->is_available();
    }

    /**
     * @return string[]
     */
    public function get_payment_method_script_handles()
    {
        wp_register_script(
            'webknit-fonepay-blocks-integration',
            WEBKNIT_WOO_FONEPAY_PLUGIN_URL . 'assets/js/blocks/fonepay-blocks.js',
            ['wc-blocks-registry', 'wc-settings', 'wp-element', 'wp-html-entities'],
            WEBKNIT_WOO_FONEPAY_VERSION,
            true
        );

        return ['webknit-fonepay-blocks-integration'];
    }

    /**
     * @return array
     */
    public function get_payment_method_data()
    {
        $gateway = $this->getGateway();

        return [
            'title'       => $gateway ? $gateway->title : __('Fonepay', 'webknit-payment-gateway-for-fonepay'),
            'description' => $gateway ? $gateway->description : '',
            'icon'        => $gateway ? $gateway->icon : '',
            'supports'    => $this->get_supported_features(),
        ];
    }

    /**
     * @return FonepayGateway|null
     */
    protected function getGateway()
    {
        $gateways = WC()->payment_gateways()->payment_gateways();

        return $gateways[FonepayGateway::ID] ?? null;
    }
}
