<?php
/**
 * Site Health: warns when something else claims /qr/, or when a cache or rule stops the short links working.
 */

if (!defined('ABSPATH')) {
    exit;
}

add_filter('site_status_tests', 'honeill_qr_health_tests');
function honeill_qr_health_tests($tests) {
    // Async, because it makes a request to the site itself: the Site Health page doesn't wait for it.
    $tests['async']['honeill_qr_links'] = array(
        'label' => __('QR code short links', 'honeill-qr-codes'),
        'test' => rest_url('honeill-qr-codes/v1/health'),
        'has_rest' => true,
        'async_direct_test' => 'honeill_qr_health_links',
    );
    return $tests;
}

add_action('rest_api_init', 'honeill_qr_health_route');
function honeill_qr_health_route() {
    register_rest_route('honeill-qr-codes/v1', '/health', array(
        'methods' => 'GET',
        'callback' => 'honeill_qr_health_links',
        'permission_callback' => static function () {
            return current_user_can('view_site_health_checks');
        },
    ));
}

function honeill_qr_health_links() {
    $diagnostics = add_query_arg('tab', 'diagnostics', honeill_qr_settings_url());
    $result = array(
        'label' => __('QR code short links work', 'honeill-qr-codes'),
        'status' => 'good',
        'badge' => array('label' => __('HONeill QR Codes', 'honeill-qr-codes'), 'color' => 'blue'),
        'description' => '<p>' . esc_html__('Nothing else on the site uses /qr/, so tracked QR codes can count scans and redirect.', 'honeill-qr-codes') . '</p>',
        'actions' => '',
        'test' => 'honeill_qr_links',
    );
    if ((int) get_option('honeill_qr_scans_db') !== HONEILL_QR_SCANS_DB) {
        $result['status'] = 'recommended';
        $result['label'] = __('Scans of QR codes can\'t be counted', 'honeill-qr-codes');
        $result['description'] = '<p>' . esc_html__('The table for scan counts couldn\'t be created, so scans aren\'t being counted. Your database user may not be allowed to add tables; ask your host.', 'honeill-qr-codes') . '</p>';
        return Honeill_QR_Logger::health($result, $diagnostics);
    }
    $problems = array();

    $page = get_posts(array('post_type' => 'any', 'name' => 'qr', 'post_status' => 'publish', 'numberposts' => 1, 'fields' => 'ids'));
    if ($page) {
        $problems[] = __('A page or post uses the address /qr/. Its address may not work for visitors, and links under it are taken by QR codes.', 'honeill-qr-codes');
    }
    if ((string) get_option('permalink_structure') === '') {
        $result['description'] = '<p>' . esc_html__('This site uses plain permalinks, so short links use the ?honeill_qr= form instead of /qr/. They work, and keep working if you switch Settings → Permalinks to another setting later. Codes printed with /qr/ links need a setting other than Plain.', 'honeill-qr-codes') . '</p>';
        return Honeill_QR_Logger::health($result, $diagnostics);
    }
    $rules = (array) get_option('rewrite_rules', array());
    if ($rules && !isset($rules['^qr/([a-z0-9-]{3,64})/?$'])) {
        $problems[] = __('The short link rule is missing. Use "Repair short links" on the Diagnostics tab.', 'honeill-qr-codes');
    }
    foreach ($rules as $pattern => $target) {
        if ($pattern !== '^qr/([a-z0-9-]{3,64})/?$' && strpos((string) $pattern, '^qr/') === 0) {
            $problems[] = __('Another plugin also handles addresses starting /qr/, so some QR short links may go to the wrong place.', 'honeill-qr-codes');
            break;
        }
    }
    $test = wp_remote_get(honeill_qr_short_url('honeill-health-check-' . wp_rand(1000, 9999)), array('timeout' => 5, 'redirection' => 0, 'sslverify' => apply_filters('https_local_ssl_verify', false))); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- core's own filter, as core's loopback checks use
    $answer = is_wp_error($test) ? 0 : (int) wp_remote_retrieve_response_code($test);
    if ($answer === 200) {
        $problems[] = __('A short link that doesn\'t exist returned a normal page instead of "not found". A page cache may be serving /qr/ links: exclude /qr/ from caching.', 'honeill-qr-codes');
    } elseif ($answer === 404 && !wp_remote_retrieve_header($test, 'x-honeill-qr')) {
        $problems[] = __('Short links don\'t reach WordPress, so codes that count scans don\'t open. Ask your host whether the server rewrites addresses ("mod_rewrite"), or choose another structure under Settings → Permalinks.', 'honeill-qr-codes');
    }

    if ($problems) {
        $result['status'] = 'recommended';
        $result['label'] = __('QR code short links may not work properly', 'honeill-qr-codes');
        $result['description'] = '<ul class="ul-disc"><li>' . implode('</li><li>', array_map('esc_html', $problems)) . '</li></ul>';
        $result['actions'] = '<p><a href="' . esc_url($diagnostics) . '">' . esc_html__('Open Diagnostics', 'honeill-qr-codes') . '</a></p>';
    }
    return Honeill_QR_Logger::health($result, $diagnostics);
}
