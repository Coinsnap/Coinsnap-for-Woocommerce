<?php
// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Test file executed via CLI, not loaded in production.
// Runs inside WordPress with WooCommerce and this plugin active: wp eval-file tests/ApiReasonTest.php
// When the payment server refuses a webhook, the admin and the log get its reason ("Webhook URL must be a
// valid HTTPS URL.", "... is not reachable", "This store has reached its webhook limit") as plain text of at
// most 200 characters, never the API key, the secret or the raw reply. No real API: all HTTP is faked.
if (!defined('ABSPATH')) { exit; }

use Coinsnap\WC\Helper\CoinsnapApiHelper;
use Coinsnap\WC\Helper\CoinsnapApiWebhook;

// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Test file executed via CLI.
$failures = 0;
// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Test file executed via CLI.
$check = function (bool $ok, string $label) use (&$failures) {
    echo esc_html(($ok ? 'PASS ' : 'FAIL ') . $label) . "\n";
    if (!$ok) { $failures++; }
};
// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Test file executed via CLI.
$keys = ['coinsnap_provider', CoinsnapApiWebhook::OPTION, 'coinsnap_wc_webhook_rotated', 'coinsnap_wc_rotate_error'];
// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Test file executed via CLI.
$saved = [];
// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Test file executed via CLI.
foreach ($keys as $k) { $saved[$k] = get_option($k, null); }

// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Test file executed via CLI.
$create = [400, ['message' => 'Webhook URL must be a valid HTTPS URL.', 'field' => 'url']];
// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Test file executed via CLI.
$fake = function ($pre, $args, $url) use (&$create) {
    $reply = function ($body, $code = 200) {
        return ['headers' => new \WpOrg\Requests\Utility\CaseInsensitiveDictionary(['content-type' => 'application/json']),
            'body' => is_string($body) ? $body : wp_json_encode($body), 'response' => ['code' => $code, 'message' => ''], 'cookies' => [], 'filename' => null];
    };
    if ($create === 'down') {
        return new WP_Error('http_request_failed', 'cURL error 28: timed out');
    }
    return $reply($create[1], $create[0]);
};
add_filter('pre_http_request', $fake, 10, 3);
update_option('coinsnap_provider', 'coinsnap');
delete_option(CoinsnapApiWebhook::OPTION);

// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Test file executed via CLI.
$register = function () {
    return CoinsnapApiWebhook::registerWebhook(COINSNAP_SERVER_URL, 'SECRETKEY123', 'fake-store');
};

$check($register() === null, 'a refused webhook is not registered');
$check(CoinsnapApiWebhook::$lastError === 'HTTP 400: Webhook URL must be a valid HTTPS URL.', 'non-HTTPS refusal: status and reason are kept (got: ' . CoinsnapApiWebhook::$lastError . ')');
$check(get_option(CoinsnapApiWebhook::OPTION) === false, 'nothing is stored for a refused webhook');

// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Test file executed via CLI.
$create = [403, ['message' => 'This store has reached its webhook limit. Please contact support to raise it.']];
$register();
$check(CoinsnapApiWebhook::$lastError === 'HTTP 403: This store has reached its webhook limit. Please contact support to raise it.', 'webhook limit: status and reason are kept');

// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Test file executed via CLI.
$create = [400, ['message' => '<script>alert(1)</script><b>Bad</b> ' . str_repeat('x', 400)]];
$register();
$check(strpos(CoinsnapApiWebhook::$lastError, '<') === false, 'HTML in the reason is removed');
$check(strlen(CoinsnapApiWebhook::$lastError) <= 200 + strlen('HTTP 400: '), 'the reason is capped at 200 characters');

// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Test file executed via CLI.
$create = [500, '<html>Server error SECRETKEY123</html>'];
$register();
$check(CoinsnapApiWebhook::$lastError === 'HTTP 500', 'a reply without a message gives the status only, not the raw body');

// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Test file executed via CLI.
$create = [400, ['errors' => [['message' => "Webhook couldn't be created."]]]];
$register();
$check(CoinsnapApiWebhook::$lastError === "HTTP 400: Webhook couldn't be created.", 'the reason is also read from errors[0].message');

// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Test file executed via CLI.
$create = 'down';
$check($register() === null, 'an unreachable server does not throw');
$check(CoinsnapApiWebhook::$lastError !== '' && strpos(CoinsnapApiWebhook::$lastError, 'cURL') === false, 'unreachable server: a fixed text, not the transport error');

$check(CoinsnapApiHelper::apiReason(new \RuntimeException('SECRETKEY123')) === '', 'other errors have no API reason');

remove_filter('pre_http_request', $fake, 10);
// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Test file executed via CLI.
foreach ($saved as $k => $v) { if ($v === null) { delete_option($k); } else { update_option($k, $v); } }
echo $failures === 0 ? "ALL PASSED\n" : esc_html("FAILURES: {$failures}\n");
if ($failures > 0) { exit(1); }
