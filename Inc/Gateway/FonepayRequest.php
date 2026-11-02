<?php

namespace Webknit\WooFonepayIntegration\Inc\Gateway;

defined('ABSPATH') || exit;

/**
 * Generates requests to send to Fonepay.
 */
class FonepayRequest
{
    const LIVE_ENDPOINT    = 'https://clientapi.fonepay.com/api/merchantRequest';
    const SANDBOX_ENDPOINT = 'https://dev-clientapi.fonepay.com/api/merchantRequest';

    /**
     * The string WooCommerce uses to build the `woocommerce_api_*` IPN
     * endpoint/hook name (see WC_API::get_api_endpoint()). This is NOT the
     * gateway class name - WC just lowercases and hashes whatever string is
     * passed here, so it must stay exactly in sync with the hook name
     * `checkResponse()` is registered against in FonepayIpnHandler, not with the
     * actual FonepayGateway class name.
     */
    const WC_API_ID = 'WC_Gateway_Fonepay';

    /**
     * Pointer to gateway making the request.
     *
     * @var FonepayGateway
     */
    protected $gateway;

    /**
     * Endpoint for requests from Fonepay.
     *
     * @var string
     */
    protected $notify_url;

    /**
     * Endpoint for requests to Fonepay.
     *
     * @var string
     */
    protected $endpoint;

    /**
     * Constructor.
     *
     * @param FonepayGateway $gateway Gateway class.
     */
    public function __construct($gateway)
    {
        $this->gateway    = $gateway;
        $this->notify_url = WC()->api_request_url(self::WC_API_ID);
    }

    /**
     * Get the Fonepay request URL for an order.
     *
     * @param  \WC_Order $order   Order object.
     * @param  bool      $sandbox Use sandbox or not.
     * @return string
     */
    public function getRequestUrl($order, $sandbox = false)
    {
        $this->endpoint = $sandbox ? self::SANDBOX_ENDPOINT : self::LIVE_ENDPOINT;
        $fonepay_args   = $this->getFonepayArgs($order, $sandbox);

        FonepayGateway::log('Fonepay Request Args for order ' . $order->get_order_number() . ': ' . wc_print_r($fonepay_args, true));

        // Note: add_query_arg() does not URL-encode values (WP's build_query()
        // explicitly disables encoding), which would corrupt RU below since
        // notify_url itself contains '?'/'=' on plain-permalink sites. Use
        // http_build_query() instead, which encodes every value correctly.
        $query = http_build_query(
            [
                'PID' => $fonepay_args['merchant_code'],
                'MD'  => 'P',
                'AMT' => $fonepay_args['amount'],
                'CRN' => $fonepay_args['currency'],
                'DT'  => $fonepay_args['date'],
                'R1'  => $fonepay_args['remark_1'],
                'R2'  => $fonepay_args['remark_2'],
                'DV'  => $fonepay_args['dv'],
                'PRN' => $fonepay_args['prod_ref_number'],
                'RU'  => $fonepay_args['return_url'],
            ],
            '',
            '&'
        );

        return "$this->endpoint?$query";
    }

    /**
     * Limit length of an arg.
     *
     * @param  string  $string Argument to limit.
     * @param  integer $limit Limit size in characters.
     * @return string
     */
    protected function limitLength($string, $limit = 127)
    {
        $str_limit = $limit - 3;

        if (function_exists('mb_strimwidth')) {
            if (mb_strlen($string) > $limit) {
                $string = mb_strimwidth($string, 0, $str_limit) . '...';
            }
        } else {
            if (strlen($string) > $limit) {
                $string = substr($string, 0, $str_limit) . '...';
            }
        }

        return $string;
    }

    /**
     * Get Fonepay Args for passing to Fonepay.
     *
     * @param  \WC_Order $order Order object.
     * @param  bool      $sandbox Sandbox mode.
     * @return array
     */
    protected function getFonepayArgs($order, $sandbox)
    {
        FonepayGateway::log('Generating payment form for order ' . $order->get_order_number() . '. Notify URL: ' . $this->notify_url);

        $order->set_order_key(wc_generate_order_key());
        $order->save();

        $args = [
            'merchant_code'   => $this->gateway->merchant_code,
            'prod_ref_number' => $order->get_order_key(),
            'amount'          => $order->get_total(),
            'currency'        => $order->get_currency(),
            'date'            => current_time('m/d/Y'),
            'remark_1'        => $this->getPaymentRemark($order),
            'remark_2'        => $this->limitLength(get_site_url(), 50), // Fonepay's R2 limit.
            'return_url'      => $this->notify_url,
        ];

        $args['dv'] = hash_hmac(
            'sha512',
            $this->gateway->merchant_code . ',' .
                'P,' .
                $args['prod_ref_number'] . ',' .
                $args['amount'] . ',' .
                $args['currency'] . ',' .
                $args['date'] . ',' .
                $args['remark_1'] . ',' .
                $args['remark_2'] . ',' .
                $this->notify_url,
            $this->gateway->merchant_secret
        );

        return $args;
    }

    /**
     * Get remark using product names for Fonepay request.
     *
     * @param  \WC_Order $order Order object.
     * @return string
     */
    protected function getPaymentRemark($order)
    {
        $items         = $order->get_items();
        $product_names = [];

        foreach ($items as $item) {
            // The name saved on the order line, which survives the product being deleted.
            array_push(
                $product_names,
                preg_replace('/[^a-zA-Z0-9_ -]/s', ' ', $item->get_name())
            );
        }

        $remark = implode(',', $product_names);

        // Names with no Latin letters or digits (e.g. Devanagari) are stripped to nothing readable.
        if (!preg_match('/[a-zA-Z0-9]/', $remark)) {
            $remark = 'Order ' . $order->get_order_number();
        }

        return $this->limitLength($remark, 150);
    }
}
