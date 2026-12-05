<?php

if (!defined('ABSPATH')) {
    exit;
}

class CoinStack_Gateway extends WC_Payment_Gateway
{
    public function __construct()
    {
        $this->id = 'coinstack';
        $this->has_fields = false;
        $this->method_title = 'CoinStack';
        $this->method_description = __('Accept crypto and get paid in USDC to your own wallet.', 'coinstack-for-woocommerce');
        $this->supports = ['products'];

        $this->init_form_fields();
        $this->init_settings();

        $this->title = $this->get_option('title');
        $this->description = $this->get_option('description');

        add_action('woocommerce_update_options_payment_gateways_' . $this->id, [$this, 'process_admin_options']);
    }

    public function init_form_fields()
    {
        $this->form_fields = [
            'enabled' => [
                'title' => __('Enable/Disable', 'coinstack-for-woocommerce'),
                'type' => 'checkbox',
                'label' => __('Enable CoinStack', 'coinstack-for-woocommerce'),
                'default' => 'no',
            ],
            'title' => [
                'title' => __('Title', 'coinstack-for-woocommerce'),
                'type' => 'text',
                'description' => __('The name customers see at checkout.', 'coinstack-for-woocommerce'),
                'default' => __('Crypto (CoinStack)', 'coinstack-for-woocommerce'),
                'desc_tip' => true,
            ],
            'description' => [
                'title' => __('Description', 'coinstack-for-woocommerce'),
                'type' => 'textarea',
                'description' => __('The text customers see under the name at checkout.', 'coinstack-for-woocommerce'),
                'default' => __('Pay with Bitcoin, Ethereum, Solana, USDC, USDT and more.', 'coinstack-for-woocommerce'),
                'desc_tip' => true,
            ],
            'api_key' => [
                'title' => __('API key', 'coinstack-for-woocommerce'),
                'type' => 'password',
                'description' => __('Create a key with write access in your CoinStack dashboard under Developers.', 'coinstack-for-woocommerce'),
            ],
        ];
    }

    public function admin_options()
    {
        $status = coinstack_connection_status();

        if ($status !== null) {
            echo '<div class="notice inline notice-' . esc_attr($status[0]) . '"><p>' . wp_kses_post($status[1]) . '</p></div>';
        }

        parent::admin_options();
    }

    public function process_admin_options()
    {
        $saved = parent::process_admin_options();

        delete_option('coinstack_connection');

        if (coinstack_api_key() !== '') {
            try {
                coinstack_ensure_connected(coinstack_api_key());
            } catch (CoinStack_Exception $exception) {
                coinstack_log_error($exception->getMessage());
            }
        }

        return $saved;
    }

    public function is_available()
    {
        if (!parent::is_available() || coinstack_api_key() === '') {
            return false;
        }

        $currency = get_woocommerce_currency();

        if (is_wc_endpoint_url('order-pay')) {
            $order = wc_get_order(absint(get_query_var('order-pay')));

            if ($order) {
                $currency = $order->get_currency();
            }
        }

        return array_key_exists($currency, COINSTACK_CURRENCIES);
    }

    public function process_payment($order_id)
    {
        $order = wc_get_order($order_id);

        try {
            $url = coinstack_open_checkout(coinstack_ensure_connected(coinstack_api_key()), $order);
        } catch (CoinStack_Exception $exception) {
            coinstack_log_error('Order ' . $order_id . ': ' . $exception->getMessage());
            throw new Exception(esc_html__('Crypto payment could not be started. Please try again or choose another payment method.', 'coinstack-for-woocommerce'));
        }

        return ['result' => 'success', 'redirect' => $url];
    }
}