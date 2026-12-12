<?php
/**
 * Settings → Honeill QR Codes: Settings and Diagnostics tabs.
 */

if (!defined('ABSPATH')) {
    exit;
}

add_action('admin_menu', 'honeill_qr_codes_menu');
function honeill_qr_codes_menu() {
    add_options_page(__('Honeill QR Codes', 'honeill-qr-codes'), __('Honeill QR Codes', 'honeill-qr-codes'), 'manage_options', 'honeill-qr-codes', 'honeill_qr_codes_settings_page');
}

/** @return array<string,string> */
function honeill_qr_codes_tabs() {
    return array(
        'settings' => __('Settings', 'honeill-qr-codes'),
        'diagnostics' => __('Diagnostics', 'honeill-qr-codes'),
    );
}

function honeill_qr_codes_set_notice($type, $message) {
    set_transient('honeill_qr_codes_notice_' . get_current_user_id(), array('type' => $type, 'msg' => $message), MINUTE_IN_SECONDS);
}

function honeill_qr_codes_settings_page() {
    if (!current_user_can('manage_options')) {
        return;
    }
    $tabs = honeill_qr_codes_tabs();
    $tab = isset($_GET['tab']) ? sanitize_key(wp_unslash($_GET['tab'])) : 'settings'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- choosing a tab to view
    if (!isset($tabs[$tab])) {
        $tab = 'settings';
    }

    echo '<div class="wrap"><h1>' . esc_html__('Honeill QR Codes', 'honeill-qr-codes') . '</h1>';
    echo '<nav class="nav-tab-wrapper" aria-label="' . esc_attr__('Honeill QR Codes sections', 'honeill-qr-codes') . '">';
    foreach ($tabs as $key => $label) {
        $current = $key === $tab;
        echo '<a href="' . esc_url(add_query_arg('tab', $key, honeill_qr_codes_settings_url())) . '" class="nav-tab' . ($current ? ' nav-tab-active' : '') . '"' . ($current ? ' aria-current="page"' : '') . '>' . esc_html($label) . '</a>';
    }
    echo '</nav>';

    $notice = get_transient('honeill_qr_codes_notice_' . get_current_user_id());
    if (is_array($notice)) {
        delete_transient('honeill_qr_codes_notice_' . get_current_user_id());
        printf('<div class="notice notice-%s"><p>%s</p></div>', esc_attr($notice['type']), esc_html($notice['msg']));
    }

    if ($tab === 'diagnostics') {
        honeill_qr_codes_diagnostics_tab();
    } else {
        echo '<h2>' . esc_html__('Usage statistics', 'honeill-qr-codes') . '</h2>';
        Honeill_Qr_Codes_Telemetry::render_setting();
    }
    echo '</div>';
}

add_action('admin_post_honeill_qr_codes_log', 'honeill_qr_codes_handle_log');
function honeill_qr_codes_handle_log() {
    if (!current_user_can('manage_options')) {
        wp_die(esc_html__('You do not have permission to do this.', 'honeill-qr-codes'));
    }
    check_admin_referer('honeill_qr_codes_log');
    if (isset($_POST['clear'])) {
        Honeill_Qr_Codes_Logger::clear();
        honeill_qr_codes_set_notice('success', __('Log cleared.', 'honeill-qr-codes'));
    } else {
        Honeill_Qr_Codes_Logger::set_level(isset($_POST['level']) ? absint($_POST['level']) : Honeill_Qr_Codes_Logger::WARNING);
        honeill_qr_codes_set_notice('success', __('Logging level saved.', 'honeill-qr-codes'));
    }
    wp_safe_redirect(add_query_arg('tab', 'diagnostics', honeill_qr_codes_settings_url()));
    exit;
}

function honeill_qr_codes_diagnostics_tab() {
    $level = Honeill_Qr_Codes_Logger::level();
    $setting = get_option('honeill_qr_codes_log_level', array());
    $names = array(1 => __('Error', 'honeill-qr-codes'), 2 => __('Warning', 'honeill-qr-codes'), 3 => __('Info', 'honeill-qr-codes'), 4 => __('Debug', 'honeill-qr-codes'));

    echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
    wp_nonce_field('honeill_qr_codes_log');
    echo '<input type="hidden" name="action" value="honeill_qr_codes_log">';
    echo '<table class="form-table" role="presentation"><tr><th scope="row"><label for="honeill-qr-log-level">' . esc_html__('What to record', 'honeill-qr-codes') . '</label></th><td><select id="honeill-qr-log-level" name="level">';
    foreach (Honeill_Qr_Codes_Logger::levels() as $value => $label) {
        echo '<option value="' . esc_attr((string) $value) . '"' . selected($level, $value, false) . '>' . esc_html($label) . '</option>';
    }
    echo '</select>';
    if ($level === Honeill_Qr_Codes_Logger::DEBUG && !empty($setting['until'])) {
        /* translators: %s: date and time. */
        echo '<p class="description">' . esc_html(sprintf(__('Debug logging switches itself off at %s.', 'honeill-qr-codes'), wp_date(get_option('date_format') . ' ' . get_option('time_format'), (int) $setting['until']))) . '</p>';
    } else {
        echo '<p class="description">' . esc_html__('Entries are kept for 30 days (at most 1,000). IP addresses, browsers and Wi-Fi passwords are never recorded.', 'honeill-qr-codes') . '</p>';
    }
    echo '</td></tr></table>';
    submit_button(__('Save', 'honeill-qr-codes'), 'primary', 'submit', false);
    echo '</form>';

    $entries = Honeill_Qr_Codes_Logger::entries(Honeill_Qr_Codes_Logger::DEBUG, 200);
    echo '<h2>' . esc_html__('Recent entries', 'honeill-qr-codes') . '</h2>';
    if (!$entries) {
        echo '<p>' . esc_html__('Nothing has been logged yet.', 'honeill-qr-codes') . '</p>';
        return;
    }
    echo '<table class="widefat striped"><caption class="screen-reader-text">' . esc_html__('Log entries, newest first', 'honeill-qr-codes') . '</caption><thead><tr><th scope="col">' . esc_html__('Time', 'honeill-qr-codes') . '</th><th scope="col">' . esc_html__('Level', 'honeill-qr-codes') . '</th><th scope="col">' . esc_html__('Message', 'honeill-qr-codes') . '</th></tr></thead><tbody>';
    foreach ($entries as $row) {
        $time = strtotime($row->logged_at . ' UTC');
        echo '<tr><td>' . esc_html(wp_date(get_option('date_format') . ' ' . get_option('time_format'), $time ? $time : 0)) . '</td><td>' . esc_html($names[(int) $row->level] ?? '') . '</td><td>' . esc_html($row->message) . ' <code>' . esc_html($row->code) . '</code>';
        if ($row->context !== '[]' && $row->context !== '') {
            echo '<details><summary>' . esc_html__('Details', 'honeill-qr-codes') . '</summary><pre style="white-space:pre-wrap">' . esc_html((string) wp_json_encode(json_decode($row->context, true), JSON_PRETTY_PRINT)) . '</pre></details>';
        }
        echo '</td></tr>';
    }
    echo '</tbody></table>';

    echo '<h2>' . esc_html__('Copy for support', 'honeill-qr-codes') . '</h2>';
    echo '<p><label for="honeill-qr-log-export">' . esc_html__('The log as plain text, with secrets already removed.', 'honeill-qr-codes') . '</label></p>';
    echo '<textarea id="honeill-qr-log-export" class="large-text code" rows="8" readonly>' . esc_textarea('Honeill QR Codes ' . HONEILL_QR_CODES_VERSION . ', WordPress ' . get_bloginfo('version') . ', PHP ' . PHP_VERSION . "\n" . Honeill_Qr_Codes_Logger::export()) . '</textarea>';
    echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
    wp_nonce_field('honeill_qr_codes_log');
    echo '<input type="hidden" name="action" value="honeill_qr_codes_log"><input type="hidden" name="clear" value="1">';
    submit_button(__('Clear log', 'honeill-qr-codes'), 'delete', 'submit', false);
    echo '</form>';
}
