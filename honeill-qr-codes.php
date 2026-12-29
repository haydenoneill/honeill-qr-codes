<?php
/**
 * Plugin Name: HONeill QR Codes
 * Description: QR codes made on your own site: a block and shortcode for links, text, Wi-Fi, contacts, events and more, styled to match your brand, checked so they scan, with optional scan counts on your own short links.
 * Version: 0.1.1
 * Author: Hayden O'Neill
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: honeill-qr-codes
 * Requires at least: 6.5
 * Requires PHP: 8.2
 *
 * Bundles chillerlan/php-qrcode (MIT / Apache-2.0), prefixed under Honeill\QrCodes\Vendor.
 *
 * HONeill QR Codes is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by the Free
 * Software Foundation, either version 2 of the License, or (at your option) any
 * later version. It is distributed in the hope that it will be useful, but WITHOUT
 * ANY WARRANTY; without even the implied warranty of MERCHANTABILITY or FITNESS FOR
 * A PARTICULAR PURPOSE. See the GNU General Public License for more details.
 */

if (!defined('ABSPATH')) {
    exit;
}

const HONEILL_QR_VERSION = '0.1.1';
const HONEILL_QR_FILE = __FILE__;

require_once __DIR__ . '/includes/upgrade.php';
honeill_qr_upgrade();

require_once __DIR__ . '/includes/logger.php';
Honeill_QR_Logger::boot();
require_once __DIR__ . '/includes/telemetry.php';
Honeill_QR_Telemetry::boot(__FILE__, HONEILL_QR_VERSION, array('tools_page_honeill-qr-codes', 'edit-honeill_qr'), static function () {
    return __('how many QR codes the site has and of which kinds (link, Wi-Fi, contact card and so on), how many are tracked or have a logo, the total number of scans in the past week, and whether the Google Analytics scan event is on (never what the codes contain or who scanned them)', 'honeill-qr-codes');
});

/**
 * The bundled QR library needs PHP 8.2 (its autoloader stops the whole request on anything older) and can't
 * work without mbstring; GD only adds PNGs and the decode check.
 */
function honeill_qr_ready() {
    return PHP_VERSION_ID >= 80200 && extension_loaded('mbstring');
}

add_action('plugins_loaded', 'honeill_qr_boot');
function honeill_qr_boot() {
    if (!honeill_qr_ready()) {
        add_action('admin_notices', 'honeill_qr_requires_notice');
        add_action('network_admin_notices', 'honeill_qr_requires_notice');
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
    require_once __DIR__ . '/includes/help.php';
    require_once __DIR__ . '/includes/admin.php';
    if (defined('WP_CLI') && WP_CLI) {
        require_once __DIR__ . '/includes/cli.php';
    }
}

/** Shown only on the Plugins screen, where the plugin is managed, not on every admin page. */
function honeill_qr_requires_notice() {
    $screen = function_exists('get_current_screen') ? get_current_screen() : null;
    if (!$screen || !in_array($screen->id, array('plugins', 'plugins-network'), true) || !current_user_can('activate_plugins')) {
        return;
    }
    $message = PHP_VERSION_ID < 80200
        ? __('HONeill QR Codes needs PHP 8.2 or later, and this server runs an older version. Ask your host to move the site to a newer PHP; the plugin does nothing until then.', 'honeill-qr-codes')
        : __('HONeill QR Codes needs the PHP mbstring extension, which this server does not have. Ask your host to enable it (most hosts have a "PHP extensions" setting for this); the plugin does nothing until then.', 'honeill-qr-codes');
    echo '<div class="notice notice-error"><p>' . esc_html($message) . '</p></div>';
}

register_activation_hook(__FILE__, 'honeill_qr_activate');
function honeill_qr_activate() {
    Honeill_QR_Logger::maybe_install();
    if (honeill_qr_ready()) {
        require_once __DIR__ . '/vendor-prefixed/autoload.php';
        require_once __DIR__ . '/includes/payload.php';
        require_once __DIR__ . '/includes/renderer.php';
        require_once __DIR__ . '/includes/block.php';
        require_once __DIR__ . '/includes/codes.php';
        require_once __DIR__ . '/includes/redirect.php';
        honeill_qr_install_scans();
        honeill_qr_register_post_type();
        honeill_qr_rewrite();
        flush_rewrite_rules();
    }
    if (!wp_next_scheduled('honeill_qr_daily')) {
        wp_schedule_event(time() + HOUR_IN_SECONDS, 'daily', 'honeill_qr_daily');
    }
}

register_deactivation_hook(__FILE__, 'honeill_qr_deactivate');
function honeill_qr_deactivate() {
    wp_clear_scheduled_hook('honeill_qr_daily');
    delete_option('rewrite_rules'); // rebuilt on the next request without the /qr/ rule
}

add_action('honeill_qr_daily', array('Honeill_QR_Logger', 'prune'));

function honeill_qr_settings_url() {
    return admin_url('tools.php?page=honeill-qr-codes');
}

add_filter('plugin_action_links_' . plugin_basename(__FILE__), 'honeill_qr_action_links');
function honeill_qr_action_links($links) {
    array_unshift($links, '<a href="' . esc_url(honeill_qr_settings_url()) . '">' . esc_html__('Settings', 'honeill-qr-codes') . '</a>');
    return $links;
}
