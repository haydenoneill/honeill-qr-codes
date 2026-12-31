<?php
/**
 * The Help tab: getting started, each setting in plain English, troubleshooting, privacy, everything for
 * developers, and where to get help. The other screens stay for site owners; code samples live here.
 *
 * Shared across the HONeill plugins: everything above honeill_qr_help_sections() is the same in each copy
 * apart from the prefix and text domain; honeill_qr_help_sections() is this plugin's own content.
 */

if (!defined('ABSPATH')) {
    exit;
}

/** The Help tab's address, optionally at one section: start, settings, troubleshooting, privacy, developers or support. */
function honeill_qr_help_url($section = '') {
    return add_query_arg('tab', 'help', honeill_qr_settings_url()) . ($section === '' ? '' : '#honeill-qr-help-' . $section);
}

function honeill_qr_help_tab() {
    $sections = honeill_qr_help_sections();
    echo '<div class="honeill-qr-help"><nav class="honeill-qr-help__nav" aria-label="' . esc_attr__('Help topics', 'honeill-qr-codes') . '"><ul>';
    foreach ($sections as $id => $section) {
        echo '<li><a href="#honeill-qr-help-' . esc_attr($id) . '">' . esc_html($section['title']) . '</a></li>';
    }
    echo '</ul></nav>';
    foreach ($sections as $id => $section) {
        echo '<section id="honeill-qr-help-' . esc_attr($id) . '" aria-labelledby="honeill-qr-help-' . esc_attr($id) . '-title">';
        echo '<h2 id="honeill-qr-help-' . esc_attr($id) . '-title">' . esc_html($section['title']) . '</h2>';
        echo wp_kses_post($section['html']);
        if (isset($section['after']) && is_callable($section['after'])) {
            call_user_func($section['after']); // a form, which wp_kses_post() would strip
        }
        echo '</section>';
    }
    echo '</div>';
}

/** @param string[] $steps Plain text, in order. */
function honeill_qr_help_steps(array $steps) {
    return '<ol><li>' . implode('</li><li>', array_map('esc_html', $steps)) . '</li></ol>';
}

/**
 * @param array<string,string> $terms Name => explanation, both plain text.
 * @param bool                 $code  Whether the names are code (hooks, functions, commands).
 */
function honeill_qr_help_terms(array $terms, $code = false) {
    $html = '<dl>';
    foreach ($terms as $term => $text) {
        $html .= '<dt>' . ($code ? '<code>' . esc_html($term) . '</code>' : esc_html($term)) . '</dt><dd>' . esc_html($text) . '</dd>';
    }
    return $html . '</dl>';
}

function honeill_qr_help_code($code) {
    return '<pre><code>' . esc_html($code) . '</code></pre>';
}

/** The usage statistics paragraph of "Privacy and your data": the same promise in every HONeill plugin. */
function honeill_qr_help_statistics() {
    return '<p>' . esc_html__('Usage statistics are off unless an administrator turns them on. When they are on, the plugin sends its author, Hayden O\'Neill, a short technical report once a week: a random ID for the site, the plugin, WordPress, PHP and database versions, language, web server type, memory limit, whether it is a multisite network or a test site, and how many posts and media items it has. Your site\'s address, its content and anything about an individual visitor are not sent. Where the plugin can also send feature counts (a few figures about how it is used), that is a separate question, and they are only sent with their own yes. Turning statistics off, or deleting the plugin, asks for what was sent to be erased.', 'honeill-qr-codes')
        . ' <a href="' . esc_url(Honeill_QR_Telemetry::PRIVACY_URL) . '" rel="noreferrer">' . esc_html__('What is sent and why', 'honeill-qr-codes') . '</a></p>';
}

/** The "Get help" section, the same in every HONeill plugin. */
function honeill_qr_help_support($diagnostics_url) {
    return '<p>' . esc_html__('If something isn\'t working and Troubleshooting above doesn\'t cover it:', 'honeill-qr-codes') . '</p><ol>'
        . '<li>' . sprintf(
            /* translators: %s: link to the Diagnostics tab. */
            esc_html__('Open %s and copy the text under "Copy for support". Passwords, keys and IP addresses are already removed from it.', 'honeill-qr-codes'),
            '<a href="' . esc_url($diagnostics_url) . '">' . esc_html__('Diagnostics', 'honeill-qr-codes') . '</a>'
        ) . '</li>'
        . '<li>' . sprintf(
            /* translators: %s: link to the support forum. */
            esc_html__('Post it, with what you expected to happen, on the %s. It\'s free, and the plugin\'s author answers there.', 'honeill-qr-codes'),
            '<a href="https://wordpress.org/support/plugin/honeill-qr-codes/">' . esc_html__('plugin\'s support forum on WordPress.org', 'honeill-qr-codes') . '</a>'
        ) . '</li></ol>'
        . '<p>' . sprintf(
            /* translators: %s: link to GitHub. */
            esc_html__('Found a bug, or want to see how something works? The code and its issue list are on %s. Please report security problems privately, through the Security tab there, not on the forum.', 'honeill-qr-codes'),
            '<a href="https://github.com/haydenoneill/honeill-qr-codes">GitHub</a>'
        ) . '</p>';
}

/** @return array<string,array{title:string,html:string}> */
function honeill_qr_help_sections() {
    $list = admin_url('edit.php?post_type=honeill_qr');
    $sections = array();

    $sections['start'] = array(
        'title' => __('Getting started', 'honeill-qr-codes'),
        'html' => '<p>' . esc_html__('There are two ways to make a code. Use the block for a code that only lives on one page. Save a code when you\'ll print it, reuse it or want to count its scans.', 'honeill-qr-codes') . '</p>'
            . '<h3>' . esc_html__('A code on a page', 'honeill-qr-codes') . '</h3>'
            . honeill_qr_help_steps(array(
                __('Edit the page and add the "QR Code" block.', 'honeill-qr-codes'),
                __('In the block\'s settings, choose what the code opens: a link, this page, Wi-Fi, a contact, an event and so on, then fill in the details.', 'honeill-qr-codes'),
                __('Pick your colours and shape if you want them. The preview is test-scanned as you go, and warns you if the code wouldn\'t scan.', 'honeill-qr-codes'),
                __('Update the page, then point your phone\'s camera at the code to check it.', 'honeill-qr-codes'),
            ))
            . '<h3>' . esc_html__('A code to print, reuse or count', 'honeill-qr-codes') . '</h3>'
            . honeill_qr_help_steps(array(
                __('Go to Tools → HONeill QR Codes and click "Add QR Code". Give it a name you\'ll recognise, such as "Summer menu poster".', 'honeill-qr-codes'),
                __('Under "What the code opens", choose the type and fill in the details.', 'honeill-qr-codes'),
                __('To count scans, tick "Count scans with a short link" in the "Scan tracking" box. Do this before you print: it changes what the code contains.', 'honeill-qr-codes'),
                __('Click Publish. If the code wouldn\'t scan, it\'s kept as a draft and the message tells you what to change.', 'honeill-qr-codes'),
                __('Download it from "Preview and downloads": SVG for a designer or design app, or PNG at the size you\'ll print it.', 'honeill-qr-codes'),
                __('Print one copy and scan it with a phone before you print the rest.', 'honeill-qr-codes'),
            ))
            . '<p>' . sprintf(
                /* translators: %s: link to the list of saved codes. */
                esc_html__('Saved codes are listed on the %s tab. To show one on a page, open the code, copy the shortcode from "Preview and downloads", such as [honeill_qr id="123"], and paste it into a Shortcode block.', 'honeill-qr-codes'),
                '<a href="' . esc_url($list) . '">' . esc_html__('QR codes', 'honeill-qr-codes') . '</a>'
            ) . '</p>',
    );

    $sections['settings'] = array(
        'title' => __('Settings explained', 'honeill-qr-codes'),
        'html' => '<h3>' . esc_html__('On each code', 'honeill-qr-codes') . '</h3>'
            . honeill_qr_help_terms(array(
                __('Code colour and Background colour', 'honeill-qr-codes') => __('The colour of the dots and of the space behind them. Keep the dots much darker than the background: phones struggle with pale or similar colours, and you\'re warned if yours are too close.', 'honeill-qr-codes'),
                __('Fade to a second colour', 'honeill-qr-codes') => __('Blends the dots from the code colour into a second one. Both need to stand out from the background.', 'honeill-qr-codes'),
                __('Dots and Corner squares', 'honeill-qr-codes') => __('The shape of the small dots and of the three large corner markers. This is only about looks. Some scanners, mostly older or web-based ones, only read square shapes, so scan a test print with a few phones before you order many.', 'honeill-qr-codes'),
                __('Margin (in dots)', 'honeill-qr-codes') => __('The empty border around the code, which phones need to find it. Leave it at 4 unless the code sits on a plain background with plenty of space around it.', 'honeill-qr-codes'),
                __('Logo and Logo size', 'honeill-qr-codes') => __('Puts an image from your media library in the middle. A logo covers part of the code, so keep it small; you\'re warned if it\'s too big to scan.', 'honeill-qr-codes'),
                __('Count scans with a short link', 'honeill-qr-codes') => __('The code then opens a short address on your own site, which adds one to the day\'s count and sends people on. It works for links, emails, calls, text messages and map locations. It also lets you change where a printed code goes later.', 'honeill-qr-codes'),
                __('Short link name', 'honeill-qr-codes') => __('The end of the short address, for example "summer-menu". Once a code has been scanned the name is locked, so printed copies keep working. A code in the bin keeps its name too: restore it, or delete it permanently to use the name again.', 'honeill-qr-codes'),
                __('Show on the website', 'honeill-qr-codes') => __('Only for Wi-Fi codes. A saved one holds your password, so it stands on no page until you tick this. From then on anyone who can write for this site can place it, and every visitor can read the password. Printing and downloads work either way.', 'honeill-qr-codes'),
                __('Campaign tracking (UTM) for links', 'honeill-qr-codes') => __('Labels added to the link so your analytics can show which code brought each visitor. Leave them empty to use the site-wide ones from the Settings tab.', 'honeill-qr-codes'),
            ))
            . '<h3>' . esc_html__('On the Settings tab', 'honeill-qr-codes') . '</h3>'
            . honeill_qr_help_terms(array(
                __('Campaign tracking (UTM): Source, Medium and Campaign', 'honeill-qr-codes') => __('The labels added to every saved code\'s web link unless the code has its own. Source is usually your site or business name, Medium is "qr", and Campaign is whatever you\'re promoting. Change them if your analytics already uses different names.', 'honeill-qr-codes'),
                __('Google Analytics: Scan event', 'honeill-qr-codes') => __('When a counted code brings someone to this site, adds a "qr_scan" event for Google Tag Manager or Google Analytics to pick up. Turn it on only if you use one of those. It uses no cookies of its own and waits for the visitor\'s consent when your consent plugin supports the WP Consent API.', 'honeill-qr-codes'),
                __('Usage statistics', 'honeill-qr-codes') => __('Whether this site sends the plugin\'s author basic technical details once a week. Off unless you turn it on. See Privacy and your data below.', 'honeill-qr-codes'),
            ))
            . '<h3>' . esc_html__('On the Diagnostics tab', 'honeill-qr-codes') . '</h3>'
            . honeill_qr_help_terms(array(
                __('Repair short links', 'honeill-qr-codes') => __('Rebuilds the site\'s address rules so /qr/ links work. Safe to click at any time.', 'honeill-qr-codes'),
                __('What to record', 'honeill-qr-codes') => __('How much the plugin writes to its log. "Errors and warnings" is right for everyday use. Choose "Everything" while you look into a problem; it switches itself off after 24 hours.', 'honeill-qr-codes'),
            )),
    );

    $sections['troubleshooting'] = array(
        'title' => __('Troubleshooting', 'honeill-qr-codes'),
        'html' => honeill_qr_help_terms(array(
            __('A short link (/qr/…) says "page not found"', 'honeill-qr-codes') => __('Go to Diagnostics and click "Repair short links". If that doesn\'t fix it, open Tools → Site Health: it says if a page or another plugin already uses the /qr/ address, or if a page cache is answering before WordPress does. The code must also be published and have scan counting on.', 'honeill-qr-codes'),
            __('"The QR code was saved as a draft, because…"', 'honeill-qr-codes') => __('The code failed its test scan, so it wasn\'t published. The message lists why. Most often the colours are too close (make the dots darker or the background lighter) or the logo is too big (reduce "Logo size").', 'honeill-qr-codes'),
            __('"Your changes weren\'t saved, so the code keeps working exactly as before"', 'honeill-qr-codes') => __('You changed a published code in a way that would stop it scanning. Nothing was changed, so printed copies are safe. Fix what the message lists and save again.', 'honeill-qr-codes'),
            __('A printed code won\'t scan', 'honeill-qr-codes') => __('It\'s usually too small, too pale, or has no clear space around it. Print it larger, keep the margin, and avoid glossy or curved surfaces. Codes holding a lot (a contact card, a long link) need more room: turning on scan counting makes them much simpler, because they then only hold your short link.', 'honeill-qr-codes'),
            __('There\'s no PNG download, or no "test scan"', 'honeill-qr-codes') => __('Both need the GD image library on your server. Ask your host to enable the PHP "gd" extension. SVG downloads work without it.', 'honeill-qr-codes'),
            __('"HONeill QR Codes needs the PHP mbstring extension"', 'honeill-qr-codes') => __('Your server is missing a standard part of PHP. Ask your host to enable "mbstring"; the plugin starts working as soon as it\'s there.', 'honeill-qr-codes'),
            __('The scan count looks too low or too high', 'honeill-qr-codes') => __('Counts are a guide. Link previews in WhatsApp, Slack, Facebook and similar apps, and search engines, are not counted. Someone scanning twice counts twice. If the count stays at zero, check for a page cache serving /qr/ addresses (Site Health warns about this).', 'honeill-qr-codes'),
            __('Site Health says that scans can\'t be counted', 'honeill-qr-codes') => __('The site\'s database user isn\'t allowed to create tables. Ask your host to allow it: counting then starts within an hour. Every code opens as usual meanwhile.', 'honeill-qr-codes'),
            __('A code on a page has no logo', 'honeill-qr-codes') => __('Visitors only see a logo if everyone may see the image. One that was uploaded to a draft or private page isn\'t open to everyone yet, though you see it yourself: publish that page, or upload the image again under Media and choose that copy.', 'honeill-qr-codes'),
            __('A Wi-Fi code doesn\'t appear on the page', 'honeill-qr-codes') => __('Open the code under Tools → HONeill QR Codes and tick "Show on the website". It\'s off to begin with, because every visitor can then read the password.', 'honeill-qr-codes'),
            __('The site is moving to another address', 'honeill-qr-codes') => __('Printed codes keep the old address. Codes with scan counting work for as long as the old address sends people on to the new one, so keep the old domain and its redirects. Choosing "Plain" under Settings → Permalinks also stops codes that were printed with a /qr/ address.', 'honeill-qr-codes'),
            __('The Google Analytics event isn\'t arriving', 'honeill-qr-codes') => __('The event is only added on your own site, for codes with scan counting on that keep the Medium from the Settings tab, and only after the visitor allows statistics if you use a consent plugin. Your tag manager also needs a trigger for the custom event "qr_scan". If a link has its own utm_content, keep it to 64 letters, numbers, spaces, full stops, hyphens or underscores.', 'honeill-qr-codes'),
        )),
    );

    $sections['privacy'] = array(
        'title' => __('Privacy and your data', 'honeill-qr-codes'),
        'html' => '<p>' . esc_html__('Codes are made on your own server. Nothing you put in a code is sent to another service, and codes without scan counting keep working even if the plugin is removed.', 'honeill-qr-codes') . '</p>'
            . '<p>' . esc_html__('Anyone who can write posts or pages on this site can show a published code, and see what it holds, so keep a code as a draft if its contents aren\'t for everyone. Wi-Fi codes are stricter: they stay off the website until "Show on the website" is ticked on the code.', 'honeill-qr-codes') . '</p>'
            . '<p>' . esc_html__('A code can hold somebody\'s name, phone number, email or postal address. WordPress\'s tools for exporting and erasing personal data don\'t look inside codes. If somebody asks for their details, or asks you to delete them, look through your saved codes and your pages by hand.', 'honeill-qr-codes') . '</p>'
            . '<p>' . esc_html__('Scan counting stores one number per code per day in your site\'s database. It stores nothing about the person scanning: no IP address, no browser details and no cookie. Suggested wording for your privacy policy is under Settings → Privacy → Policy Guide.', 'honeill-qr-codes') . '</p>'
            . honeill_qr_help_statistics()
            . '<p>' . esc_html__('Deleting the plugin removes its codes, scan counts, settings and log from this site. Printed codes that count scans stop working as soon as the plugin is switched off or deleted, wherever they point. If copies are still in use, keep the plugin, or first redirect each /qr/ address with another plugin or your host. Export your scans before you delete it.', 'honeill-qr-codes') . '</p>',
    );

    $sections['developers'] = array(
        'title' => __('For developers', 'honeill-qr-codes'),
        'html' => '<h3>' . esc_html__('In a theme or plugin', 'honeill-qr-codes') . '</h3>'
            . '<p>' . esc_html__('honeill_qr_svg() returns an inline SVG, or an empty string (with the reason in the log) if the code can\'t be made. A string is treated as text; an array names a type and its fields.', 'honeill-qr-codes') . '</p>'
            . honeill_qr_help_code("if ( function_exists( 'honeill_qr_svg' ) ) {\n    echo honeill_qr_svg(\n        array( 'type' => 'url', 'url' => 'https://example.com/menu' ),\n        array( 'fg' => '#1d2327', 'shape' => 'rounded', 'label' => 'Our menu' )\n    );\n}")
            . '<p>' . esc_html__('Style arguments: fg, bg, gradient, shape (square, rounded, dots), eye (square, rounded), quiet, logo (attachment ID), logo_size, and label for the accessible name.', 'honeill-qr-codes') . '</p>'
            . '<h3>' . esc_html__('Shortcode', 'honeill-qr-codes') . '</h3>'
            . honeill_qr_help_code("[honeill_qr type=\"url\" url=\"https://example.com\" caption=\"1\" size=\"200\"]\n[honeill_qr type=\"wifi\" ssid=\"Cafe Guest\" password=\"…\" security=\"WPA\"]\n[honeill_qr id=\"123\"]")
            . '<p>' . esc_html__('Any content field can be an attribute; id shows a saved code.', 'honeill-qr-codes') . '</p>'
            . '<h3>' . esc_html__('Hooks', 'honeill-qr-codes') . '</h3>'
            . honeill_qr_help_terms(array(
                'honeill_qr_payload' => __('Filter: the text a code holds, before it is drawn. Arguments: payload, type, fields.', 'honeill-qr-codes'),
                'honeill_qr_destination' => __('Filter: where a short link sends people. Arguments: destination, the saved code.', 'honeill-qr-codes'),
                'honeill_qr_count_scan' => __('Filter: return false to send someone on without counting the scan. Arguments: whether to count, code ID.', 'honeill-qr-codes'),
                'honeill_qr_scanned' => __('Action: runs after a scan is counted (not for link previews and crawlers). Arguments: code ID, short link name.', 'honeill-qr-codes'),
                'honeill_qr_log_days, honeill_qr_log_max_rows' => __('Filters: how long log entries are kept (30 days) and how many (1,000).', 'honeill-qr-codes'),
            ), true)
            . '<h3>WP-CLI</h3>'
            . honeill_qr_help_code("wp honeill-qr generate https://example.com --format=png --size=10 --output=menu.png\nwp honeill-qr stats\nwp honeill-qr stats summer-menu --days=90\nwp honeill-qr diagnostics\nwp honeill-qr diagnostics clear")
            . '<h3>' . esc_html__('Google Analytics event', 'honeill-qr-codes') . '</h3>'
            . honeill_qr_help_code("dataLayer.push( { event: 'qr_scan', qr_code: '<short link name>' } );")
            . '<p>' . sprintf(
                /* translators: %s: link to the developer documentation. */
                esc_html__('The full reference, including the block\'s REST routes and how the plugin is put together, is in the %s.', 'honeill-qr-codes'),
                '<a href="https://github.com/haydenoneill/honeill-qr-codes#readme">' . esc_html__('developer documentation on GitHub', 'honeill-qr-codes') . '</a>'
            ) . '</p>'
            . '<p>' . esc_html__('QR Code is a registered trademark of DENSO WAVE INCORPORATED.', 'honeill-qr-codes') . '</p>',
    );

    $sections['support'] = array(
        'title' => __('Get help', 'honeill-qr-codes'),
        'html' => honeill_qr_help_support(add_query_arg('tab', 'diagnostics', honeill_qr_settings_url())),
    );

    return $sections;
}
