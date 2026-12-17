<?php
// Runs inside WordPress with WooCommerce and this plugin active: wp eval-file tests/WebhookSignatureTest.php
// The Coinsnap\Client classes are shared by name with the other Coinsnap plugins and the copy that loads
// first wins. The webhook's signature check must therefore not depend on a method only this plugin's copy has.
if (!defined('ABSPATH')) { exit; }

use Coinsnap\WC\Helper\WebhookSignature;

$failures = 0;
$check = function (bool $ok, string $label) use (&$failures) {
    echo ($ok ? 'PASS ' : 'FAIL ') . $label . "\n";
    if (!$ok) { $failures++; }
};

$secret = 'test-secret';
$body = '{"type":"Settled","invoiceId":"INV1"}';
$now = 1800000000;
$sign = function (int $t, ?string $b = null) use ($secret, $body) {
    return 't=' . $t . ',v1=' . hash_hmac('sha256', $t . '.' . ($b ?? $body), $secret);
};

$check(WebhookSignature::isTimestampedValid($body, $sign($now), $secret, 300, $now), 'a fresh, correctly signed webhook is accepted');
$check(!WebhookSignature::isTimestampedValid($body, $sign($now, $body . ' '), $secret, 300, $now), 'a changed body is refused');
$check(!WebhookSignature::isTimestampedValid($body, $sign($now), 'other-secret', 300, $now), 'another secret is refused');
$check(!WebhookSignature::isTimestampedValid($body, $sign($now - 301), $secret, 300, $now), 'a signature older than five minutes is refused');
$check(!WebhookSignature::isTimestampedValid($body, $sign($now + 301), $secret, 300, $now), 'a signature from the future is refused');
$check(WebhookSignature::isTimestampedValid($body, $sign($now - 301), $secret, PHP_INT_MAX, $now), '... and is still recognised as correctly signed, to log it as stale');
$check(!WebhookSignature::isTimestampedValid($body, hash_hmac('sha256', $body, $secret), $secret, 300, $now), 'the old header format without a time is refused');
$check(!WebhookSignature::isTimestampedValid($body, '', $secret, 300, $now) && !WebhookSignature::isTimestampedValid('', $sign($now), $secret, 300, $now) && !WebhookSignature::isTimestampedValid($body, $sign($now), '', 300, $now), 'empty body, header or secret is refused');

$dir = dirname(__DIR__) . '/includes/';
$own = file_get_contents($dir . 'Helper/CoinsnapApiHelper.php') . file_get_contents($dir . 'Gateway/AbstractGateway.php');
$check(strpos($own, 'isTimestampedSignatureValid') === false, 'the plugin does not call the shared client class for the timestamped check');

echo $failures === 0 ? "ALL PASSED\n" : $failures . " FAILED\n";
