<?php
/**
 * Tools → Honeill QR Codes: one menu item (the codes list) with QR codes, Settings and Diagnostics tabs.
 */

if (!defined('ABSPATH')) {
    exit;
}

add_action('admin_menu', 'honeill_qr_codes_menu');
function honeill_qr_codes_menu() {
    add_management_page(__('Honeill QR Codes', 'honeill-qr-codes'), __('Honeill QR Codes', 'honeill-qr-codes'), 'manage_options', 'honeill-qr-codes', 'honeill_qr_codes_settings_page');
    remove_submenu_page('tools.php', 'honeill-qr-codes'); // reached through the tabs, so Tools lists the plugin once
}

// Off the menu, WordPress can't find the page's browser-tab title, so set it.
add_action('load-tools_page_honeill-qr-codes', 'honeill_qr_codes_page_title');
function honeill_qr_codes_page_title() {
    $GLOBALS['title'] = __('Honeill QR Codes', 'honeill-qr-codes'); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- the admin header reads it
}

add_filter('parent_file', 'honeill_qr_codes_parent_file');
function honeill_qr_codes_parent_file($parent_file) {
    return honeill_qr_codes_is_settings_screen() ? 'tools.php' : $parent_file;
}

add_filter('submenu_file', 'honeill_qr_codes_submenu_file');
function honeill_qr_codes_submenu_file($submenu_file) {
    return honeill_qr_codes_is_settings_screen() ? 'edit.php?post_type=honeill_qr' : $submenu_file;
}

function honeill_qr_codes_is_settings_screen() {
    $screen = function_exists('get_current_screen') ? get_current_screen() : null;
    return $screen && $screen->id === 'tools_page_honeill-qr-codes';
}

/** @return array<string,array{label:string,url:string}> */
function honeill_qr_codes_tabs() {
    $tabs = array(
        'codes' => array('label' => __('QR codes', 'honeill-qr-codes'), 'url' => admin_url('edit.php?post_type=honeill_qr')),
    );
    if (current_user_can('manage_options')) {
        $tabs['settings'] = array('label' => __('Settings', 'honeill-qr-codes'), 'url' => honeill_qr_codes_settings_url());
        $tabs['diagnostics'] = array('label' => __('Diagnostics', 'honeill-qr-codes'), 'url' => add_query_arg('tab', 'diagnostics', honeill_qr_codes_settings_url()));
    }
    return $tabs;
}

function honeill_qr_codes_nav($current) {
    echo '<nav class="nav-tab-wrapper" aria-label="' . esc_attr__('Honeill QR Codes sections', 'honeill-qr-codes') . '">';
    foreach (honeill_qr_codes_tabs() as $key => $tab) {
        $is_current = $key === $current;
        echo '<a href="' . esc_url($tab['url']) . '" class="nav-tab' . ($is_current ? ' nav-tab-active' : '') . '"' . ($is_current ? ' aria-current="page"' : '') . '>' . esc_html($tab['label']) . '</a>';
    }
    echo '</nav>';
}

// The codes list has no hook between its heading and the table, but it prints its views once, right there.
add_filter('views_edit-honeill_qr', 'honeill_qr_codes_list_nav');
function honeill_qr_codes_list_nav($views) {
    honeill_qr_codes_nav('codes');
    return $views;
}

function honeill_qr_codes_set_notice($type, $message) {
    set_transient('honeill_qr_codes_notice_' . get_current_user_id(), array('type' => $type, 'msg' => $message), MINUTE_IN_SECONDS);
}

function honeill_qr_codes_settings_page() {
    if (!current_user_can('manage_options')) {
        return;
    }
    $tab = isset($_GET['tab']) ? sanitize_key(wp_unslash($_GET['tab'])) : 'settings'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- choosing a tab to view
    if ($tab !== 'diagnostics') {
        $tab = 'settings';
    }

    echo '<div class="wrap"><h1>' . esc_html__('Honeill QR Codes', 'honeill-qr-codes') . '</h1>';
    honeill_qr_codes_nav($tab);

    $notice = get_transient('honeill_qr_codes_notice_' . get_current_user_id());
    if (is_array($notice)) {
        delete_transient('honeill_qr_codes_notice_' . get_current_user_id());
        printf('<div class="notice notice-%s"><p>%s</p></div>', esc_attr($notice['type']), esc_html($notice['msg']));
    }

    if ($tab === 'diagnostics') {
        honeill_qr_codes_diagnostics_tab();
    } else {
        honeill_qr_codes_settings_form();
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
    echo '<h2>' . esc_html__('Short links', 'honeill-qr-codes') . '</h2><p>' . esc_html__('If /qr/ links show a "page not found" error, repair them here. It\'s safe to do at any time.', 'honeill-qr-codes') . '</p>';
    echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
    wp_nonce_field('honeill_qr_codes_flush');
    echo '<input type="hidden" name="action" value="honeill_qr_codes_flush">';
    submit_button(__('Repair short links', 'honeill-qr-codes'), 'secondary', 'submit', false);
    echo '</form><h2>' . esc_html__('Log', 'honeill-qr-codes') . '</h2>';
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

function honeill_qr_codes_settings_form() {
    $s = honeill_qr_codes_settings();
    echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
    wp_nonce_field('honeill_qr_codes_settings');
    echo '<input type="hidden" name="action" value="honeill_qr_codes_settings">';
    echo '<h2>' . esc_html__('Campaign tracking (UTM)', 'honeill-qr-codes') . '</h2><p>' . esc_html__('Added to the web links of codes saved on the QR codes tab, so your analytics can tell visits came from a QR code. Each code can override them; its short link name is added as utm_content.', 'honeill-qr-codes') . '</p>';
    echo '<table class="form-table" role="presentation">';
    foreach (array('utm_source' => __('Source', 'honeill-qr-codes'), 'utm_medium' => __('Medium', 'honeill-qr-codes'), 'utm_campaign' => __('Campaign', 'honeill-qr-codes')) as $key => $label) {
        echo '<tr><th scope="row"><label for="honeill-qr-' . esc_attr($key) . '">' . esc_html($label) . '</label></th><td><input type="text" id="honeill-qr-' . esc_attr($key) . '" name="' . esc_attr($key) . '" value="' . esc_attr($s[$key]) . '" class="regular-text"></td></tr>';
    }
    echo '</table>';
    echo '<h2>' . esc_html__('Google Analytics', 'honeill-qr-codes') . '</h2><table class="form-table" role="presentation"><tr><th scope="row">' . esc_html__('Scan event', 'honeill-qr-codes') . '</th><td><label><input type="checkbox" name="ga4" value="1"' . checked($s['ga4'], true, false) . '> ' . esc_html__('Send a qr_scan event to the dataLayer when a tracked code brings someone to this site', 'honeill-qr-codes') . '</label>';
    echo '<p class="description">' . esc_html__('Works with Google Tag Manager or GA4 set up to read the dataLayer. It respects the visitor\'s statistics consent when a consent plugin supporting the WP Consent API is active, and uses no cookies of its own.', 'honeill-qr-codes') . '</p></td></tr></table>';
    submit_button(__('Save settings', 'honeill-qr-codes'));
    echo '</form>';
}

add_action('admin_post_honeill_qr_codes_settings', 'honeill_qr_codes_save_settings');
function honeill_qr_codes_save_settings() {
    if (!current_user_can('manage_options')) {
        wp_die(esc_html__('You do not have permission to do this.', 'honeill-qr-codes'));
    }
    check_admin_referer('honeill_qr_codes_settings');
    $clean = static function ($key) {
        return isset($_POST[$key]) ? sanitize_text_field(wp_unslash($_POST[$key])) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked above
    };
    update_option('honeill_qr_codes_settings', array(
        'utm_source' => $clean('utm_source'),
        'utm_medium' => $clean('utm_medium'),
        'utm_campaign' => $clean('utm_campaign'),
        'ga4' => !empty($_POST['ga4']), // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked above
    ), false);
    honeill_qr_codes_set_notice('success', __('Settings saved.', 'honeill-qr-codes'));
    wp_safe_redirect(honeill_qr_codes_settings_url());
    exit;
}

add_action('admin_post_honeill_qr_codes_flush', 'honeill_qr_codes_flush_links');
function honeill_qr_codes_flush_links() {
    if (!current_user_can('manage_options')) {
        wp_die(esc_html__('You do not have permission to do this.', 'honeill-qr-codes'));
    }
    check_admin_referer('honeill_qr_codes_flush');
    flush_rewrite_rules();
    honeill_qr_codes_set_notice('success', __('Short links repaired.', 'honeill-qr-codes'));
    wp_safe_redirect(add_query_arg('tab', 'diagnostics', honeill_qr_codes_settings_url()));
    exit;
}
