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
function wp_parse_url($url, $component = -1) { return parse_url($url, $component); }
function esc_attr($s) { return htmlspecialchars((string) $s, ENT_QUOTES); }
function wp_json_encode($v) { return json_encode($v); }
function number_format_i18n($n, $d = 0) { return number_format((float) $n, $d); }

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


require dirname(__DIR__) . '/includes/payload.php';
require dirname(__DIR__) . '/includes/renderer.php';
use Honeill\QrCodes\Vendor\chillerlan\QRCode\QRCode;

function build_error($type, $fields) {
    try {
        Honeill_Qr_Codes_Payload::build($type, $fields);
        return '';
    } catch (InvalidArgumentException $e) {
        return $e->getMessage();
    }
}

// Payloads
check('link: https kept as typed', Honeill_Qr_Codes_Payload::build('url', array('url' => 'https://example.com/a?b=1')) === 'https://example.com/a?b=1');
check('link: javascript:, data:, relative and spaced addresses are refused', build_error('url', array('url' => 'javascript:alert(1)')) !== '' && build_error('url', array('url' => 'data:text/html,x')) !== '' && build_error('url', array('url' => '/menu')) !== '' && build_error('url', array('url' => 'https://exa mple.com')) !== '');
check('Wi-Fi: special characters escaped', Honeill_Qr_Codes_Payload::build('wifi', array('ssid' => 'Cafe;"Wi:Fi"', 'password' => 'p\\a,ss', 'security' => 'WPA')) === 'WIFI:T:WPA;S:Cafe\;\\"Wi\\:Fi\\";P:p\\\\a\\,ss;;');
check('Wi-Fi: open network has no password; hidden flag', Honeill_Qr_Codes_Payload::build('wifi', array('ssid' => 'Guest', 'security' => 'nopass', 'hidden' => true)) === 'WIFI:T:nopass;S:Guest;H:true;;');
check('Wi-Fi: secured network without a password is refused', build_error('wifi', array('ssid' => 'Office', 'security' => 'WPA')) !== '');
$vcard = Honeill_Qr_Codes_Payload::build('vcard', array('name' => 'Hayden O\'Neill', 'org' => 'HON; Ltd', 'phone' => '+44 7700 900123', 'email' => 'h@example.com'));
check('contact card: vCard 3.0 with escaped values and CRLF lines', strpos($vcard, "BEGIN:VCARD\r\nVERSION:3.0\r\nN:O'Neill;Hayden;;;\r\nFN:Hayden O'Neill\r\nORG:HON\; Ltd\r\n") === 0 && substr($vcard, -9) === 'END:VCARD');
check('email: mailto with encoded subject and body', Honeill_Qr_Codes_Payload::build('email', array('to' => 'a@example.com', 'subject' => 'Hi there', 'body' => 'A&B')) === 'mailto:a@example.com?subject=Hi%20there&body=A%26B');
check('email: invalid address refused', build_error('email', array('to' => 'not-an-email')) !== '');
check('phone and SMS keep digits and a leading +', Honeill_Qr_Codes_Payload::build('phone', array('number' => '+44 (0)191 123 4567')) === 'tel:+4401911234567' && Honeill_Qr_Codes_Payload::build('sms', array('number' => '07700 900123', 'message' => 'Hi')) === 'SMSTO:07700900123:Hi');
check('map: geo URI, out-of-range refused', Honeill_Qr_Codes_Payload::build('map', array('lat' => '55.1270', 'lng' => '-1.5100')) === 'geo:55.127,-1.51' && build_error('map', array('lat' => '91', 'lng' => '0')) !== '');
$event = Honeill_Qr_Codes_Payload::build('event', array('title' => 'Launch, party', 'start' => '2027-01-15 18:00 UTC'));
check('event: VEVENT in UTC, one hour by default, escaped', strpos($event, "SUMMARY:Launch\\, party\r\nDTSTART:20270115T180000Z\r\nDTEND:20270115T190000Z") !== false);
check('unknown type refused', build_error('fax', array()) !== '');

// UTM
check('UTM added to a plain link', Honeill_Qr_Codes_Payload::with_utm('https://e.com/menu', array('utm_source' => 'poster', 'utm_medium' => 'qr')) === 'https://e.com/menu?utm_source=poster&utm_medium=qr');
check('UTM: existing parameters win, others appended, fragment kept', Honeill_Qr_Codes_Payload::with_utm('https://e.com/?a=1&utm_source=flyer#top', array('utm_source' => 'poster', 'utm_campaign' => 'summer menu')) === 'https://e.com/?a=1&utm_source=flyer&utm_campaign=summer%20menu#top');
check('UTM: nothing to add leaves the link alone', Honeill_Qr_Codes_Payload::with_utm('https://e.com/', array('utm_source' => '')) === 'https://e.com/');

// Captions
check('caption never shows a Wi-Fi password unless asked', Honeill_Qr_Codes_Payload::caption('wifi', array('ssid' => 'Cafe', 'password' => 'secret')) === 'Wi-Fi: Cafe' && strpos(Honeill_Qr_Codes_Payload::caption('wifi', array('ssid' => 'Cafe', 'password' => 'secret'), true), 'secret') !== false);

// Renderer
check('WCAG contrast: black on white is 21:1', abs(Honeill_Qr_Codes_Renderer::contrast('#000000', '#ffffff') - 21) < 0.01);
check('style: bad colours fall back, short hex expands, a logo forces error correction H', Honeill_Qr_Codes_Renderer::normalise(array('fg' => 'red', 'bg' => '#FFF', 'logo' => 5, 'ecc' => 'L')) === array_merge(Honeill_Qr_Codes_Renderer::DEFAULTS, array('bg' => '#ffffff', 'logo' => 5, 'ecc' => 'H')));
check('logo space matches the code\'s parity so it sits centred', Honeill_Qr_Codes_Renderer::logo_modules(29, 20) % 2 === 1 && Honeill_Qr_Codes_Renderer::logo_modules(30, 20) % 2 === 0);
$svg = Honeill_Qr_Codes_Renderer::svg('https://example.com', array(), 'QR code: "Menu" <b>');
check('SVG has role="img" and an escaped aria-label', strpos($svg, 'role="img" aria-label="QR code: &quot;Menu&quot; &lt;b&gt;"') !== false);
check('SVG without a label is hidden from screen readers', strpos(Honeill_Qr_Codes_Renderer::svg('x', array()), 'aria-hidden="true"') !== false);
check('too much content gives a plain error', (function () { try { Honeill_Qr_Codes_Renderer::matrix(str_repeat('x', 3000), array()); return false; } catch (InvalidArgumentException $e) { return strpos($e->getMessage(), 'too much content') !== false; } })());
if (function_exists('imagecreatetruecolor')) {
    foreach (array(array(), array('shape' => 'rounded', 'eye' => 'rounded'), array('shape' => 'dots'), array('fg' => '#1d2b5c', 'gradient' => '#8a2be2'), array('fg' => '#ffffff', 'bg' => '#1d2b5c')) as $style) {
        $c = Honeill_Qr_Codes_Renderer::check('https://example.com/menu?utm_source=qr', $style);
        check('scan check passes: ' . (json_encode($style) ?: ''), $c['errors'] === array());
    }
    $low = Honeill_Qr_Codes_Renderer::check('https://example.com', array('fg' => '#aaaaaa'));
    check('scan check: low contrast is an error', count($low['errors']) >= 1);
    $png = Honeill_Qr_Codes_Renderer::png('https://example.com/print', array(), Honeill_Qr_Codes_Renderer::print_px(5));
    check('PNG at 5 cm is 591 px and reads back', getimagesizefromstring($png)[0] === 591 && (string) (new QRCode())->readFromBlob($png) === 'https://example.com/print');
    check('printed too small warns', count(Honeill_Qr_Codes_Renderer::check(str_repeat('https://example.com/long/', 10), array(), '', 1.5)['warnings']) === 1);
}

echo $failures ? "\n{$failures} check(s) failed.\n" : "\nAll checks passed.\n";
exit($failures ? 1 : 0);
