<?php

use Automattic\WooCommerce\Blocks\Payments\Integrations\AbstractPaymentMethodType;

if (!defined('ABSPATH')) {
    exit;
}

final class CoinStack_Blocks extends AbstractPaymentMethodType
{
    protected $name = 'coinstack';

    public function initialize()
    {
        $this->settings = get_option('woocommerce_coinstack_settings', []);
    }

    public function is_active()
    {
        return $this->get_setting('enabled') === 'yes';
    }

    public function get_payment_method_script_handles()
    {
        wp_register_script('coinstack-checkout', plugins_url('assets/checkout.js', COINSTACK_FILE), ['wc-blocks-registry', 'wc-settings', 'wp-element', 'wp-html-entities'], COINSTACK_VERSION, true);

        return ['coinstack-checkout'];
    }

    public function get_payment_method_data()
    {
        return [
            'title' => $this->get_setting('title'),
            'description' => $this->get_setting('description'),
            'supports' => ['products'],
        ];
    }
}