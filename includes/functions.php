<?php

if (!defined('ABSPATH')) {
    exit;
}

const COINSTACK_API_URL = 'https://coinstack.net/api/v1';
const COINSTACK_EVENTS = ['checkout.confirming', 'checkout.partial', 'checkout.completed', 'checkout.expired', 'checkout.resolved'];
const COINSTACK_OPEN = ['pending', 'partial', 'confirming'];
const COINSTACK_PAID = ['completed', 'resolved'];
const COINSTACK_RECHECK_DAYS = 3;
const COINSTACK_CURRENCIES = [
    'USD' => 2, 'EUR' => 2, 'GBP' => 2, 'CAD' => 2, 'AUD' => 2, 'NZD' => 2, 'CHF' => 2, 'JPY' => 0,
    'CNY' => 2, 'HKD' => 2, 'SGD' => 2, 'SEK' => 2, 'NOK' => 2, 'DKK' => 2, 'INR' => 2, 'KRW' => 0,
    'BRL' => 2, 'MXN' => 2, 'AED' => 2, 'SAR' => 2, 'KWD' => 3, 'BHD' => 3, 'AFN' => 0, 'ALL' => 0,
    'AMD' => 2, 'ANG' => 2, 'AOA' => 2, 'ARS' => 2, 'AWG' => 2, 'AZN' => 2, 'BAM' => 2, 'BBD' => 2,
    'BDT' => 2, 'BGN' => 2, 'BIF' => 0, 'BMD' => 2, 'BND' => 2, 'BOB' => 2, 'BSD' => 2, 'BTN' => 2,
    'BWP' => 2, 'BZD' => 2, 'CDF' => 2, 'CLP' => 0, 'COP' => 0, 'CRC' => 2, 'CVE' => 2, 'CZK' => 2,
    'DJF' => 0, 'DOP' => 2, 'DZD' => 2, 'EGP' => 2, 'ERN' => 2, 'ETB' => 2, 'FJD' => 2, 'FKP' => 2,
    'GEL' => 2, 'GHS' => 2, 'GIP' => 2, 'GMD' => 2, 'GNF' => 0, 'GTQ' => 2, 'GYD' => 2, 'HNL' => 2,
    'HTG' => 2, 'HUF' => 0, 'IDR' => 0, 'ILS' => 2, 'IQD' => 0, 'ISK' => 0, 'JMD' => 2, 'JOD' => 3,
    'KES' => 2, 'KGS' => 2, 'KHR' => 2, 'KMF' => 0, 'KYD' => 2, 'KZT' => 2, 'LAK' => 0, 'LBP' => 0,
    'LKR' => 2, 'LRD' => 2, 'LSL' => 2, 'LYD' => 3, 'MAD' => 2, 'MDL' => 2, 'MGA' => 0, 'MKD' => 2,
    'MMK' => 0, 'MNT' => 2, 'MOP' => 2, 'MRU' => 2, 'MUR' => 2, 'MVR' => 2, 'MWK' => 2, 'MYR' => 2,
    'MZN' => 2, 'NAD' => 2, 'NGN' => 2, 'NIO' => 2, 'NPR' => 2, 'OMR' => 3, 'PAB' => 2, 'PEN' => 2,
    'PGK' => 2, 'PHP' => 2, 'PKR' => 0, 'PLN' => 2, 'PYG' => 0, 'QAR' => 2, 'RON' => 2, 'RSD' => 2,
    'RUB' => 2, 'RWF' => 0, 'SBD' => 2, 'SCR' => 2, 'SDG' => 2, 'SHP' => 2, 'SOS' => 0, 'SRD' => 2,
    'SSP' => 2, 'SVC' => 2, 'SZL' => 2, 'THB' => 2, 'TJS' => 2, 'TMT' => 2, 'TND' => 3, 'TOP' => 2,
    'TRY' => 2, 'TTD' => 2, 'TWD' => 2, 'TZS' => 2, 'UAH' => 2, 'UGX' => 0, 'UYU' => 2, 'UZS' => 2,
    'VND' => 0, 'VUV' => 0, 'WST' => 2, 'XAF' => 0, 'XCD' => 2, 'XOF' => 0, 'XPF' => 0, 'YER' => 0,
    'ZAR' => 2, 'ZMW' => 2,
];

class CoinStack_Exception extends Exception
{
    public $status;

    public function __construct($message, $status = 0)
    {
        parent::__construct($message);
        $this->status = $status;
    }
}

function coinstack_webhook()
{
    if (sanitize_text_field(wp_unslash($_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST') {
        coinstack_respond(405, 'Method not allowed.');
    }

    $event = json_decode((string) file_get_contents('php://input', false, null, 0, 65536), true);
    $checkout = is_array($event) && is_array($event['data']['checkout'] ?? null) ? $event['data']['checkout'] : [];
    $checkoutId = (string) ($checkout['checkout_id'] ?? '');
    $order = wc_get_order(absint($checkout['metadata']['order_id'] ?? 0));
    $checkouts = $order ? $order->get_meta('_coinstack_checkouts') : null;

    if (!is_array($checkouts) || !isset($checkouts[$checkoutId])) {
        coinstack_respond(200, 'Not a checkout from this site.');
    }

    try {
        coinstack_sync(coinstack_ensure_connected(coinstack_api_key()), $order->get_id(), $checkoutId);
    } catch (Throwable $exception) {
        coinstack_log_error('Checkout ' . $checkoutId . ': ' . $exception->getMessage());
        coinstack_respond(503, 'Try again later.');
    }

    coinstack_respond(200, 'OK');
}

function coinstack_return()
{
    if (!is_order_received_page() || !isset($_GET['key'])) {
        return;
    }

    $order = wc_get_order(absint(get_query_var('order-received')));

    if (!$order || $order->get_payment_method() !== 'coinstack' || !hash_equals($order->get_order_key(), sanitize_text_field(wp_unslash($_GET['key'])))) {
        return;
    }

    try {
        coinstack_refresh(coinstack_api_key(), $order);
    } catch (CoinStack_Exception $exception) {
        coinstack_log_error('Order ' . $order->get_id() . ': ' . $exception->getMessage());
    }
}

function coinstack_cancelled($orderId, $order)
{
    $checkouts = $order->get_meta('_coinstack_checkouts');

    if (!is_array($checkouts)) {
        return;
    }

    foreach ($checkouts as $checkoutId => $saved) {
        if ($saved['status'] !== 'pending') {
            continue;
        }

        try {
            coinstack_request(coinstack_api_key(), 'POST', '/checkouts/' . rawurlencode($checkoutId) . '/expire');
        } catch (CoinStack_Exception $exception) {
            coinstack_log_error('Order ' . $orderId . ': checkout ' . $checkoutId . ' could not be expired: ' . $exception->getMessage());
        }
    }
}

function coinstack_schedule()
{
    if (!as_has_scheduled_action('coinstack_sync')) {
        as_schedule_recurring_action(time(), 300, 'coinstack_sync', [], 'coinstack', true);
    }
}

function coinstack_cron()
{
    $apiKey = coinstack_api_key();

    if ($apiKey === '') {
        return;
    }

    try {
        coinstack_ensure_connected($apiKey);
    } catch (CoinStack_Exception $exception) {
        coinstack_log_error($exception->getMessage());
        return;
    }

    $orders = wc_get_orders([
        'payment_method' => 'coinstack',
        'status' => ['pending', 'on-hold'],
        'date_created' => '>' . (time() - COINSTACK_RECHECK_DAYS * DAY_IN_SECONDS),
        'limit' => 100,
    ]);

    foreach ($orders as $order) {
        try {
            coinstack_refresh($apiKey, $order);
        } catch (CoinStack_Exception $exception) {
            coinstack_log_error('Order ' . $order->get_id() . ': ' . $exception->getMessage());
        }
    }
}

function coinstack_request($apiKey, $method, $path, $body = null)
{
    $args = [
        'method' => $method,
        'timeout' => 30,
        'headers' => ['Authorization' => 'Bearer ' . $apiKey, 'Accept' => 'application/json'],
    ];

    if ($body !== null) {
        $args['headers']['Content-Type'] = 'application/json';
        $args['body'] = wp_json_encode($body);
    }

    $response = wp_remote_request(COINSTACK_API_URL . $path, $args);

    if (is_wp_error($response)) {
        throw new CoinStack_Exception(esc_html('Could not reach CoinStack: ' . $response->get_error_message()));
    }

    $status = wp_remote_retrieve_response_code($response);
    $payload = json_decode(wp_remote_retrieve_body($response), true);

    if (!is_array($payload) || !array_key_exists('success', $payload)) {
        throw new CoinStack_Exception(esc_html('CoinStack sent an unexpected response (HTTP ' . $status . ').'), (int) $status);
    }

    if (!$payload['success']) {
        throw new CoinStack_Exception(esc_html(is_string($payload['response']) ? $payload['response'] : 'Request failed'), (int) $status);
    }

    return $payload['response'];
}

function coinstack_respond($status, $message)
{
    status_header($status);
    header('Content-Type: text/plain; charset=UTF-8');
    echo esc_html($message);
    exit;
}

function coinstack_log_error($message)
{
    wc_get_logger()->error($message, ['source' => 'coinstack']);
}

function coinstack_api_key()
{
    $settings = get_option('woocommerce_coinstack_settings', []);

    return is_array($settings) ? trim((string) ($settings['api_key'] ?? '')) : '';
}

function coinstack_fingerprint($apiKey)
{
    return hash('sha256', $apiKey . '|' . coinstack_callback_url());
}

function coinstack_site()
{
    return (string) wp_parse_url(home_url(), PHP_URL_HOST);
}

function coinstack_callback_url()
{
    return WC()->api_request_url('coinstack');
}

function coinstack_connection_status()
{
    $apiKey = coinstack_api_key();

    if ($apiKey === '') {
        return null;
    }

    $fingerprint = coinstack_fingerprint($apiKey);

    if (get_option('coinstack_connection') === $fingerprint) {
        return ['success', __('Connected. Orders paid with CoinStack are marked paid automatically.', 'coinstack-for-woocommerce')];
    }

    $error = explode("\n", (string) get_option('coinstack_connection_error'), 2);

    if (count($error) === 2 && $error[0] === $fingerprint) {
        return ['error', $error[1]];
    }

    return ['warning', __('Not connected yet. Save your settings to connect.', 'coinstack-for-woocommerce')];
}

function coinstack_connect($apiKey)
{
    $url = coinstack_callback_url();

    if (wp_parse_url($url, PHP_URL_SCHEME) !== 'https') {
        throw new CoinStack_Exception(esc_html__('Your site address must start with https:// so CoinStack can send payment updates to it. Change it under Settings > General.', 'coinstack-for-woocommerce'));
    }

    try {
        $webhooks = coinstack_request($apiKey, 'GET', '/webhooks')['webhooks'];
    } catch (CoinStack_Exception $exception) {
        if ($exception->status === 401) {
            throw new CoinStack_Exception(esc_html__('This API key was not recognized. Copy it again from Developers in your CoinStack dashboard.', 'coinstack-for-woocommerce'));
        }

        if ($exception->status === 403) {
            throw new CoinStack_Exception(esc_html__('This API key is read only. Create a key with write access in your CoinStack dashboard under Developers.', 'coinstack-for-woocommerce'));
        }

        throw $exception;
    }

    foreach ($webhooks as $webhook) {
        if ($webhook['url'] !== $url) {
            continue;
        }

        $events = $webhook['events'];

        if (count($events) === 0 || count(array_diff(COINSTACK_EVENTS, $events)) === 0) {
            return;
        }

        coinstack_request($apiKey, 'PATCH', '/webhooks/' . $webhook['webhook_id'], [
            'url' => $url,
            'events' => array_values(array_unique(array_merge($events, COINSTACK_EVENTS))),
        ]);

        return;
    }

    coinstack_request($apiKey, 'POST', '/webhooks', ['url' => $url, 'events' => COINSTACK_EVENTS]);
}

function coinstack_ensure_connected($apiKey)
{
    if ($apiKey === '') {
        throw new CoinStack_Exception(esc_html__('Enter your CoinStack API key.', 'coinstack-for-woocommerce'));
    }

    $fingerprint = coinstack_fingerprint($apiKey);

    if (get_option('coinstack_connection') === $fingerprint) {
        return $apiKey;
    }

    try {
        coinstack_connect($apiKey);
    } catch (CoinStack_Exception $exception) {
        update_option('coinstack_connection_error', $fingerprint . "\n" . $exception->getMessage(), false);
        throw $exception;
    }

    update_option('coinstack_connection', $fingerprint, false);
    delete_option('coinstack_connection_error');

    return $apiKey;
}

function coinstack_amount($order)
{
    return number_format((float) $order->get_total(), COINSTACK_CURRENCIES[$order->get_currency()] ?? 2, '.', '');
}

function coinstack_checkouts($order)
{
    $checkouts = $order->get_meta('_coinstack_checkouts');

    return is_array($checkouts) ? $checkouts : [];
}

function coinstack_open_checkout($apiKey, $order)
{
    $currency = $order->get_currency();

    if (!array_key_exists($currency, COINSTACK_CURRENCIES)) {
        throw new CoinStack_Exception(esc_html('CoinStack does not accept ' . $currency . '.'));
    }

    $amount = coinstack_amount($order);

    foreach (array_reverse(coinstack_checkouts($order), true) as $checkoutId => $saved) {
        if ($saved['amount'] !== $amount || $saved['currency'] !== $currency || $saved['expires_at'] <= time() + 600 || !in_array($saved['status'], COINSTACK_OPEN, true)) {
            continue;
        }

        $checkout = coinstack_sync($apiKey, $order->get_id(), $checkoutId);

        if (in_array($checkout['status'], COINSTACK_OPEN, true)) {
            return $saved['url'];
        }
    }

    $body = [
        'amount' => $amount,
        'currency' => $currency,
        'reference' => 'WC-' . $order->get_order_number(),
        /* translators: %s: order number */
        'description' => sprintf(__('Order #%s', 'coinstack-for-woocommerce'), $order->get_order_number()),
        'email' => $order->get_billing_email(),
        'success_url' => $order->get_checkout_order_received_url(),
        'cancel_url' => $order->get_cancel_order_url_raw(),
        'metadata' => [
            'source' => 'woocommerce',
            'site' => coinstack_site(),
            'order_id' => (string) $order->get_id(),
            'customer_id' => (string) $order->get_customer_id(),
        ],
    ];

    $hold = (int) get_option('woocommerce_hold_stock_minutes');

    if (get_option('woocommerce_manage_stock') === 'yes' && $hold > 0) {
        $body['expires_at'] = gmdate('Y-m-d\TH:i:s\Z', time() + max(600, $hold * 60));
    }

    try {
        $checkout = coinstack_request($apiKey, 'POST', '/checkouts', $body)['checkout'];
    } catch (CoinStack_Exception $exception) {
        if ($exception->getMessage() !== 'Invalid email') {
            throw $exception;
        }

        unset($body['email']);

        $checkout = coinstack_request($apiKey, 'POST', '/checkouts', $body)['checkout'];
    }

    coinstack_locked($order->get_id(), function () use ($order, $checkout, $amount, $currency) {
        $order = wc_get_order($order->get_id());
        $checkouts = coinstack_checkouts($order);
        $checkouts[$checkout['checkout_id']] = [
            'url' => $checkout['url'],
            'amount' => $amount,
            'currency' => $currency,
            'status' => $checkout['status'],
            'expires_at' => strtotime($checkout['expires_at']),
        ];

        $order->update_meta_data('_coinstack_checkouts', $checkouts);
        $order->save();
        /* translators: 1: checkout ID, 2: amount, 3: currency code */
        $order->add_order_note(sprintf(__('CoinStack checkout %1$s created for %2$s %3$s.', 'coinstack-for-woocommerce'), $checkout['checkout_id'], $amount, $currency));
    });

    return $checkout['url'];
}

function coinstack_refresh($apiKey, $order)
{
    foreach (coinstack_checkouts($order) as $checkoutId => $saved) {
        if (in_array($saved['status'], COINSTACK_OPEN, true)) {
            coinstack_sync($apiKey, $order->get_id(), $checkoutId);
        }
    }
}

function coinstack_sync($apiKey, $orderId, $checkoutId)
{
    return coinstack_locked($orderId, function () use ($apiKey, $orderId, $checkoutId) {
        $checkout = coinstack_request($apiKey, 'GET', '/checkouts/' . rawurlencode($checkoutId))['checkout'];
        $order = wc_get_order($orderId);
        $checkouts = $order ? coinstack_checkouts($order) : [];

        if (!isset($checkouts[$checkoutId]) || $checkouts[$checkoutId]['status'] === $checkout['status']) {
            return $checkout;
        }

        $saved = $checkouts[$checkoutId];
        $checkouts[$checkoutId]['status'] = $checkout['status'];
        $order->update_meta_data('_coinstack_checkouts', $checkouts);

        coinstack_apply($order, $checkout, $saved);

        $order->save();

        return $checkout;
    });
}

function coinstack_apply($order, $checkout, $saved)
{
    $checkoutId = $checkout['checkout_id'];
    $status = $checkout['status'];
    $received = number_format((float) $checkout['received'], 2) . ' / ' . number_format((float) $checkout['value'], 2) . ' USD';

    if (in_array($status, COINSTACK_PAID, true)) {
        if (in_array($saved['status'], COINSTACK_PAID, true)) {
            return;
        }

        if (!$order->has_status(['pending', 'on-hold', 'failed', 'cancelled'])) {
            /* translators: 1: checkout ID, 2: order status */
            $order->add_order_note(sprintf(__('CoinStack checkout %1$s was paid, but this order is already %2$s, so it was not marked paid again. Review it in your CoinStack dashboard.', 'coinstack-for-woocommerce'), $checkoutId, wc_get_order_status_name($order->get_status())));
            return;
        }

        if ($saved['amount'] !== coinstack_amount($order) || $saved['currency'] !== $order->get_currency()) {
            /* translators: 1: checkout ID, 2: amount paid, 3: current order total */
            $order->update_status('on-hold', sprintf(__('CoinStack checkout %1$s was paid for %2$s, but the order total is now %3$s. Review the order before fulfilling it.', 'coinstack-for-woocommerce'), $checkoutId, $saved['amount'] . ' ' . $saved['currency'], coinstack_amount($order) . ' ' . $order->get_currency()));
            return;
        }

        $notes = [];

        if ($status === 'resolved') {
            $notes[] = __('Marked resolved in CoinStack.', 'coinstack-for-woocommerce');
        }

        if (!empty($checkout['overpaid'])) {
            $notes[] = __('The customer overpaid.', 'coinstack-for-woocommerce');
        }

        if (!empty($checkout['late'])) {
            $notes[] = __('The payment arrived after the rate lock.', 'coinstack-for-woocommerce');
        }

        if (count($notes) > 0) {
            $order->add_order_note(implode(' ', $notes));
        }

        $order->payment_complete($checkoutId);
        return;
    }

    if ($status === 'confirming') {
        if ($order->has_status(['pending', 'failed'])) {
            /* translators: %s: checkout ID */
            $order->update_status('on-hold', sprintf(__('Payment detected on CoinStack checkout %s, waiting for confirmation.', 'coinstack-for-woocommerce'), $checkoutId));
        }

        return;
    }

    if ($status === 'expired' && (float) $checkout['received'] <= 0) {
        /* translators: %s: checkout ID */
        $note = sprintf(__('CoinStack checkout %s expired without payment.', 'coinstack-for-woocommerce'), $checkoutId);

        if ($saved['status'] === 'confirming' && $order->has_status('on-hold')) {
            $order->update_status('pending', $note);
            return;
        }

        $order->add_order_note($note);
        return;
    }

    if ($status !== 'partial' && $status !== 'expired') {
        return;
    }

    /* translators: 1: checkout ID, 2: amount received of amount due */
    $note = sprintf(__('CoinStack checkout %1$s was partly paid (%2$s), waiting for the rest.', 'coinstack-for-woocommerce'), $checkoutId, $received);

    if ($status === 'expired') {
        /* translators: 1: checkout ID, 2: amount received of amount due */
        $note = sprintf(__('CoinStack checkout %1$s expired after a partial payment (%2$s). Resolve it in your CoinStack dashboard to mark this order paid, or refund the customer.', 'coinstack-for-woocommerce'), $checkoutId, $received);
    }

    if ($order->has_status(['pending', 'failed'])) {
        $order->update_status('on-hold', $note);
        return;
    }

    $order->add_order_note($note);
}

function coinstack_locked($orderId, $callback)
{
    global $wpdb;

    $name = 'coinstack_lock_' . $orderId;

    for ($attempt = 0; ; $attempt++) {
        $wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->options} WHERE option_name = %s AND option_value < %d", $name, time() - 60));

        if ($wpdb->query($wpdb->prepare("INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %d, 'no')", $name, time()))) {
            break;
        }

        if ($attempt === 100) {
            throw new CoinStack_Exception(esc_html('Order ' . $orderId . ' is busy.'));
        }

        usleep(100000);
    }

    wp_cache_flush_runtime();

    try {
        return $callback();
    } finally {
        $wpdb->delete($wpdb->options, ['option_name' => $name]);
    }
}