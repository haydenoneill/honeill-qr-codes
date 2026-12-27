<?php
/**
 * Scan reports: columns on Tools → Honeill QR Codes, a 90-day chart on each code, a dashboard widget and a CSV export.
 */

if (!defined('ABSPATH')) {
    exit;
}

add_filter('manage_honeill_qr_posts_columns', 'honeill_qr_columns');
function honeill_qr_columns($columns) {
    $date = $columns['date'] ?? null;
    unset($columns['date']);
    $columns['honeill_qr_type'] = __('Opens', 'honeill-qr-codes');
    $columns['honeill_qr_link'] = __('Short link', 'honeill-qr-codes');
    $columns['honeill_qr_30'] = __('Scans (30 days)', 'honeill-qr-codes');
    $columns['honeill_qr_total'] = __('Scans (all time)', 'honeill-qr-codes');
    if ($date) {
        $columns['date'] = $date;
    }
    return $columns;
}

add_action('manage_honeill_qr_posts_custom_column', 'honeill_qr_column', 10, 2);
function honeill_qr_column($column, $post_id) {
    $code = honeill_qr_code((int) $post_id);
    $totals = honeill_qr_scan_totals()[(int) $post_id] ?? array('last_30' => 0, 'total' => 0);
    switch ($column) {
        case 'honeill_qr_type':
            echo esc_html(Honeill_QR_Payload::types()[$code['type']] ?? $code['type']);
            break;
        case 'honeill_qr_link':
            echo $code['tracked'] && $code['slug'] !== '' ? '<code>' . esc_html(str_replace(home_url(), '', honeill_qr_short_url($code['slug']))) . '</code>' : '<span aria-hidden="true">—</span><span class="screen-reader-text">' . esc_html__('Not tracked', 'honeill-qr-codes') . '</span>';
            break;
        case 'honeill_qr_30':
            echo esc_html(number_format_i18n($totals['last_30']));
            break;
        case 'honeill_qr_total':
            echo esc_html(number_format_i18n($totals['total']));
            break;
    }
}

add_action('add_meta_boxes_honeill_qr', 'honeill_qr_report_box');
function honeill_qr_report_box(WP_Post $post) {
    if (honeill_qr_code($post->ID)['tracked']) {
        add_meta_box('honeill-qr-report', __('Scans in the last 90 days', 'honeill-qr-codes'), 'honeill_qr_render_report', 'honeill_qr', 'normal', 'low');
    }
}

function honeill_qr_render_report(WP_Post $post) {
    $days = honeill_qr_daily_scans($post->ID, 90);
    $max = max(1, max($days));
    $total = array_sum($days);
    $w = 3;
    $h = 80;
    /* translators: %s: number of scans. */
    $summary = sprintf(_n('%s scan in the last 90 days.', '%s scans in the last 90 days.', $total, 'honeill-qr-codes'), number_format_i18n($total));
    echo '<p>' . esc_html($summary) . '</p>';
    echo '<svg viewBox="0 0 ' . (count($days) * $w) . ' ' . (int) $h . '" preserveAspectRatio="none" class="honeill-qr-chart" role="img" aria-label="' . esc_attr($summary) . '">';
    $x = 0;
    foreach ($days as $day => $scans) {
        $bh = $scans ? max(1, round($scans / $max * ($h - 2))) : 0;
        echo '<rect x="' . esc_attr((string) $x) . '" y="' . esc_attr((string) ($h - $bh)) . '" width="' . esc_attr((string) ($w - 1)) . '" height="' . esc_attr((string) $bh) . '" fill="#2271b1"><title>' . esc_html(wp_date(get_option('date_format'), strtotime($day . ' 12:00:00')) . ': ' . $scans) . '</title></rect>';
        $x += $w;
    }
    echo '</svg>';
    echo '<details><summary>' . esc_html__('Show as a table', 'honeill-qr-codes') . '</summary><table class="widefat striped"><thead><tr><th scope="col">' . esc_html__('Day', 'honeill-qr-codes') . '</th><th scope="col">' . esc_html__('Scans', 'honeill-qr-codes') . '</th></tr></thead><tbody>';
    foreach (array_reverse($days, true) as $day => $scans) {
        if ($scans) {
            echo '<tr><td>' . esc_html(wp_date(get_option('date_format'), strtotime($day . ' 12:00:00'))) . '</td><td>' . esc_html(number_format_i18n($scans)) . '</td></tr>';
        }
    }
    echo '</tbody></table></details>';
    $url = wp_nonce_url(admin_url('admin-post.php?action=honeill_qr_csv&code=' . $post->ID), 'honeill_qr_csv');
    echo '<p><a class="button" href="' . esc_url($url) . '">' . esc_html__('Export this code\'s scans (CSV)', 'honeill-qr-codes') . '</a></p>';
}

add_action('wp_dashboard_setup', 'honeill_qr_dashboard_widget');
function honeill_qr_dashboard_widget() {
    if (current_user_can('edit_posts') && honeill_qr_visible_totals()) {
        wp_add_dashboard_widget('honeill_qr_scans', __('QR code scans', 'honeill-qr-codes'), 'honeill_qr_render_widget');
    }
}

function honeill_qr_render_widget() {
    global $wpdb;
    $since7 = wp_date('Y-m-d', time() - 6 * DAY_IN_SECONDS);
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- one small aggregate for the dashboard
    $by_code = $wpdb->get_results($wpdb->prepare('SELECT code_id, SUM(scans) AS scans FROM %i WHERE day >= %s GROUP BY code_id', honeill_qr_scans_table(), $since7), OBJECT_K);
    $totals = honeill_qr_visible_totals();
    $last30 = array_sum(array_column($totals, 'last_30'));
    $last7 = 0;
    foreach (array_keys($totals) as $id) {
        $last7 += isset($by_code[$id]) ? (int) $by_code[$id]->scans : 0;
    }
    uasort($totals, static function ($a, $b) {
        return $b['last_30'] <=> $a['last_30'];
    });
    echo '<p>' . esc_html(sprintf(/* translators: 1: scans in 7 days, 2: scans in 30 days. */ __('%1$s scans in the last 7 days, %2$s in the last 30.', 'honeill-qr-codes'), number_format_i18n($last7), number_format_i18n($last30))) . '</p>';
    $top = array_slice(array_filter($totals, static function ($t) {
        return $t['last_30'] > 0;
    }), 0, 5, true);
    if ($top) {
        echo '<table class="widefat striped"><thead><tr><th scope="col">' . esc_html__('Most scanned (30 days)', 'honeill-qr-codes') . '</th><th scope="col">' . esc_html__('Scans', 'honeill-qr-codes') . '</th></tr></thead><tbody>';
        foreach ($top as $id => $t) {
            $title = (string) get_post_field('post_title', $id);
            $title = $title !== '' ? $title : __('(no title)', 'honeill-qr-codes');
            $link = (string) get_edit_post_link($id);
            echo '<tr><td>' . ($link !== '' ? '<a href="' . esc_url($link) . '">' . esc_html($title) . '</a>' : esc_html($title)) . '</td><td>' . esc_html(number_format_i18n($t['last_30'])) . '</td></tr>';
        }
        echo '</tbody></table>';
    }
    $url = wp_nonce_url(admin_url('admin-post.php?action=honeill_qr_csv'), 'honeill_qr_csv');
    echo '<p><a href="' . esc_url(admin_url('edit.php?post_type=honeill_qr')) . '">' . esc_html__('All QR codes', 'honeill-qr-codes') . '</a> · <a href="' . esc_url($url) . '">' . esc_html__('Export all scans (CSV)', 'honeill-qr-codes') . '</a></p>';
}

/** Scan totals for the codes the current user can edit (nobody sees other people's codes), leaving out codes in the bin as the list does. */
function honeill_qr_visible_totals() {
    return array_filter(honeill_qr_scan_totals(), static function ($id) {
        $status = get_post_status((int) $id);
        return $status && $status !== 'trash' && current_user_can('edit_post', (int) $id);
    }, ARRAY_FILTER_USE_KEY);
}

/** A CSV cell that spreadsheet apps won't run as a formula. */
function honeill_qr_csv_cell($value) {
    $value = (string) $value;
    return preg_match('/^[=+\-@\t\r]/', $value) ? "'" . $value : $value;
}

add_action('admin_post_honeill_qr_csv', 'honeill_qr_csv');
function honeill_qr_csv() {
    check_admin_referer('honeill_qr_csv');
    if (!current_user_can('edit_posts')) {
        wp_die(esc_html__('You do not have permission to do this.', 'honeill-qr-codes'), '', array('response' => 403));
    }
    global $wpdb;
    $code_id = isset($_GET['code']) ? absint($_GET['code']) : 0;
    if ($code_id && !current_user_can('edit_post', $code_id)) {
        wp_die(esc_html__('You do not have permission to do this.', 'honeill-qr-codes'), '', array('response' => 403));
    }
    $table = honeill_qr_scans_table();
    // phpcs:disable WordPress.DB.DirectDatabaseQuery -- an export of the plugin's own table
    $rows = $code_id
        ? $wpdb->get_results($wpdb->prepare('SELECT code_id, day, scans FROM %i WHERE code_id = %d ORDER BY day', $table, $code_id))
        : $wpdb->get_results($wpdb->prepare('SELECT code_id, day, scans FROM %i ORDER BY code_id, day', $table));
    // phpcs:enable
    nocache_headers();
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="qr-code-scans-' . wp_date('Y-m-d') . '.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, array('code', 'short_link', 'day', 'scans'), ',', '"', '');
    $names = array();
    foreach ((array) $rows as $row) {
        $id = (int) $row->code_id;
        if (!isset($names[$id])) {
            $names[$id] = current_user_can('edit_post', $id) ? array((string) get_post_field('post_title', $id), (string) get_post_meta($id, '_honeill_qr_slug', true)) : false;
        }
        if ($names[$id]) {
            fputcsv($out, array(honeill_qr_csv_cell($names[$id][0]), honeill_qr_csv_cell($names[$id][1]), $row->day, (int) $row->scans), ',', '"', '');
        }
    }
    fclose($out); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- php://output
    exit;
}

/**
 * The feature counts from a list of codes: how many, how many of each kind, how many tracked and with a logo.
 *
 * @param array<int,array{type: string, tracked: bool, logo: int}> $codes
 * @return array<string,mixed>
 */
function honeill_qr_feature_counts(array $codes) {
    $counts = array('codes' => count($codes));
    foreach (array('url', 'text', 'wifi', 'vcard', 'email', 'phone', 'sms', 'map', 'event') as $type) {
        $counts['codes_' . $type] = 0;
    }
    $tracked = 0;
    $logos = 0;
    foreach ($codes as $code) {
        if (isset($counts['codes_' . $code['type']])) {
            $counts['codes_' . $code['type']]++;
        }
        $tracked += $code['tracked'] && in_array($code['type'], HONEILL_QR_TRACKABLE, true) ? 1 : 0;
        $logos += $code['logo'] > 0 ? 1 : 0;
    }
    return $counts + array('tracked' => $tracked, 'with_logo' => $logos);
}

add_filter('honeill_qr_telemetry_metrics', 'honeill_qr_telemetry_metrics');
/**
 * The feature counts sent with usage statistics, only when the site agreed to share them.
 *
 * @param array<string,mixed> $metrics
 * @return array<string,mixed>
 */
function honeill_qr_telemetry_metrics($metrics) {
    global $wpdb;
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- once a week, and only with the site's yes to feature counts
    $rows = $wpdb->get_results($wpdb->prepare(
        "SELECT p.ID, MAX(CASE WHEN m.meta_key = '_honeill_qr_type' THEN m.meta_value END) AS type, MAX(CASE WHEN m.meta_key = '_honeill_qr_tracked' THEN m.meta_value END) AS tracked, MAX(CASE WHEN m.meta_key = '_honeill_qr_style' THEN m.meta_value END) AS style FROM %i p LEFT JOIN %i m ON m.post_id = p.ID AND m.meta_key IN ('_honeill_qr_type', '_honeill_qr_tracked', '_honeill_qr_style') WHERE p.post_type = 'honeill_qr' AND p.post_status NOT IN ('trash', 'auto-draft') GROUP BY p.ID",
        $wpdb->posts,
        $wpdb->postmeta
    ));
    $codes = array();
    foreach ((array) $rows as $row) {
        $style = maybe_unserialize((string) $row->style);
        $codes[] = array('type' => (string) $row->type ?: 'url', 'tracked' => (bool) $row->tracked, 'logo' => is_array($style) ? (int) ($style['logo'] ?? 0) : 0);
    }
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- as above
    $scans = (int) $wpdb->get_var($wpdb->prepare('SELECT COALESCE(SUM(scans), 0) FROM %i WHERE day >= %s', honeill_qr_scans_table(), wp_date('Y-m-d', time() - 6 * DAY_IN_SECONDS)));
    return array_merge((array) $metrics, honeill_qr_feature_counts($codes), array(
        'scans_7d' => $scans,
        'ga4' => honeill_qr_settings()['ga4'],
    ));
}
