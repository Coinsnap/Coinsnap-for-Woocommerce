<?php
// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Test file executed via CLI, not loaded in production.
// Runs inside WordPress with WooCommerce and this plugin active: wp eval-file tests/EmptyStoreWebhookTest.php
// Coinsnap answers the webhook list of a store without webhooks with 400 {"message":"No webhooks found."},
// not with 200 []. That reply means "no webhook", so the webhook must be registered. Every other error on
// the list stays an error and creates nothing. No real API: every HTTP call is answered by a fake.
if (!defined('ABSPATH')) { exit; }

use Coinsnap\WC\Helper\CoinsnapApiWebhook;

// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Test file executed via CLI.
$failures = 0;
// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Test file executed via CLI.
$check = function (bool $ok, string $label) use (&$failures) {
    echo esc_html(($ok ? 'PASS ' : 'FAIL ') . $label) . "\n";
    if (!$ok) { $failures++; }
};

// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Test file executed via CLI.
$keys = ['coinsnap_provider', CoinsnapApiWebhook::OPTION, 'coinsnap_webhook', 'coinsnap_wc_webhook_rotated', 'coinsnap_wc_rotate_error'];
// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Test file executed via CLI.
$saved = [];
// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Test file executed via CLI.
foreach ($keys as $k) { $saved[$k] = get_option($k, null); }

// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Test file executed via CLI.
$calls = [];
// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Test file executed via CLI.
$list = [400, ['message' => 'No webhooks found.']];
// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Test file executed via CLI.
$fake = function ($pre, $args, $url) use (&$calls, &$list) {
    $method = $args['method'] ?? 'GET';
    $calls[] = $method . ' ' . $url;
    $reply = function ($body, $code = 200) {
        return ['headers' => new \WpOrg\Requests\Utility\CaseInsensitiveDictionary(['content-type' => 'application/json']),
            'body' => wp_json_encode($body), 'response' => ['code' => $code, 'message' => ''], 'cookies' => [], 'filename' => null];
    };
    if (preg_match('~/webhooks$~', $url) && $method === 'GET') {
        return $reply($list[1], $list[0]);
    }
    if (preg_match('~/webhooks$~', $url) && $method === 'POST') {
        return $reply(['id' => '7', 'secret' => 'NEWSECRET', 'url' => WC()->api_request_url('coinsnap'), 'events' => ['New']]);
    }
    return $reply(['storeId' => 'fake-store', 'name' => 'Store']);
};
add_filter('pre_http_request', $fake, 10, 3);

// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Test file executed via CLI.
$posted = function () use (&$calls) {
    return count(array_filter($calls, function ($c) { return strpos($c, 'POST ') === 0 && substr($c, -9) === '/webhooks'; }));
};
// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Test file executed via CLI.
$connect = function (string $apiUrl) {
    try {
        if (CoinsnapApiWebhook::webhookExists($apiUrl, 'fake-key', 'fake-store')) {
            return 'exists';
        }
        return CoinsnapApiWebhook::registerWebhook($apiUrl, 'fake-key', 'fake-store') ? 'registered' : 'register failed';
    } catch (\Throwable $e) {
        return 'error ' . $e->getCode();
    }
};
// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Test file executed via CLI.
$reset = function () use (&$calls) {
    delete_option(CoinsnapApiWebhook::OPTION);
    delete_option('coinsnap_webhook');
    $calls = [];
};

update_option('coinsnap_provider', 'coinsnap');

// 1. A store without webhooks (400 "No webhooks found."): the webhook is registered and stored.
$reset();
// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Test file executed via CLI.
$result = $connect(COINSNAP_SERVER_URL);
$check($result === 'registered', 'empty store: the webhook is registered (got: ' . $result . ')');
$check($posted() === 1, 'empty store: one webhook is created');
// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Test file executed via CLI.
$stored = get_option(CoinsnapApiWebhook::OPTION);
$check(is_array($stored) && ($stored['id'] ?? '') === '7' && ($stored['secret'] ?? '') === 'NEWSECRET', 'empty store: id and secret are stored');

// 2. Real API errors on the list are still errors: nothing is created.
// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Test file executed via CLI.
foreach ([[401, ['message' => 'Unauthorized']], [403, ['message' => 'Forbidden']], [429, ['message' => 'Too many requests']], [500, ['error' => 'x']], [400, ['message' => 'Store ID is required.']]] as $case) {
    $reset();
    // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Test file executed via CLI.
    $list = $case;
    // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Test file executed via CLI.
    $result = $connect(COINSNAP_SERVER_URL);
    // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Test file executed via CLI.
    $label = $case[0] . ' "' . ($case[1]['message'] ?? 'error') . '" on the list';
    $check($result === 'error ' . $case[0], $label . ' stays an error (got: ' . $result . ')');
    $check($posted() === 0, $label . ': no webhook is created');
}

// 3. BTCPay is unchanged: any 400 on its list stays an error.
$reset();
// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Test file executed via CLI.
$list = [400, ['message' => 'No webhooks found.']];
// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Test file executed via CLI.
$result = $connect('https://btcpay.example');
$check($result === 'error 400', 'BTCPay: a 400 on the list stays an error (got: ' . $result . ')');
$check($posted() === 0, 'BTCPay: no webhook is created');

remove_filter('pre_http_request', $fake, 10);
// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Test file executed via CLI.
foreach ($saved as $k => $v) { if ($v === null) { delete_option($k); } else { update_option($k, $v); } }

echo $failures === 0 ? "ALL PASSED\n" : esc_html("FAILURES: {$failures}\n");
if ($failures > 0) { exit(1); }
