<?php
// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Test file executed via CLI, not loaded in production.
// Runs inside WordPress with WooCommerce and this plugin active: wp eval-file tests/RatesIndependenceTest.php
// Coinsnap converts the amount itself, so a coingecko rates service that is down or rate-limited must not
// block a Coinsnap payment. BTCPay still needs the rates; when they are missing that is a result, not a fatal error.
if (!defined('ABSPATH')) { exit; }

// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Test file executed via CLI.
$failures = 0;
// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Test file executed via CLI.
$check = function (bool $ok, string $label) use (&$failures) {
    echo esc_html(($ok ? 'PASS ' : 'FAIL ') . $label) . "\n";
    if (!$ok) { $failures++; }
};
// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Test file executed via CLI.
$loaded = (new ReflectionClass('\Coinsnap\Client\Invoice'))->getFileName();
$check(strpos($loaded, 'coinsnap-for-woocommerce') !== false, "this plugin's library copy is loaded");

// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Test file executed via CLI.
$mode = 'down';
// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Test file executed via CLI.
$geckoCalls = 0;
// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Test file executed via CLI.
$fake = function ($pre, $args, $url) use (&$mode, &$geckoCalls) {
    if (strpos($url, 'coingecko') === false) { return $pre; }
    $geckoCalls++;
    if ($mode === 'down') { return new WP_Error('http_request_failed', 'cURL error 28: timed out'); }
    $body = $mode === 'limit' ? '{"status":{"error_code":429}}' : ($mode === 'garbage' ? '<html>' : wp_json_encode(['rates' => ['btc' => ['value' => 1], 'eur' => ['value' => 90000]]]));
    return ['headers' => new \WpOrg\Requests\Utility\CaseInsensitiveDictionary([]), 'body' => $body, 'response' => ['code' => $mode === 'limit' ? 429 : 200, 'message' => ''], 'cookies' => [], 'filename' => null];
};
add_filter('pre_http_request', $fake, 99, 3);
// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Test file executed via CLI.
$client = new \Coinsnap\Client\Invoice('https://example.invalid', 'k');
// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Test file executed via CLI.
$try = function (...$args) use ($client) {
    try { return $client->checkPaymentData(...$args); } catch (\Throwable $e) { return ['thrown' => get_class($e)]; }
};

foreach (['down', 'limit', 'garbage'] as $mode) {
    // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Test file executed via CLI.
    $geckoCalls = 0;
    // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Test file executed via CLI.
    $r = $try(10.0, 'EUR');
    $check(($r['result'] ?? null) === true, "rates $mode: a Coinsnap payment of 10 EUR is accepted");
    // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Test file executed via CLI.
    $r = $try(0, 'EUR', 'coinsnap', 'calculation');
    $check(($r['result'] ?? null) === true && ($r['min_value'] ?? null) === 0.01, "rates $mode: the Coinsnap minimum is still shown");
    $check($geckoCalls === 0, "rates $mode: Coinsnap makes no rates request");
    // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Test file executed via CLI.
    $r = $try(10.0, 'EUR', 'lightning');
    $check(($r['result'] ?? null) === false && ($r['error'] ?? '') === 'ratesLoadingError', "rates $mode: BTCPay gets an error result, nothing is thrown");
    $check($geckoCalls === 1, "rates $mode: BTCPay asks once, without retries");
}
$mode = 'ok';
// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Test file executed via CLI.
$r = $try(0.001, 'EUR');
$check(($r['result'] ?? null) === false && ($r['error'] ?? '') === 'amountError', 'Coinsnap: an amount under the minimum is still refused');
// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Test file executed via CLI.
$r = $try(10.0, 'XYZ');
$check(($r['result'] ?? null) === false && ($r['error'] ?? '') === 'currencyError', 'Coinsnap: an unsupported currency is still refused');
// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Test file executed via CLI.
$r = $try(10.0, 'EUR', 'lightning');
$check(($r['result'] ?? null) === true && isset($r['rate']), 'BTCPay with rates: accepted, with a rate');

remove_filter('pre_http_request', $fake, 99);
echo $failures === 0 ? "ALL PASSED\n" : esc_html("FAILURES: {$failures}\n");
if ($failures > 0) { exit(1); }
