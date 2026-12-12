<?php
/**
 * Plugin Name: Honeill QR Codes
 * Description: QR codes made on your own site: a block and shortcode for links, text, Wi-Fi, contacts, events and more, styled to match your brand, checked so they scan, with optional scan counts on your own short links.
 * Version: 0.1.0
 * Author: Hayden O'Neill
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: honeill-qr-codes
 * Requires at least: 6.5
 * Requires PHP: 8.2
 *
 * Bundles chillerlan/php-qrcode (MIT / Apache-2.0), prefixed under Honeill\QrCodes\Vendor.
 *
 * Honeill QR Codes is free software: you can redistribute it and/or modify it under the terms of the
 * GNU General Public License as published by the Free Software Foundation, either version 2 of the
 * License, or (at your option) any later version.
 */

if (!defined('ABSPATH')) {
    exit;
}

const HONEILL_QR_CODES_VERSION = '0.1.0';
const HONEILL_QR_CODES_FILE = __FILE__;

require_once __DIR__ . '/includes/logger.php';
Honeill_Qr_Codes_Logger::boot();
require_once __DIR__ . '/includes/telemetry.php';
Honeill_Qr_Codes_Telemetry::boot(__FILE__, HONEILL_QR_CODES_VERSION, array('settings_page_honeill-qr-codes'));

/** mbstring is the one extension the QR library can't work without; GD or Imagick only adds PNGs and the decode check. */
function honeill_qr_codes_ready() {
    return extension_loaded('mbstring');
}

add_action('plugins_loaded', 'honeill_qr_codes_boot');
function honeill_qr_codes_boot() {
    if (!honeill_qr_codes_ready()) {
        add_action('admin_notices', 'honeill_qr_codes_requires_notice');
        return;
    }
    require_once __DIR__ . '/vendor-prefixed/autoload.php';
    require_once __DIR__ . '/includes/payload.php';
    require_once __DIR__ . '/includes/renderer.php';
    require_once __DIR__ . '/includes/block.php';
    require_once __DIR__ . '/includes/rest.php';
    require_once __DIR__ . '/includes/codes.php';
    require_once __DIR__ . '/includes/redirect.php';
    require_once __DIR__ . '/includes/reports.php';
    require_once __DIR__ . '/includes/health.php';
    require_once __DIR__ . '/includes/admin.php';
    if (defined('WP_CLI') && WP_CLI) {
        require_once __DIR__ . '/includes/cli.php';
    }
}

function honeill_qr_codes_requires_notice() {
    if (!current_user_can('activate_plugins')) {
        return;
    }
    echo '<div class="notice notice-error"><p>' . esc_html__('Honeill QR Codes needs the PHP mbstring extension, which this server does not have. Ask your host to enable it; the plugin does nothing until then.', 'honeill-qr-codes') . '</p></div>';
}

register_activation_hook(__FILE__, 'honeill_qr_codes_activate');
function honeill_qr_codes_activate() {
    Honeill_Qr_Codes_Logger::maybe_install();
    if (honeill_qr_codes_ready()) {
        require_once __DIR__ . '/vendor-prefixed/autoload.php';
        require_once __DIR__ . '/includes/payload.php';
        require_once __DIR__ . '/includes/renderer.php';
        require_once __DIR__ . '/includes/block.php';
        require_once __DIR__ . '/includes/codes.php';
        require_once __DIR__ . '/includes/redirect.php';
        honeill_qr_codes_install_scans();
        honeill_qr_codes_register_post_type();
        honeill_qr_codes_rewrite();
        flush_rewrite_rules();
    }
    if (!wp_next_scheduled('honeill_qr_codes_daily')) {
        wp_schedule_event(time() + HOUR_IN_SECONDS, 'daily', 'honeill_qr_codes_daily');
    }
}

register_deactivation_hook(__FILE__, 'honeill_qr_codes_deactivate');
function honeill_qr_codes_deactivate() {
    wp_clear_scheduled_hook('honeill_qr_codes_daily');
    delete_option('rewrite_rules'); // rebuilt on the next request without the /qr/ rule
}

add_action('honeill_qr_codes_daily', array('Honeill_Qr_Codes_Logger', 'prune'));

function honeill_qr_codes_settings_url() {
    return admin_url('options-general.php?page=honeill-qr-codes');
}

add_filter('plugin_action_links_' . plugin_basename(__FILE__), 'honeill_qr_codes_action_links');
function honeill_qr_codes_action_links($links) {
    array_unshift($links, '<a href="' . esc_url(honeill_qr_codes_settings_url()) . '">' . esc_html__('Settings', 'honeill-qr-codes') . '</a>');
    return $links;
}
