<?php
/**
 * Runs when the plugin is deleted: removes its codes, scan counts, settings, log and scheduled tasks,
 * on every site of a multisite network. Printed tracked codes stop redirecting after this.
 *
 * Names from before the short honeill_qr_ prefix (honeill_qr_codes_…) are removed too, in case the
 * plugin is deleted before its one-time upgrade has run on a site.
 */

if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

function honeill_qr_uninstall_site() {
    global $wpdb;

    foreach (array('honeill_qr', 'honeill_qr_codes') as $prefix) {
        $install_id = (string) get_option($prefix . '_install_id', '');
        $pending = get_option($prefix . '_telemetry_forget', array());
        $erase = array();
        if ($install_id !== '' && get_option($prefix . '_telemetry') === 'yes') {
            $erase[] = $install_id;
        }
        // An erase request that hadn't been confirmed yet is sent once more.
        if (is_array($pending) && !empty($pending['id']) && $pending['id'] !== $install_id) {
            $erase[] = (string) $pending['id'];
        }
        foreach ($erase as $id) {
            wp_safe_remote_post('https://plugin-telemetry.haydenoneill.co.uk/api/v1/forget', array(
                'timeout' => 5,
                'headers' => array('Content-Type' => 'application/json'),
                'body' => wp_json_encode(array('install_id' => $id, 'plugin' => 'honeill-qr-codes')),
            ));
        }

        foreach (array('version', 'settings', 'rules', 'scans_db', 'log_db', 'log_level', 'telemetry', 'telemetry_counts', 'telemetry_counts_list', 'telemetry_counts_asked', 'telemetry_forget', 'install_id') as $option) {
            delete_option($prefix . '_' . $option);
        }
        foreach (array('daily', 'telemetry_send', 'telemetry_forget') as $hook) {
            wp_unschedule_hook($prefix . '_' . $hook);
        }
        delete_metadata('user', 0, $prefix . '_telemetry_later', '', true);

        // phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- dropping the plugin's own tables on uninstall
        $wpdb->query('DROP TABLE IF EXISTS ' . $wpdb->prefix . $prefix . '_log');
        $wpdb->query('DROP TABLE IF EXISTS ' . $wpdb->prefix . $prefix . '_scans');
        // phpcs:enable
    }
    delete_option('rewrite_rules'); // rebuilt on the next request, without the /qr/ rule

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
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the plugin's cached codes, notices and log throttles, under the old prefix too
    $wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s", $wpdb->esc_like('_transient_honeill_qr_') . '%', $wpdb->esc_like('_transient_timeout_honeill_qr_') . '%'));
}

if (is_multisite()) {
    foreach (get_sites(array('fields' => 'ids', 'number' => 0)) as $honeill_qr_site_id) {
        switch_to_blog((int) $honeill_qr_site_id);
        honeill_qr_uninstall_site();
        restore_current_blog();
    }
} else {
    honeill_qr_uninstall_site();
}
