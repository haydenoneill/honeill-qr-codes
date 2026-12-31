<?php
/**
 * Logic and Public API contract checks that don't need a WordPress install. WordPress functions are
 * replaced by small stand-ins below. Run: php tests/run.php
 */

define('ABSPATH', __DIR__ . '/');
define('MINUTE_IN_SECONDS', 60);
define('HOUR_IN_SECONDS', 3600);
define('DAY_IN_SECONDS', 86400);
define('WEEK_IN_SECONDS', 604800);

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
function get_posts($args) { $GLOBALS['last_get_posts'] = $args; return in_array($args['meta_value'] ?? '', $GLOBALS['taken_slugs'] ?? array(), true) ? array(99) : array(); }
function absint($n) { return abs((int) $n); }
function get_the_ID() { return $GLOBALS['the_id'] ?? false; }
function get_post($id) { return $GLOBALS['codes'][$id] ?? null; }
function get_post_status($id) { return $GLOBALS['codes'][$id]->post_status ?? false; }
function get_post_meta($id, $key, $single) { return $GLOBALS['meta'][$id][$key] ?? ''; }
function update_post_meta($id, $key, $value) { $GLOBALS['saved'][$key] = wp_unslash($value); return true; }
function is_post_publicly_viewable($id) { return ($GLOBALS['images'][$id] ?? $GLOBALS['documents'][$id] ?? '') === 'publish'; }
function wp_is_post_autosave($id) { return false; }
function wp_is_post_revision($id) { return false; }
function wp_attachment_is_image($id) { return isset($GLOBALS['images'][$id]); }
function get_attached_file($id) { return __FILE__; }
function get_post_modified_time($format, $gmt, $id) { return 1; }
function get_post_mime_type($id) { return 'image/png'; }
function wp_get_image_editor($file) { return new class { public function resize() {} public function save($path) { $path .= '.png'; file_put_contents($path, 'PNG'); return array('path' => $path); } }; } // WordPress's changes the name too
function wp_delete_file($file) { if (is_file($file)) { unlink($file); } }
function is_wp_error($thing) { return false; }
function get_transient($key) { return false; }
function set_transient($key, $value) { $GLOBALS['transients'][] = $key; return true; }
function wp_cache_get($key, $group) { return $GLOBALS['cache'][$group][$key] ?? false; }
function wp_cache_set($key, $value, $group) {}
function wp_cache_delete($key, $group) {}
function sanitize_text_field($s) { return trim((string) $s); }
function wp_slash($v) { return is_array($v) ? array_map('wp_slash', $v) : (is_string($v) ? addslashes($v) : $v); }
function wp_unslash($v) { return is_array($v) ? array_map('wp_unslash', $v) : (is_string($v) ? stripslashes($v) : $v); }
function wp_date($format) { return gmdate($format); }
function nocache_headers() {}
function do_action($hook) { $GLOBALS['done'][] = $hook; }
function get_post_type($id) { return $GLOBALS['codes'][$id]->post_type ?? 'post'; }
function untrailingslashit($s) { return rtrim($s, '/'); }
function wp_specialchars_decode($s) { return strtr($s, array('&amp;' => '&', '&#038;' => '&', '&lt;' => '<', '&gt;' => '>', '&quot;' => '"', '&#039;' => "'")); }
function wp_enqueue_style($handle) {}
$GLOBALS['wp_rewrite'] = (object) array('root' => '');
function wp_redirect($to) { throw new RuntimeException($to); } // the handler exits straight after it
class WP { public $query_vars = array(); }
$GLOBALS['options']['permalink_structure'] = '/%postname%/';
function current_user_can($cap, $id = 0) { $can = $GLOBALS['can'] ?? true; return is_array($can) ? in_array($id ? "$cap $id" : $cap, $can, true) : $can; }
function get_current_user_id() { return 1; }
function wp_verify_nonce($nonce, $action) { return true; }
function sanitize_key($s) { return $s; }
function remove_action(...$a) {}
function wp_update_post($post) { $GLOBALS['saved']['post_status'] = $post['post_status']; }
function wp_insert_post($post) { $GLOBALS['saved'] = $post; $GLOBALS['codes'][20] = (object) (array('ID' => 20) + $post); return 20; }
function get_post_type_object($type) { return (object) array('cap' => (object) array('publish_posts' => 'publish_posts')); }
function get_edit_post_link($id) { return ''; }
class WP_Post { public $ID; public $post_title = ''; public $post_status = ''; public function __construct($id, $title, $status) { $this->ID = $id; $this->post_title = $title; $this->post_status = $status; } }
class WP_REST_Request extends ArrayObject { public function __construct($method = '', $route = '') { parent::__construct(); } public function offsetGet($key): mixed { return $this->offsetExists($key) ? parent::offsetGet($key) : null; } }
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
check('phone and SMS keep digits and a leading +, without the (0) nobody dials after a country code', Honeill_QR_Payload::build('phone', array('number' => '+44 (0)191 123 4567')) === 'tel:+441911234567' && Honeill_QR_Payload::build('sms', array('number' => '07700 900123', 'message' => 'Hi')) === 'SMSTO:07700900123:Hi' && strpos(Honeill_QR_Payload::build('vcard', array('name' => 'Sam', 'phone' => '+44 (0)191 498 0000')), "TEL;TYPE=CELL:+44 191 498 0000\r\n") !== false);
check('map: a Google Maps link by default (opens on iPhones), Apple Maps and geo: on request, out-of-range refused', Honeill_QR_Payload::build('map', array('lat' => '55.1270', 'lng' => '-1.5100')) === 'https://www.google.com/maps/search/?api=1&query=55.127%2C-1.51'
    && Honeill_QR_Payload::build('map', array('lat' => '55.127', 'lng' => '-1.51', 'label' => 'Blyth Beach', 'app' => 'apple')) === 'https://maps.apple.com/?ll=55.127%2C-1.51&q=Blyth%20Beach'
    && Honeill_QR_Payload::build('map', array('lat' => '55.127', 'lng' => '-1.51', 'app' => 'geo')) === 'geo:55.127,-1.51'
    && build_error('map', array('lat' => '91', 'lng' => '0')) !== '');
$event = Honeill_QR_Payload::build('event', array('title' => 'Launch, party', 'start' => '2027-01-15 18:00 UTC'));
check('event: VEVENT in UTC, one hour by default, escaped', strpos($event, "SUMMARY:Launch\\, party\r\nDTSTART:20270115T180000Z\r\nDTEND:20270115T190000Z") !== false);
check('a number that would be dialled wrongly and an event that ends before it starts are pointed out, and the usual ones aren\'t', Honeill_QR_Payload::mistake('phone', array('number' => '0800 FLOWERS')) !== '' && Honeill_QR_Payload::mistake('sms', array('number' => '0191 498 0000 ext 12')) !== '' && Honeill_QR_Payload::mistake('event', array('start' => '2027-07-01T18:00', 'end' => '2027-07-01T17:00')) !== ''
    && Honeill_QR_Payload::mistake('phone', array('number' => '0191 498 0000/1')) !== '' && Honeill_QR_Payload::mistake('phone', array('number' => '0191 498 0000 (0191 498 0001)')) !== ''
    && Honeill_QR_Payload::mistake('phone', array('number' => "\u{202A}+44 (0)191-498.0000\u{202C}")) === '' && Honeill_QR_Payload::mistake('phone', array('number' => '030 / 90 18 20')) === '' && Honeill_QR_Payload::mistake('phone', array('number' => '+49 (0)30/901820')) === '' && Honeill_QR_Payload::mistake('event', array('start' => '2027-07-01T18:00', 'end' => '')) === '' && Honeill_QR_Payload::mistake('text', array('text' => 'a, b')) === '');
check('event: the caption, which also describes the code to screen readers, says when and where', Honeill_QR_Payload::caption('event', array('title' => 'Launch', 'start' => '2027-07-01T18:00', 'location' => 'Café')) === 'Launch · 2027-07-01 18:00 · Café' && Honeill_QR_Payload::caption('event', array('title' => 'Launch')) === 'Launch');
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
    check('scan check: a good code the test reader can\'t read at the first size isn\'t refused', Honeill_QR_Renderer::check('tel:030901820', array())['errors'] === array());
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
require dirname(__DIR__) . '/includes/rest.php';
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
honeill_qr_slug_problem('summer-menu', 0);
check('short link names: a code in the bin still owns its name', $GLOBALS['last_get_posts']['post_status'] === array('any', 'trash'));

honeill_qr_find_slug('summer-menu');
check('short links: when two codes have one name, the first opens, not a later copy of it', $GLOBALS['last_get_posts']['orderby'] === 'ID' && $GLOBALS['last_get_posts']['order'] === 'ASC');
$GLOBALS['wp_rewrite']->root = 'index.php/';
check('short links: on a server that can\'t rewrite addresses they go through index.php', honeill_qr_short_url('menu') === 'https://example.test/index.php/qr/menu/');
$GLOBALS['wp_rewrite']->root = '';
check('short links: a code that would open itself is refused', honeill_qr_problems(array('type' => 'url', 'fields' => array('url' => 'https://example.test/qr/menu'), 'style' => array(), 'tracked' => true, 'slug' => 'menu', 'utm' => array())) !== array()
    && honeill_qr_problems(array('type' => 'url', 'fields' => array('url' => 'https://example.test/qr/menu-2/'), 'style' => array(), 'tracked' => true, 'slug' => 'menu', 'utm' => array())) === array());
check('short links: people are sent to the address as it was typed, and nothing can break out of the header', honeill_qr_location("https://e.com/Levi's?\$top=1&t=a%0Ab") === "https://e.com/Levi's?\$top=1&t=a%0Ab" && honeill_qr_location("https://e.com/ü|{x}\r\nSet-Cookie: a") === 'https://e.com/%C3%BC%7C%7Bx%7D%0D%0ASet-Cookie:%20a');
check('printing: a dense code gets a warning for the largest size that is too small, a short link none', strpos(Honeill_QR_Renderer::print_warning(str_repeat('Lorem ipsum ', 60), array()), 'At 5.0 cm') === 0 && Honeill_QR_Renderer::print_warning('https://example.com/qr/menu/', array()) === '');
check('blocks and shortcodes: values WordPress keeps as HTML are read as they were typed', honeill_qr_typed(array('url' => 'https://e.com/?a=1&amp;b=2', 'password' => 'a&lt;b&#038;c&quot;', 'hidden' => true)) === array('url' => 'https://e.com/?a=1&b=2', 'password' => 'a<b&c"', 'hidden' => true));
$drawn = static function (string $text) { return honeill_qr_shortcode(array('type' => 'text', 'text' => $text, 'label' => 'x')); };
check('shortcodes: a line break is a line break, however the editor keeps it', $drawn("one<br />\ntwo") === $drawn("one\ntwo") && $drawn('one<br>two') === $drawn("one\ntwo") && $drawn('one&lt;br&gt;two') !== $drawn("one\ntwo"));
$GLOBALS['codes'] = array(5 => (object) array('post_type' => 'honeill_qr'));
check('bin: a code comes back as it was, and nothing else changes', honeill_qr_untrash_status('draft', 5, 'publish') === 'publish' && honeill_qr_untrash_status('draft', 7, 'publish') === 'draft');

// Codes on a page. Image 10 is attached to a private post, 11 is open to everyone, 12 isn't there and 13 is a public PDF; 6 is a saved Wi-Fi code, 7 a draft and 8 is in the bin.
$GLOBALS['options']['honeill_qr_log_level'] = array('level' => 0);
$GLOBALS['images'] = array(10 => 'private', 11 => 'publish');
$GLOBALS['documents'] = array(13 => 'publish');
$GLOBALS['codes'] = array();
foreach (array(6 => 'publish', 7 => 'draft', 8 => 'trash') as $id => $status) {
    $GLOBALS['codes'][$id] = (object) array('ID' => $id, 'post_type' => 'honeill_qr', 'post_title' => 'Office', 'post_status' => $status);
}
$link = array('_honeill_qr_type' => 'url', '_honeill_qr_fields' => array('url' => 'https://example.com/'));
$GLOBALS['meta'] = array(6 => array('_honeill_qr_type' => 'wifi', '_honeill_qr_fields' => array('ssid' => 'Office', 'password' => 'secret')), 7 => $link, 8 => $link);
$shown = static function (array $a, bool $may_see_everything = false) {
    $GLOBALS['can'] = $may_see_everything;
    $html = honeill_qr_figure($a + array('type' => 'url', 'fields' => array('url' => 'https://example.com/')));
    return (strpos($html, '<svg') !== false ? 'code' : strip_tags($html)) . (strpos($html, '<image href="data:image/png;base64,') !== false ? ' with logo' : '');
};
$logo = static function ($id) { return array('style' => array('logo' => $id)); };
$leftovers = static function () { return count((array) glob(sys_get_temp_dir() . '/honeill-qr-logo*')); };
$before = $leftovers();
$GLOBALS['transients'] = array();
check('a page shows a code with a logo, though WordPress only loads wp-admin/includes/file.php in wp-admin', !function_exists('wp_tempnam') && $shown($logo('11')) === 'code with logo');
check('drawing it leaves nothing behind: no row in the database, and no file on the server', $GLOBALS['transients'] === array() && $leftovers() === $before);
check('a file that isn\'t an image is no logo', $shown($logo(13)) === 'code' && $shown($logo(13), true) === 'code');
check('a draft and a code in the bin stand on no page, whoever is looking', $shown(array('codeId' => 7)) === '' && $shown(array('codeId' => 8)) === '' && strpos($shown(array('codeId' => 7), true), 'QR code not shown: The QR code it uses is not published.') === 0);
check('a logo that isn\'t open to everyone only shows to somebody who may see it, and the code stays', $shown($logo(10)) === 'code' && $shown($logo(10), true) === 'code with logo' && $shown($logo(12), true) === 'code');
$wifi = array('codeId' => 6, 'showPassword' => true, 'caption' => true);
check('a saved Wi-Fi code stands on no page, whoever is looking, and people who write are told what to tick', $shown($wifi) === '' && strpos($shown($wifi, true), 'QR code not shown: This Wi-Fi code') === 0 && strpos($shown($wifi, true), 'Show on the website') !== false && honeill_qr_shortcode(array('id' => '6')) !== '' && strpos(honeill_qr_shortcode(array('id' => '6')), '<svg') === false);
$ask = static function (string $route, array $values) {
    $request = new WP_REST_Request();
    $request->exchangeArray($values + array('type' => 'url', 'fields' => array('url' => 'https://example.com/')));
    return $route($request);
};
$preview = static function (array $values) use ($ask) { return $ask('honeill_qr_rest_preview', $values); };
$GLOBALS['can'] = true;
check('the block\'s preview says so as well', $preview(array('codeId' => 6))['svg'] === '' && strpos($preview(array('codeId' => 6))['errors'][0], 'Show on the website') !== false);
$GLOBALS['meta'][6]['_honeill_qr_on_site'] = '1';
check('with "Show on the website" ticked it shows to everyone', $shown($wifi) === 'code');
check('a Wi-Fi network typed into the page itself shows: that password was published by hand', $shown(array('type' => 'wifi', 'fields' => array('ssid' => 'Guest', 'password' => 'typed'))) === 'code');
$GLOBALS['can'] = array('edit_posts');
$asked = $preview(array('codeId' => 6));
check('the block\'s preview never draws a saved code for somebody who may not edit it', strpos($asked['svg'], 'aria-label="QR code: https://example.com/"') !== false && strpos(json_encode($asked), 'Office') === false);
$GLOBALS['can'] = array('edit_posts', 'edit_post 6');
check('and does for somebody who may', strpos($preview(array('codeId' => 6))['svg'], 'Office') !== false);
$GLOBALS['can'] = array('edit_posts', 'read_post 11');
check('nor an image they may not see', strpos($preview(array('style' => array('logo' => 10)))['svg'], '<image') === false && strpos($preview(array('style' => array('logo' => 11)))['svg'], '<image') !== false);
$GLOBALS['cache'] = array('honeill_qr' => array('totals' => array(5 => array('last_30' => 1, 'total' => 1)))); // code 5 has been scanned
$created = static function () use ($ask) { $ask('honeill_qr_rest_create_code', array('title' => 'Leaflet')); return $GLOBALS['saved']['post_status']; };
$before = $created();
$GLOBALS['cache']['honeill_qr']['totals'] += array_fill_keys(array(6, 7, 8), array('last_30' => 1, 'total' => 1));
$GLOBALS['can'] = array('edit_posts', 'edit_post 7', 'edit_post 8');
check('the Dashboard counts scans of the codes somebody may edit, not everybody\'s, and none of the bin', array_keys(honeill_qr_visible_totals()) === array(7));
$GLOBALS['can'][] = 'publish_posts';
check('a short link made by somebody who can\'t publish waits for review', $before === 'pending' && $created() === 'publish');

// Saving a code that is printed and has been scanned
$GLOBALS['can'] = true;
$GLOBALS['codes'] = array(5 => (object) array('ID' => 5, 'post_type' => 'honeill_qr', 'post_title' => 'Menu', 'post_status' => 'publish'));
$GLOBALS['meta'] = array(5 => array('_honeill_qr_type' => 'url', '_honeill_qr_fields' => array('url' => 'https://example.com/menu'), '_honeill_qr_tracked' => '1', '_honeill_qr_slug' => 'menu'));
$save = static function (array $typed, string $status = 'publish') {
    $_POST = wp_slash(array('honeill_qr_nonce' => 'x', 'original_post_status' => $status, 'honeill_qr' => $typed + array('type' => 'url', 'slug' => 'menu', 'tracked' => '1', 'fields' => array('url' => array('url' => 'https://example.com/menu')))));
    $GLOBALS['saved'] = array();
    honeill_qr_save(5, new WP_Post(5, 'Menu', $status));
    return $GLOBALS['saved'];
};
check('a scanned code can be sent somewhere else', $save(array('fields' => array('url' => array('url' => 'https://example.com/new'))))['_honeill_qr_fields'] === array('url' => 'https://example.com/new'));
check('but keeps its short link name', $save(array('slug' => 'other'))['_honeill_qr_slug'] === 'menu');
check('which is not taken by the code itself', $GLOBALS['last_get_posts']['meta_value'] === 'menu' && $GLOBALS['last_get_posts']['exclude'] === array(5));
$GLOBALS['images'] = array(10 => 'private');
$GLOBALS['can'] = array('edit_post 5');
$refused = $save(array('style' => array('logo' => '10')), 'draft')['_honeill_qr_style']['logo'];
$GLOBALS['can'][] = 'read_post 10';
check('a saved code takes a logo only from somebody who may see the image', array($refused, $save(array('style' => array('logo' => '10')), 'draft')['_honeill_qr_style']['logo']) === array(0, 10));
$GLOBALS['can'] = true;
check('and its scan counting, also while it is unpublished', $save(array('tracked' => '')) === array() && $save(array('type' => 'text', 'fields' => array('text' => array('text' => 'x')))) === array() && $save(array('tracked' => ''), 'draft')['_honeill_qr_tracked'] === 1);
check('and a change that would break it isn\'t saved', $save(array('fields' => array('url' => array('url' => 'example')))) === array() && $save(array('style' => array('fg' => '#eeeeee'))) === array());
$wifi = array('type' => 'wifi', 'on_site' => '1', 'fields' => array('wifi' => array('ssid' => 'Office', 'password' => 'a\\b')));
$GLOBALS['cache']['honeill_qr']['totals'] = array(); // not scanned yet
check('a backslash in a password is saved', $save($wifi, 'draft')['_honeill_qr_fields']['password'] === 'a\\b');
check('"Show on the website" is only kept for a Wi-Fi code', $save($wifi, 'draft')['_honeill_qr_on_site'] === 1 && $save(array('on_site' => '') + $wifi, 'draft')['_honeill_qr_on_site'] === 0 && $save(array('on_site' => '1'), 'draft')['_honeill_qr_on_site'] === 0);
unset($_POST, $GLOBALS['can'], $GLOBALS['options']['honeill_qr_log_level'], $GLOBALS['images'], $GLOBALS['documents'], $GLOBALS['cache'], $GLOBALS['saved']);

// Following a short link: honeill_qr_scanned runs once a scan is counted, and only then
$GLOBALS['wpdb'] = new class { public $prefix = 'wp_'; public $writes = 0; public function prepare($sql) { return $sql; } public function query($sql) { return ++$this->writes; } public function hide_errors() { return true; } public function show_errors($show) {} };
$GLOBALS['codes'] = array(5 => (object) array('ID' => 5, 'post_type' => 'honeill_qr', 'post_title' => 'Menu', 'post_status' => 'publish'));
$GLOBALS['meta'] = array(5 => array('_honeill_qr_type' => 'url', '_honeill_qr_fields' => array('url' => 'https://example.com/menu'), '_honeill_qr_tracked' => '1', '_honeill_qr_slug' => 'menu'));
$GLOBALS['cache'] = array('honeill_qr' => array('slug_menu' => 5));
$follow = static function ($method, $agent) {
    $_SERVER['REQUEST_METHOD'] = $method;
    $_SERVER['HTTP_USER_AGENT'] = $agent;
    $GLOBALS['done'] = array();
    $GLOBALS['wpdb']->writes = 0;
    $wp = new WP();
    $wp->query_vars = array('honeill_qr' => 'menu');
    $to = '';
    try {
        @honeill_qr_handle_scan($wp); // header() can't send anything here
    } catch (RuntimeException $e) {
        $to = $e->getMessage();
    }
    return array(strtok($to, '?'), $GLOBALS['wpdb']->writes, $GLOBALS['done']);
};
check('a scan is sent on, counted and announced', $follow('GET', 'iPhone') === array('https://example.com/menu', 1, array('honeill_qr_scanned')));
check('a HEAD request and a link preview are sent on, but neither counted nor announced', $follow('HEAD', 'iPhone') === array('https://example.com/menu', 0, array()) && $follow('GET', 'Slackbot-LinkExpanding 1.0') === array('https://example.com/menu', 0, array()));
$GLOBALS['codes'][5]->post_status = 'draft';
check('a code that was taken offline leads nowhere, though the cache still has its number', $follow('GET', 'iPhone') === array(false, 0, array()));
unset($GLOBALS['wpdb'], $GLOBALS['codes'], $GLOBALS['meta'], $GLOBALS['cache']);

// The table for scan counts is only noted as made when it is there
function dbDelta($sql) {}
function update_option($k, $v, $autoload = null) { $GLOBALS['options'][$k] = $v; return true; }
function delete_option($k) { unset($GLOBALS['options'][$k]); return true; }
$GLOBALS['wpdb'] = new class {
    public $prefix = 'WP_';
    public $last_error = 'CREATE command denied';
    public $there = false;
    public $noted = array();
    public $shown = true;
    public $printed = 0; // how often WordPress would have put an error on the page
    public function get_charset_collate() { return ''; }
    public function hide_errors() { return $this->show_errors(false); }
    public function show_errors($show = true) { $was = $this->shown; $this->shown = $show; return $was; }
    public function query($sql) { $this->printed += (int) $this->shown; return false; }
    public function esc_like($s) { return $s; }
    public function prepare($sql, ...$args) { return vsprintf(str_replace(array('%s', '%i'), array("'%s'", '%s'), $sql), $args); }
    public function get_var($sql) { return $this->there || strpos($sql, '_log') !== false ? strtolower(explode("'", $sql)[1]) : null; } // a Windows server answers in lower case
    public function insert($table, $row) { $this->noted[] = $row['code']; return 1; }
};
$GLOBALS['transients'] = array();
honeill_qr_install_scans();
check('a table that the database refused isn\'t noted as made, and Diagnostics says so', get_option('honeill_qr_scans_db') === false && in_array('honeill_qr_scans_refused', $GLOBALS['transients'], true) && $GLOBALS['wpdb']->noted === array('scans_table'));
honeill_qr_count_scan(7);
check('a scan that can\'t be counted puts no error on the page, which would stop the redirect', array($GLOBALS['wpdb']->printed, $GLOBALS['wpdb']->shown) === array(0, true));
$GLOBALS['wpdb']->there = true;
honeill_qr_install_scans();
check('once it can be made, it is noted', get_option('honeill_qr_scans_db') === HONEILL_QR_SCANS_DB);
unset($GLOBALS['wpdb'], $GLOBALS['options']['honeill_qr_scans_db'], $GLOBALS['options']['honeill_qr_log_db']);

// The library's own check stops the whole request on a PHP older than it accepts, so the header, the guard and the notice have to name the same version
$main = (string) file_get_contents(HONEILL_QR_FILE);
$needs = preg_match('/PHP_VERSION_ID >= (\d+)/', (string) file_get_contents(dirname(__DIR__) . '/vendor-prefixed/composer/platform_check.php'), $m) ? $m[1] : '';
$guarded = preg_match_all('/PHP_VERSION_ID (?:>=|<) (\d+)/', $main, $m) ? array_values(array_unique($m[1])) : array();
$header = preg_match('/^ \* Requires PHP: (\d+)\.(\d+)$/m', $main, $m) ? sprintf('%d%02d00', $m[1], $m[2]) : '?';
check('the bundled library is only loaded on a PHP version it accepts', honeill_qr_ready() && strpos($main, 'return PHP_VERSION_ID >= ') !== false && $guarded === array($needs) && $header === $needs);
$without = extension_loaded('mbstring') && !in_array('mbstring', explode("\n", trim((string) shell_exec(escapeshellarg(PHP_BINARY) . ' -n -m'))), true);
if ($without) { // where mbstring is an extension of its own, PHP can be started without it
    $code = 'define("ABSPATH", "/"); function add_action() {} function register_activation_hook() {} function register_deactivation_hook() {} preg_match("/^function honeill_qr_ready\(\) \{.*?^\}/ms", file_get_contents(' . var_export(HONEILL_QR_FILE, true) . '), $m); eval($m[0]); var_export(honeill_qr_ready());';
    check('nor without mbstring', shell_exec(escapeshellarg(PHP_BINARY) . ' -n -r ' . escapeshellarg($code)) === 'false');
}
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
    return strpos((string) ob_get_clean(), 'needs the PHP mbstring extension') !== false; // on this PHP, that is what is missing
}
check('the "needs mbstring" notice shows on the Plugins screen', honeill_qr_notice_on('plugins') && honeill_qr_notice_on('plugins-network'));
check('and on no other admin page', !honeill_qr_notice_on('dashboard') && !honeill_qr_notice_on('edit-post') && !honeill_qr_notice_on('tools') && !honeill_qr_notice_on(''));
$GLOBALS['can'] = false;
check('and never for someone who can\'t manage plugins', !honeill_qr_notice_on('plugins'));
unset($GLOBALS['can'], $GLOBALS['screen']);

// The one-time upgrade has its own stand-ins, so it runs in its own process
passthru(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/upgrade.php'), $upgrade_failed);
$failures += $upgrade_failed ? 1 : 0;
// So have the checks of what every HONeill plugin shares
foreach (array('telemetry', 'logger', 'uninstall') as $shared) {
    passthru(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/' . $shared . '.php'), $shared_failed);
    $failures += $shared_failed ? 1 : 0;
}

// The block's scripts are JavaScript, so their checks need Node (CI has it); 127 is the shell saying Node isn't installed
foreach (array('block', 'view') as $script) {
    passthru('node ' . escapeshellarg(__DIR__ . '/' . $script . '.test.js'), $script_failed);
    if ($script_failed === 127) {
        echo "skip {$script}.test.js: Node isn't installed\n";
    } else {
        $failures += $script_failed ? 1 : 0;
    }
}

echo $failures ? "\n{$failures} check(s) failed.\n" : "\nAll checks passed.\n";
exit($failures ? 1 : 0);
