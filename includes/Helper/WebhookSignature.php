<?php
namespace Coinsnap\WC\Helper;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Checks the signature of a Coinsnap webhook.
 *
 * Kept in this plugin's own namespace on purpose. The Coinsnap\Client classes are shared by name with
 * the other Coinsnap plugins, and WordPress loads whichever plugin's copy comes first; an older copy of
 * Coinsnap\Client\Webhook has no timestamped check, and calling it there ended every webhook in a fatal error.
 */
class WebhookSignature {

    /**
     * X-Coinsnap-Signature: "t=<unix time>,v1=<hex>", where v1 is the HMAC-SHA256 of "<t>.<body>".
     * A signature whose time is more than $maxAge seconds from now is refused.
     */
    public static function isTimestampedValid(string $requestBody, string $signatureHeader, string $secret, int $maxAge = 300, ?int $now = null): bool {
        if ($requestBody === '' || $signatureHeader === '' || $secret === '') {
            return false;
        }
        parse_str(str_replace(',', '&', $signatureHeader), $parts);
        $t = (int) ($parts['t'] ?? 0);
        $v1 = is_string($parts['v1'] ?? null) ? $parts['v1'] : '';
        $now = $now ?? time();
        if ($t <= 0 || $v1 === '' || abs($now - $t) > $maxAge) {
            return false;
        }
        return hash_equals(hash_hmac('sha256', $t . '.' . $requestBody, $secret), $v1);
    }
}
