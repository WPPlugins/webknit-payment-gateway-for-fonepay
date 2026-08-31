<?php

namespace Webknit\WooFonepayIntegration\Inc;

defined('ABSPATH') || exit;

/**
 * Warns about, and blocks activation alongside, another Fonepay gateway
 * plugin.
 *
 * This plugin's gateway id ('fonepay') and IPN callback route
 * (?wc-api=WC_Gateway_Fonepay, see FonepayRequest::WC_API_ID) intentionally
 * match the original "Integrate Fonepay in WooCommerce" plugin's, so a
 * merchant migrating from it keeps their settings and callback URL. Running
 * both at once would mean two gateways sharing one settings row and one IPN
 * route. This class never deactivates another plugin (or, past activation
 * time, even itself) - it only blocks its own activation and shows an admin
 * notice if a conflict is already present.
 */
class FonepayConflictGuard
{
    /**
     * Class name defined by the original Fonepay gateway plugin.
     */
    const CONFLICTING_CLASS = 'WC_Gateway_Fonepay';

    public static function init()
    {
        add_action('admin_notices', [__CLASS__, 'maybeShowConflictNotice']);
    }

    /**
     * Activation-time check, wired via register_activation_hook(). Halts
     * activation since at this point the plugin isn't marked active yet.
     */
    public static function onActivate()
    {
        if (!self::conflictExists()) {
            return;
        }

        wp_die(
            esc_html__('Webknit Payment Gateway for Fonepay was not activated because another Fonepay payment gateway plugin is already active on this site. Both register the same WooCommerce gateway and payment callback URL, so running them together would cause payment failures. Please deactivate the other Fonepay plugin first.', 'webknit-payment-gateway-for-fonepay'),
            esc_html__('Plugin activation blocked', 'webknit-payment-gateway-for-fonepay'),
            ['back_link' => true]
        );
    }

    /**
     * Ongoing check for the case where the conflicting plugin is activated
     * after this one already is. Only warns - this plugin never deactivates
     * another plugin, or itself, outside of the activation-time block above.
     */
    public static function maybeShowConflictNotice()
    {
        if (!self::conflictExists()) {
            return;
        }

        echo '<div class="notice notice-error"><p>' . esc_html__('Webknit Payment Gateway for Fonepay: another Fonepay payment gateway plugin is also active. Both register the same WooCommerce gateway and payment callback URL, so running them together will cause payment failures. Please deactivate one of them.', 'webknit-payment-gateway-for-fonepay') . '</p></div>';
    }

    protected static function conflictExists()
    {
        return class_exists(self::CONFLICTING_CLASS);
    }
}
