<?php
/**
 * Front end: the QR Code block, the [honeill_qr] shortcode and honeill_qr_codes_svg(), all drawing
 * through one cached render.
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * A QR code as an inline SVG.
 *
 * @param string|array<string,mixed> $data A string is raw text; an array is ['type' => …, …fields].
 * @param array<string,mixed>        $args Style keys (see Honeill_Qr_Codes_Renderer::DEFAULTS), plus 'label' for the accessible name.
 * @return string The SVG, or '' if the code couldn't be made (the reason is logged).
 */
function honeill_qr_codes_svg($data, array $args = array()) {
    $type = is_array($data) ? (string) ($data['type'] ?? 'text') : 'text';
    $fields = is_array($data) ? $data : array('text' => (string) $data);
    try {
        $payload = honeill_qr_codes_payload($type, $fields, $args['utm'] ?? array());
        return honeill_qr_codes_render_svg($payload, $args, (string) ($args['label'] ?? honeill_qr_codes_default_label($type, $fields)));
    } catch (Throwable $e) {
        honeill_qr_codes_log_once('warning', 'render_failed', 'A QR code couldn\'t be made.', array('type' => $type, 'reason' => $e->getMessage()));
        return '';
    }
}

/**
 * Logs a problem that page views would otherwise repeat, at most once an hour for the same problem in the same place.
 *
 * @param string $level 'error', 'warning' or 'info'.
 */
function honeill_qr_codes_log_once(string $level, string $code, string $message, array $context = array()) {
    $key = 'honeill_qr_codes_logged_' . md5($code . wp_json_encode($context));
    if (get_transient($key)) {
        return;
    }
    set_transient($key, 1, HOUR_IN_SECONDS);
    Honeill_Qr_Codes_Logger::$level($code, $message, $context);
}

/**
 * The payload for a type, with UTM tags on links when asked, through the honeill_qr_codes_payload filter.
 *
 * @param array<string,string> $utm utm_source, utm_medium, utm_campaign, utm_content; empty for none.
 */
function honeill_qr_codes_payload(string $type, array $fields, array $utm = array()) {
    if ($type === 'page' && empty($fields['url'])) {
        $fields['url'] = (string) get_permalink();
    }
    $payload = Honeill_Qr_Codes_Payload::build($type, $fields);
    if (in_array($type, array('page', 'url'), true) && $utm) {
        $payload = Honeill_Qr_Codes_Payload::with_utm($payload, $utm);
    }
    return (string) apply_filters('honeill_qr_codes_payload', $payload, $type, $fields);
}

function honeill_qr_codes_default_label(string $type, array $fields) {
    $caption = Honeill_Qr_Codes_Payload::caption($type, $fields);
    /* translators: %s: what the QR code contains, e.g. a web address. */
    return $caption !== '' ? sprintf(__('QR code: %s', 'honeill-qr-codes'), $caption) : __('QR code', 'honeill-qr-codes');
}

/** Rendered once per payload, style, label and plugin version, then served from the object cache. */
function honeill_qr_codes_render_svg(string $payload, array $style, string $label) {
    $style = Honeill_Qr_Codes_Renderer::normalise($style);
    $key = 'honeill_qr_svg_' . hash('sha256', HONEILL_QR_CODES_VERSION . "\0" . $payload . "\0" . wp_json_encode($style) . "\0" . $label . "\0" . honeill_qr_codes_logo_version((int) $style['logo']));
    // A transient, not only the object cache, so hosts without a persistent cache don't redraw it on every page view.
    $svg = get_transient($key);
    if (is_string($svg) && $svg !== '') {
        return $svg;
    }
    $logo = $style['logo'] ? honeill_qr_codes_logo($style['logo']) : array('uri' => '', 'bytes' => '');
    $svg = Honeill_Qr_Codes_Renderer::svg($payload, $style, $label, $logo['uri']);
    set_transient($key, $svg, WEEK_IN_SECONDS);
    return $svg;
}

/** A logo choice the current user may use: an image they can see in the media library, otherwise none. */
function honeill_qr_codes_usable_logo($attachment_id) {
    $attachment_id = absint($attachment_id);
    return $attachment_id && wp_attachment_is_image($attachment_id) && current_user_can('read_post', $attachment_id) ? $attachment_id : 0;
}

/**
 * A logo attachment, resized for embedding: a data: URI for SVGs and the raw bytes for PNGs and the scan check.
 *
 * @return array{uri: string, bytes: string}
 */
function honeill_qr_codes_logo(int $attachment_id) {
    $empty = array('uri' => '', 'bytes' => '');
    // Resized once and kept with the image, until the image itself changes.
    $version = honeill_qr_codes_logo_version($attachment_id);
    $cached = get_post_meta($attachment_id, '_honeill_qr_logo', true);
    if (is_array($cached) && ($cached['version'] ?? '') === $version && is_string($cached['bytes'] ?? null) && $cached['bytes'] !== '') {
        $bytes = base64_decode($cached['bytes']); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- our own cached PNG
        return array('uri' => 'data:image/png;base64,' . $cached['bytes'], 'bytes' => (string) $bytes);
    }
    $mime = (string) get_post_mime_type($attachment_id);
    if (!in_array($mime, array('image/png', 'image/jpeg', 'image/webp', 'image/gif'), true)) {
        honeill_qr_codes_log_once('warning', 'logo_unsupported', 'The logo must be a PNG, JPEG, WebP or GIF image.', array('attachment' => $attachment_id, 'type' => $mime));
        return $empty;
    }
    $file = (string) get_attached_file($attachment_id);
    $editor = $file !== '' ? wp_get_image_editor($file) : new WP_Error('missing');
    if (is_wp_error($editor)) {
        honeill_qr_codes_log_once('warning', 'logo_unreadable', 'The logo image couldn\'t be opened.', array('attachment' => $attachment_id));
        return $empty;
    }
    $editor->resize(256, 256, false);
    $tmp = wp_tempnam('honeill-qr-logo');
    $saved = $editor->save($tmp, 'image/png');
    $bytes = is_array($saved) && !empty($saved['path']) ? (string) file_get_contents($saved['path']) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- reading our own temp file
    wp_delete_file($tmp);
    if (is_array($saved) && !empty($saved['path']) && $saved['path'] !== $tmp) {
        wp_delete_file($saved['path']);
    }
    if ($bytes === '') {
        return $empty;
    }
    $encoded = base64_encode($bytes); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- embedding the logo in the SVG
    update_post_meta($attachment_id, '_honeill_qr_logo', array('version' => $version, 'bytes' => $encoded));
    return array('uri' => 'data:image/png;base64,' . $encoded, 'bytes' => $bytes);
}

/**
 * The figure the block and shortcode print: the SVG and an optional caption, never wider than $size.
 *
 * @param array<string,mixed> $a type, fields, style, utm, label, caption, showPassword, size.
 */
function honeill_qr_codes_figure(array $a) {
    $type = (string) ($a['type'] ?? 'url');
    $fields = is_array($a['fields'] ?? null) ? $a['fields'] : array();
    if ($type === 'page') {
        $fields['url'] = (string) get_permalink();
    }
    $label = trim((string) ($a['label'] ?? ''));
    try {
        $code = !empty($a['codeId']) ? honeill_qr_codes_code((int) $a['codeId']) : null;
        if ($code) {
            // A saved code (Tools → Honeill QR Codes) draws itself; the block keeps only its size and caption choices.
            if ($code['status'] !== 'publish') {
                throw new InvalidArgumentException(__('The QR code it uses is not published.', 'honeill-qr-codes'));
            }
            // A Wi-Fi code holds a password, so it only shows in content by someone allowed to edit that code.
            $author = (int) get_post_field('post_author', get_the_ID());
            if ($code['type'] === 'wifi' && (!$author || !user_can($author, 'edit_post', $code['id']))) {
                throw new InvalidArgumentException(__('Only people who can edit this Wi-Fi code can show it.', 'honeill-qr-codes'));
            }
            $type = $code['type'];
            $fields = $code['fields'];
            $svg = honeill_qr_codes_code_svg($code, $label);
        } else {
            $payload = honeill_qr_codes_payload($type, $fields, is_array($a['utm'] ?? null) ? $a['utm'] : array());
            $svg = honeill_qr_codes_render_svg($payload, is_array($a['style'] ?? null) ? $a['style'] : array(), $label !== '' ? $label : honeill_qr_codes_default_label($type, $fields));
        }
    } catch (Throwable $e) {
        honeill_qr_codes_log_once('warning', 'render_failed', 'A QR code on a page couldn\'t be made.', array('type' => $type, 'reason' => $e->getMessage(), 'post' => get_the_ID()));
        return current_user_can('edit_posts') ? '<p class="honeill-qr-error">' . esc_html(sprintf(/* translators: %s: reason. */ __('QR code not shown: %s', 'honeill-qr-codes'), $e->getMessage())) . '</p>' : '';
    }

    // The same code twice on a page would repeat its gradient's ID.
    $svg = (string) preg_replace_callback('/honeill-qr-g[0-9a-f]{8}/', static function ($m) {
        static $ids = array();
        return $ids[$m[0]] ?? ($ids[$m[0]] = $m[0] . '-' . wp_unique_id());
    }, $svg);
    $size = max(64, min(1000, (int) ($a['size'] ?? 200)));
    $html = '<figure class="honeill-qr" style="max-width:' . $size . 'px">' . $svg;
    if (!empty($a['caption'])) {
        $caption = Honeill_Qr_Codes_Payload::caption($type, $fields, !empty($a['showPassword']));
        if ($caption !== '') {
            $href = honeill_qr_codes_caption_link($type, $fields, $caption);
            $text = in_array($type, array('page', 'url'), true) ? preg_replace('#^https?://#', '', $caption) : $caption;
            $inner = $href !== '' ? '<a href="' . esc_url($href) . '">' . esc_html($text) . '</a>' : esc_html($caption);
            $html .= '<figcaption>' . $inner . '</figcaption>';
        }
    }
    return $html . '</figure>';
}

/** Where a caption links, so people who can't scan can still open it: '' when there's nothing to open. */
function honeill_qr_codes_caption_link(string $type, array $fields, string $caption) {
    if (in_array($type, array('page', 'url'), true)) {
        return $caption;
    }
    if (!in_array($type, array('map', 'email', 'phone'), true)) {
        return '';
    }
    try {
        return (string) esc_url(Honeill_Qr_Codes_Payload::build($type, $fields)); // geo: isn't a link browsers open, so esc_url drops it
    } catch (InvalidArgumentException $e) {
        return '';
    }
}

add_action('init', 'honeill_qr_codes_register_block');
function honeill_qr_codes_register_block() {
    wp_register_style('honeill-qr-codes', plugins_url('blocks/qr-code/style.css', HONEILL_QR_CODES_FILE), array(), HONEILL_QR_CODES_VERSION);
    register_block_type(dirname(HONEILL_QR_CODES_FILE) . '/blocks/qr-code', array('render_callback' => 'honeill_qr_codes_render_block'));
    add_shortcode('honeill_qr', 'honeill_qr_codes_shortcode');
}

/** @param array<string,mixed> $attributes */
function honeill_qr_codes_render_block($attributes) {
    $html = honeill_qr_codes_figure($attributes);
    return $html === '' ? '' : str_replace('<figure class="honeill-qr"', '<figure ' . get_block_wrapper_attributes(array('class' => 'honeill-qr')), $html);
}

/**
 * [honeill_qr type="url" url="https://…" caption="1" size="200" fg="#000000" label="…"], or [honeill_qr id="123"] for a saved code.
 * Any attribute that isn't a style key or option is passed to the content type as a field.
 */
function honeill_qr_codes_shortcode($atts) {
    $atts = is_array($atts) ? array_map('strval', $atts) : array();
    wp_enqueue_style('honeill-qr-codes');
    $style = array_intersect_key($atts, Honeill_Qr_Codes_Renderer::DEFAULTS);
    $utm = array();
    foreach (array('source', 'medium', 'campaign', 'content') as $k) {
        if (isset($atts['utm_' . $k])) {
            $utm['utm_' . $k] = $atts['utm_' . $k];
        }
    }
    $options = array('type', 'label', 'caption', 'show_password', 'size', 'id');
    $fields = array_diff_key($atts, Honeill_Qr_Codes_Renderer::DEFAULTS, array_flip($options), array('utm_source' => 1, 'utm_medium' => 1, 'utm_campaign' => 1, 'utm_content' => 1));
    $label = $atts['label'] ?? '';
    // A map's "label" is its place name, which the automatic description already includes.
    if (($atts['type'] ?? '') === 'map' && $label !== '') {
        $fields['label'] = $label;
        $label = '';
    }
    return honeill_qr_codes_figure(array(
        'type' => $atts['type'] ?? 'url',
        'fields' => $fields,
        'style' => $style,
        'utm' => $utm,
        'label' => $label,
        'caption' => !empty($atts['caption']),
        'showPassword' => !empty($atts['show_password']),
        'size' => $atts['size'] ?? 200,
        'codeId' => isset($atts['id']) ? absint($atts['id']) : 0,
    ));
}
