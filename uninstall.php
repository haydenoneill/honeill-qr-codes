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

require_once __DIR__ . '/includes/uninstall.php'; // the log, the usage statistics and each site of a network

honeill_qr_uninstall(array('honeill_qr', 'honeill_qr_codes'), static function () {
    global $wpdb;

    foreach (array('honeill_qr', 'honeill_qr_codes') as $prefix) {
        foreach (array('version', 'settings', 'rules', 'scans_db') as $option) {
            delete_option($prefix . '_' . $option);
        }
        wp_unschedule_hook($prefix . '_daily');
        $wpdb->query('DROP TABLE IF EXISTS ' . $wpdb->prefix . $prefix . '_scans'); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- dropping the plugin's own table on uninstall
    }
    delete_option('rewrite_rules'); // rebuilt on the next request, without the /qr/ rule

    // Every status, the bin and unsaved auto-drafts included.
    $ids = $wpdb->get_col($wpdb->prepare("SELECT ID FROM {$wpdb->posts} WHERE post_type = %s", 'honeill_qr')); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- uninstall
    foreach ($ids as $id) {
        wp_delete_post((int) $id, true);
    }
    delete_metadata('post', 0, '_honeill_qr_logo', '', true);
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the plugin's cached codes, notices and log throttles, under the old prefix too
    $wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s", $wpdb->esc_like('_transient_honeill_qr_') . '%', $wpdb->esc_like('_transient_timeout_honeill_qr_') . '%'));
});
