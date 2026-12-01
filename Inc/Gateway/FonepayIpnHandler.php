<?php

namespace Webknit\WooFonepayIntegration\Inc\Gateway;

use Automattic\WooCommerce\Utilities\OrderUtil;

defined('ABSPATH') || exit;

/**
 * Handles responses from Fonepay IPN.
 */
class FonepayIpnHandler extends FonepayResponse
{
    /**
     * @var FonepayGateway
     */
    protected $gateway;

    /**
     * Constructor.
     *
     * @param FonepayGateway $gateway Gateway class.
     */
    public function __construct($gateway)
    {
        add_action('woocommerce_api_wc_gateway_fonepay', [$this, 'checkResponse']);

        add_action(
            'webknit_fonepay_valid_ipn_request',
            [$this, 'validResponse']
        );

        $this->gateway = $gateway;
    }

    /**
     * Check for Fonepay IPN Response.
     */
    public function checkResponse()
    {
        $required_params = ['PRN', 'PID', 'PS', 'RC', 'DV', 'UID', 'BC', 'INI', 'P_AMT', 'R_AMT'];
        $missing_params   = [];

        foreach ($required_params as $param) {
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- browser redirect from Fonepay, not a same-site form; authenticity is verified via the DV HMAC signature in validateDv(), not a nonce.
            if (!isset($_GET[$param])) {
                array_push($missing_params, $param);
            }
        }

        if (count($missing_params) == 0) {
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- see note above.
            $requested = wc_clean(wp_unslash($_GET));

            FonepayGateway::log('IPN Response: ' . wc_print_r($requested, true));

            if ($verification_response = $this->validateDv($requested)) {
                do_action('webknit_fonepay_valid_ipn_request', $verification_response);

                exit;
            }

            $this->handleVerificationFailure($requested);
        }

        FonepayGateway::log('Missing parameters in Fonepay response: ' . implode(', ', $missing_params));

        // An incomplete return can't be verified; treat it the same way.
        $this->handleVerificationFailure(
            [
                // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- see note above.
                'PRN' => isset($_GET['PRN']) ? wc_clean(wp_unslash($_GET['PRN'])) : null,
            ]
        );
    }

    /**
     * There was a valid response.
     *
     * @param array $response Verification response data.
     */
    public function validResponse($response)
    {
        $order = $this->getFonepayOrder($response['PRN']);

        if ($order) {
            FonepayGateway::log('Found order #' . $order->get_id());

            // Lowercase returned variables.
            $rc = strtolower($response['RC']);

            if ($rc === 'successful') {
                $payment_status = 'completed';
            } elseif ($rc === 'cancel') {
                $payment_status = 'cancelled';
            } else {
                $payment_status = 'failed';
            }

            FonepayGateway::log('Payment status: ' . $payment_status);

            if ($payment_status === 'completed') {
                $this->paymentStatusCompleted($order, $response);
            } elseif ($order->is_paid()) {
                // A stale failed/cancelled return must not undo a recorded payment.
                FonepayGateway::log('Ignoring ' . $payment_status . ' result, Order #' . $order->get_id() . ' already has a payment.');

                $order->add_order_note(
                    /* translators: %s: payment status */
                    sprintf(__('Ignored a %s Fonepay result because this order already has a payment.', 'webknit-payment-gateway-for-fonepay'), $payment_status)
                );
            } elseif ($payment_status === 'cancelled') {
                $this->paymentStatusCancelled($order, $response);

                // WooCommerce's thank-you page would say the order was received.
                wc_add_notice(__('Your Fonepay payment was cancelled and you have not been charged. Your order has been cancelled.', 'webknit-payment-gateway-for-fonepay'), 'notice');
                wp_safe_redirect(wc_get_cart_url());

                exit;
            } else {
                $this->paymentStatusFailed($order, $response);

                // Fonepay's Cancel button also returns RC=failed, so this may be a
                // cancellation rather than a decline. Return to checkout instead of
                // the order-received page, which would empty the cart.
                wc_add_notice(__('Your Fonepay payment was not completed. Please try again or choose another payment method.', 'webknit-payment-gateway-for-fonepay'), 'error');
                wp_safe_redirect(wc_get_checkout_url());

                exit;
            }

            wp_safe_redirect(
                esc_url_raw(
                    add_query_arg(
                        'utm_nooverride',
                        '1',
                        $this->gateway->get_return_url($order)
                    )
                )
            );

            exit;
        }
    }

    /**
     * Send the customer somewhere useful when a return can't be verified.
     *
     * @param array $requested Sanitized IPN request data.
     */
    protected function handleVerificationFailure($requested)
    {
        $order = $this->getFonepayOrder($requested['PRN']);

        if ($order && $order->is_paid()) {
            wp_safe_redirect($this->gateway->get_return_url($order));

            exit;
        }

        if ($order) {
            $order->add_order_note(__('A Fonepay payment return could not be verified, so the order was not changed.', 'webknit-payment-gateway-for-fonepay'));
        }

        wc_add_notice(__('We could not verify your Fonepay payment. If money was deducted from your account, please contact us before paying again.', 'webknit-payment-gateway-for-fonepay'), 'error');

        wp_safe_redirect($order && $order->needs_payment() ? $order->get_checkout_payment_url() : wc_get_cart_url());

        exit;
    }

    /**
     * Check Fonepay DV validity.
     *
     * @param array $requested Raw IPN request data.
     * @return array|false
     */
    public function validateDv($requested)
    {
        FonepayGateway::log('Validating IPN response');

        $order = $this->getFonepayOrder($requested['PRN']);

        if (!$order) {
            FonepayGateway::log('Order not found using order_key from PRN');

            return false;
        }

        $request_data = [
            'PRN'   => wc_clean(wp_unslash($requested['PRN'])),
            'PID'   => wc_clean(wp_unslash($requested['PID'])),
            'PS'    => wc_clean(wp_unslash($requested['PS'])),
            'RC'    => wc_clean(wp_unslash($requested['RC'])),
            'DV'    => wc_clean(wp_unslash($requested['DV'])),
            'UID'   => wc_clean(wp_unslash($requested['UID'])),
            'BC'    => wc_clean(wp_unslash($requested['BC'])),
            'INI'   => wc_clean(wp_unslash($requested['INI'])),
            'P_AMT' => wc_clean(wp_unslash($requested['P_AMT'])),
            'R_AMT' => wc_clean(wp_unslash($requested['R_AMT'])),
        ];

        FonepayGateway::log('Fonepay DV: ' . $request_data['DV']);

        $dv = hash_hmac(
            'sha512',
            $order->get_order_key() . ',' . //PRN
                $this->gateway->merchant_code . ',' . //PID
                $request_data['PS'] . ',' .
                $request_data['RC'] . ',' .
                $request_data['UID'] . ',' .
                $request_data['BC'] . ',' .
                $request_data['INI'] . ',' .
                $request_data['P_AMT'] . ',' .
                $order->get_total(), //R_AMT
            $this->gateway->merchant_secret
        );

        FonepayGateway::log('Plugin DV : ' . strtoupper($dv));

        if (hash_equals($request_data['DV'], strtoupper($dv))) {
            FonepayGateway::log('DV Verification: Successful');

            return $request_data;
        }

        FonepayGateway::log('DV Verification: Failed');

        return false;
    }

    /**
     * Handle a completed payment.
     *
     * @param \WC_Order $order    Order object.
     * @param array     $response Verification response data.
     */
    protected function paymentStatusCompleted($order, $response)
    {
        if ($order->has_status(wc_get_is_paid_statuses())) {
            FonepayGateway::log('Aborting, Order #' . $order->get_id() . ' is already complete.');

            return;
        }

        if ($order->has_status('cancelled')) {
            $this->paymentStatusPaidCancelledOrder($order);
        }

        $this->paymentComplete(
            $order,
            wc_clean($response['UID']),
            __('IPN payment completed', 'webknit-payment-gateway-for-fonepay')
        );

        // Log Fonepay Reference Code.
        if (!empty($response['UID'])) {
            if (OrderUtil::custom_orders_table_usage_is_enabled()) {
                // HPOS usage is enabled.
                $order->update_meta_data(
                    'Fonepay Trace Id (Trace ID) ',
                    wc_clean($response['UID'])
                );

                $order->save();
            } else {
                // Traditional CPT-based orders are in use.
                update_post_meta(
                    $order->get_id(),
                    'Fonepay Trace Id (Trace ID) ',
                    wc_clean($response['UID'])
                );
            }
        }
    }

    /**
     * Handle a failed payment.
     *
     * @param \WC_Order $order    Order object.
     * @param array     $response Verification response data.
     */
    protected function paymentStatusFailed($order, $response)
    {
        $order->update_status(
            'failed',
            /* translators: %s: payment status */
            sprintf(__('Payment %s via IPN.', 'webknit-payment-gateway-for-fonepay'), 'failed')
        );
    }

    /**
     * Handle a payment cancelled by the customer at Fonepay.
     *
     * @param \WC_Order $order    Order object.
     * @param array     $response Verification response data.
     */
    protected function paymentStatusCancelled($order, $response)
    {
        $order->update_status(
            'cancelled',
            /* translators: %s: payment status */
            sprintf(__('Payment %s via IPN.', 'webknit-payment-gateway-for-fonepay'), 'cancelled')
        );
    }

    /**
     * When a user cancelled order is marked paid.
     *
     * @param \WC_Order $order Order object.
     */
    protected function paymentStatusPaidCancelledOrder($order)
    {
        /* translators: %s: order link. */
        $order_paid_message = sprintf(__('Payment for cancelled order %s received', 'webknit-payment-gateway-for-fonepay'), '<a class="link" href="' . esc_url($order->get_edit_order_url()) . '">' . $order->get_order_number() . '</a>');

        /* translators: %s: order ID. */
        $admin_message = sprintf(__('Order #%s has been marked paid by Fonepay IPN, but was previously cancelled. Admin handling required.', 'webknit-payment-gateway-for-fonepay'), $order->get_order_number());

        $this->sendIpnEmailNotification($order_paid_message, $admin_message);
    }

    /**
     * Send a notification to the user handling orders.
     *
     * @param string $subject Email subject.
     * @param string $message Email message.
     */
    protected function sendIpnEmailNotification($subject, $message)
    {
        $new_order_settings = get_option('woocommerce_new_order_settings', []);
        $mailer             = WC()->mailer();
        $message            = $mailer->wrap_message($subject, $message);

        $woocommerce_fonepay_settings = get_option('woocommerce_fonepay_settings');

        if (!empty($woocommerce_fonepay_settings['ipn_notification']) && 'no' === $woocommerce_fonepay_settings['ipn_notification']) {
            return;
        }

        $mailer->send(
            !empty($new_order_settings['recipient'])
                ? $new_order_settings['recipient']
                : get_option('admin_email'),
            wp_strip_all_tags($subject),
            $message
        );
    }
}
