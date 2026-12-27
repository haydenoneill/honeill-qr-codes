<?php
/**
 * Tools → Honeill QR Codes: one menu item (the codes list) with QR codes, Settings, Diagnostics and Help tabs.
 * Anyone who can make codes can open Help; Settings and Diagnostics are for administrators.
 */

if (!defined('ABSPATH')) {
    exit;
}

add_action('admin_menu', 'honeill_qr_menu');
function honeill_qr_menu() {
    add_management_page(__('Honeill QR Codes', 'honeill-qr-codes'), __('Honeill QR Codes', 'honeill-qr-codes'), 'edit_posts', 'honeill-qr-codes', 'honeill_qr_settings_page');
    remove_submenu_page('tools.php', 'honeill-qr-codes'); // reached through the tabs, so Tools lists the plugin once
}

// Off the menu, WordPress can't find the page's browser-tab title, so set it.
add_action('load-tools_page_honeill-qr-codes', 'honeill_qr_page_title');
function honeill_qr_page_title() {
    $GLOBALS['title'] = __('Honeill QR Codes', 'honeill-qr-codes'); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- the admin header reads it
}

add_filter('parent_file', 'honeill_qr_parent_file');
function honeill_qr_parent_file($parent_file) {
    return honeill_qr_is_settings_screen() ? 'tools.php' : $parent_file;
}

add_filter('submenu_file', 'honeill_qr_submenu_file');
function honeill_qr_submenu_file($submenu_file) {
    return honeill_qr_is_settings_screen() ? 'edit.php?post_type=honeill_qr' : $submenu_file;
}

function honeill_qr_is_settings_screen() {
    $screen = function_exists('get_current_screen') ? get_current_screen() : null;
    return $screen && $screen->id === 'tools_page_honeill-qr-codes';
}

/** @return array<string,array{label:string,url:string}> */
function honeill_qr_tabs() {
    $tabs = array(
        'codes' => array('label' => __('QR codes', 'honeill-qr-codes'), 'url' => admin_url('edit.php?post_type=honeill_qr')),
    );
    if (current_user_can('manage_options')) {
        $tabs['settings'] = array('label' => __('Settings', 'honeill-qr-codes'), 'url' => honeill_qr_settings_url());
        $tabs['diagnostics'] = array('label' => __('Diagnostics', 'honeill-qr-codes'), 'url' => add_query_arg('tab', 'diagnostics', honeill_qr_settings_url()));
    }
    $tabs['help'] = array('label' => __('Help', 'honeill-qr-codes'), 'url' => honeill_qr_help_url());
    return $tabs;
}

/** A form's nonce without the id wp_nonce_field() gives it: a screen holds several forms, and an id must be unique. */
function honeill_qr_nonce_field($action) {
    echo '<input type="hidden" name="_wpnonce" value="' . esc_attr(wp_create_nonce($action)) . '">';
}

add_action('admin_enqueue_scripts', 'honeill_qr_admin_styles');
function honeill_qr_admin_styles() {
    $screen = function_exists('get_current_screen') ? get_current_screen() : null;
    if ($screen && ($screen->id === 'tools_page_honeill-qr-codes' || $screen->post_type === 'honeill_qr')) {
        wp_enqueue_style('honeill-qr-admin', plugins_url('assets/admin.css', HONEILL_QR_FILE), array(), HONEILL_QR_VERSION);
    }
    if (honeill_qr_is_settings_screen()) {
        wp_enqueue_script('honeill-qr-admin', plugins_url('assets/admin.js', HONEILL_QR_FILE), array(), HONEILL_QR_VERSION, true);
    }
}

function honeill_qr_nav($current) {
    echo '<nav class="nav-tab-wrapper" aria-label="' . esc_attr__('Honeill QR Codes sections', 'honeill-qr-codes') . '">';
    foreach (honeill_qr_tabs() as $key => $tab) {
        $is_current = $key === $current;
        echo '<a href="' . esc_url($tab['url']) . '" class="nav-tab' . ($is_current ? ' nav-tab-active' : '') . '"' . ($is_current ? ' aria-current="page"' : '') . '>' . esc_html($tab['label']) . '</a>';
    }
    echo '</nav>';
}

// The codes list has no hook between its heading and the table, but it prints its views once, right there.
add_filter('views_edit-honeill_qr', 'honeill_qr_list_nav');
function honeill_qr_list_nav($views) {
    honeill_qr_nav('codes');
    return $views;
}

function honeill_qr_set_notice($type, $message) {
    set_transient('honeill_qr_notice_' . get_current_user_id(), array('type' => $type, 'msg' => $message), MINUTE_IN_SECONDS);
}

function honeill_qr_settings_page() {
    $tab = isset($_GET['tab']) ? sanitize_key(wp_unslash($_GET['tab'])) : 'settings'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- choosing a tab to view
    if (!current_user_can('manage_options') || !in_array($tab, array('settings', 'diagnostics', 'help'), true)) {
        $tab = current_user_can('manage_options') ? 'settings' : 'help';
    }

    echo '<div class="wrap honeill-qr-page"><h1>' . esc_html__('Honeill QR Codes', 'honeill-qr-codes') . '</h1>';
    honeill_qr_nav($tab);

    $notice = get_transient('honeill_qr_notice_' . get_current_user_id());
    if (is_array($notice)) {
        delete_transient('honeill_qr_notice_' . get_current_user_id());
        printf('<div class="notice notice-%s is-dismissible"><p>%s</p></div>', esc_attr($notice['type']), esc_html($notice['msg']));
    }

    if ($tab === 'help') {
        honeill_qr_help_tab();
    } elseif ($tab === 'diagnostics') {
        honeill_qr_diagnostics_tab();
    } else {
        honeill_qr_settings_form();
        echo '<h2>' . esc_html__('Usage statistics', 'honeill-qr-codes') . '</h2>';
        Honeill_QR_Telemetry::render_setting();
    }
    echo '</div>';
}

add_action('admin_post_honeill_qr_log', 'honeill_qr_handle_log');
function honeill_qr_handle_log() {
    if (!current_user_can('manage_options')) {
        wp_die(esc_html__('You do not have permission to do this.', 'honeill-qr-codes'), '', array('response' => 403));
    }
    check_admin_referer('honeill_qr_log');
    honeill_qr_set_notice('success', Honeill_QR_Logger::save());
    wp_safe_redirect(add_query_arg('tab', 'diagnostics', honeill_qr_settings_url()));
    exit;
}

function honeill_qr_diagnostics_tab() {
    echo '<h2>' . esc_html__('Short links', 'honeill-qr-codes') . '</h2><p>' . esc_html__('If /qr/ links show a "page not found" error, repair them here. It\'s safe to do at any time.', 'honeill-qr-codes') . ' <a href="' . esc_url(honeill_qr_help_url('troubleshooting')) . '">' . esc_html__('More on fixing short links', 'honeill-qr-codes') . '</a></p>';
    echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
    honeill_qr_nonce_field('honeill_qr_flush');
    echo '<input type="hidden" name="action" value="honeill_qr_flush">';
    submit_button(__('Repair short links', 'honeill-qr-codes'), 'secondary', 'submit', false, array('id' => ''));
    echo '</form><h2>' . esc_html__('Log', 'honeill-qr-codes') . '</h2>';
    Honeill_QR_Logger::screen(array(
        'action' => 'honeill_qr_log',
        'about' => __('What the plugin has been doing and anything that went wrong: codes that couldn\'t be made, and short links that lead nowhere.', 'honeill-qr-codes'),
        'never' => __('IP addresses, browsers and Wi-Fi passwords are never recorded.', 'honeill-qr-codes'),
        'help' => honeill_qr_help_url('troubleshooting'),
    ));
}

function honeill_qr_settings_form() {
    $s = honeill_qr_settings();
    echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
    honeill_qr_nonce_field('honeill_qr_settings');
    echo '<input type="hidden" name="action" value="honeill_qr_settings">';
    echo '<h2>' . esc_html__('Campaign tracking (UTM)', 'honeill-qr-codes') . '</h2><p>' . esc_html__('Added to the web links of codes saved on the QR codes tab, so your analytics can tell visits came from a QR code. Each code can override them; its short link name is added as utm_content.', 'honeill-qr-codes') . '</p>';
    echo '<table class="form-table" role="presentation">';
    foreach (array('utm_source' => __('Source', 'honeill-qr-codes'), 'utm_medium' => __('Medium', 'honeill-qr-codes'), 'utm_campaign' => __('Campaign', 'honeill-qr-codes')) as $key => $label) {
        echo '<tr><th scope="row"><label for="honeill-qr-' . esc_attr($key) . '">' . esc_html($label) . '</label></th><td><input type="text" id="honeill-qr-' . esc_attr($key) . '" name="' . esc_attr($key) . '" value="' . esc_attr($s[$key]) . '" class="regular-text"></td></tr>';
    }
    echo '</table>';
    echo '<h2>' . esc_html__('Google Analytics', 'honeill-qr-codes') . '</h2><table class="form-table" role="presentation"><tr><th scope="row">' . esc_html__('Scan event', 'honeill-qr-codes') . '</th><td><label><input type="checkbox" name="ga4" value="1" aria-describedby="honeill-qr-ga4-help"' . checked($s['ga4'], true, false) . '> ' . esc_html__('Send a qr_scan event to the dataLayer when a tracked code brings someone to this site', 'honeill-qr-codes') . '</label>';
    echo '<p class="description" id="honeill-qr-ga4-help">' . esc_html__('Works with Google Tag Manager or GA4 set up to read the dataLayer. It respects the visitor\'s statistics consent when a consent plugin supporting the WP Consent API is active, and uses no cookies of its own.', 'honeill-qr-codes') . '</p></td></tr></table>';
    submit_button(__('Save settings', 'honeill-qr-codes'), 'primary', 'submit', true, array('id' => ''));
    echo '</form>';
}

add_action('admin_post_honeill_qr_settings', 'honeill_qr_save_settings');
function honeill_qr_save_settings() {
    if (!current_user_can('manage_options')) {
        wp_die(esc_html__('You do not have permission to do this.', 'honeill-qr-codes'), '', array('response' => 403));
    }
    check_admin_referer('honeill_qr_settings');
    $clean = static function ($key) {
        return isset($_POST[$key]) ? sanitize_text_field(wp_unslash($_POST[$key])) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked above
    };
    update_option('honeill_qr_settings', array(
        'utm_source' => $clean('utm_source'),
        'utm_medium' => $clean('utm_medium'),
        'utm_campaign' => $clean('utm_campaign'),
        'ga4' => !empty($_POST['ga4']), // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked above
    ), true);
    honeill_qr_set_notice('success', __('Settings saved.', 'honeill-qr-codes'));
    wp_safe_redirect(honeill_qr_settings_url());
    exit;
}

add_action('admin_post_honeill_qr_flush', 'honeill_qr_flush_links');
function honeill_qr_flush_links() {
    if (!current_user_can('manage_options')) {
        wp_die(esc_html__('You do not have permission to do this.', 'honeill-qr-codes'), '', array('response' => 403));
    }
    check_admin_referer('honeill_qr_flush');
    flush_rewrite_rules();
    honeill_qr_set_notice('success', __('Short links repaired.', 'honeill-qr-codes'));
    wp_safe_redirect(add_query_arg('tab', 'diagnostics', honeill_qr_settings_url()));
    exit;
}
