<?php
/**
 * /qr/<slug>: counts the scan (one row per code per day, nothing about the visitor) and redirects.
 * See ADR 0002.
 */

if (!defined('ABSPATH')) {
    exit;
}

const HONEILL_QR_SCANS_DB = 1;

function honeill_qr_scans_table() {
    global $wpdb;
    return $wpdb->prefix . 'honeill_qr_scans';
}

function honeill_qr_install_scans() {
    // A database that refused the table isn't asked again on every request.
    if ((int) get_option('honeill_qr_scans_db') === HONEILL_QR_SCANS_DB || get_transient('honeill_qr_scans_refused')) {
        return;
    }
    global $wpdb;
    if (!function_exists('dbDelta')) {
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
    }
    $shown = $wpdb->hide_errors(); // a refusal goes in the log, not on the page
    dbDelta('CREATE TABLE ' . honeill_qr_scans_table() . " (
        code_id bigint(20) unsigned NOT NULL,
        day date NOT NULL,
        scans int(10) unsigned NOT NULL DEFAULT 0,
        PRIMARY KEY  (code_id,day),
        KEY day (day)
    ) " . $wpdb->get_charset_collate() . ';');
    $wpdb->show_errors($shown);
    $db_error = $wpdb->last_error; // the question below clears it
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- whether the plugin's own table is there. Not compared with the name: a Windows server answers in lower case
    if (!$wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like(honeill_qr_scans_table())))) {
        set_transient('honeill_qr_scans_refused', 1, HOUR_IN_SECONDS);
        Honeill_QR_Logger::error('scans_table', __('The table for scan counts couldn\'t be created, so scans aren\'t being counted. Your database user may not be allowed to add tables; ask your host.', 'honeill-qr-codes'), array('db_error' => $db_error));
        return;
    }
    update_option('honeill_qr_scans_db', HONEILL_QR_SCANS_DB, true);
}
add_action('admin_init', 'honeill_qr_install_scans');

/** Clears a code's cached short link whenever anything that decides whether it redirects changes. */
function honeill_qr_forget_slug($post_id) {
    if (get_post_type($post_id) === 'honeill_qr') {
        wp_cache_delete('slug_' . get_post_meta($post_id, '_honeill_qr_slug', true), 'honeill_qr');
    }
}
add_action('transition_post_status', static function ($new, $old, $post) {
    honeill_qr_forget_slug($post->ID);
}, 10, 3);
add_action('before_delete_post', 'honeill_qr_forget_slug');

/** A code deleted for good takes its scan counts with it, so exports and totals don't keep orphaned rows. */
add_action('deleted_post', 'honeill_qr_delete_scans', 10, 2);
function honeill_qr_delete_scans($post_id, $post) {
    if (!$post || $post->post_type !== 'honeill_qr') {
        return;
    }
    global $wpdb;
    $wpdb->delete(honeill_qr_scans_table(), array('code_id' => (int) $post_id), array('%d')); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the plugin's own table
    wp_cache_delete('totals', 'honeill_qr');
}
add_action('updated_post_meta', static function ($meta_id, $post_id, $key, $value) {
    if ($key === '_honeill_qr_tracked') {
        honeill_qr_forget_slug($post_id);
    } elseif ($key === '_honeill_qr_slug') {
        wp_cache_delete('slug_' . $value, 'honeill_qr');
    }
}, 10, 4);

/* Self-heal: sites set up without the activation hook (network activation, a migration) get their rules and cron here. */
add_action('init', 'honeill_qr_self_heal', 20);
function honeill_qr_self_heal() {
    if (get_option('honeill_qr_rules') !== HONEILL_QR_VERSION) {
        update_option('honeill_qr_rules', HONEILL_QR_VERSION, true);
        flush_rewrite_rules(false);
    }
    if (!wp_next_scheduled('honeill_qr_daily')) {
        wp_schedule_event(time() + HOUR_IN_SECONDS, 'daily', 'honeill_qr_daily');
    }
}

add_action('init', 'honeill_qr_rewrite');
function honeill_qr_rewrite() {
    add_rewrite_rule('^qr/([a-z0-9-]{3,64})/?$', 'index.php?honeill_qr=$matches[1]', 'top');
}

add_filter('query_vars', 'honeill_qr_query_var');
function honeill_qr_query_var($vars) {
    $vars[] = 'honeill_qr';
    return $vars;
}

/** The published, tracked code with this slug, or 0. */
function honeill_qr_find_slug(string $slug) {
    $id = wp_cache_get('slug_' . $slug, 'honeill_qr');
    if ($id !== false) {
        return (int) $id;
    }
    $ids = get_posts(array(
        'post_type' => 'honeill_qr',
        'post_status' => 'publish',
        'fields' => 'ids',
        'numberposts' => 1,
        'orderby' => 'ID', // a copy of a code has its name too: the first one is the one that was printed
        'order' => 'ASC',
        'no_found_rows' => true,
        'meta_query' => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- cached, and only on /qr/ requests
            array('key' => '_honeill_qr_slug', 'value' => $slug),
            array('key' => '_honeill_qr_tracked', 'value' => '1'),
        ),
    ));
    $id = $ids ? (int) $ids[0] : 0;
    wp_cache_set('slug_' . $slug, $id, 'honeill_qr', HOUR_IN_SECONDS);
    return $id;
}

/** An address as a Location header holds it: what can't stand in an address is percent-encoded, and nothing is dropped. */
function honeill_qr_location(string $url) {
    return (string) preg_replace_callback('/[^A-Za-z0-9\-._~:\/?#\[\]@!$&\'()*+,;=%]/', static function ($m) {
        return rawurlencode($m[0]);
    }, $url);
}

/** Link previews and crawlers follow the link but aren't scans. The user agent is only checked, never stored. */
function honeill_qr_is_bot(string $user_agent) {
    return (bool) preg_match('/slackbot|facebookexternalhit|whatsapp|twitterbot|linkedinbot|googlebot|bingbot|applebot|discordbot|telegrambot|skypeuripreview|[a-z]bot\/|\bbot\/|crawler|spider/i', $user_agent);
}

function honeill_qr_count_scan(int $code_id) {
    global $wpdb;
    $day = wp_date('Y-m-d');
    $sql = $wpdb->prepare('INSERT INTO %i (code_id, day, scans) VALUES (%d, %s, 1) ON DUPLICATE KEY UPDATE scans = scans + 1', honeill_qr_scans_table(), $code_id, $day);
    $shown = $wpdb->hide_errors(); // an error on the page would stop the redirect that follows
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- a single upsert on the plugin's own table, prepared just above
    if ($wpdb->query($sql) === false) {
        // A site that has never opened its dashboard (a new site on a network, say) has no table yet.
        delete_option('honeill_qr_scans_db');
        honeill_qr_install_scans();
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- as above
        $wpdb->query($sql);
    }
    $wpdb->show_errors($shown);
    wp_cache_delete('totals', 'honeill_qr');
}

add_action('parse_request', 'honeill_qr_handle_scan');
function honeill_qr_handle_scan(WP $wp) {
    if (empty($wp->query_vars['honeill_qr'])) {
        return;
    }
    $slug = is_string($wp->query_vars['honeill_qr']) ? $wp->query_vars['honeill_qr'] : '';
    $id = preg_match('/^[a-z0-9-]{3,64}$/', $slug) ? honeill_qr_find_slug($slug) : 0;
    $code = $id ? honeill_qr_code($id) : null;
    if ($code && ($code['status'] !== 'publish' || !$code['tracked'])) {
        $code = null;
    }
    $destination = '';
    if ($code) {
        try {
            $destination = honeill_qr_destination($code);
        } catch (Throwable $e) {
            honeill_qr_log_once('error', 'redirect_failed', 'A tracked code has no valid destination.', array('code' => $id, 'slug' => $slug, 'reason' => $e->getMessage()));
        }
    }
    if ($destination === '') {
        // Logged at most once every ten minutes, so someone trying random links can't flood the log.
        if (!$code && strpos($slug, 'honeill-health-check-') !== 0 && !get_transient('honeill_qr_unknown_logged')) {
            set_transient('honeill_qr_unknown_logged', 1, 10 * MINUTE_IN_SECONDS);
            Honeill_QR_Logger::info('unknown_slug', 'Someone opened a QR short link that doesn\'t exist.', array('slug' => $slug));
        }
        if (strpos($slug, 'honeill-health-check-') === 0) {
            header('X-Honeill-QR: 1'); // tells Site Health that the short link reached the plugin
        }
        $wp->query_vars = array('error' => '404');
        return;
    }

    $method = isset($_SERVER['REQUEST_METHOD']) ? strtoupper(sanitize_text_field(wp_unslash($_SERVER['REQUEST_METHOD']))) : 'GET';
    $agent = isset($_SERVER['HTTP_USER_AGENT']) ? sanitize_text_field(wp_unslash($_SERVER['HTTP_USER_AGENT'])) : '';
    $count = $method !== 'HEAD' && !honeill_qr_is_bot($agent);
    if ((bool) apply_filters('honeill_qr_count_scan', $count, $id)) {
        honeill_qr_count_scan($id);
        do_action('honeill_qr_scanned', $id, $slug);
    }

    if (!defined('DONOTCACHEPAGE')) {
        define('DONOTCACHEPAGE', true); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- the constant caching plugins look for
    }
    nocache_headers();
    header('Cache-Control: no-store, max-age=0');
    header('X-Robots-Tag: noindex');
    // wp_redirect() drops characters it doesn't expect (', $, |) and every encoded line break, which changes where people end up,
    // so the address it was left with by other plugins is sent once more, whole.
    $to = '';
    add_filter('wp_redirect', static function ($location) use (&$to) {
        $to = (string) $location;
        return $location;
    }, PHP_INT_MAX);
    // A destination saved by someone who can publish posts may be off-site on purpose, so wp_redirect, not wp_safe_redirect.
    if (wp_redirect($destination, 302, 'HONeill QR Codes')) { // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- see above
        header('Location: ' . honeill_qr_location($to));
    }
    exit;
}

/** Scans per code: [code_id => [last_30 => n, total => n]]. */
function honeill_qr_scan_totals() {
    $totals = wp_cache_get('totals', 'honeill_qr');
    if (is_array($totals)) {
        return $totals;
    }
    global $wpdb;
    $since = wp_date('Y-m-d', time() - 29 * DAY_IN_SECONDS);
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- cached just below
    $rows = $wpdb->get_results($wpdb->prepare('SELECT code_id, SUM(scans) AS total, SUM(CASE WHEN day >= %s THEN scans ELSE 0 END) AS last_30 FROM %i GROUP BY code_id', $since, honeill_qr_scans_table()));
    $totals = array();
    foreach ((array) $rows as $row) {
        $totals[(int) $row->code_id] = array('last_30' => (int) $row->last_30, 'total' => (int) $row->total);
    }
    wp_cache_set('totals', $totals, 'honeill_qr', HOUR_IN_SECONDS);
    return $totals;
}

function honeill_qr_scan_total(int $code_id) {
    return honeill_qr_scan_totals()[$code_id]['total'] ?? 0;
}

/** @return array<string,int> Day (Y-m-d) => scans for the last $days days, oldest first, with gaps filled. */
function honeill_qr_daily_scans(int $code_id, int $days = 90) {
    global $wpdb;
    $today = new DateTimeImmutable('today', wp_timezone());
    $first = $today->modify('-' . ($days - 1) . ' days')->format('Y-m-d');
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- one code's report, on its edit screen
    $rows = $wpdb->get_results($wpdb->prepare('SELECT day, scans FROM %i WHERE code_id = %d AND day >= %s', honeill_qr_scans_table(), $code_id, $first), OBJECT_K);
    $out = array();
    for ($i = $days - 1; $i >= 0; $i--) {
        $day = $today->modify('-' . $i . ' days')->format('Y-m-d');
        $out[$day] = isset($rows[$day]) ? (int) $rows[$day]->scans : 0;
    }
    return $out;
}

/* GA4 (F12): on the landing page, a consent-aware qr_scan event for codes that send people to this site. */
add_action('wp_enqueue_scripts', 'honeill_qr_ga4_script');
function honeill_qr_ga4_script() {
    if (!honeill_qr_settings()['ga4']) {
        return;
    }
    wp_enqueue_script('honeill-qr-ga4', plugins_url('blocks/qr-code/view.js', HONEILL_QR_FILE), array(), HONEILL_QR_VERSION, array('strategy' => 'defer', 'in_footer' => true));
    wp_add_inline_script('honeill-qr-ga4', 'window.honeillQrMedium = ' . wp_json_encode(honeill_qr_settings()['utm_medium'] ?: 'qr') . ';', 'before');
}
