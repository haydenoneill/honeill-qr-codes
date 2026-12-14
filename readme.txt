=== Honeill QR Codes ===
Contributors: honeill
Tags: qr code, qr code generator, wifi qr code, vcard, scan tracking
Requires at least: 6.5
Tested up to: 7.2
Requires PHP: 8.2
Stable tag: 0.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

QR codes made on your own site: links, Wi-Fi, contacts, events and more, styled to match your brand, checked so they scan, with optional scan counts.

== Description ==

Make QR codes for posters, menus, business cards, table talkers and events without an online generator. Codes are made on your own server, so nothing you put in them is sent to anyone else, and they never stop working because a subscription ends.

**What a code can open**

* A link, or the page it's on
* Text
* A Wi-Fi network (people join without typing the password)
* A contact card
* An email, a phone call or a text message, ready to send
* A map location, opening in Google Maps or Apple Maps on iPhone and Android
* A calendar event

**Make them look like yours**

* Your own colours, or a fade between two
* Square, rounded or circle dots, and square or rounded corners
* Your logo in the middle
* Download as SVG for design tools, or as PNG at 2, 5 or 10 cm at print quality (300 dpi)

**Checked before you print**

Every code is test-scanned as you edit it (when the server has the GD image library, which almost all do). You're warned straight away if the colours are too close, the logo is too big, or the code would be too dense at the size you're printing, so a poster never goes out with a code that won't scan.

**Count your scans (optional)**

Save a code under **Tools → Honeill QR Codes** and turn on scan counting. The code then opens a short link on your own site, like `example.com/qr/summer-menu`, which counts the scan and sends people on. You can:

* see scans per day for each code, with totals on your dashboard, and export them as CSV
* change where a printed code sends people, without reprinting it
* add UTM campaign tags to links automatically, so your analytics shows which poster brought each visitor
* send a `qr_scan` event to Google Analytics through your tag manager, honouring visitors' choices when a WP Consent API consent plugin is active

Counting stores one number per code per day: no IP addresses, cookies or anything else about the person scanning.

**Use it anywhere**

* The **QR Code** block in the editor, with a live preview
* The `[honeill_qr]` shortcode
* `honeill_qr_codes_svg()` in your theme
* `wp honeill-qr` commands for WP-CLI

**Accessible**

Every code has a text description for screen readers, and can show what it contains underneath (a link people can click, for example), so the code is never the only way to reach the content. A Wi-Fi password is only shown if you choose to.

**For developers**

* `honeill_qr_codes_svg( $data, $args )`: a string is treated as text; an array is `array( 'type' => 'url', 'url' => 'https://…' )`. Style arguments: `fg`, `bg`, `gradient`, `shape` (square, rounded, dots), `eye` (square, rounded), `quiet`, `logo` (attachment ID), `logo_size`, and `label` for the accessible name. Returns an empty string, and logs the reason, if the code can't be made.
* Shortcode: `[honeill_qr type="url" url="https://example.com" caption="1" size="200"]`, any content field as an attribute (for example `ssid` and `password` for Wi-Fi, or `lat`, `lng`, `label` and `app="google|apple|geo"` for a map), or `[honeill_qr id="123"]` for a saved code.
* Filters: `honeill_qr_codes_payload`, `honeill_qr_codes_destination`, and `honeill_qr_codes_count_scan` (return false to skip counting). Action: `honeill_qr_codes_scanned` (code ID, short link name).
* WP-CLI: `wp honeill-qr generate <data> [--format=svg|png] [--size=<cm>] [--output=<file>]`, `wp honeill-qr stats [<id|name>]`, `wp honeill-qr diagnostics [clear]`.

== External services ==

The QR codes are made on your own server: no QR code service is contacted, and nothing you put in a code leaves your site.

If you turn on the Google Analytics scan event, the plugin only adds the event to your page's data layer. Your own Google Tag Manager or Google Analytics setup decides whether and where it's sent, under your cookie consent settings.

Optional usage statistics:

* **Service:** Honeill plugin usage statistics (`https://plugin-telemetry.haydenoneill.co.uk/api/v1/report` and `/api/v1/forget`), run by the plugin's author.
* **Only if you opt in.** Nothing is sent until an administrator clicks "Allow" on the one-time notice on this plugin's own settings screen, or turns it on there. It is off by default and can be turned off at any time.
* **When it connects:** once shortly after you opt in, then once a week. When you opt out or delete the plugin, it asks for your site's data to be erased, and keeps asking for up to a day if the request fails; anything not erased that way is deleted automatically after 12 months without a report.
* **What is sent:** the plugin name and version, a random ID created for your site, your site address, WordPress/PHP/database versions, site language, whether it is a multisite, the number of users, published posts, published pages and media items, the web server type (for example Apache or nginx, without its version), the active theme's name and the PHP memory limit. Your site address can identify you or your business, so it is treated as personal data; no content, passwords or anything about your visitors is sent.
* **Privacy and terms:** https://plugin-telemetry.haydenoneill.co.uk/privacy

== Installation ==

1. Install and activate the plugin.
2. Add the **QR Code** block to a page and choose what it opens, or go to **Tools → Honeill QR Codes** to save a code you'll reuse or want to count scans for.
3. Optional: set your campaign (UTM) defaults and the Google Analytics event on the **Settings** tab of **Tools → Honeill QR Codes**.

The plugin needs PHP 8.2 or later with the mbstring extension. PNG downloads and the test scan also need the GD extension, which almost every host has.

== Frequently Asked Questions ==

= Will my codes keep working if I delete the plugin? =

Codes that open something directly (a link without scan counting, Wi-Fi, a contact and so on) keep working forever: everything is inside the code. Codes with scan counting open a short link on your site, so they stop working if you delete the plugin. Before deleting it, export your scans as CSV, and point any important printed codes somewhere else.

= Can I change where a printed code goes? =

Yes, if it counts scans: edit the code under Tools → Honeill QR Codes and change its link. The printed code opens your short link, which sends people wherever the code now points. The short link name itself is locked once the code has been scanned, so printed codes never break.

= Why won't it let me save my code? =

Because it might not scan. The message says why: usually colours that are too close together, or a logo that's too big. A new code that fails the test scan is kept as a draft until it's fixed. If a published code is changed in a way that would stop it scanning, the change isn't saved, so printed copies keep working.

= How small can I print a code? =

It depends on how much is in it. A short link prints well from about 2 cm wide; a long link, a contact card or Wi-Fi details need more room. Choose the size when you download, and you're warned if it would be too small to scan reliably. Using scan counting also makes codes smaller, because they only contain your short link.

= Are scans counted from link previews? =

No. When a link is shared in WhatsApp, Slack, Facebook and similar apps, their previews follow it too; those, and search engine crawlers, are sent on but not counted.

= How exact are the scan counts? =

They're a good guide, not an exact count. Someone scanning the same code twice counts twice, and an app that checks links without being on the plugin's list of known previewers can add one. For visits, your Google Analytics sessions from the code's UTM tags are the better measure.

= Does scan counting use cookies or track people? =

No. Each scan adds one to that code's count for the day. Nothing about the person is stored: no IP address, browser details or cookie. The Google Analytics event is only added if you turn it on. When a consent plugin that supports the WP Consent API is active, it waits for the visitor to allow statistics; otherwise your tag manager's own consent setup decides.

= The short links say "page not found". =

Go to Tools → Honeill QR Codes → Diagnostics and click "Repair short links". If they still don't work, check Tools → Site Health: it warns if a page or another plugin uses /qr/, or if a page cache is in the way.

= Where can I see what went wrong? =

Tools → Honeill QR Codes → Diagnostics. It records problems by default, and you can record more detail for 24 hours while looking into one. "Copy for support" gives you a plain-text version with secrets removed. Wi-Fi passwords, IP addresses and browser details are never recorded.

== Bundled libraries ==

* chillerlan/php-qrcode 6 (MIT / Apache-2.0), with its dependency chillerlan/php-settings-container, prefixed under `Honeill\QrCodes\Vendor` so it can't clash with other plugins. Licences are kept in `vendor-prefixed/`.

== Changelog ==

= 0.1.0 =
* First release: the QR Code block, shortcode and PHP function; ten content types; colours, shapes and logos; SVG and print-quality PNG downloads; a test scan before you print; saved codes with optional scan counting through short links, UTM tags, a Google Analytics event, reports and CSV export; WP-CLI commands; Site Health checks.
