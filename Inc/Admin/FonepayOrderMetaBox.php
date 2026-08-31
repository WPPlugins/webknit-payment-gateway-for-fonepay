<?php

namespace Webknit\WooFonepayIntegration\Inc\Admin;

use Automattic\WooCommerce\Internal\DataStores\Orders\CustomOrdersTableController;
use Webknit\WooFonepayIntegration\Inc\Gateway\FonepayGateway;

defined('ABSPATH') || exit;

/**
 * Adds a Fonepay payment info meta box to the order edit screen.
 */
class FonepayOrderMetaBox
{
    public static function init()
    {
        add_action('add_meta_boxes', [__CLASS__, 'addCustomMetaBoxes'], 10, 2);
    }

    /**
     * @param string           $post_type Current screen post type / order screen id.
     * @param \WP_Post|\WC_Order $post_or_order Order being edited.
     */
    public static function addCustomMetaBoxes($post_type, $post_or_order)
    {
        $order = ($post_or_order instanceof \WP_Post) ? wc_get_order($post_or_order->ID) : $post_or_order;

        // Only show this box on orders actually paid via Fonepay.
        if (!$order instanceof \WC_Order || FonepayGateway::ID !== $order->get_payment_method()) {
            return;
        }

        $screen = (class_exists('\Automattic\WooCommerce\Internal\DataStores\Orders\CustomOrdersTableController')
            && wc_get_container()->get(CustomOrdersTableController::class)->custom_orders_table_usage_is_enabled())
            ? wc_get_page_screen_id('shop-order')
            : 'shop_order';

        add_meta_box(
            'webknit_fonepay_payment_info',
            __('Payment Info', 'webknit-payment-gateway-for-fonepay'),
            [__CLASS__, 'fonepayInfo'],
            $screen,
            'side',
            'core'
        );
    }

    public static function fonepayInfo($post)
    {
        $order = ($post instanceof \WP_Post) ? wc_get_order($post->ID) : $post;

        $meta_info  = '<p>' . esc_html__('Payment Method:', 'webknit-payment-gateway-for-fonepay') . ' <strong>' . esc_html__('Fonepay', 'webknit-payment-gateway-for-fonepay') . '</strong></p>';
        $meta_info .= '<p>' . esc_html__('Transaction ID:', 'webknit-payment-gateway-for-fonepay') . ' <strong>' . esc_html($order->get_meta('_transaction_id')) . '</strong></p>';

        echo wp_kses_post($meta_info);
    }
}
