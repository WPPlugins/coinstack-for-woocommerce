<?php
/**
 * Plugin Name: CoinStack for WooCommerce
 * Plugin URI: https://docs.coinstack.net/integrations/woocommerce
 * Description: Accept crypto on your store and get paid in USDC to your own wallet.
 * Version: 1.0.0
 * Requires at least: 6.5
 * Requires PHP: 7.4
 * Requires Plugins: woocommerce
 * WC requires at least: 8.3
 * WC tested up to: 11.3
 * Author: CoinStack
 * Author URI: https://coinstack.net
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: coinstack-for-woocommerce
 */

use Automattic\WooCommerce\Utilities\FeaturesUtil;

if (!defined('ABSPATH')) {
    exit;
}

const COINSTACK_VERSION = '1.0.0';
const COINSTACK_FILE = __FILE__;

require_once __DIR__ . '/includes/functions.php';

add_action('before_woocommerce_init', function () {
    if (class_exists(FeaturesUtil::class)) {
        FeaturesUtil::declare_compatibility('custom_order_tables', __FILE__, true);
        FeaturesUtil::declare_compatibility('cart_checkout_blocks', __FILE__, true);
    }
});

add_filter('woocommerce_payment_gateways', function ($gateways) {
    require_once __DIR__ . '/includes/class-coinstack-gateway.php';
    $gateways[] = 'CoinStack_Gateway';

    return $gateways;
});

add_action('woocommerce_blocks_payment_method_type_registration', function ($registry) {
    require_once __DIR__ . '/includes/class-coinstack-blocks.php';
    $registry->register(new CoinStack_Blocks());
});

add_filter('plugin_action_links_' . plugin_basename(__FILE__), function ($links) {
    array_unshift($links, '<a href="' . esc_url(admin_url('admin.php?page=wc-settings&tab=checkout&section=coinstack')) . '">' . esc_html__('Settings', 'coinstack-for-woocommerce') . '</a>');

    return $links;
});

add_action('woocommerce_api_coinstack', 'coinstack_webhook');
add_action('template_redirect', 'coinstack_return');
add_action('woocommerce_order_status_cancelled', 'coinstack_cancelled', 10, 2);
add_action('action_scheduler_init', 'coinstack_schedule');
add_action('coinstack_sync', 'coinstack_cron');

register_deactivation_hook(__FILE__, function () {
    if (function_exists('as_unschedule_all_actions')) {
        as_unschedule_all_actions('coinstack_sync');
    }
});