<?php
/**
 * Logic and Public API contract checks that don't need a WordPress install. WordPress functions are
 * replaced by small stand-ins below. Run: php tests/run.php
 */

define('ABSPATH', __DIR__ . '/');
define('MINUTE_IN_SECONDS', 60);
define('HOUR_IN_SECONDS', 3600);
define('DAY_IN_SECONDS', 86400);

$GLOBALS['options'] = array();
$GLOBALS['filters'] = array();
$GLOBALS['actions'] = array();
function add_action($hook, $cb) { $GLOBALS['actions'][$hook][] = $cb; }
function add_filter($hook, $cb) { $GLOBALS['filters'][$hook][] = $cb; }
function apply_filters($hook, $value, ...$args) { foreach ($GLOBALS['filters'][$hook] ?? array() as $cb) { $value = $cb($value, ...$args); } return $value; }
function register_activation_hook(...$a) {}
function register_deactivation_hook(...$a) {}
function plugin_basename($f) { return basename(dirname($f)) . '/' . basename($f); }
function __($s) { return $s; }
function esc_html__($s) { return $s; }
function esc_html($s) { return htmlspecialchars((string) $s, ENT_QUOTES); }
function esc_url($s) { return (string) $s; }
function admin_url($p = '') { return 'https://example.test/wp-admin/' . $p; }
function get_option($k, $d = false) { return $GLOBALS['options'][$k] ?? $d; }
function wp_hash($s) { return hash('sha256', 'salt' . $s); }

$failures = 0;
function check($label, $ok) {
    global $failures;
    echo ($ok ? 'ok   ' : 'FAIL ') . $label . "\n";
    if (!$ok) {
        $failures++;
    }
}

require dirname(__DIR__) . '/honeill-qr-codes.php';

check('version constant matches the plugin header', preg_match('/^ \* Version: (\S+)$/m', (string) file_get_contents(HONEILL_QR_CODES_FILE), $m) === 1 && $m[1] === HONEILL_QR_CODES_VERSION);
check('readme Stable tag matches the version', preg_match('/^Stable tag: (\S+)$/m', (string) file_get_contents(dirname(__DIR__) . '/readme.txt'), $m) === 1 && $m[1] === HONEILL_QR_CODES_VERSION);

$links = apply_filters('plugin_action_links_' . plugin_basename(HONEILL_QR_CODES_FILE), array('<a>Deactivate</a>'));
check('Plugins screen row starts with a Settings link', count($links) === 2 && strpos($links[0], 'options-general.php?page=honeill-qr-codes') !== false && strpos($links[0], '>Settings<') !== false);

$redacted = Honeill_Qr_Codes_Logger::redact(array('pass' => 'hunter2', 'wifi' => array('password' => 'x'), 'slug' => 'menu'));
check('logger redacts Wi-Fi passwords', $redacted['pass'] === '[redacted]' && $redacted['wifi']['password'] === '[redacted]' && $redacted['slug'] === 'menu');

require dirname(__DIR__) . '/vendor-prefixed/autoload.php';
$options = new Honeill\QrCodes\Vendor\chillerlan\QRCode\QROptions(array('outputBase64' => false));
$svg = (new Honeill\QrCodes\Vendor\chillerlan\QRCode\QRCode($options))->render('https://example.com');
check('bundled library renders under the prefixed namespace', strpos($svg, '<svg') !== false);
check('the library is not loaded under its own namespace (no clash with other plugins)', !class_exists('chillerlan\QRCode\QRCode', false));

echo $failures ? "\n{$failures} check(s) failed.\n" : "\nAll checks passed.\n";
exit($failures ? 1 : 0);
