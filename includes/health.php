<?php
/**
 * Site Health: warns when something else claims /qr/, or when a cache or rule stops the short links working.
 */

if (!defined('ABSPATH')) {
    exit;
}

add_filter('site_status_tests', 'honeill_qr_codes_health_tests');
function honeill_qr_codes_health_tests($tests) {
    $tests['direct']['honeill_qr_codes_links'] = array(
        'label' => __('QR code short links', 'honeill-qr-codes'),
        'test' => 'honeill_qr_codes_health_links',
    );
    return $tests;
}

function honeill_qr_codes_health_links() {
    $result = array(
        'label' => __('QR code short links work', 'honeill-qr-codes'),
        'status' => 'good',
        'badge' => array('label' => __('Honeill QR Codes', 'honeill-qr-codes'), 'color' => 'blue'),
        'description' => '<p>' . esc_html__('Nothing else on the site uses /qr/, so tracked QR codes can count scans and redirect.', 'honeill-qr-codes') . '</p>',
        'actions' => '',
        'test' => 'honeill_qr_codes_links',
    );
    $problems = array();

    $page = get_posts(array('post_type' => 'any', 'name' => 'qr', 'post_status' => 'publish', 'numberposts' => 1, 'fields' => 'ids'));
    if ($page) {
        $problems[] = __('A page or post uses the address /qr/. Its address may not work for visitors, and links under it are taken by QR codes.', 'honeill-qr-codes');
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
    $test = wp_remote_get(home_url('/qr/honeill-health-check-' . wp_rand(1000, 9999) . '/'), array('timeout' => 5, 'redirection' => 0, 'sslverify' => apply_filters('https_local_ssl_verify', false))); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- core's own filter, as core's loopback checks use
    if (!is_wp_error($test) && (int) wp_remote_retrieve_response_code($test) === 200) {
        $problems[] = __('A short link that doesn\'t exist returned a normal page instead of "not found". A page cache may be serving /qr/ links: exclude /qr/ from caching.', 'honeill-qr-codes');
    }

    if ($problems) {
        $result['status'] = 'recommended';
        $result['label'] = __('QR code short links may not work properly', 'honeill-qr-codes');
        $result['description'] = '<ul style="list-style:disc;margin-left:2em"><li>' . implode('</li><li>', array_map('esc_html', $problems)) . '</li></ul>';
        $result['actions'] = '<a href="' . esc_url(add_query_arg('tab', 'diagnostics', honeill_qr_codes_settings_url())) . '">' . esc_html__('Open Diagnostics', 'honeill-qr-codes') . '</a>';
    }
    return $result;
}
