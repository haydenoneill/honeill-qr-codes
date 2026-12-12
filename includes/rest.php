<?php
/**
 * REST routes for the block: a live preview with the scannability check, and downloads.
 * Editors only; nothing here is public.
 */

if (!defined('ABSPATH')) {
    exit;
}

add_action('rest_api_init', 'honeill_qr_codes_rest_routes');
function honeill_qr_codes_rest_routes() {
    $common = array(
        'type' => array('type' => 'string', 'required' => true, 'enum' => array_keys(Honeill_Qr_Codes_Payload::types())),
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
        'callback' => 'honeill_qr_codes_rest_preview',
        'permission_callback' => $can_edit,
        'args' => $common + array('print_cm' => array('type' => 'number', 'default' => 0)),
    ));
    register_rest_route('honeill-qr-codes/v1', '/download', array(
        'methods' => 'POST',
        'callback' => 'honeill_qr_codes_rest_download',
        'permission_callback' => $can_edit,
        'args' => $common + array(
            'format' => array('type' => 'string', 'default' => 'svg', 'enum' => array('svg', 'png')),
            'cm' => array('type' => 'number', 'default' => 5, 'minimum' => 1, 'maximum' => 30),
        ),
    ));
}

/** @return array{0: string, 1: array, 2: string} Payload, normalised style, accessible label. */
function honeill_qr_codes_rest_input(WP_REST_Request $request) {
    $type = (string) $request['type'];
    $fields = (array) $request['fields'];
    $payload = honeill_qr_codes_payload($type, $fields, array_map('strval', (array) $request['utm']));
    $style = Honeill_Qr_Codes_Renderer::normalise((array) $request['style']);
    $label = trim((string) $request['label']);
    return array($payload, $style, $label !== '' ? $label : honeill_qr_codes_default_label($type, $fields));
}

function honeill_qr_codes_rest_preview(WP_REST_Request $request) {
    try {
        list($payload, $style, $label) = honeill_qr_codes_rest_input($request);
    } catch (InvalidArgumentException $e) {
        return array('svg' => '', 'errors' => array($e->getMessage()), 'warnings' => array());
    }
    $logo = $style['logo'] ? honeill_qr_codes_logo($style['logo']) : array('uri' => '', 'bytes' => '');
    $check = Honeill_Qr_Codes_Renderer::check($payload, $style, $logo['bytes'], (float) $request['print_cm']);
    if ($style['logo'] && $logo['uri'] === '') {
        $check['warnings'][] = __('The logo couldn\'t be used. Choose a PNG, JPEG, WebP or GIF image.', 'honeill-qr-codes');
    }
    $svg = '';
    try {
        $svg = Honeill_Qr_Codes_Renderer::svg($payload, $style, $label, $logo['uri']);
    } catch (InvalidArgumentException $e) {
        // Already reported by the check.
    }
    return array('svg' => $svg) + $check;
}

function honeill_qr_codes_rest_download(WP_REST_Request $request) {
    try {
        list($payload, $style, $label) = honeill_qr_codes_rest_input($request);
        $logo = $style['logo'] ? honeill_qr_codes_logo($style['logo']) : array('uri' => '', 'bytes' => '');
        $check = Honeill_Qr_Codes_Renderer::check($payload, $style, $logo['bytes'], (float) $request['cm']);
        if ($check['errors']) {
            return new WP_Error('honeill_qr_codes_unscannable', implode(' ', $check['errors']), array('status' => 422));
        }
        if ($request['format'] === 'png') {
            $body = Honeill_Qr_Codes_Renderer::png($payload, $style, Honeill_Qr_Codes_Renderer::print_px((float) $request['cm']), $logo['bytes']);
            $mime = 'image/png';
        } else {
            $body = '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . Honeill_Qr_Codes_Renderer::svg($payload, $style, $label, $logo['uri']);
            $mime = 'image/svg+xml';
        }
    } catch (Throwable $e) {
        Honeill_Qr_Codes_Logger::error('download_failed', 'A QR code download couldn\'t be made.', array('reason' => $e->getMessage()));
        return new WP_Error('honeill_qr_codes_download_failed', $e->getMessage(), array('status' => 422));
    }
    return array(
        'filename' => 'qr-code' . ($request['format'] === 'png' ? '-' . (int) $request['cm'] . 'cm.png' : '.svg'),
        'mime' => $mime,
        'data' => base64_encode($body), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- binary file in a JSON response
    );
}
