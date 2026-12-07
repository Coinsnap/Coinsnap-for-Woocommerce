<?php
if ( ! defined( 'ABSPATH' ) ) exit;
// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Test file executed via CLI, not loaded in production.
// Standalone test (no WordPress needed): php tests/OrderStatesRenderTest.php
// The order states field must render without PHP warnings before the merchant has ever saved
// the settings (option coinsnap_order_states missing, get_option() returns false).
declare(strict_types=1);
namespace {
    if (PHP_SAPI !== 'cli') { exit; }
    // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Test file executed via CLI.
    $GLOBALS['t_options'] = [];
    // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound -- Test file executed via CLI, declaring mock functions.
    function _x($text, $context = '', $domain = '') { return $text; }
    // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound -- Test file executed via CLI, declaring mock functions.
    function esc_attr($s) { return htmlspecialchars((string) $s, ENT_QUOTES); }
    // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound -- Test file executed via CLI, declaring mock functions.
    function esc_html($s) { return htmlspecialchars((string) $s, ENT_QUOTES); }
    // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound -- Test file executed via CLI, declaring mock functions.
    function get_option($name, $default = false) { return $GLOBALS['t_options'][$name] ?? $default; }
    // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound -- Test file executed via CLI, declaring mock functions.
    function wc_get_order_statuses() {
        return ['wc-pending' => 'Pending payment', 'wc-on-hold' => 'On hold', 'wc-completed' => 'Completed', 'wc-cancelled' => 'Cancelled'];
    }

    require __DIR__ . '/../includes/Helper/OrderStates.php';

    // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Test file executed via CLI.
    $failures = 0;
    // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Test file executed via CLI.
    $problems = [];
    // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_set_error_handler -- Test code that verifies the absence of PHP warnings.
    set_error_handler(function ($no, $str, $file, $line) use (&$problems) {
        $problems[] = "$str ($file:$line)";
        return true;
    });

    // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Test file executed via CLI.
    $render = function (): string {
        ob_start();
        (new \Coinsnap\WC\Helper\OrderStates())->renderOrderStatesHtml(['id' => 'coinsnap_order_states']);
        return (string) ob_get_clean();
    };

    // 1. Option never saved: no warnings, defaults are selected.
    // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Test file executed via CLI.
    $html = $render();
    if ($problems !== []) {
        $failures++;
        echo "FAIL missing option produces PHP warnings:\n  " . esc_html(implode("\n  ", array_unique($problems))) . "\n";
    } else {
        echo "PASS missing option renders without warnings\n";
    }
    // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Test file executed via CLI.
    $expect = ['Settled' => 'wc-completed', 'Expired' => 'wc-cancelled', 'Processing' => 'wc-on-hold', 'New' => 'wc-pending'];
    // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Test file executed via CLI.
    foreach ($expect as $state => $wc) {
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Test file executed via CLI.
        $ok = (bool) preg_match('#name="coinsnap_order_states\[' . $state . '\]">.*?<option value="' . $wc . '" selected>#s', $html);
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Test file executed via CLI.
        $failures += $ok ? 0 : 1;
        echo esc_html(($ok ? 'PASS' : 'FAIL') . " default for $state is $wc\n");
    }

    // 2. Saved mapping is shown; a state missing from the saved option falls back to its default.
    // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Test file executed via CLI.
    $problems = [];
    // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Test file executed via CLI.
    $GLOBALS['t_options']['coinsnap_order_states'] = ['Settled' => 'wc-on-hold'];
    // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Test file executed via CLI.
    $html = $render();
    // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Test file executed via CLI.
    $ok = $problems === [] && preg_match('#name="coinsnap_order_states\[Settled\]">.*?<option value="wc-on-hold" selected>#s', $html)
        && preg_match('#name="coinsnap_order_states\[Expired\]">.*?<option value="wc-cancelled" selected>#s', $html);
    // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Test file executed via CLI.
    $failures += $ok ? 0 : 1;
    echo esc_html(($ok ? 'PASS' : 'FAIL') . " saved mapping kept, partial option falls back to defaults" . ($problems ? ': ' . implode('; ', array_unique($problems)) : '') . "\n");

    echo $failures === 0 ? "OK\n" : esc_html("$failures failure(s)\n");
    exit($failures === 0 ? 0 : 1);
}
