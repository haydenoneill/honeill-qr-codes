<?php
/**
 * Managed codes (Tools → HONeill QR Codes): a private post type holding a code's content, style and tracking,
 * with its own edit screen, downloads, and the settings shared by every code.
 */

if (!defined('ABSPATH')) {
    exit;
}

const HONEILL_QR_TRACKABLE = array('url', 'email', 'phone', 'sms', 'map');

/** Stands in for the accessible label in a saved code's cached SVG; swapped for the real label when it's printed. */
const HONEILL_QR_LABEL_SLOT = 'honeill-qr-label-slot';

/** @return array{utm_source: string, utm_medium: string, utm_campaign: string, ga4: bool} */
function honeill_qr_settings() {
    $saved = get_option('honeill_qr_settings', array());
    return array(
        'utm_source' => isset($saved['utm_source']) ? (string) $saved['utm_source'] : sanitize_title(get_bloginfo('name')),
        'utm_medium' => isset($saved['utm_medium']) ? (string) $saved['utm_medium'] : 'qr',
        'utm_campaign' => isset($saved['utm_campaign']) ? (string) $saved['utm_campaign'] : '',
        'ga4' => !empty($saved['ga4']),
    );
}

add_action('init', 'honeill_qr_register_post_type');
function honeill_qr_register_post_type() {
    register_post_type('honeill_qr', array(
        'labels' => array(
            'name' => __('HONeill QR Codes', 'honeill-qr-codes'),
            'singular_name' => __('QR Code', 'honeill-qr-codes'),
            'add_new' => __('Add QR Code', 'honeill-qr-codes'),
            'add_new_item' => __('Add QR Code', 'honeill-qr-codes'),
            'edit_item' => __('Edit QR Code', 'honeill-qr-codes'),
            'search_items' => __('Search QR Codes', 'honeill-qr-codes'),
            'not_found' => __('No QR codes yet.', 'honeill-qr-codes'),
            'not_found_in_trash' => __('No QR codes in the bin.', 'honeill-qr-codes'),
            'all_items' => __('HONeill QR Codes', 'honeill-qr-codes'),
            'menu_name' => __('HONeill QR Codes', 'honeill-qr-codes'),
            'filter_items_list' => __('Filter QR codes list', 'honeill-qr-codes'),
            'items_list_navigation' => __('QR codes list navigation', 'honeill-qr-codes'),
            'items_list' => __('QR codes list', 'honeill-qr-codes'),
        ),
        'public' => false,
        'publicly_queryable' => false,
        'exclude_from_search' => true,
        'show_ui' => true,
        'show_in_menu' => 'tools.php',
        'show_in_rest' => false,
        'supports' => array('title'),
        'capability_type' => 'post',
        'map_meta_cap' => true,
        'rewrite' => false,
        'query_var' => false,
    ));
}

/**
 * A managed code's saved settings, or null.
 *
 * @return array{id: int, title: string, status: string, type: string, fields: array, style: array, tracked: bool, slug: string, utm: array, on_site: bool}|null
 */
function honeill_qr_code(int $id) {
    $post = get_post($id);
    if (!$post || $post->post_type !== 'honeill_qr') {
        return null;
    }
    return array(
        'id' => $post->ID,
        'title' => $post->post_title,
        'status' => $post->post_status,
        'type' => (string) get_post_meta($id, '_honeill_qr_type', true) ?: 'url',
        'fields' => (array) get_post_meta($id, '_honeill_qr_fields', true),
        'style' => (array) get_post_meta($id, '_honeill_qr_style', true),
        'tracked' => (bool) get_post_meta($id, '_honeill_qr_tracked', true),
        'slug' => (string) get_post_meta($id, '_honeill_qr_slug', true),
        'utm' => (array) get_post_meta($id, '_honeill_qr_utm', true),
        'on_site' => (bool) get_post_meta($id, '_honeill_qr_on_site', true),
    );
}

/** The UTM parameters a code adds to web links: site defaults, the code's overrides, and its slug as utm_content. */
function honeill_qr_code_utm(array $code) {
    $settings = honeill_qr_settings();
    $utm = array();
    foreach (array('utm_source', 'utm_medium', 'utm_campaign') as $key) {
        $value = isset($code['utm'][$key]) && $code['utm'][$key] !== '' ? $code['utm'][$key] : $settings[$key];
        if ($value !== '') {
            $utm[$key] = $value;
        }
    }
    if ($code['slug'] !== '') {
        $utm['utm_content'] = $code['slug'];
    }
    return $utm;
}

/**
 * Where the code sends people: for a tracked code, where /qr/<slug> redirects to.
 *
 * @throws InvalidArgumentException
 */
function honeill_qr_destination(array $code) {
    $f = $code['fields'];
    switch ($code['type']) {
        case 'url':
            $dest = Honeill_QR_Payload::with_utm(Honeill_QR_Payload::url(trim((string) ($f['url'] ?? ''))), honeill_qr_code_utm($code));
            break;
        case 'sms':
            $number = substr(Honeill_QR_Payload::build('phone', $f), 4);
            $dest = 'sms:' . $number . (!empty($f['message']) ? '?body=' . rawurlencode((string) $f['message']) : '');
            break;
        default:
            $dest = Honeill_QR_Payload::build($code['type'], $f);
    }
    return (string) apply_filters('honeill_qr_destination', $dest, $code);
}

/** The short link a tracked code encodes. */
function honeill_qr_short_url(string $slug) {
    // Without pretty permalinks WordPress never reads /qr/…, so the link uses the query string instead.
    if ((string) get_option('permalink_structure') === '') {
        return add_query_arg('honeill_qr', $slug, home_url('/'));
    }
    // Where the server can't rewrite addresses, WordPress itself chooses permalinks that start with index.php/.
    return home_url('/' . $GLOBALS['wp_rewrite']->root . 'qr/' . $slug . '/');
}

/**
 * A form field as the person typed it. Only invalid UTF-8 and control characters go: the text
 * sanitisers would strip "%20" from links, squash spaces and turn "<" into "&lt;" in Wi-Fi passwords,
 * changing what the printed code contains. Everything is escaped wherever it is shown.
 */
function honeill_qr_clean_field($value, bool $multiline = false, bool $keep_spaces = false) {
    $value = wp_check_invalid_utf8((string) $value);
    $value = (string) preg_replace($multiline ? '/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/' : '/[\x00-\x1F\x7F]/', '', $value);
    $value = str_replace("\r\n", "\n", $value);
    return $keep_spaces ? $value : trim($value);
}

/** A free short link name made from $source: "summer-menu", then "summer-menu-2" and so on. */
function honeill_qr_unique_slug(string $source, int $code_id = 0) {
    $base = substr(trim((string) preg_replace('/[^a-z0-9-]+/', '-', strtolower(remove_accents($source))), '-'), 0, 56);
    $base = strlen($base) >= 3 ? $base : 'qr-code';
    $slug = $base;
    for ($i = 2; honeill_qr_slug_problem($slug, $code_id) !== '' && $i < 1000; $i++) {
        $slug = $base . '-' . $i;
    }
    return $slug;
}

/**
 * What the printed code itself contains.
 *
 * @throws InvalidArgumentException
 */
function honeill_qr_code_payload(array $code) {
    if ($code['tracked'] && $code['slug'] !== '' && in_array($code['type'], HONEILL_QR_TRACKABLE, true)) {
        return honeill_qr_short_url($code['slug']);
    }
    if ($code['type'] === 'url') {
        return honeill_qr_destination($code);
    }
    return honeill_qr_payload($code['type'], $code['fields']);
}

/** The code's SVG, cached in its meta and rebuilt whenever anything that affects it changes. */
function honeill_qr_code_svg(array $code, string $label = '') {
    $payload = honeill_qr_code_payload($code);
    $label = $label !== '' ? $label : honeill_qr_default_label($code['type'], $code['fields']);
    // Cached without its label, so blocks that label the same code differently share one copy and a
    // page view never writes to the database; the label goes in as it is printed.
    $style = Honeill_QR_Renderer::normalise($code['style']);
    $hash = hash('sha256', HONEILL_QR_VERSION . "\0" . $payload . "\0" . wp_json_encode($style) . "\0" . honeill_qr_logo_version((int) $style['logo']));
    $svg = get_post_meta($code['id'], '_honeill_qr_svg_hash', true) === $hash ? (string) get_post_meta($code['id'], '_honeill_qr_svg', true) : '';
    if ($svg === '') {
        $svg = honeill_qr_render_svg($payload, $code['style'], HONEILL_QR_LABEL_SLOT);
        update_post_meta($code['id'], '_honeill_qr_svg', $svg);
        update_post_meta($code['id'], '_honeill_qr_svg_hash', $hash);
    }
    return str_replace(esc_attr(HONEILL_QR_LABEL_SLOT), esc_attr($label), $svg);
}

/** Changes whenever the logo image itself does, so a replaced logo redraws the cached code. */
function honeill_qr_logo_version(int $attachment_id) {
    if (!$attachment_id) {
        return '';
    }
    $file = (string) get_attached_file($attachment_id);
    return $attachment_id . ':' . get_post_modified_time('U', true, $attachment_id) . ':' . ($file !== '' && file_exists($file) ? filemtime($file) : 0);
}

/** @return string '' if the slug is fine, otherwise why not. */
function honeill_qr_slug_problem(string $slug, int $code_id) {
    if (!preg_match('/^[a-z0-9-]{3,64}$/', $slug)) {
        return __('The short link name must be 3 to 64 lowercase letters, numbers or hyphens.', 'honeill-qr-codes');
    }
    $taken = get_posts(array(
        'post_type' => 'honeill_qr',
        'post_status' => array('any', 'trash'), // 'any' alone leaves out the bin, and a restored code keeps its name
        'fields' => 'ids',
        'numberposts' => 1,
        'exclude' => array($code_id), // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_exclude -- one ID, on save only
        'meta_key' => '_honeill_qr_slug', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- on save only
        'meta_value' => $slug, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- on save only
    ));
    return $taken ? __('Another QR code already uses that short link name. It may be in the bin.', 'honeill-qr-codes') : '';
}

/* ---------- Edit screen ---------- */

add_action('admin_enqueue_scripts', 'honeill_qr_edit_assets');
function honeill_qr_edit_assets($hook) {
    $screen = function_exists('get_current_screen') ? get_current_screen() : null;
    if (!in_array($hook, array('post.php', 'post-new.php'), true) || !$screen || $screen->post_type !== 'honeill_qr') {
        return;
    }
    wp_enqueue_media();
    wp_enqueue_script('honeill-qr-admin', plugins_url('assets/admin.js', HONEILL_QR_FILE), array(), (string) filemtime(dirname(HONEILL_QR_FILE) . '/assets/admin.js'), true);
    wp_localize_script('honeill-qr-admin', 'honeillQrAdmin', array(
        'trackable' => HONEILL_QR_TRACKABLE,
        'choose' => __('Choose a logo', 'honeill-qr-codes'),
        'use' => __('Use this logo', 'honeill-qr-codes'),
        'change' => __('Change logo', 'honeill-qr-codes'),
        'chooseButton' => __('Choose logo', 'honeill-qr-codes'),
    ));
}

add_action('add_meta_boxes_honeill_qr', 'honeill_qr_meta_boxes');
function honeill_qr_meta_boxes(WP_Post $post) {
    add_meta_box('honeill-qr-content', __('What the code opens', 'honeill-qr-codes'), 'honeill_qr_box_content', 'honeill_qr', 'normal', 'high');
    add_meta_box('honeill-qr-style', __('Style', 'honeill-qr-codes'), 'honeill_qr_box_style', 'honeill_qr', 'normal');
    add_meta_box('honeill-qr-preview', __('Preview and downloads', 'honeill-qr-codes'), 'honeill_qr_box_preview', 'honeill_qr', 'side', 'high');
    add_meta_box('honeill-qr-tracking', __('Scan tracking', 'honeill-qr-codes'), 'honeill_qr_box_tracking', 'honeill_qr', 'side');
}

/** [key, label, input type] per content type: the same fields the block uses. */
function honeill_qr_field_defs() {
    return array(
        'url' => array(array('url', __('Web address', 'honeill-qr-codes'), 'url')),
        'text' => array(array('text', __('Text', 'honeill-qr-codes'), 'textarea')),
        'wifi' => array(array('ssid', __('Network name', 'honeill-qr-codes'), 'text'), array('security', __('Security', 'honeill-qr-codes'), 'security'), array('password', __('Password', 'honeill-qr-codes'), 'password'), array('hidden', __('Hidden network', 'honeill-qr-codes'), 'checkbox')),
        'vcard' => array(array('name', __('Name', 'honeill-qr-codes'), 'text'), array('org', __('Organisation', 'honeill-qr-codes'), 'text'), array('title', __('Job title', 'honeill-qr-codes'), 'text'), array('phone', __('Phone', 'honeill-qr-codes'), 'tel'), array('email', __('Email', 'honeill-qr-codes'), 'email'), array('url', __('Website', 'honeill-qr-codes'), 'url'), array('address', __('Address', 'honeill-qr-codes'), 'textarea'), array('note', __('Note', 'honeill-qr-codes'), 'textarea')),
        'email' => array(array('to', __('Email address', 'honeill-qr-codes'), 'email'), array('subject', __('Subject', 'honeill-qr-codes'), 'text'), array('body', __('Message', 'honeill-qr-codes'), 'textarea')),
        'phone' => array(array('number', __('Phone number', 'honeill-qr-codes'), 'tel')),
        'sms' => array(array('number', __('Phone number', 'honeill-qr-codes'), 'tel'), array('message', __('Message', 'honeill-qr-codes'), 'textarea')),
        'map' => array(array('lat', __('Latitude', 'honeill-qr-codes'), 'decimal'), array('lng', __('Longitude', 'honeill-qr-codes'), 'decimal'), array('label', __('Place name (for the caption)', 'honeill-qr-codes'), 'text'), array('app', __('Opens in', 'honeill-qr-codes'), 'mapapp')),
        'event' => array(array('title', __('Event name', 'honeill-qr-codes'), 'text'), array('start', __('Starts', 'honeill-qr-codes'), 'datetime-local'), array('end', __('Ends', 'honeill-qr-codes'), 'datetime-local'), array('location', __('Location', 'honeill-qr-codes'), 'text'), array('description', __('Description', 'honeill-qr-codes'), 'textarea')),
    );
}

/** @return array<string,string>|null The choices for a select field, the first being the default. */
function honeill_qr_field_options(string $kind) {
    switch ($kind) {
        case 'security':
            return array('WPA' => __('WPA / WPA2 / WPA3', 'honeill-qr-codes'), 'WEP' => 'WEP', 'nopass' => __('No password', 'honeill-qr-codes'));
        case 'mapapp':
            return array('google' => __('Google Maps (works on any phone)', 'honeill-qr-codes'), 'apple' => __('Apple Maps', 'honeill-qr-codes'), 'geo' => __('The phone\'s own map app (Android only)', 'honeill-qr-codes'));
    }
    return null;
}

function honeill_qr_box_content(WP_Post $post) {
    $code = honeill_qr_code($post->ID);
    wp_nonce_field('honeill_qr_save', 'honeill_qr_nonce');
    $types = Honeill_QR_Payload::types();
    unset($types['page']);
    echo '<p><label for="honeill-qr-type"><strong>' . esc_html__('The code opens', 'honeill-qr-codes') . '</strong></label><br><select id="honeill-qr-type" name="honeill_qr[type]">';
    foreach ($types as $key => $label) {
        echo '<option value="' . esc_attr($key) . '"' . selected($code['type'], $key, false) . '>' . esc_html($label) . '</option>';
    }
    echo '</select></p>';
    foreach (honeill_qr_field_defs() as $type => $defs) {
        echo '<fieldset class="honeill-qr-fields" data-type="' . esc_attr($type) . '"' . ($type === $code['type'] ? '' : ' hidden') . '><legend class="screen-reader-text">' . esc_html($types[$type]) . '</legend><table class="form-table" role="presentation">';
        foreach ($defs as $def) {
            list($key, $label, $kind) = $def;
            $value = $type === $code['type'] ? (string) ($code['fields'][$key] ?? '') : '';
            $id = 'honeill-qr-' . $type . '-' . $key;
            $name = 'honeill_qr[fields][' . $type . '][' . $key . ']';
            echo '<tr><th scope="row"><label for="' . esc_attr($id) . '">' . esc_html($label) . '</label></th><td>';
            if ($kind === 'textarea') {
                echo '<textarea id="' . esc_attr($id) . '" name="' . esc_attr($name) . '" rows="4" class="large-text">' . esc_textarea($value) . '</textarea>';
            } elseif ($kind === 'checkbox') {
                echo '<input type="checkbox" id="' . esc_attr($id) . '" name="' . esc_attr($name) . '" value="1"' . checked($value !== '', true, false) . '>';
            } elseif (($options = honeill_qr_field_options($kind)) !== null) {
                echo '<select id="' . esc_attr($id) . '" name="' . esc_attr($name) . '">';
                foreach ($options as $k => $l) {
                    echo '<option value="' . esc_attr($k) . '"' . selected($value ?: (string) array_key_first($options), $k, false) . '>' . esc_html($l) . '</option>';
                }
                echo '</select>';
            } elseif ($kind === 'decimal') {
                echo '<input type="text" inputmode="decimal" id="' . esc_attr($id) . '" name="' . esc_attr($name) . '" value="' . esc_attr($value) . '" class="regular-text" autocomplete="off">';
            } else {
                // Not esc_attr(): it would show a typed "&amp;" as "&", and the next save would keep that.
                echo '<input type="' . esc_attr($kind) . '" id="' . esc_attr($id) . '" name="' . esc_attr($name) . '" value="' . esc_textarea($value) . '" class="regular-text" autocomplete="' . ($kind === 'password' ? 'new-password' : 'off') . '"' . ($kind === 'password' ? ' data-1p-ignore data-lpignore="true" spellcheck="false"' : '') . '>';
            }
            echo '</td></tr>';
        }
        if ($type === 'wifi') {
            echo '<tr><th scope="row"><label for="honeill-qr-on-site">' . esc_html__('Show on the website', 'honeill-qr-codes') . '</label></th><td><input type="checkbox" id="honeill-qr-on-site" name="honeill_qr[on_site]" value="1"' . checked($code['on_site'], true, false) . ' aria-describedby="honeill-qr-on-site-help"><p class="description" id="honeill-qr-on-site-help">' . esc_html__('Anyone who can write for this site can then place this code, and every visitor can read the password.', 'honeill-qr-codes') . '</p></td></tr>';
        }
        echo '</table></fieldset>';
    }
    // The type switcher lives in assets/admin.js (enqueued for this screen only).
}

function honeill_qr_box_style(WP_Post $post) {
    $s = Honeill_QR_Renderer::normalise(honeill_qr_code($post->ID)['style']);
    $row = static function ($id, $label, $control) {
        // Without an id there is no field to label: a <label> would take the place of a button's own words.
        echo '<tr><th scope="row">' . ($id === '' ? esc_html($label) : '<label for="' . esc_attr($id) . '">' . esc_html($label) . '</label>') . '</th><td>' . $control . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $control is built from escaped parts below
    };
    $select = static function ($name, $id, array $options, $current) {
        $out = '<select id="' . esc_attr($id) . '" name="' . esc_attr($name) . '">';
        foreach ($options as $k => $l) {
            $out .= '<option value="' . esc_attr((string) $k) . '"' . selected((string) $current, (string) $k, false) . '>' . esc_html($l) . '</option>';
        }
        return $out . '</select>';
    };
    echo '<table class="form-table" role="presentation">';
    $row('honeill-qr-fg', __('Code colour', 'honeill-qr-codes'), '<input type="color" id="honeill-qr-fg" name="honeill_qr[style][fg]" value="' . esc_attr($s['fg']) . '">');
    $row('honeill-qr-bg', __('Background colour', 'honeill-qr-codes'), '<input type="color" id="honeill-qr-bg" name="honeill_qr[style][bg]" value="' . esc_attr($s['bg']) . '">');
    $row('honeill-qr-gradient-on', __('Fade to a second colour', 'honeill-qr-codes'), '<input type="checkbox" id="honeill-qr-gradient-on" name="honeill_qr[style][gradient_on]" value="1"' . checked($s['gradient'] !== '', true, false) . '> <input type="color" id="honeill-qr-gradient" aria-label="' . esc_attr__('Second colour', 'honeill-qr-codes') . '" name="honeill_qr[style][gradient]" value="' . esc_attr($s['gradient'] ?: '#2271b1') . '">');
    $row('honeill-qr-shape', __('Dots', 'honeill-qr-codes'), $select('honeill_qr[style][shape]', 'honeill-qr-shape', array('square' => __('Square', 'honeill-qr-codes'), 'rounded' => __('Rounded', 'honeill-qr-codes'), 'dots' => __('Circles', 'honeill-qr-codes')), $s['shape']));
    $row('honeill-qr-eye', __('Corner squares', 'honeill-qr-codes'), $select('honeill_qr[style][eye]', 'honeill-qr-eye', array('square' => __('Square', 'honeill-qr-codes'), 'rounded' => __('Rounded', 'honeill-qr-codes')), $s['eye']));
    $row('honeill-qr-quiet', __('Margin (in dots)', 'honeill-qr-codes'), '<input type="number" id="honeill-qr-quiet" name="honeill_qr[style][quiet]" min="2" max="6" value="' . esc_attr((string) $s['quiet']) . '" class="small-text">');
    $row('', __('Logo', 'honeill-qr-codes'), '<input type="hidden" id="honeill-qr-logo" name="honeill_qr[style][logo]" value="' . esc_attr((string) $s['logo']) . '">'
        . '<span id="honeill-qr-logo-preview">' . ($s['logo'] ? wp_get_attachment_image($s['logo'], array(40, 40)) : '') . '</span> '
        . (!current_user_can('upload_files') ? esc_html__('To add or change a logo you need permission to upload files.', 'honeill-qr-codes')
            : '<button type="button" class="button" id="honeill-qr-logo-choose">' . esc_html($s['logo'] ? __('Change logo', 'honeill-qr-codes') : __('Choose logo', 'honeill-qr-codes')) . '</button> '
            . '<button type="button" class="button-link" id="honeill-qr-logo-remove"' . ($s['logo'] ? '' : ' hidden') . '>' . esc_html__('Remove logo', 'honeill-qr-codes') . '</button>'
            . (get_option('site_icon') ? ' <button type="button" class="button-link" id="honeill-qr-logo-site" data-id="' . esc_attr((string) get_option('site_icon')) . '" data-url="' . esc_url((string) wp_get_attachment_image_url((int) get_option('site_icon'), 'thumbnail')) . '">' . esc_html__('Use the site icon', 'honeill-qr-codes') . '</button>' : '')));
    $row('honeill-qr-logo-size', __('Logo size (% of the code)', 'honeill-qr-codes'), '<input type="number" id="honeill-qr-logo-size" name="honeill_qr[style][logo_size]" min="10" max="25" value="' . esc_attr((string) $s['logo_size']) . '" class="small-text">');
    echo '</table>';
}

function honeill_qr_box_tracking(WP_Post $post) {
    $code = honeill_qr_code($post->ID);
    $settings = honeill_qr_settings();
    $locked = $code['slug'] !== '' && honeill_qr_scan_total($post->ID) > 0;
    echo '<p id="honeill-qr-tracking-none"' . (in_array($code['type'], HONEILL_QR_TRACKABLE, true) ? ' hidden' : '') . '>' . esc_html__('Scans can be counted for links, emails, calls, text messages and map locations.', 'honeill-qr-codes') . '</p>';
    echo '<div id="honeill-qr-tracking-fields"' . (in_array($code['type'], HONEILL_QR_TRACKABLE, true) ? '' : ' hidden') . '>';
    echo '<p><label><input type="checkbox" name="honeill_qr[tracked]" value="1"' . checked($code['tracked'], true, false) . '> ' . esc_html__('Count scans with a short link', 'honeill-qr-codes') . '</label></p>';
    echo '<p><label for="honeill-qr-slug">' . esc_html__('Short link name', 'honeill-qr-codes') . '</label><br><code>' . esc_html((string) get_option('permalink_structure') === '' ? home_url('/?honeill_qr=') : home_url('/' . $GLOBALS['wp_rewrite']->root . 'qr/')) . '</code><input type="text" id="honeill-qr-slug" name="honeill_qr[slug]" value="' . esc_attr($code['slug']) . '" pattern="[a-z0-9-]{3,64}" class="widefat"' . ($locked ? ' readonly aria-describedby="honeill-qr-slug-locked"' : '') . '></p>';
    if ($locked) {
        echo '<p id="honeill-qr-slug-locked" class="description">' . esc_html__('Locked: this code has been scanned, so the printed link must keep working.', 'honeill-qr-codes') . '</p>';
    }
    echo '<p class="description">' . esc_html__('The code then opens your short link, which counts the scan and sends people on. You can change where it sends them later without reprinting.', 'honeill-qr-codes') . '</p>';
    echo '<details><summary>' . esc_html__('Campaign tracking (UTM) for links', 'honeill-qr-codes') . '</summary>';
    foreach (array('utm_source' => __('Source', 'honeill-qr-codes'), 'utm_medium' => __('Medium', 'honeill-qr-codes'), 'utm_campaign' => __('Campaign', 'honeill-qr-codes')) as $key => $label) {
        echo '<p><label for="honeill-qr-' . esc_attr($key) . '">' . esc_html($label) . '</label><br><input type="text" id="honeill-qr-' . esc_attr($key) . '" name="honeill_qr[utm][' . esc_attr($key) . ']" value="' . esc_attr((string) ($code['utm'][$key] ?? '')) . '" placeholder="' . esc_attr($settings[$key]) . '" class="widefat"></p>';
    }
    echo '<p class="description">' . esc_html__('Empty uses the site defaults from Tools → HONeill QR Codes → Settings. The short link name is added as utm_content.', 'honeill-qr-codes') . '</p></details>';
    echo '</div>';
}

function honeill_qr_box_preview(WP_Post $post) {
    $code = honeill_qr_code($post->ID);
    if ($post->post_status === 'auto-draft') {
        echo '<p>' . esc_html__('Save the code to see a preview.', 'honeill-qr-codes') . '</p>';
        return;
    }
    try {
        $payload = honeill_qr_code_payload($code);
        $svg = honeill_qr_code_svg($code);
    } catch (Throwable $e) {
        echo '<div class="notice notice-error inline"><p>' . esc_html($e->getMessage()) . '</p></div>';
        return;
    }
    $logo = $code['style'] && !empty($code['style']['logo']) ? honeill_qr_logo((int) $code['style']['logo']) : array('bytes' => '');
    $check = Honeill_QR_Renderer::check($payload, $code['style'], $logo['bytes']);
    echo '<div class="honeill-qr-preview">' . $svg . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- SVG built by the renderer from escaped values
    foreach ($check['errors'] as $m) {
        echo '<div class="notice notice-error inline"><p>' . esc_html($m) . '</p></div>';
    }
    foreach ($check['warnings'] as $m) {
        echo '<div class="notice notice-warning inline"><p>' . esc_html($m) . '</p></div>';
    }
    if ($code['tracked'] && $code['slug'] !== '') {
        echo '<p>' . esc_html__('Short link:', 'honeill-qr-codes') . ' <a href="' . esc_url(honeill_qr_short_url($code['slug'])) . '">' . esc_html(honeill_qr_short_url($code['slug'])) . '</a></p>';
    }
    if ($check['errors']) {
        return;
    }
    if ($post->post_status === 'publish' && ($code['type'] !== 'wifi' || $code['on_site'])) {
        echo '<p><label for="honeill-qr-shortcode">' . esc_html__('To show it on a page, copy this into a Shortcode block:', 'honeill-qr-codes') . '</label> <input type="text" id="honeill-qr-shortcode" class="widefat code" readonly value="' . esc_attr('[honeill_qr id="' . $post->ID . '"]') . '"></p>';
    }
    echo '<p><strong>' . esc_html__('Download', 'honeill-qr-codes') . '</strong></p><p class="honeill-qr-downloads">';
    $links = array('svg' => 'SVG');
    foreach (Honeill_QR_Renderer::PRINT_SIZES as $label => $cm) {
        $links['png-' . $cm] = 'PNG ' . $label;
    }
    foreach ($links as $key => $label) {
        list($format, $cm) = array_pad(explode('-', $key), 2, 5);
        $url = wp_nonce_url(admin_url('admin-post.php?action=honeill_qr_download&code=' . $post->ID . '&format=' . $format . '&cm=' . $cm), 'honeill_qr_download_' . $post->ID);
        echo '<a class="button" href="' . esc_url($url) . '">' . esc_html($label) . '</a> ';
    }
    echo '</p><p class="description">' . esc_html__('PNG sizes are at 300 dpi.', 'honeill-qr-codes') . '</p>';
    $small = Honeill_QR_Renderer::print_warning($payload, $code['style']);
    if ($small !== '') {
        echo '<div class="notice notice-warning inline"><p>' . esc_html($small) . '</p></div>';
    }
}

add_action('save_post_honeill_qr', 'honeill_qr_save', 10, 2);
function honeill_qr_save(int $post_id, WP_Post $post) {
    if (!isset($_POST['honeill_qr_nonce']) || !wp_verify_nonce(sanitize_key(wp_unslash($_POST['honeill_qr_nonce'])), 'honeill_qr_save')) {
        return;
    }
    if (wp_is_post_autosave($post_id) || wp_is_post_revision($post_id) || !current_user_can('edit_post', $post_id)) {
        return;
    }
    $in = isset($_POST['honeill_qr']) && is_array($_POST['honeill_qr']) ? wp_unslash($_POST['honeill_qr']) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- each value is sanitised below
    $types = Honeill_QR_Payload::types();
    $type = isset($in['type']) && isset($types[$in['type']]) && $in['type'] !== 'page' ? $in['type'] : 'url';

    $fields = array();
    foreach (honeill_qr_field_defs()[$type] as $def) {
        $raw = $in['fields'][$type][$def[0]] ?? '';
        $fields[$def[0]] = honeill_qr_clean_field(is_scalar($raw) ? $raw : '', $def[2] === 'textarea', $def[0] === 'password');
    }
    $style = isset($in['style']) && is_array($in['style']) ? $in['style'] : array();
    if (empty($style['gradient_on'])) {
        $style['gradient'] = '';
    }
    unset($style['gradient_on']);
    $style = array_map('sanitize_text_field', array_map('strval', array_filter($style, 'is_scalar')));
    $style['logo'] = honeill_qr_usable_logo($style['logo'] ?? 0);
    $style = Honeill_QR_Renderer::normalise($style);
    $utm = array();
    foreach (array('utm_source', 'utm_medium', 'utm_campaign') as $key) {
        $utm[$key] = sanitize_text_field((string) ($in['utm'][$key] ?? ''));
    }

    $old = honeill_qr_code($post_id);
    $slug = sanitize_text_field((string) ($in['slug'] ?? ''));
    $tracked = !empty($in['tracked']) && in_array($type, HONEILL_QR_TRACKABLE, true);
    $problems = array();
    $notes = array();
    if ($old['slug'] !== '' && $slug !== $old['slug'] && honeill_qr_scan_total($post_id) > 0) {
        $slug = $old['slug'];
        $notes[] = __('The short link name wasn\'t changed: this code has been scanned, so the printed link must keep working.', 'honeill-qr-codes');
    }
    if ($old['tracked'] && !$tracked && $old['slug'] !== '' && honeill_qr_scan_total($post_id) > 0) {
        $problems[] = __('Scan counting can\'t be switched off, and the code can\'t open something that can\'t be counted, because it has been scanned: printed copies would stop working. Make a new code instead.', 'honeill-qr-codes');
        $tracked = true; // a draft is saved in spite of its problems, and would be published without its short link
    }
    if ($tracked && $slug === '') {
        $slug = honeill_qr_unique_slug($post->post_title ?: 'qr-' . $post_id, $post_id);
    }
    if ($slug !== '' && ($problem = honeill_qr_slug_problem($slug, $post_id)) !== '') {
        $notes[] = $problem;
        $slug = $old['slug'];
        $tracked = $tracked && $slug !== '';
    }

    $candidate = array_merge($old, array('type' => $type, 'fields' => $fields, 'style' => $style, 'tracked' => $tracked, 'slug' => $slug, 'utm' => $utm));
    $problems = array_merge($problems, honeill_qr_problems($candidate));

    // A published code that works stays exactly as it is when a change has problems: printed copies
    // keep opening the right place. Anything else is saved (so nothing typed is lost) as a draft.
    $was_live = isset($_POST['original_post_status']) && sanitize_key(wp_unslash($_POST['original_post_status'])) === 'publish';
    $keep_live = $problems && $was_live && $post->post_status === 'publish' && get_post_meta($post_id, '_honeill_qr_type', true) !== '' && !honeill_qr_problems($old);
    if (!$keep_live) {
        update_post_meta($post_id, '_honeill_qr_type', $type);
        update_post_meta($post_id, '_honeill_qr_fields', wp_slash($fields)); // unslashed again on the way in, which would drop every backslash typed
        update_post_meta($post_id, '_honeill_qr_style', $style);
        update_post_meta($post_id, '_honeill_qr_tracked', $tracked ? 1 : 0);
        update_post_meta($post_id, '_honeill_qr_slug', $slug);
        update_post_meta($post_id, '_honeill_qr_utm', wp_slash($utm));
        update_post_meta($post_id, '_honeill_qr_on_site', $type === 'wifi' && !empty($in['on_site']) ? 1 : 0);
        wp_cache_delete('slug_' . $old['slug'], 'honeill_qr');
        wp_cache_delete('slug_' . $slug, 'honeill_qr');
    }
    if ($problems || $notes) {
        set_transient('honeill_qr_save_' . get_current_user_id(), array('kept' => $keep_live, 'problems' => $problems, 'notes' => $notes), MINUTE_IN_SECONDS);
    }
    if ($problems) {
        // Core would also say "updated" or "published"; the plugin's own notice says what really happened.
        add_filter('redirect_post_location', 'honeill_qr_drop_core_message');
    }
    // Only a code being published for the first time is held back as a draft: one that's already live
    // is never unpublished by a save, because its printed copies would stop working.
    if ($problems) {
        if (!$was_live && $post->post_status === 'publish') {
            remove_action('save_post_honeill_qr', 'honeill_qr_save', 10);
            wp_update_post(array('ID' => $post_id, 'post_status' => 'draft'));
            add_action('save_post_honeill_qr', 'honeill_qr_save', 10, 2);
        }
    }
}

function honeill_qr_drop_core_message($location) {
    return remove_query_arg('message', $location);
}

// WordPress brings everything back from the bin as a draft. A code comes back as it was, so its printed copies work again.
add_filter('wp_untrash_post_status', 'honeill_qr_untrash_status', 10, 3);
function honeill_qr_untrash_status($status, $post_id, $previous) {
    return get_post_type($post_id) === 'honeill_qr' ? $previous : $status;
}

add_filter('post_updated_messages', 'honeill_qr_updated_messages');
function honeill_qr_updated_messages($messages) {
    $messages['honeill_qr'] = array(
        0 => '',
        1 => __('QR code updated.', 'honeill-qr-codes'),
        4 => __('QR code updated.', 'honeill-qr-codes'),
        6 => __('QR code published.', 'honeill-qr-codes'),
        7 => __('QR code saved.', 'honeill-qr-codes'),
        8 => __('QR code submitted for review.', 'honeill-qr-codes'),
        9 => __('QR code scheduled.', 'honeill-qr-codes'),
        10 => __('QR code draft updated.', 'honeill-qr-codes'),
    );
    return $messages;
}

add_filter('bulk_post_updated_messages', 'honeill_qr_bulk_messages', 10, 2);
function honeill_qr_bulk_messages($messages, $counts) {
    $messages['honeill_qr'] = array(
        /* translators: %s: number of QR codes. */
        'updated' => _n('%s QR code updated.', '%s QR codes updated.', $counts['updated'], 'honeill-qr-codes'),
        /* translators: %s: number of QR codes. */
        'locked' => _n('%s QR code not updated, somebody is editing it.', '%s QR codes not updated, somebody is editing them.', $counts['locked'], 'honeill-qr-codes'),
        /* translators: %s: number of QR codes. */
        'deleted' => _n('%s QR code permanently deleted.', '%s QR codes permanently deleted.', $counts['deleted'], 'honeill-qr-codes'),
        /* translators: %s: number of QR codes. */
        'trashed' => _n('%s QR code moved to the bin. If it has a short link, that doesn\'t open until you restore it.', '%s QR codes moved to the bin. Their short links don\'t open until you restore them.', $counts['trashed'], 'honeill-qr-codes'),
        /* translators: %s: number of QR codes. */
        'untrashed' => _n('%s QR code restored from the bin.', '%s QR codes restored from the bin.', $counts['untrashed'], 'honeill-qr-codes'),
    );
    return $messages;
}

/**
 * Why a code can't be used as it stands: its content, its destination and the scan check.
 *
 * @return string[] Empty when it's fine.
 */
function honeill_qr_problems(array $code) {
    try {
        $payload = honeill_qr_code_payload($code);
        if ($code['tracked'] && preg_match('#^' . preg_quote(untrailingslashit(honeill_qr_short_url($code['slug'])), '#') . '(?![\w-])#', honeill_qr_destination($code))) {
            return array(__('This code would open its own short link over and over. Enter the address people should end up at.', 'honeill-qr-codes'));
        }
        $mistake = Honeill_QR_Payload::mistake($code['type'], $code['fields']);
        if ($mistake !== '') {
            return array($mistake);
        }
        $style = Honeill_QR_Renderer::normalise((array) $code['style']);
        $logo = $style['logo'] ? honeill_qr_logo($style['logo']) : array('bytes' => '');
        return Honeill_QR_Renderer::check($payload, $style, $logo['bytes'])['errors'];
    } catch (InvalidArgumentException $e) {
        return array($e->getMessage());
    }
}

add_action('admin_notices', 'honeill_qr_save_notice');
function honeill_qr_save_notice() {
    $saved = get_transient('honeill_qr_save_' . get_current_user_id());
    if (!is_array($saved)) {
        return;
    }
    delete_transient('honeill_qr_save_' . get_current_user_id());
    foreach ((array) ($saved['notes'] ?? array()) as $note) {
        echo '<div class="notice notice-warning"><p>' . esc_html($note) . '</p></div>';
    }
    if (empty($saved['problems'])) {
        return;
    }
    $intro = !empty($saved['kept'])
        ? __('Your changes weren\'t saved, so the code keeps working exactly as before, because:', 'honeill-qr-codes')
        : (get_post_status() === 'publish' ? __('The QR code was saved and is still published, but it needs fixing, because:', 'honeill-qr-codes') : __('The QR code was saved as a draft, because:', 'honeill-qr-codes'));
    echo '<div class="notice notice-error"><p><strong>' . esc_html($intro) . '</strong></p><ul class="ul-disc">';
    foreach ((array) $saved['problems'] as $p) {
        echo '<li>' . esc_html($p) . '</li>';
    }
    echo '</ul><p><a href="' . esc_url(honeill_qr_help_url('troubleshooting')) . '">' . esc_html__('Help with fixing a code that won\'t scan', 'honeill-qr-codes') . '</a></p></div>';
}

add_action('admin_post_honeill_qr_download', 'honeill_qr_download');
function honeill_qr_download() {
    $id = isset($_GET['code']) ? absint($_GET['code']) : 0;
    check_admin_referer('honeill_qr_download_' . $id);
    if (!current_user_can('edit_post', $id) || !($code = honeill_qr_code($id))) {
        wp_die(esc_html__('You do not have permission to do this.', 'honeill-qr-codes'), '', array('response' => 403));
    }
    $format = isset($_GET['format']) && $_GET['format'] === 'png' ? 'png' : 'svg';
    $cm = isset($_GET['cm']) ? max(1, min(30, (float) $_GET['cm'])) : 5;
    try {
        $payload = honeill_qr_code_payload($code);
        $logo = !empty($code['style']['logo']) ? honeill_qr_logo((int) $code['style']['logo']) : array('uri' => '', 'bytes' => '');
        $check = Honeill_QR_Renderer::check($payload, $code['style'], $logo['bytes'], $cm);
        if ($check['errors']) {
            wp_die(esc_html(implode(' ', $check['errors'])), '', array('response' => 422, 'back_link' => true));
        }
        $body = $format === 'png'
            ? Honeill_QR_Renderer::png($payload, $code['style'], Honeill_QR_Renderer::print_px($cm), $logo['bytes'])
            : '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . Honeill_QR_Renderer::svg($payload, $code['style'], honeill_qr_default_label($code['type'], $code['fields']), $logo['uri']);
    } catch (Throwable $e) {
        Honeill_QR_Logger::error('download_failed', 'A QR code download couldn\'t be made.', array('code' => $id, 'reason' => $e->getMessage()));
        wp_die(esc_html($e->getMessage()), '', array('response' => 422, 'back_link' => true));
    }
    $name = sanitize_file_name(($code['slug'] ?: sanitize_title($code['title']) ?: 'qr-code') . ($format === 'png' ? '-' . $cm . 'cm.png' : '.svg'));
    nocache_headers();
    header('Content-Type: ' . ($format === 'png' ? 'image/png' : 'image/svg+xml'));
    header('Content-Disposition: attachment; filename="' . $name . '"');
    header('X-Content-Type-Options: nosniff');
    echo $body; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a file download, not HTML
    exit;
}

add_action('admin_init', 'honeill_qr_privacy_text');
function honeill_qr_privacy_text() {
    if (!function_exists('wp_add_privacy_policy_content')) {
        return;
    }
    $content = '<p class="privacy-policy-tutorial">' . esc_html__('QR codes are made on your own server; nothing in them is sent to another service. If a code counts scans, its short link adds one to that code\'s count for the day: no IP address, browser details, cookie or other information about the person is stored. If you turned on the Google Analytics scan event, the page someone lands on after scanning adds a "qr_scan" event (with the code\'s short link name only) to your tag manager\'s data layer. If a consent plugin that supports the WP Consent API is active, the event is only added once the visitor has allowed statistics; otherwise your own tag manager setup decides what happens to it. If an administrator agreed to share usage statistics, the site sends the plugin\'s author technical details once a week: a random ID, software versions, language, server details, whether it is a multisite network or a test site, and how many posts and media items it has, but not its address. Only if they agreed to that as well, it adds totals about how the plugin is used, such as the number of scans in a week. Nothing about an individual visitor is sent.', 'honeill-qr-codes') . '</p>'
        . '<p class="privacy-policy-tutorial">' . esc_html__('If a code holds somebody\'s contact details, WordPress\'s tools for exporting and erasing personal data don\'t find them there. Look through your codes by hand when somebody asks for their details, or asks you to delete them.', 'honeill-qr-codes') . '</p>'
        . '<p><strong class="privacy-policy-tutorial">' . esc_html__('Suggested text:', 'honeill-qr-codes') . ' </strong>'
        . esc_html__('Some of our QR codes open a short link on this website before taking you to the page or app it\'s for. We count how many times each code is scanned per day, so we know which ones are useful; we don\'t record who scanned it or anything about your device.', 'honeill-qr-codes') . '</p>';
    wp_add_privacy_policy_content(__('HONeill QR Codes', 'honeill-qr-codes'), wp_kses_post($content));
}
