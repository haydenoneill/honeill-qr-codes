<?php
/**
 * Managed codes (Tools → Honeill QR Codes): a private post type holding a code's content, style and tracking,
 * with its own edit screen, downloads, and the settings shared by every code.
 */

if (!defined('ABSPATH')) {
    exit;
}

const HONEILL_QR_CODES_TRACKABLE = array('url', 'email', 'phone', 'sms', 'map');

/** @return array{utm_source: string, utm_medium: string, utm_campaign: string, ga4: bool} */
function honeill_qr_codes_settings() {
    $saved = get_option('honeill_qr_codes_settings', array());
    return array(
        'utm_source' => isset($saved['utm_source']) ? (string) $saved['utm_source'] : sanitize_title(get_bloginfo('name')),
        'utm_medium' => isset($saved['utm_medium']) ? (string) $saved['utm_medium'] : 'qr',
        'utm_campaign' => isset($saved['utm_campaign']) ? (string) $saved['utm_campaign'] : '',
        'ga4' => !empty($saved['ga4']),
    );
}

add_action('init', 'honeill_qr_codes_register_post_type');
function honeill_qr_codes_register_post_type() {
    register_post_type('honeill_qr', array(
        'labels' => array(
            'name' => __('Honeill QR Codes', 'honeill-qr-codes'),
            'singular_name' => __('QR Code', 'honeill-qr-codes'),
            'add_new' => __('Add QR Code', 'honeill-qr-codes'),
            'add_new_item' => __('Add QR Code', 'honeill-qr-codes'),
            'edit_item' => __('Edit QR Code', 'honeill-qr-codes'),
            'search_items' => __('Search QR Codes', 'honeill-qr-codes'),
            'not_found' => __('No QR codes yet.', 'honeill-qr-codes'),
            'not_found_in_trash' => __('No QR codes in the bin.', 'honeill-qr-codes'),
            'all_items' => __('Honeill QR Codes', 'honeill-qr-codes'),
            'menu_name' => __('Honeill QR Codes', 'honeill-qr-codes'),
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
 * @return array{id: int, title: string, status: string, type: string, fields: array, style: array, tracked: bool, slug: string, utm: array}|null
 */
function honeill_qr_codes_code(int $id) {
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
    );
}

/** The UTM parameters a code adds to web links: site defaults, the code's overrides, and its slug as utm_content. */
function honeill_qr_codes_code_utm(array $code) {
    $settings = honeill_qr_codes_settings();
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
function honeill_qr_codes_destination(array $code) {
    $f = $code['fields'];
    switch ($code['type']) {
        case 'url':
            $dest = Honeill_Qr_Codes_Payload::with_utm(Honeill_Qr_Codes_Payload::url(trim((string) ($f['url'] ?? ''))), honeill_qr_codes_code_utm($code));
            break;
        case 'sms':
            $number = substr(Honeill_Qr_Codes_Payload::build('phone', $f), 4);
            $dest = 'sms:' . $number . (!empty($f['message']) ? '?body=' . rawurlencode((string) $f['message']) : '');
            break;
        default:
            $dest = Honeill_Qr_Codes_Payload::build($code['type'], $f);
    }
    return (string) apply_filters('honeill_qr_codes_destination', $dest, $code);
}

/** The short link a tracked code encodes. */
function honeill_qr_codes_short_url(string $slug) {
    return home_url('/qr/' . $slug . '/');
}

/**
 * What the printed code itself contains.
 *
 * @throws InvalidArgumentException
 */
function honeill_qr_codes_code_payload(array $code) {
    if ($code['tracked'] && $code['slug'] !== '' && in_array($code['type'], HONEILL_QR_CODES_TRACKABLE, true)) {
        return honeill_qr_codes_short_url($code['slug']);
    }
    if ($code['type'] === 'url') {
        return honeill_qr_codes_destination($code);
    }
    return honeill_qr_codes_payload($code['type'], $code['fields']);
}

/** The code's SVG, cached in its meta and rebuilt whenever anything that affects it changes. */
function honeill_qr_codes_code_svg(array $code, string $label = '') {
    $payload = honeill_qr_codes_code_payload($code);
    $label = $label !== '' ? $label : honeill_qr_codes_default_label($code['type'], $code['fields']);
    $hash = hash('sha256', HONEILL_QR_CODES_VERSION . "\0" . $payload . "\0" . wp_json_encode(Honeill_Qr_Codes_Renderer::normalise($code['style'])) . "\0" . $label);
    if (get_post_meta($code['id'], '_honeill_qr_svg_hash', true) === $hash) {
        return (string) get_post_meta($code['id'], '_honeill_qr_svg', true);
    }
    $svg = honeill_qr_codes_render_svg($payload, $code['style'], $label);
    update_post_meta($code['id'], '_honeill_qr_svg', $svg);
    update_post_meta($code['id'], '_honeill_qr_svg_hash', $hash);
    return $svg;
}

/** @return string '' if the slug is fine, otherwise why not. */
function honeill_qr_codes_slug_problem(string $slug, int $code_id) {
    if (!preg_match('/^[a-z0-9-]{3,64}$/', $slug)) {
        return __('The short link name must be 3 to 64 lowercase letters, numbers or hyphens.', 'honeill-qr-codes');
    }
    $taken = get_posts(array(
        'post_type' => 'honeill_qr',
        'post_status' => 'any',
        'fields' => 'ids',
        'numberposts' => 1,
        'exclude' => array($code_id), // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_exclude -- one ID, on save only
        'meta_key' => '_honeill_qr_slug', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- on save only
        'meta_value' => $slug, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- on save only
    ));
    return $taken ? __('Another QR code already uses that short link name.', 'honeill-qr-codes') : '';
}

/* ---------- Edit screen ---------- */

add_action('add_meta_boxes_honeill_qr', 'honeill_qr_codes_meta_boxes');
function honeill_qr_codes_meta_boxes(WP_Post $post) {
    add_meta_box('honeill-qr-content', __('What the code opens', 'honeill-qr-codes'), 'honeill_qr_codes_box_content', 'honeill_qr', 'normal', 'high');
    add_meta_box('honeill-qr-style', __('Style', 'honeill-qr-codes'), 'honeill_qr_codes_box_style', 'honeill_qr', 'normal');
    add_meta_box('honeill-qr-preview', __('Preview and downloads', 'honeill-qr-codes'), 'honeill_qr_codes_box_preview', 'honeill_qr', 'side', 'high');
    add_meta_box('honeill-qr-tracking', __('Scan tracking', 'honeill-qr-codes'), 'honeill_qr_codes_box_tracking', 'honeill_qr', 'side');
}

/** [key, label, input type] per content type: the same fields the block uses. */
function honeill_qr_codes_field_defs() {
    return array(
        'url' => array(array('url', __('Web address', 'honeill-qr-codes'), 'url')),
        'text' => array(array('text', __('Text', 'honeill-qr-codes'), 'textarea')),
        'wifi' => array(array('ssid', __('Network name', 'honeill-qr-codes'), 'text'), array('security', __('Security', 'honeill-qr-codes'), 'security'), array('password', __('Password', 'honeill-qr-codes'), 'text'), array('hidden', __('Hidden network', 'honeill-qr-codes'), 'checkbox')),
        'vcard' => array(array('name', __('Name', 'honeill-qr-codes'), 'text'), array('org', __('Organisation', 'honeill-qr-codes'), 'text'), array('title', __('Job title', 'honeill-qr-codes'), 'text'), array('phone', __('Phone', 'honeill-qr-codes'), 'tel'), array('email', __('Email', 'honeill-qr-codes'), 'email'), array('url', __('Website', 'honeill-qr-codes'), 'url'), array('address', __('Address', 'honeill-qr-codes'), 'textarea'), array('note', __('Note', 'honeill-qr-codes'), 'textarea')),
        'email' => array(array('to', __('Email address', 'honeill-qr-codes'), 'email'), array('subject', __('Subject', 'honeill-qr-codes'), 'text'), array('body', __('Message', 'honeill-qr-codes'), 'textarea')),
        'phone' => array(array('number', __('Phone number', 'honeill-qr-codes'), 'tel')),
        'sms' => array(array('number', __('Phone number', 'honeill-qr-codes'), 'tel'), array('message', __('Message', 'honeill-qr-codes'), 'textarea')),
        'map' => array(array('lat', __('Latitude', 'honeill-qr-codes'), 'text'), array('lng', __('Longitude', 'honeill-qr-codes'), 'text'), array('label', __('Place name (for the caption)', 'honeill-qr-codes'), 'text')),
        'event' => array(array('title', __('Event name', 'honeill-qr-codes'), 'text'), array('start', __('Starts', 'honeill-qr-codes'), 'datetime-local'), array('end', __('Ends', 'honeill-qr-codes'), 'datetime-local'), array('location', __('Location', 'honeill-qr-codes'), 'text'), array('description', __('Description', 'honeill-qr-codes'), 'textarea')),
    );
}

function honeill_qr_codes_box_content(WP_Post $post) {
    $code = honeill_qr_codes_code($post->ID);
    wp_nonce_field('honeill_qr_codes_save', 'honeill_qr_codes_nonce');
    $types = Honeill_Qr_Codes_Payload::types();
    unset($types['page']);
    echo '<p><label for="honeill-qr-type"><strong>' . esc_html__('The code opens', 'honeill-qr-codes') . '</strong></label><br><select id="honeill-qr-type" name="honeill_qr[type]">';
    foreach ($types as $key => $label) {
        echo '<option value="' . esc_attr($key) . '"' . selected($code['type'], $key, false) . '>' . esc_html($label) . '</option>';
    }
    echo '</select></p>';
    foreach (honeill_qr_codes_field_defs() as $type => $defs) {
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
            } elseif ($kind === 'security') {
                echo '<select id="' . esc_attr($id) . '" name="' . esc_attr($name) . '">';
                foreach (array('WPA' => __('WPA / WPA2 / WPA3', 'honeill-qr-codes'), 'WEP' => 'WEP', 'nopass' => __('No password', 'honeill-qr-codes')) as $k => $l) {
                    echo '<option value="' . esc_attr($k) . '"' . selected($value ?: 'WPA', $k, false) . '>' . esc_html($l) . '</option>';
                }
                echo '</select>';
            } else {
                echo '<input type="' . esc_attr($kind) . '" id="' . esc_attr($id) . '" name="' . esc_attr($name) . '" value="' . esc_attr($value) . '" class="regular-text" autocomplete="off">';
            }
            echo '</td></tr>';
        }
        echo '</table></fieldset>';
    }
    echo '<script>(function(){var s=document.getElementById("honeill-qr-type");function show(){document.querySelectorAll(".honeill-qr-fields").forEach(function(f){f.hidden=f.getAttribute("data-type")!==s.value;});var t=document.getElementById("honeill-qr-tracking-fields");if(t){t.hidden=' . wp_json_encode(HONEILL_QR_CODES_TRACKABLE) . '.indexOf(s.value)<0;}}s.addEventListener("change",show);show();})();</script>';
}

function honeill_qr_codes_box_style(WP_Post $post) {
    $s = Honeill_Qr_Codes_Renderer::normalise(honeill_qr_codes_code($post->ID)['style']);
    $row = static function ($id, $label, $control) {
        echo '<tr><th scope="row"><label for="' . esc_attr($id) . '">' . esc_html($label) . '</label></th><td>' . $control . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $control is built from escaped parts below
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
    $row('honeill-qr-gradient', __('Fade to a second colour', 'honeill-qr-codes'), '<input type="checkbox" id="honeill-qr-gradient-on" name="honeill_qr[style][gradient_on]" value="1"' . checked($s['gradient'] !== '', true, false) . ' aria-label="' . esc_attr__('Use a second colour', 'honeill-qr-codes') . '"> <input type="color" id="honeill-qr-gradient" name="honeill_qr[style][gradient]" value="' . esc_attr($s['gradient'] ?: '#2271b1') . '">');
    $row('honeill-qr-shape', __('Dots', 'honeill-qr-codes'), $select('honeill_qr[style][shape]', 'honeill-qr-shape', array('square' => __('Square', 'honeill-qr-codes'), 'rounded' => __('Rounded', 'honeill-qr-codes'), 'dots' => __('Circles', 'honeill-qr-codes')), $s['shape']));
    $row('honeill-qr-eye', __('Corner squares', 'honeill-qr-codes'), $select('honeill_qr[style][eye]', 'honeill-qr-eye', array('square' => __('Square', 'honeill-qr-codes'), 'rounded' => __('Rounded', 'honeill-qr-codes')), $s['eye']));
    $row('honeill-qr-quiet', __('Margin (in dots)', 'honeill-qr-codes'), '<input type="number" id="honeill-qr-quiet" name="honeill_qr[style][quiet]" min="2" max="6" value="' . esc_attr((string) $s['quiet']) . '" class="small-text">');
    $row('honeill-qr-logo', __('Logo (media library ID)', 'honeill-qr-codes'), '<input type="number" id="honeill-qr-logo" name="honeill_qr[style][logo]" min="0" value="' . esc_attr((string) $s['logo']) . '" class="small-text"> ' . ($s['logo'] ? wp_get_attachment_image($s['logo'], array(40, 40)) : ''));
    $row('honeill-qr-logo-size', __('Logo size (% of the code)', 'honeill-qr-codes'), '<input type="number" id="honeill-qr-logo-size" name="honeill_qr[style][logo_size]" min="10" max="25" value="' . esc_attr((string) $s['logo_size']) . '" class="small-text">');
    echo '</table>';
}

function honeill_qr_codes_box_tracking(WP_Post $post) {
    $code = honeill_qr_codes_code($post->ID);
    $settings = honeill_qr_codes_settings();
    $locked = $code['slug'] !== '' && honeill_qr_codes_scan_total($post->ID) > 0;
    echo '<div id="honeill-qr-tracking-fields">';
    echo '<p><label><input type="checkbox" name="honeill_qr[tracked]" value="1"' . checked($code['tracked'], true, false) . '> ' . esc_html__('Count scans with a short link', 'honeill-qr-codes') . '</label></p>';
    echo '<p><label for="honeill-qr-slug">' . esc_html__('Short link name', 'honeill-qr-codes') . '</label><br><code>' . esc_html(home_url('/qr/')) . '</code><input type="text" id="honeill-qr-slug" name="honeill_qr[slug]" value="' . esc_attr($code['slug']) . '" pattern="[a-z0-9-]{3,64}" class="widefat"' . ($locked ? ' readonly aria-describedby="honeill-qr-slug-locked"' : '') . '></p>';
    if ($locked) {
        echo '<p id="honeill-qr-slug-locked" class="description">' . esc_html__('Locked: this code has been scanned, so the printed link must keep working.', 'honeill-qr-codes') . '</p>';
    }
    echo '<p class="description">' . esc_html__('The code then opens your short link, which counts the scan and sends people on. You can change where it sends them later without reprinting.', 'honeill-qr-codes') . '</p>';
    echo '<details><summary>' . esc_html__('Campaign tracking (UTM) for links', 'honeill-qr-codes') . '</summary>';
    foreach (array('utm_source' => __('Source', 'honeill-qr-codes'), 'utm_medium' => __('Medium', 'honeill-qr-codes'), 'utm_campaign' => __('Campaign', 'honeill-qr-codes')) as $key => $label) {
        echo '<p><label for="honeill-qr-' . esc_attr($key) . '">' . esc_html($label) . '</label><br><input type="text" id="honeill-qr-' . esc_attr($key) . '" name="honeill_qr[utm][' . esc_attr($key) . ']" value="' . esc_attr((string) ($code['utm'][$key] ?? '')) . '" placeholder="' . esc_attr($settings[$key]) . '" class="widefat"></p>';
    }
    echo '<p class="description">' . esc_html__('Empty uses the site defaults from Tools → Honeill QR Codes → Settings. The short link name is added as utm_content.', 'honeill-qr-codes') . '</p></details>';
    echo '</div>';
}

function honeill_qr_codes_box_preview(WP_Post $post) {
    $code = honeill_qr_codes_code($post->ID);
    if ($post->post_status === 'auto-draft') {
        echo '<p>' . esc_html__('Save the code to see a preview.', 'honeill-qr-codes') . '</p>';
        return;
    }
    try {
        $payload = honeill_qr_codes_code_payload($code);
        $svg = honeill_qr_codes_code_svg($code);
    } catch (Throwable $e) {
        echo '<div class="notice notice-error inline"><p>' . esc_html($e->getMessage()) . '</p></div>';
        return;
    }
    $logo = $code['style'] && !empty($code['style']['logo']) ? honeill_qr_codes_logo((int) $code['style']['logo']) : array('bytes' => '');
    $check = Honeill_Qr_Codes_Renderer::check($payload, $code['style'], $logo['bytes']);
    echo '<div style="max-width:240px;margin:0 auto">' . $svg . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- SVG built by the renderer from escaped values
    foreach ($check['errors'] as $m) {
        echo '<div class="notice notice-error inline"><p>' . esc_html($m) . '</p></div>';
    }
    foreach ($check['warnings'] as $m) {
        echo '<div class="notice notice-warning inline"><p>' . esc_html($m) . '</p></div>';
    }
    if ($code['tracked'] && $code['slug'] !== '') {
        echo '<p>' . esc_html__('Short link:', 'honeill-qr-codes') . ' <a href="' . esc_url(honeill_qr_codes_short_url($code['slug'])) . '">' . esc_html(honeill_qr_codes_short_url($code['slug'])) . '</a></p>';
    }
    if ($check['errors']) {
        return;
    }
    echo '<p><strong>' . esc_html__('Download', 'honeill-qr-codes') . '</strong></p><p>';
    $links = array('svg' => 'SVG');
    foreach (Honeill_Qr_Codes_Renderer::PRINT_SIZES as $label => $cm) {
        $links['png-' . $cm] = 'PNG ' . $label;
    }
    foreach ($links as $key => $label) {
        list($format, $cm) = array_pad(explode('-', $key), 2, 5);
        $url = wp_nonce_url(admin_url('admin-post.php?action=honeill_qr_codes_download&code=' . $post->ID . '&format=' . $format . '&cm=' . $cm), 'honeill_qr_codes_download_' . $post->ID);
        echo '<a class="button" href="' . esc_url($url) . '">' . esc_html($label) . '</a> ';
    }
    echo '</p><p class="description">' . esc_html__('PNG sizes are at 300 dpi.', 'honeill-qr-codes') . '</p>';
}

add_action('save_post_honeill_qr', 'honeill_qr_codes_save', 10, 2);
function honeill_qr_codes_save(int $post_id, WP_Post $post) {
    if (!isset($_POST['honeill_qr_codes_nonce']) || !wp_verify_nonce(sanitize_key(wp_unslash($_POST['honeill_qr_codes_nonce'])), 'honeill_qr_codes_save')) {
        return;
    }
    if (wp_is_post_autosave($post_id) || wp_is_post_revision($post_id) || !current_user_can('edit_post', $post_id)) {
        return;
    }
    $in = isset($_POST['honeill_qr']) && is_array($_POST['honeill_qr']) ? wp_unslash($_POST['honeill_qr']) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- each value is sanitised below
    $types = Honeill_Qr_Codes_Payload::types();
    $type = isset($in['type']) && isset($types[$in['type']]) && $in['type'] !== 'page' ? $in['type'] : 'url';

    $fields = array();
    foreach (honeill_qr_codes_field_defs()[$type] as $def) {
        $raw = $in['fields'][$type][$def[0]] ?? '';
        $fields[$def[0]] = $def[2] === 'textarea' ? sanitize_textarea_field((string) $raw) : sanitize_text_field((string) $raw);
    }
    $style = isset($in['style']) && is_array($in['style']) ? $in['style'] : array();
    if (empty($style['gradient_on'])) {
        $style['gradient'] = '';
    }
    unset($style['gradient_on']);
    $style = Honeill_Qr_Codes_Renderer::normalise(array_map('sanitize_text_field', array_map('strval', $style)));
    $utm = array();
    foreach (array('utm_source', 'utm_medium', 'utm_campaign') as $key) {
        $utm[$key] = sanitize_text_field((string) ($in['utm'][$key] ?? ''));
    }

    $old = honeill_qr_codes_code($post_id);
    $slug = sanitize_text_field((string) ($in['slug'] ?? ''));
    $tracked = !empty($in['tracked']) && in_array($type, HONEILL_QR_CODES_TRACKABLE, true);
    $problems = array();
    if ($old['slug'] !== '' && $slug !== $old['slug'] && honeill_qr_codes_scan_total($post_id) > 0) {
        $slug = $old['slug'];
        $problems[] = __('The short link name wasn\'t changed: this code has been scanned, so the printed link must keep working.', 'honeill-qr-codes');
    }
    if ($tracked && $slug === '') {
        $slug = substr(sanitize_title($post->post_title ?: 'qr-' . $post_id), 0, 64);
    }
    if ($slug !== '' && ($problem = honeill_qr_codes_slug_problem($slug, $post_id)) !== '') {
        $problems[] = $problem;
        $slug = $old['slug'];
        $tracked = $tracked && $slug !== '';
    }

    update_post_meta($post_id, '_honeill_qr_type', $type);
    update_post_meta($post_id, '_honeill_qr_fields', $fields);
    update_post_meta($post_id, '_honeill_qr_style', $style);
    update_post_meta($post_id, '_honeill_qr_tracked', $tracked ? 1 : 0);
    update_post_meta($post_id, '_honeill_qr_slug', $slug);
    update_post_meta($post_id, '_honeill_qr_utm', $utm);
    wp_cache_delete('slug_' . $old['slug'], 'honeill_qr_codes');
    wp_cache_delete('slug_' . $slug, 'honeill_qr_codes');

    $code = honeill_qr_codes_code($post_id);
    try {
        $payload = honeill_qr_codes_code_payload($code);
        if ($tracked) {
            honeill_qr_codes_destination($code);
        }
        $logo = $style['logo'] ? honeill_qr_codes_logo($style['logo']) : array('bytes' => '');
        $problems = array_merge($problems, Honeill_Qr_Codes_Renderer::check($payload, $style, $logo['bytes'])['errors']);
    } catch (InvalidArgumentException $e) {
        $problems[] = $e->getMessage();
    }
    if ($problems) {
        set_transient('honeill_qr_codes_save_' . get_current_user_id(), $problems, MINUTE_IN_SECONDS);
        if ($post->post_status === 'publish') {
            remove_action('save_post_honeill_qr', 'honeill_qr_codes_save', 10);
            wp_update_post(array('ID' => $post_id, 'post_status' => 'draft'));
            add_action('save_post_honeill_qr', 'honeill_qr_codes_save', 10, 2);
        }
    }
}

add_action('admin_notices', 'honeill_qr_codes_save_notice');
function honeill_qr_codes_save_notice() {
    $problems = get_transient('honeill_qr_codes_save_' . get_current_user_id());
    if (!is_array($problems)) {
        return;
    }
    delete_transient('honeill_qr_codes_save_' . get_current_user_id());
    echo '<div class="notice notice-error"><p><strong>' . esc_html__('The QR code was saved as a draft, because:', 'honeill-qr-codes') . '</strong></p><ul style="list-style:disc;margin-left:2em">';
    foreach ($problems as $p) {
        echo '<li>' . esc_html($p) . '</li>';
    }
    echo '</ul></div>';
}

add_action('admin_post_honeill_qr_codes_download', 'honeill_qr_codes_download');
function honeill_qr_codes_download() {
    $id = isset($_GET['code']) ? absint($_GET['code']) : 0;
    check_admin_referer('honeill_qr_codes_download_' . $id);
    if (!current_user_can('edit_post', $id) || !($code = honeill_qr_codes_code($id))) {
        wp_die(esc_html__('You do not have permission to do this.', 'honeill-qr-codes'), '', array('response' => 403));
    }
    $format = isset($_GET['format']) && $_GET['format'] === 'png' ? 'png' : 'svg';
    $cm = isset($_GET['cm']) ? max(1, min(30, (float) $_GET['cm'])) : 5;
    try {
        $payload = honeill_qr_codes_code_payload($code);
        $logo = !empty($code['style']['logo']) ? honeill_qr_codes_logo((int) $code['style']['logo']) : array('uri' => '', 'bytes' => '');
        $check = Honeill_Qr_Codes_Renderer::check($payload, $code['style'], $logo['bytes'], $cm);
        if ($check['errors']) {
            wp_die(esc_html(implode(' ', $check['errors'])), '', array('response' => 422, 'back_link' => true));
        }
        $body = $format === 'png'
            ? Honeill_Qr_Codes_Renderer::png($payload, $code['style'], Honeill_Qr_Codes_Renderer::print_px($cm), $logo['bytes'])
            : '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . Honeill_Qr_Codes_Renderer::svg($payload, $code['style'], honeill_qr_codes_default_label($code['type'], $code['fields']), $logo['uri']);
    } catch (Throwable $e) {
        Honeill_Qr_Codes_Logger::error('download_failed', 'A QR code download couldn\'t be made.', array('code' => $id, 'reason' => $e->getMessage()));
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

add_action('admin_init', 'honeill_qr_codes_privacy_text');
function honeill_qr_codes_privacy_text() {
    if (!function_exists('wp_add_privacy_policy_content')) {
        return;
    }
    $content = '<p class="privacy-policy-tutorial">' . esc_html__('QR codes are made on your own server; nothing in them is sent to another service. If a code counts scans, its short link adds one to that code\'s count for the day: no IP address, browser details, cookie or other information about the person is stored. If you turned on the Google Analytics scan event, the page someone lands on after scanning adds a "qr_scan" event (with the code\'s short link name only) to your tag manager\'s data layer, sent on under your cookie consent setup.', 'honeill-qr-codes') . '</p>'
        . '<p><strong class="privacy-policy-tutorial">' . esc_html__('Suggested text:', 'honeill-qr-codes') . ' </strong>'
        . esc_html__('Some of our QR codes open a short link on this website before taking you to the page or app it\'s for. We count how many times each code is scanned per day, so we know which ones are useful; we don\'t record who scanned it or anything about your device.', 'honeill-qr-codes') . '</p>';
    wp_add_privacy_policy_content(__('Honeill QR Codes', 'honeill-qr-codes'), wp_kses_post($content));
}
