<?php
/**
 * REST routes for the block: a live preview with the scannability check, and downloads.
 * Only for people who can edit posts; nothing here is public.
 */

if (!defined('ABSPATH')) {
    exit;
}

add_action('rest_api_init', 'honeill_qr_rest_routes');
function honeill_qr_rest_routes() {
    $common = array(
        'type' => array('type' => 'string', 'required' => true, 'enum' => array_keys(Honeill_QR_Payload::types())),
        'fields' => array('type' => 'object', 'default' => array()),
        'style' => array('type' => 'object', 'default' => array()),
        'utm' => array('type' => 'object', 'default' => array()),
        'label' => array('type' => 'string', 'default' => ''),
    );
    $can_edit = static function () {
        return current_user_can('edit_posts');
    };
    register_rest_route('honeill-qr-codes/v1', '/preview', array(
        'methods' => 'POST',
        'callback' => 'honeill_qr_rest_preview',
        'permission_callback' => $can_edit,
        'args' => $common + array('print_cm' => array('type' => 'number', 'default' => 0), 'codeId' => array('type' => 'integer', 'default' => 0)),
    ));
    register_rest_route('honeill-qr-codes/v1', '/codes', array(
        'methods' => 'POST',
        'callback' => 'honeill_qr_rest_create_code',
        'permission_callback' => static function () {
            $type = get_post_type_object('honeill_qr');
            return $type && current_user_can($type->cap->create_posts);
        },
        'args' => $common + array(
            'title' => array('type' => 'string', 'default' => ''),
            'slug' => array('type' => 'string', 'default' => ''),
        ),
    ));
    register_rest_route('honeill-qr-codes/v1', '/codes/(?P<id>\\d+)', array(
        'methods' => 'GET',
        'callback' => 'honeill_qr_rest_get_code',
        'permission_callback' => static function (WP_REST_Request $request) {
            return current_user_can('edit_post', (int) $request['id']);
        },
    ));
    register_rest_route('honeill-qr-codes/v1', '/download', array(
        'methods' => 'POST',
        'callback' => 'honeill_qr_rest_download',
        'permission_callback' => $can_edit,
        'args' => $common + array(
            'format' => array('type' => 'string', 'default' => 'svg', 'enum' => array('svg', 'png')),
            'cm' => array('type' => 'number', 'default' => 5, 'minimum' => 1, 'maximum' => 30),
        ),
    ));
}

/** The request's style, with a logo only if the user may see that image. */
function honeill_qr_request_style(WP_REST_Request $request) {
    $style = (array) $request['style'];
    $style['logo'] = honeill_qr_usable_logo($style['logo'] ?? 0);
    return $style;
}

/** @return array{0: string, 1: array, 2: string} Payload, normalised style, accessible label. */
function honeill_qr_rest_input(WP_REST_Request $request) {
    $type = (string) $request['type'];
    $fields = (array) $request['fields'];
    if ($type === 'page' && empty($fields['url'])) {
        throw new InvalidArgumentException(__('Save the page first: "This page" uses its address.', 'honeill-qr-codes')); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- plain text, sent as JSON and escaped where shown
    }
    $payload = honeill_qr_payload($type, $fields, array_map('strval', array_filter((array) $request['utm'], 'is_scalar')));
    $mistake = Honeill_QR_Payload::mistake($type, $fields);
    if ($mistake !== '') {
        throw new InvalidArgumentException($mistake); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- as above
    }
    $style = Honeill_QR_Renderer::normalise(honeill_qr_request_style($request));
    $label = trim((string) $request['label']);
    return array($payload, $style, $label !== '' ? $label : honeill_qr_default_label($type, $fields));
}

function honeill_qr_rest_preview(WP_REST_Request $request) {
    $code = $request['codeId'] ? honeill_qr_code((int) $request['codeId']) : null;
    if ($code && current_user_can('edit_post', $code['id'])) {
        try {
            honeill_qr_check_on_site($code);
            return array('svg' => honeill_qr_code_svg($code, trim((string) $request['label'])), 'errors' => array(), 'warnings' => array());
        } catch (Throwable $e) {
            return array('svg' => '', 'errors' => array($e->getMessage()), 'warnings' => array());
        }
    }
    try {
        list($payload, $style, $label) = honeill_qr_rest_input($request);
    } catch (InvalidArgumentException $e) {
        return array('svg' => '', 'errors' => array($e->getMessage()), 'warnings' => array());
    }
    $logo = $style['logo'] ? honeill_qr_logo($style['logo']) : array('uri' => '', 'bytes' => '');
    $check = Honeill_QR_Renderer::check($payload, $style, $logo['bytes'], (float) $request['print_cm']);
    if ($style['logo'] && $logo['uri'] === '') {
        $check['warnings'][] = __('The logo couldn\'t be used. Choose a PNG, JPEG, WebP or GIF image.', 'honeill-qr-codes');
    }
    $svg = '';
    $print = '';
    try {
        $svg = Honeill_QR_Renderer::svg($payload, $style, $label, $logo['uri']);
        $print = Honeill_QR_Renderer::print_warning($payload, $style);
    } catch (InvalidArgumentException $e) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedCatch -- already reported by the check.
    }
    return array('svg' => $svg, 'print' => $print) + $check;
}

function honeill_qr_rest_download(WP_REST_Request $request) {
    try {
        list($payload, $style, $label) = honeill_qr_rest_input($request);
        $logo = $style['logo'] ? honeill_qr_logo($style['logo']) : array('uri' => '', 'bytes' => '');
        $check = Honeill_QR_Renderer::check($payload, $style, $logo['bytes'], (float) $request['cm']);
        if ($check['errors']) {
            return new WP_Error('honeill_qr_unscannable', implode(' ', $check['errors']), array('status' => 422));
        }
        if ($request['format'] === 'png') {
            $body = Honeill_QR_Renderer::png($payload, $style, Honeill_QR_Renderer::print_px((float) $request['cm']), $logo['bytes']);
            $mime = 'image/png';
        } else {
            $body = '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . Honeill_QR_Renderer::svg($payload, $style, $label, $logo['uri']);
            $mime = 'image/svg+xml';
        }
    } catch (Throwable $e) {
        Honeill_QR_Logger::error('download_failed', 'A QR code download couldn\'t be made.', array('reason' => $e->getMessage()));
        return new WP_Error('honeill_qr_download_failed', $e->getMessage(), array('status' => 422));
    }
    return array(
        'filename' => 'qr-code' . ($request['format'] === 'png' ? '-' . (int) $request['cm'] . 'cm.png' : '.svg'),
        'mime' => $mime,
        'data' => base64_encode($body), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- binary file in a JSON response
    );
}

/** The block's "Track scans": saves its current options as a tracked code under Tools → Honeill QR Codes. */
function honeill_qr_rest_create_code(WP_REST_Request $request) {
    $type = (string) $request['type'];
    if (!in_array($type === 'page' ? 'url' : $type, HONEILL_QR_TRACKABLE, true)) {
        return new WP_Error('honeill_qr_not_trackable', __('Scans can be counted for links, emails, calls, text messages and map locations.', 'honeill-qr-codes'), array('status' => 400));
    }
    if ($type === 'page') {
        $type = 'url';
    }
    // Only the type's own fields, cleaned as the edit screen cleans them.
    $fields = array();
    $in = (array) $request['fields'];
    foreach (honeill_qr_field_defs()[$type] as $def) {
        $raw = $in[$def[0]] ?? '';
        $fields[$def[0]] = honeill_qr_clean_field(is_scalar($raw) ? $raw : '', $def[2] === 'textarea');
    }
    $utm = array();
    foreach (array('utm_source', 'utm_medium', 'utm_campaign') as $key) {
        $utm[$key] = sanitize_text_field((string) (((array) $request['utm'])[$key] ?? ''));
    }
    $title = sanitize_text_field((string) $request['title']) ?: __('QR code', 'honeill-qr-codes');
    $slug = honeill_qr_unique_slug((string) $request['slug'] ?: $title);
    $code = array('id' => 0, 'title' => $title, 'status' => 'draft', 'type' => $type, 'fields' => $fields, 'style' => Honeill_QR_Renderer::normalise(honeill_qr_request_style($request)), 'tracked' => true, 'slug' => $slug, 'utm' => $utm);
    $problems = honeill_qr_problems($code);
    if ($problems) {
        return new WP_Error('honeill_qr_invalid', implode(' ', $problems), array('status' => 400));
    }
    // People who can't publish get a code waiting for review: its short link only works once it's published.
    $status = current_user_can(get_post_type_object('honeill_qr')->cap->publish_posts) ? 'publish' : 'pending';
    $id = wp_insert_post(array('post_type' => 'honeill_qr', 'post_status' => $status, 'post_title' => $title), true);
    if (is_wp_error($id)) {
        return $id;
    }
    update_post_meta($id, '_honeill_qr_type', $type);
    update_post_meta($id, '_honeill_qr_fields', wp_slash($fields)); // unslashed again on the way in
    update_post_meta($id, '_honeill_qr_style', $code['style']);
    update_post_meta($id, '_honeill_qr_tracked', 1);
    update_post_meta($id, '_honeill_qr_slug', $slug);
    update_post_meta($id, '_honeill_qr_utm', wp_slash($utm));
    wp_cache_delete('slug_' . $slug, 'honeill_qr');
    return honeill_qr_rest_get_code(new WP_REST_Request('GET', '/honeill-qr-codes/v1/codes/' . $id), $id);
}

function honeill_qr_rest_get_code(WP_REST_Request $request, int $id = 0) {
    $code = honeill_qr_code($id ?: (int) $request['id']);
    if (!$code) {
        return new WP_Error('honeill_qr_missing', __('That QR code no longer exists.', 'honeill-qr-codes'), array('status' => 404));
    }
    $totals = honeill_qr_scan_totals()[$code['id']] ?? array('last_30' => 0, 'total' => 0);
    return array(
        'id' => $code['id'],
        'title' => $code['title'],
        'status' => $code['status'],
        'tracked' => $code['tracked'],
        'short_url' => $code['tracked'] && $code['slug'] !== '' ? honeill_qr_short_url($code['slug']) : '',
        'edit_url' => (string) get_edit_post_link($code['id'], 'raw'),
        'scans_30' => $totals['last_30'],
        'scans_total' => $totals['total'],
    );
}
