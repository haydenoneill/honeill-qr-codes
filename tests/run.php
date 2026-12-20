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
function home_url($p = '') { return 'https://example.test' . $p; }
function sanitize_title($s) { return strtolower(trim((string) preg_replace('/[^a-z0-9]+/i', '-', (string) $s), '-')); }
function get_bloginfo($k = '') { return 'Example Café Ltd'; }
function esc_attr($s) { return htmlspecialchars((string) $s, ENT_QUOTES); }
function wp_json_encode($v) { return json_encode($v); }
function number_format_i18n($n, $d = 0) { return number_format((float) $n, $d); }
function add_query_arg($k, $v, $url) { return $url . (strpos($url, '?') === false ? '?' : '&') . rawurlencode($k) . '=' . rawurlencode($v); }
function remove_accents($s) { return $s; }
function wp_check_invalid_utf8($s) { return mb_check_encoding((string) $s, 'UTF-8') ? (string) $s : ''; }
function wp_timezone() { return new DateTimeZone($GLOBALS['options']['timezone_string'] ?? 'UTC'); }
function get_posts($args) { return in_array($args['meta_value'] ?? '', $GLOBALS['taken_slugs'] ?? array(), true) ? array(99) : array(); }
$GLOBALS['options']['permalink_structure'] = '/%postname%/';
function current_user_can() { return $GLOBALS['can'] ?? true; }
function get_current_screen() { return ($GLOBALS['screen'] ?? '') === '' ? null : (object) array('id' => $GLOBALS['screen']); }

$failures = 0;
function check($label, $ok) {
    global $failures;
    echo ($ok ? 'ok   ' : 'FAIL ') . $label . "\n";
    if (!$ok) {
        $failures++;
    }
}

// Already on the running version: the one-time upgrade is checked on its own in tests/upgrade.php
$GLOBALS['options']['honeill_qr_version'] = preg_match('/^ \* Version: (\S+)$/m', (string) file_get_contents(dirname(__DIR__) . '/honeill-qr-codes.php'), $m) ? $m[1] : '';
require dirname(__DIR__) . '/honeill-qr-codes.php';

check('version constant matches the plugin header', preg_match('/^ \* Version: (\S+)$/m', (string) file_get_contents(HONEILL_QR_FILE), $m) === 1 && $m[1] === HONEILL_QR_VERSION);
check('readme Stable tag matches the version', preg_match('/^Stable tag: (\S+)$/m', (string) file_get_contents(dirname(__DIR__) . '/readme.txt'), $m) === 1 && $m[1] === HONEILL_QR_VERSION);

$links = apply_filters('plugin_action_links_' . plugin_basename(HONEILL_QR_FILE), array('<a>Deactivate</a>'));
check('Plugins screen row starts with a Settings link', count($links) === 2 && strpos($links[0], 'tools.php?page=honeill-qr-codes') !== false && strpos($links[0], '>Settings<') !== false);

$redacted = Honeill_QR_Logger::redact(array('pass' => 'hunter2', 'wifi' => array('password' => 'x'), 'slug' => 'menu'));
check('logger redacts Wi-Fi passwords', $redacted['pass'] === '[redacted]' && $redacted['wifi']['password'] === '[redacted]' && $redacted['slug'] === 'menu');

require dirname(__DIR__) . '/vendor-prefixed/autoload.php';
$qr_options = new Honeill\QrCodes\Vendor\chillerlan\QRCode\QROptions(array('outputBase64' => false));
$svg = (new Honeill\QrCodes\Vendor\chillerlan\QRCode\QRCode($qr_options))->render('https://example.com');
check('bundled library renders under the prefixed namespace', strpos($svg, '<svg') !== false);
check('the library is not loaded under its own namespace (no clash with other plugins)', !class_exists('chillerlan\QRCode\QRCode', false));


require dirname(__DIR__) . '/includes/payload.php';
require dirname(__DIR__) . '/includes/renderer.php';
use Honeill\QrCodes\Vendor\chillerlan\QRCode\QRCode;

function build_error($type, $fields) {
    try {
        Honeill_QR_Payload::build($type, $fields);
        return '';
    } catch (InvalidArgumentException $e) {
        return $e->getMessage();
    }
}

// Payloads
check('link: https kept as typed', Honeill_QR_Payload::build('url', array('url' => 'https://example.com/a?b=1')) === 'https://example.com/a?b=1');
check('link: javascript:, data:, relative and spaced addresses are refused', build_error('url', array('url' => 'javascript:alert(1)')) !== '' && build_error('url', array('url' => 'data:text/html,x')) !== '' && build_error('url', array('url' => '/menu')) !== '' && build_error('url', array('url' => 'https://exa mple.com')) !== '');
check('Wi-Fi: special characters escaped', Honeill_QR_Payload::build('wifi', array('ssid' => 'Cafe;"Wi:Fi"', 'password' => 'p\\a,ss', 'security' => 'WPA')) === 'WIFI:T:WPA;S:Cafe\;\\"Wi\\:Fi\\";P:p\\\\a\\,ss;;');
check('Wi-Fi: open network has no password; hidden flag', Honeill_QR_Payload::build('wifi', array('ssid' => 'Guest', 'security' => 'nopass', 'hidden' => true)) === 'WIFI:T:nopass;S:Guest;H:true;;');
check('Wi-Fi: secured network without a password is refused', build_error('wifi', array('ssid' => 'Office', 'security' => 'WPA')) !== '');
$vcard = Honeill_QR_Payload::build('vcard', array('name' => 'Hayden O\'Neill', 'org' => 'HON; Ltd', 'phone' => '+44 7700 900123', 'email' => 'h@example.com'));
check('contact card: vCard 3.0 with escaped values and CRLF lines', strpos($vcard, "BEGIN:VCARD\r\nVERSION:3.0\r\nN:O'Neill;Hayden;;;\r\nFN:Hayden O'Neill\r\nORG:HON\; Ltd\r\n") === 0 && substr($vcard, -9) === 'END:VCARD');
check('email: mailto with encoded subject and body', Honeill_QR_Payload::build('email', array('to' => 'a@example.com', 'subject' => 'Hi there', 'body' => 'A&B')) === 'mailto:a@example.com?subject=Hi%20there&body=A%26B');
check('email: invalid address refused', build_error('email', array('to' => 'not-an-email')) !== '');
check('phone and SMS keep digits and a leading +', Honeill_QR_Payload::build('phone', array('number' => '+44 (0)191 123 4567')) === 'tel:+4401911234567' && Honeill_QR_Payload::build('sms', array('number' => '07700 900123', 'message' => 'Hi')) === 'SMSTO:07700900123:Hi');
check('map: a Google Maps link by default (opens on iPhones), Apple Maps and geo: on request, out-of-range refused', Honeill_QR_Payload::build('map', array('lat' => '55.1270', 'lng' => '-1.5100')) === 'https://www.google.com/maps/search/?api=1&query=55.127%2C-1.51'
    && Honeill_QR_Payload::build('map', array('lat' => '55.127', 'lng' => '-1.51', 'label' => 'Blyth Beach', 'app' => 'apple')) === 'https://maps.apple.com/?ll=55.127%2C-1.51&q=Blyth%20Beach'
    && Honeill_QR_Payload::build('map', array('lat' => '55.127', 'lng' => '-1.51', 'app' => 'geo')) === 'geo:55.127,-1.51'
    && build_error('map', array('lat' => '91', 'lng' => '0')) !== '');
$event = Honeill_QR_Payload::build('event', array('title' => 'Launch, party', 'start' => '2027-01-15 18:00 UTC'));
check('event: VEVENT in UTC, one hour by default, escaped', strpos($event, "SUMMARY:Launch\\, party\r\nDTSTART:20270115T180000Z\r\nDTEND:20270115T190000Z") !== false);
check('unknown type refused', build_error('fax', array()) !== '');

// UTM
check('UTM added to a plain link', Honeill_QR_Payload::with_utm('https://e.com/menu', array('utm_source' => 'poster', 'utm_medium' => 'qr')) === 'https://e.com/menu?utm_source=poster&utm_medium=qr');
check('UTM: existing parameters win, others appended, fragment kept', Honeill_QR_Payload::with_utm('https://e.com/?a=1&utm_source=flyer#top', array('utm_source' => 'poster', 'utm_campaign' => 'summer menu')) === 'https://e.com/?a=1&utm_source=flyer&utm_campaign=summer%20menu#top');
check('UTM: nothing to add leaves the link alone', Honeill_QR_Payload::with_utm('https://e.com/', array('utm_source' => '')) === 'https://e.com/');

// Captions
check('caption never shows a Wi-Fi password unless asked', Honeill_QR_Payload::caption('wifi', array('ssid' => 'Cafe', 'password' => 'secret')) === 'Wi-Fi: Cafe' && strpos(Honeill_QR_Payload::caption('wifi', array('ssid' => 'Cafe', 'password' => 'secret'), true), 'secret') !== false);

// Renderer
check('WCAG contrast: black on white is 21:1', abs(Honeill_QR_Renderer::contrast('#000000', '#ffffff') - 21) < 0.01);
check('style: bad colours fall back, short hex expands, a logo forces error correction H', Honeill_QR_Renderer::normalise(array('fg' => 'red', 'bg' => '#FFF', 'logo' => 5, 'ecc' => 'L')) === array_merge(Honeill_QR_Renderer::DEFAULTS, array('bg' => '#ffffff', 'logo' => 5, 'ecc' => 'H')));
check('logo space matches the code\'s parity so it sits centred', Honeill_QR_Renderer::logo_modules(29, 20) % 2 === 1 && Honeill_QR_Renderer::logo_modules(30, 20) % 2 === 0);
$svg = Honeill_QR_Renderer::svg('https://example.com', array(), 'QR code: "Menu" <b>');
check('SVG has role="img" and an escaped aria-label', strpos($svg, 'role="img" aria-label="QR code: &quot;Menu&quot; &lt;b&gt;"') !== false);
check('SVG without a label is hidden from screen readers', strpos(Honeill_QR_Renderer::svg('x', array()), 'aria-hidden="true"') !== false);
check('too much content gives a plain error', (function () { try { Honeill_QR_Renderer::matrix(str_repeat('x', 3000), array()); return false; } catch (InvalidArgumentException $e) { return strpos($e->getMessage(), 'too much content') !== false; } })());
if (function_exists('imagecreatetruecolor')) {
    foreach (array(array(), array('shape' => 'rounded', 'eye' => 'rounded'), array('shape' => 'dots'), array('fg' => '#1d2b5c', 'gradient' => '#8a2be2'), array('fg' => '#ffffff', 'bg' => '#1d2b5c')) as $style) {
        $c = Honeill_QR_Renderer::check('https://example.com/menu?utm_source=qr', $style);
        check('scan check passes: ' . (json_encode($style) ?: ''), $c['errors'] === array());
    }
    $low = Honeill_QR_Renderer::check('https://example.com', array('fg' => '#aaaaaa'));
    check('scan check: low contrast is an error', count($low['errors']) >= 1);
    $png = Honeill_QR_Renderer::png('https://example.com/print', array(), Honeill_QR_Renderer::print_px(5));
    check('PNG at 5 cm is 591 px and reads back', getimagesizefromstring($png)[0] === 591 && (string) (new QRCode())->readFromBlob($png) === 'https://example.com/print');
    check('printed too small warns', count(Honeill_QR_Renderer::check(str_repeat('https://example.com/long/', 10), array(), '', 1.5)['warnings']) === 1);
}


// Managed codes and the redirect (pure parts)
require dirname(__DIR__) . '/includes/block.php';
require dirname(__DIR__) . '/includes/codes.php';
require dirname(__DIR__) . '/includes/redirect.php';
require dirname(__DIR__) . '/includes/reports.php';
$counted = honeill_qr_feature_counts(array(
    array('type' => 'url', 'tracked' => true, 'logo' => 12),
    array('type' => 'wifi', 'tracked' => true, 'logo' => 0),
    array('type' => 'url', 'tracked' => false, 'logo' => 0),
));
check('feature counts: kinds, tracked and logos as totals only (a Wi-Fi code can\'t be tracked)', $counted === array('codes' => 3, 'codes_url' => 2, 'codes_text' => 0, 'codes_wifi' => 1, 'codes_vcard' => 0, 'codes_email' => 0, 'codes_phone' => 0, 'codes_sms' => 0, 'codes_map' => 0, 'codes_event' => 0, 'tracked' => 1, 'with_logo' => 1));
check('feature counts: no codes, all zero', honeill_qr_feature_counts(array()) === array('codes' => 0, 'codes_url' => 0, 'codes_text' => 0, 'codes_wifi' => 0, 'codes_vcard' => 0, 'codes_email' => 0, 'codes_phone' => 0, 'codes_sms' => 0, 'codes_map' => 0, 'codes_event' => 0, 'tracked' => 0, 'with_logo' => 0));
$code = array('id' => 1, 'title' => 'Menu', 'status' => 'publish', 'type' => 'url', 'fields' => array('url' => 'https://example.com/menu?table=4'), 'style' => array(), 'tracked' => true, 'slug' => 'summer-menu', 'utm' => array('utm_campaign' => 'summer'));
check('tracked link: printed code is the short link', honeill_qr_code_payload($code) === 'https://example.test/qr/summer-menu/');
check('tracked link: redirect keeps the link\'s own query and adds site UTM, overrides and the slug', honeill_qr_destination($code) === 'https://example.com/menu?table=4&utm_source=example-caf-ltd&utm_medium=qr&utm_campaign=summer&utm_content=summer-menu');
check('untracked link: printed code goes straight to the destination', honeill_qr_code_payload(array_merge($code, array('tracked' => false, 'slug' => ''))) === 'https://example.com/menu?table=4&utm_source=example-caf-ltd&utm_medium=qr&utm_campaign=summer');
check('tracked text message redirects to an sms: link with the message encoded', honeill_qr_destination(array_merge($code, array('type' => 'sms', 'fields' => array('number' => '07700 900123', 'message' => 'Table 4 please')))) === 'sms:07700900123?body=Table%204%20please');
check('Wi-Fi codes can\'t be tracked, so they always encode the network', strpos(honeill_qr_code_payload(array_merge($code, array('type' => 'wifi', 'fields' => array('ssid' => 'Cafe', 'security' => 'nopass')))), 'WIFI:') === 0);
check('link previews and crawlers aren\'t counted as scans', honeill_qr_is_bot('Slackbot-LinkExpanding 1.0') && honeill_qr_is_bot('facebookexternalhit/1.1') && honeill_qr_is_bot('WhatsApp/2.23') && !honeill_qr_is_bot('Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X) AppleWebKit/605.1.15 Mobile/15E148 Safari/604.1'));
check('real phones whose model ends in "bot" are counted; bot tokens aren\'t', !honeill_qr_is_bot('Mozilla/5.0 (Linux; Android 11; CUBOT KINGKONG 5 Pro) Mobile Safari/537.36') && honeill_qr_is_bot('Mozilla/5.0 (compatible; AhrefsBot/7.0)') && honeill_qr_is_bot('Mozilla/5.0 (compatible; Googlebot/2.1)'));
check('saved fields keep what was typed: %20, <, double spaces and a Wi-Fi password\'s edge spaces', honeill_qr_clean_field(' https://example.com/a%20b?x=<1> ') === 'https://example.com/a%20b?x=<1>' && honeill_qr_clean_field(' p<a  ss ', false, true) === ' p<a  ss ' && honeill_qr_clean_field("one\r\ntwo\x00", true) === "one\ntwo" && honeill_qr_clean_field("a\nb") === 'ab');
$GLOBALS['taken_slugs'] = array('summer-menu', 'summer-menu-2');
check('short link names: made from the title, numbered when taken, never too short or long', honeill_qr_unique_slug('Summer Menu!') === 'summer-menu-3' && honeill_qr_unique_slug('Ω') === 'qr-code' && strlen(honeill_qr_unique_slug(str_repeat('a', 100))) <= 64);
$GLOBALS['taken_slugs'] = array();
$GLOBALS['options']['timezone_string'] = 'Europe/London';
$event = Honeill_QR_Payload::build('event', array('title' => 'Launch', 'start' => '2026-06-01T10:00'));
check('event times are the site\'s local time (10:00 in a UK summer is 09:00 UTC)', strpos($event, 'DTSTART:20260601T090000Z') !== false);
unset($GLOBALS['options']['timezone_string']);
$GLOBALS['options']['permalink_structure'] = '';
check('plain permalinks: short links use the query string WordPress reads', honeill_qr_short_url('summer-menu') === 'https://example.test/?honeill_qr=summer-menu');
$GLOBALS['options']['permalink_structure'] = '/%postname%/';
check('CSV cells can\'t become spreadsheet formulas', honeill_qr_csv_cell('=HYPERLINK("x")') === "'=HYPERLINK(\"x\")" && honeill_qr_csv_cell('@sum') === "'@sum" && honeill_qr_csv_cell('Menu') === 'Menu');

// The "needs mbstring" notice stays on the Plugins screen (WordPress.org guideline 11)
function honeill_qr_notice_on(string $screen): bool
{
    $GLOBALS['screen'] = $screen;
    ob_start();
    honeill_qr_requires_notice();
    return ob_get_clean() !== '';
}
check('the "needs mbstring" notice shows on the Plugins screen', honeill_qr_notice_on('plugins') && honeill_qr_notice_on('plugins-network'));
check('and on no other admin page', !honeill_qr_notice_on('dashboard') && !honeill_qr_notice_on('edit-post') && !honeill_qr_notice_on('tools') && !honeill_qr_notice_on(''));
$GLOBALS['can'] = false;
check('and never for someone who can\'t manage plugins', !honeill_qr_notice_on('plugins'));
unset($GLOBALS['can'], $GLOBALS['screen']);

// The one-time upgrade has its own stand-ins, so it runs in its own process
passthru(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/upgrade.php'), $upgrade_failed);
$failures += $upgrade_failed ? 1 : 0;
passthru(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/telemetry.php'), $telemetry_failed);
$failures += $telemetry_failed ? 1 : 0;

// The block's editor script is JavaScript, so its checks need Node (CI has it); 127 is the shell saying Node isn't installed
passthru('node ' . escapeshellarg(__DIR__ . '/block.test.js'), $block_failed);
if ($block_failed === 127) {
    echo "skip the block's checks: Node isn't installed\n";
} else {
    $failures += $block_failed ? 1 : 0;
}

echo $failures ? "\n{$failures} check(s) failed.\n" : "\nAll checks passed.\n";
exit($failures ? 1 : 0);
