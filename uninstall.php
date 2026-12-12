<?php
/**
 * Runs when the plugin is deleted: removes its codes, scan counts, settings, log and scheduled task,
 * on every site of a multisite network. Printed tracked codes stop redirecting after this.
 */

if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

function honeill_qr_codes_uninstall_site()
{
    global $wpdb;

    $install_id = (string) get_option('honeill_qr_codes_install_id', '');
    if ($install_id !== '' && get_option('honeill_qr_codes_telemetry') === 'yes') {
        wp_safe_remote_post('https://plugin-telemetry.haydenoneill.co.uk/api/v1/forget', array(
            'timeout' => 5,
            'headers' => array('Content-Type' => 'application/json'),
            'body'    => wp_json_encode(array('install_id' => $install_id, 'plugin' => 'honeill-qr-codes')),
        ));
    }
    // An erase request that hadn't been confirmed yet is sent once more.
    $honeill_pending = get_option('honeill_qr_codes_telemetry_forget', array());
    if (is_array($honeill_pending) && !empty($honeill_pending['id']) && $honeill_pending['id'] !== $install_id) {
        wp_safe_remote_post('https://plugin-telemetry.haydenoneill.co.uk/api/v1/forget', array(
            'timeout' => 5,
            'headers' => array('Content-Type' => 'application/json'),
            'body'    => wp_json_encode(array('install_id' => (string) $honeill_pending['id'], 'plugin' => 'honeill-qr-codes')),
        ));
    }
    delete_option('honeill_qr_codes_telemetry_forget');
    wp_clear_scheduled_hook('honeill_qr_codes_telemetry_forget');

    foreach (array('settings', 'log_level', 'log_db', 'scans_db', 'rules', 'telemetry', 'telemetry_counts', 'install_id') as $option) {
        delete_option('honeill_qr_codes_' . $option);
    }
    delete_option('rewrite_rules'); // rebuilt on the next request, without the /qr/ rule
    wp_clear_scheduled_hook('honeill_qr_codes_daily');
    wp_clear_scheduled_hook('honeill_qr_codes_telemetry_send');
    delete_metadata('user', 0, 'honeill_qr_codes_telemetry_later', '', true);
    // The shared "don't ask" choice belongs to every Honeill plugin: only the last one removes it.
    if (count((array) glob(WP_PLUGIN_DIR . '/honeill-*', GLOB_ONLYDIR)) <= 1) {
        delete_option('honeill_plugins_telemetry_declined');
        delete_metadata('user', 0, 'honeill_plugins_telemetry_later', '', true);
    }

    // Every status, the bin and unsaved auto-drafts included.
    $ids = $wpdb->get_col($wpdb->prepare("SELECT ID FROM {$wpdb->posts} WHERE post_type = %s", 'honeill_qr')); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- uninstall
    foreach ($ids as $id) {
        wp_delete_post((int) $id, true);
    }
    delete_metadata('post', 0, '_honeill_qr_logo', '', true);
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the plugin's cached codes and log throttles
    $wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s", $wpdb->esc_like('_transient_honeill_qr_') . '%', $wpdb->esc_like('_transient_timeout_honeill_qr_') . '%', $wpdb->esc_like('_transient_honeill_qr_codes_') . '%', $wpdb->esc_like('_transient_timeout_honeill_qr_codes_') . '%'));

    // phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- dropping the plugin's own tables on uninstall
    $wpdb->query('DROP TABLE IF EXISTS ' . $wpdb->prefix . 'honeill_qr_codes_log');
    $wpdb->query('DROP TABLE IF EXISTS ' . $wpdb->prefix . 'honeill_qr_codes_scans');
    // phpcs:enable
}

if (is_multisite()) {
    foreach (get_sites(array('fields' => 'ids', 'number' => 0)) as $honeill_qr_codes_site_id) {
        switch_to_blog((int) $honeill_qr_codes_site_id);
        honeill_qr_codes_uninstall_site();
        restore_current_blog();
    }
} else {
    honeill_qr_codes_uninstall_site();
}
