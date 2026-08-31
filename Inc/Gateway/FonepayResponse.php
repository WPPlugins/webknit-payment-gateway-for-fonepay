<?php

namespace Webknit\WooFonepayIntegration\Inc\Gateway;

defined('ABSPATH') || exit;

/**
 * Abstract class for handling Fonepay IPN responses.
 */
abstract class FonepayResponse
{
    /**
     * Get the order from the Fonepay order key.
     *
     * @param  string $order_key Order key.
     * @return bool|\WC_Order
     */
    protected function getFonepayOrder($order_key)
    {
        if (is_string($order_key)) {
            $order_id = wc_get_order_id_by_order_key($order_key);
            $order    = wc_get_order($order_id);

            if (!$order) {
                FonepayGateway::log("Order not found for order Key: $order_key.", 'error');

                return false;
            }
        } else {
            // Nothing was found.
            FonepayGateway::log('Order key were not found.', 'error');

            return false;
        }

        return $order;
    }

    /**
     * Complete order, add transaction ID and note.
     *
     * @param \WC_Order $order Order object.
     * @param string    $txn_id Transaction ID.
     * @param string    $note Payment note.
     */
    protected function paymentComplete($order, $txn_id = '', $note = '')
    {
        $order->add_order_note($note);
        $order->payment_complete($txn_id);

        WC()->cart->empty_cart();
    }
}
