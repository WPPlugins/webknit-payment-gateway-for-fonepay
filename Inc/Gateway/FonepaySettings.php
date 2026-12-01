<?php

namespace Webknit\WooFonepayIntegration\Inc\Gateway;

defined('ABSPATH') || exit;

/**
 * Settings fields for the Fonepay gateway.
 */
class FonepaySettings
{
    public static function fields()
    {
        return [
            'enabled' => [
                'title'   => __('Enable/Disable', 'webknit-payment-gateway-for-fonepay'),
                'type'    => 'checkbox',
                'label'   => __('Enable Fonepay Payment', 'webknit-payment-gateway-for-fonepay'),
                'default' => 'no',
            ],
            'title' => [
                'title'       => __('Title', 'webknit-payment-gateway-for-fonepay'),
                'type'        => 'text',
                'desc_tip'    => true,
                'description' => __('This controls the title which the user sees during checkout.', 'webknit-payment-gateway-for-fonepay'),
                'default'     => __('Fonepay', 'webknit-payment-gateway-for-fonepay'),
            ],
            'description' => [
                'title'       => __('Description', 'webknit-payment-gateway-for-fonepay'),
                'type'        => 'text',
                'desc_tip'    => true,
                'description' => __('This controls the description which the user sees during checkout.', 'webknit-payment-gateway-for-fonepay'),
                'default'     => __('Pay securely using Fonepay.', 'webknit-payment-gateway-for-fonepay'),
            ],
            'merchant_code' => [
                'title'       => __('Live Merchant Code', 'webknit-payment-gateway-for-fonepay'),
                'type'        => 'text',
                'desc_tip'    => true,
                'description' => __('Your live Fonepay Merchant Code.', 'webknit-payment-gateway-for-fonepay'),
                'default'     => '',
            ],
            'merchant_secret' => [
                'title'       => __('Live Merchant Secret', 'webknit-payment-gateway-for-fonepay'),
                'type'        => 'password',
                // Stop browsers from filling in a saved login password.
                'custom_attributes' => ['autocomplete' => 'new-password'],
                'desc_tip'    => true,
                'description' => __('Your live Fonepay Merchant Secret.', 'webknit-payment-gateway-for-fonepay'),
                'default'     => '',
            ],
            'sandbox_merchant_code' => [
                'title'       => __('Test Merchant Code', 'webknit-payment-gateway-for-fonepay'),
                'type'        => 'text',
                'desc_tip'    => true,
                'description' => __('Your test (sandbox) Fonepay Merchant Code.', 'webknit-payment-gateway-for-fonepay'),
                'default'     => '',
            ],
            'sandbox_merchant_secret' => [
                'title'       => __('Test Merchant Secret', 'webknit-payment-gateway-for-fonepay'),
                'type'        => 'password',
                // Stop browsers from filling in a saved login password.
                'custom_attributes' => ['autocomplete' => 'new-password'],
                'desc_tip'    => true,
                'description' => __('Your test (sandbox) Fonepay Merchant Secret.', 'webknit-payment-gateway-for-fonepay'),
                'default'     => '',
            ],
            'advanced' => [
                'title'       => __('Advanced options', 'webknit-payment-gateway-for-fonepay'),
                'type'        => 'title',
                'description' => '',
            ],
            'testmode' => [
                'title'       => __('Sandbox mode', 'webknit-payment-gateway-for-fonepay'),
                'type'        => 'checkbox',
                'label'       => __('Enable Sandbox Mode', 'webknit-payment-gateway-for-fonepay'),
                'default'     => 'no',
                /* translators: %s: Fonepay contact page */
                'description' => sprintf(__('Test payments using the sandbox environment. <a href="%s" target="_blank">Contact Fonepay</a> to request a test merchant code and secret.', 'webknit-payment-gateway-for-fonepay'), 'https://fonepay.com/contact-us'),
            ],
            'debug' => [
                'title'       => __('Debug log', 'webknit-payment-gateway-for-fonepay'),
                'type'        => 'checkbox',
                'label'       => __('Enable logging', 'webknit-payment-gateway-for-fonepay'),
                'default'     => 'no',
                /* translators: %s: Fonepay log file path */
                'description' => sprintf(__('Log Fonepay events, such as IPN requests, inside <code>%s</code>', 'webknit-payment-gateway-for-fonepay'), self::getLogFilePath()),
            ],
            'ipn_notification' => [
                'title'       => __('IPN Email Notifications', 'webknit-payment-gateway-for-fonepay'),
                'type'        => 'checkbox',
                'label'       => __('Enable IPN email notifications', 'webknit-payment-gateway-for-fonepay'),
                'default'     => 'yes',
                'description' => __('Notify the store admin by email if Fonepay confirms payment for an order that was previously marked as cancelled.', 'webknit-payment-gateway-for-fonepay'),
            ],
        ];
    }

    /**
     * Get today's Fonepay log file path for display in the debug setting
     * description, without calling the deprecated wc_get_log_file_path()
     * (deprecated since WC 8.6.0). The new logging system's filename hash
     * only depends on the source and the current *date* (not the exact
     * time), so it's reproducible here the same way WC_Logger computes it
     * internally when actually writing.
     *
     * @return string
     */
    protected static function getLogFilePath()
    {
        if (!class_exists(\Automattic\WooCommerce\Utilities\LoggingUtil::class)) {
            $path = dirname(wc_get_log_file_path(FonepayGateway::ID)) . '/';
        } else {
            $file_id = \Automattic\WooCommerce\Utilities\LoggingUtil::generate_log_file_id(FonepayGateway::ID, null, time());
            $hash    = \Automattic\WooCommerce\Utilities\LoggingUtil::generate_log_file_hash($file_id);

            $path = \Automattic\WooCommerce\Utilities\LoggingUtil::get_log_directory() . $file_id . '-' . $hash . '.log';
        }

        // Don't expose the absolute server filesystem path in the settings UI.
        return str_replace(ABSPATH, '', $path);
    }
}
