=== Honeill QR Codes ===
Contributors: honeill
Tags: qr code, qr, qr code generator, wifi qr code, vcard
Requires at least: 6.5
Tested up to: 7.2
Requires PHP: 8.2
Stable tag: 0.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

QR codes made on your own site: links, text, Wi-Fi, contacts and events, styled to match your brand, checked so they scan.

== Description ==

Make QR codes for posters, menus, business cards and events without an online generator. Codes are made on your own server, so nothing you put in them is sent to anyone else.

This version is in development.

== External services ==

The QR codes themselves are made on your server: no QR service is contacted.

Optional usage statistics:

* **Service:** Honeill plugin usage statistics (`https://plugin-telemetry.haydenoneill.co.uk/api/v1/report` and `/api/v1/forget`), run by the plugin's author.
* **Only if you opt in.** Nothing is sent until an administrator clicks "Allow" on the one-time notice on this plugin's own settings screen, or turns it on there. It is off by default and can be turned off at any time.
* **When it connects:** once shortly after you opt in, then once a week. When you opt out or delete the plugin, it asks for your site's data to be erased.
* **What is sent:** the plugin name and version, a random ID created for your site, your site address, WordPress/PHP/database versions, site language, whether it is a multisite, the number of users, published posts, published pages and media items, the web server software, the active theme's name and the PHP memory limit. No personal data or content is sent.
* **Privacy and terms:** https://plugin-telemetry.haydenoneill.co.uk/privacy

== Bundled libraries ==

* chillerlan/php-qrcode 6 (MIT / Apache-2.0), with its dependency chillerlan/php-settings-container, prefixed under `Honeill\QrCodes\Vendor` so it can't clash with other plugins. Licences are kept in `vendor-prefixed/`.

== Changelog ==

= 0.1.0 =
* First release.
