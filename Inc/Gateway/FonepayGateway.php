<?php

namespace Webknit\WooFonepayIntegration\Inc\Gateway;

defined('ABSPATH') || exit;

/**
 * WC_Payment_Gateway implementation for Fonepay.
 */
class FonepayGateway extends \WC_Payment_Gateway
{
    /**
     * WooCommerce gateway id, also used as the settings option key suffix
     * and the WC logger source name.
     */
    const ID = 'fonepay';

    /**
     * Whether or not logging is enabled.
     *
     * @var boolean
     */
    public static $log_enabled = false;

    /**
     * A log object returned by wc_get_logger().
     *
     * @var boolean
     */
    public static $log = false;

    /**
     * @var string
     */
    public $merchant_code = '';

    /**
     * @var string
     */
    public $merchant_secret = '';

    /**
     * @var bool
     */
    public $testmode = false;

    /**
     * @var bool
     */
    public $debug = false;

    /**
     * Constructor for the gateway.
     */
    public function __construct()
    {
        $this->id                 = self::ID;
        $this->icon               = apply_filters('woocommerce_fonepay_icon', WEBKNIT_WOO_FONEPAY_PLUGIN_URL . 'assets/images/fonepay.png');
        $this->has_fields         = false;
        $this->order_button_text  = __('Proceed to Fonepay', 'webknit-payment-gateway-for-fonepay');
        $this->method_title       = __('Fonepay', 'webknit-payment-gateway-for-fonepay');
        $this->method_description = __('Accept payments via Fonepay. Customers are redirected to Fonepay to complete their payment securely.', 'webknit-payment-gateway-for-fonepay');

        // Load the settings.
        $this->init_form_fields();
        $this->init_settings();

        // Define user set variables.
        $this->title             = $this->get_option('title');
        $this->description       = $this->get_option('description');
        $this->testmode          = 'yes' === $this->get_option('testmode', 'no');
        $this->debug             = 'yes' === $this->get_option('debug', 'no');
        $this->merchant_code     = $this->testmode ? $this->get_option('sandbox_merchant_code') : $this->get_option('merchant_code');
        $this->merchant_secret   = $this->testmode ? $this->get_option('sandbox_merchant_secret') : $this->get_option('merchant_secret');

        // Enable logging for events.
        self::$log_enabled = $this->debug;

        if ($this->testmode) {
            $this->description .= ' ' . __('Sandbox mode is enabled - only test accounts will work.', 'webknit-payment-gateway-for-fonepay');
            $this->description  = trim($this->description);
        }

        add_action('admin_enqueue_scripts', [$this, 'admin_scripts']);
        add_action('woocommerce_update_options_payment_gateways_' . $this->id, [$this, 'process_admin_options']);

        // Override the WordPress admin footer text/version (WooCommerce itself
        // hooks these same core WP hooks at priority 1/20 to show its own
        // "leave us a rating" text) - only on this plugin's own admin screens.
        add_filter('admin_footer_text', [$this, 'adminFooterText'], 20);
        add_filter('update_footer', [$this, 'adminFooterVersion'], 21);

        // Registered whatever the active currency is: on a multi-currency
        // store the customer may come back from Fonepay in another currency.
        // Each return is checked against its own order.
        if ($this->merchant_code && $this->merchant_secret) {
            new FonepayIpnHandler($this);
        }
    }

    /**
     * Return whether or not this gateway still requires setup to function.
     *
     * When this gateway is toggled on via AJAX, if this returns true a
     * redirect will occur to the settings page instead.
     *
     * @return bool
     */
    public function needs_setup()
    {
        return empty($this->merchant_code) || empty($this->merchant_secret);
    }

    /**
     * Logging method.
     *
     * @param string $message Log message.
     * @param string $level Optional, defaults to info, valid levels:
     *                      emergency|alert|critical|error|warning|notice|info|debug.
     */
    public static function log($message, $level = 'info')
    {
        if (self::$log_enabled) {
            if (empty(self::$log)) {
                self::$log = wc_get_logger();
            }

            self::$log->log($level, $message, ['source' => self::ID]);
        }
    }

    /**
     * Whether Fonepay accepts the given currency.
     *
     * @param string $currency Currency code.
     * @return bool
     */
    public function isSupportedCurrency($currency)
    {
        return in_array($currency, apply_filters('woocommerce_fonepay_supported_currencies', ['NPR']), true);
    }

    /**
     * Whether Fonepay accepts the currency active for the current request.
     *
     * @return bool
     */
    public function is_valid_for_use()
    {
        return $this->isSupportedCurrency(get_woocommerce_currency());
    }

    /**
     * Whether the gateway is shown as a checkout option for the current
     * request. On a multi-currency store it is hidden whenever the customer
     * isn't paying in NPR. On the "Pay for order" page the order's own
     * currency is used, since the active currency may differ from it.
     *
     * @return bool
     */
    public function is_available()
    {
        if (!parent::is_available() || $this->needs_setup()) {
            return false;
        }

        $order_id = absint(get_query_var('order-pay'));
        $order    = $order_id ? wc_get_order($order_id) : false;

        return $this->isSupportedCurrency($order ? $order->get_currency() : get_woocommerce_currency());
    }

    /**
     * Admin Panel Options.
     */
    public function admin_options()
    {
        $store_currency = get_option('woocommerce_currency');

        if (!$this->isSupportedCurrency($store_currency)) {
?>
            <div class="inline notice notice-warning">
                <p>
                    <?php
                    echo esc_html(
                        sprintf(
                            /* translators: %s: store currency code */
                            __('Your store currency is %s. Fonepay only accepts Nepalese Rupees (NPR), so it is offered at checkout only when the customer pays in NPR, for example through a multi-currency plugin.', 'webknit-payment-gateway-for-fonepay'),
                            $store_currency
                        )
                    );
                    ?>
                </p>
            </div>
<?php
        }

        parent::admin_options();
    }

    /**
     * Initialise Gateway Settings Form Fields.
     */
    public function init_form_fields()
    {
        $this->form_fields = FonepaySettings::fields();
    }

    /**
     * Process the payment and return the result.
     *
     * @param  int $order_id Order ID.
     * @return array
     */
    public function process_payment($order_id)
    {
        $order = wc_get_order($order_id);

        // Never send a non-NPR total to Fonepay, which would charge it as NPR.
        if (!$order || !$this->isSupportedCurrency($order->get_currency())) {
            wc_add_notice(__('Fonepay only accepts payments in Nepalese Rupees (NPR). Please choose another payment method.', 'webknit-payment-gateway-for-fonepay'), 'error');

            return [
                'result' => 'failure',
            ];
        }

        $fonepay_request = new FonepayRequest($this);

        return [
            'result'   => 'success',
            'redirect' => $fonepay_request->getRequestUrl($order, $this->testmode),
        ];
    }

    /**
     * Load admin scripts.
     */
    public function admin_scripts()
    {
        $screen    = get_current_screen();
        $screen_id = $screen ? $screen->id : '';

        if ('woocommerce_page_wc-settings' !== $screen_id) {
            return;
        }

        wp_enqueue_script(
            'webknit_woo_fonepay_admin',
            WEBKNIT_WOO_FONEPAY_PLUGIN_URL . 'assets/js/fonepay-admin.js',
            ['wp-i18n'],
            WEBKNIT_WOO_FONEPAY_VERSION,
            true
        );

        wp_set_script_translations(
            'webknit_woo_fonepay_admin',
            'webknit-payment-gateway-for-fonepay',
            WEBKNIT_WOO_FONEPAY_PLUGIN_DIR . 'languages'
        );

        wp_enqueue_style(
            'webknit_woo_fonepay_admin',
            WEBKNIT_WOO_FONEPAY_PLUGIN_URL . 'assets/css/fonepay-admin.css',
            [],
            WEBKNIT_WOO_FONEPAY_VERSION
        );
    }

    /**
     * Replace the admin footer "leave us a rating" text (WordPress core's
     * `admin_footer_text` hook - WooCommerce itself also hooks this same
     * core hook, at priority 1) while viewing this plugin's own admin screens.
     *
     * @param string $footer_text Footer text to be rendered.
     * @return string
     */
    public function adminFooterText($footer_text)
    {
        if (!$this->isPluginFooterRequired()) {
            return $footer_text;
        }

        $footer_text = sprintf(
            /* translators: 1: plugin name 2: five stars */
            __('If you like %1$s please leave us a %2$s rating. A huge thanks in advance!', 'webknit-payment-gateway-for-fonepay'),
            '<strong>' . esc_html__('Webknit Payment Gateway for Fonepay', 'webknit-payment-gateway-for-fonepay') . '</strong>',
            '<a href="https://wordpress.org/plugins/webknit-payment-gateway-for-fonepay" target="_blank">&#9733;&#9733;&#9733;&#9733;&#9733;</a>'
        );

        return '<span id="footer-thankyou">' . $footer_text . '</span>';
    }

    /**
     * Replace the admin footer version text (WordPress core's
     * `update_footer` hook - WooCommerce itself also hooks this same core
     * hook, at priority 20) while viewing this plugin's own admin screens.
     *
     * @param string $version Version text to be rendered.
     * @return string
     */
    public function adminFooterVersion($version)
    {
        if (!$this->isPluginFooterRequired()) {
            return $version;
        }

        return sprintf(
            /* translators: %s: plugin version */
            __('Version %1$s | By <a href="https://webknitdigital.com/" target="_blank">Webknit Digital</a>', 'webknit-payment-gateway-for-fonepay'),
            WEBKNIT_WOO_FONEPAY_VERSION
        );
    }

    /**
     * Whether the current admin screen is this gateway's own settings tab,
     * the "Fonepay Transactions" report page, or an individual order's edit
     * screen for an order actually paid via Fonepay.
     *
     * @return bool
     */
    protected function isPluginFooterRequired()
    {
        $screen = get_current_screen();

        if (!$screen) {
            return false;
        }

        if ('woocommerce_page_fonepay-transactions' === $screen->id) {
            return true;
        }

        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only screen check, no state change.
        if ('woocommerce_page_wc-settings' === $screen->id) {
            return isset($_GET['section'])
                && self::ID === sanitize_text_field(wp_unslash($_GET['section']));
        }

        if ($screen->id === wc_get_page_screen_id('shop-order')) {
            $order_id = isset($_GET['id']) ? absint($_GET['id']) : (isset($_GET['post']) ? absint($_GET['post']) : 0);
            $order    = $order_id ? wc_get_order($order_id) : false;

            return $order instanceof \WC_Order && self::ID === $order->get_payment_method();
        }
        // phpcs:enable WordPress.Security.NonceVerification.Recommended

        return false;
    }
}
