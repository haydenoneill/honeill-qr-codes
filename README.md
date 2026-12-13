# Honeill QR Codes

QR codes made on the site's own server: a block and shortcode for links, text, Wi-Fi, contacts, events and more, styled to match the brand, checked so they scan, with optional scan counts on the site's own `/qr/<slug>` short links.

[![WordPress.org](https://img.shields.io/wordpress/plugin/v/honeill-qr-codes?label=WordPress.org)](https://wordpress.org/plugins/honeill-qr-codes/)
![Requires WordPress 6.5+](https://img.shields.io/badge/WordPress-6.5%2B-21759b)
![Requires PHP 8.2+](https://img.shields.io/badge/PHP-8.2%2B-777bb4)
![License GPLv2+](https://img.shields.io/badge/license-GPLv2%2B-blue)

**Install it from WordPress.org:** <https://wordpress.org/plugins/honeill-qr-codes/>

Requirements, architecture and decisions are in [`docs/`](docs/); the WordPress.org description and FAQs are in [`readme.txt`](readme.txt).

## What it does

- **Codes** for links, pages, text, email, phone, SMS, Wi-Fi, contacts, events and map locations, from a block, a shortcode or **Tools → Honeill QR Codes**, styled with your colours, shape and logo (chosen from the media library).
- **Test-scanned** while you edit: anything that wouldn't scan, or wouldn't be readable at the chosen size, is flagged before you print.
- **Scan counts** (optional) through the site's own short links, `/qr/<slug>` (or `?honeill_qr=<slug>` on plain permalinks). Link previewers and crawlers are sent on but not counted, and counts are kept per day with no visitor data.
- **Printed codes keep working.** A published code is never unpublished by an edit: a change that would break it isn't saved. Once a code has been scanned, its short link and scan counting can't be switched off.
- **Locked down:** only people who can publish codes can make short links (others' codes wait for review), redirects only go to checked http(s) addresses, a Wi-Fi code only shows in content written by someone who can edit that code, and scan reports only list codes the viewer can edit.
- Event times use the site's time zone, rendered codes and logos are cached, and short links work on multisite sites that never opened the dashboard.

## Usage statistics (opt-in)

Off by default, and nothing is sent until an administrator says yes. Then, once a week, the plugin sends its author basic site information: the plugin version, a random ID for the site, the site address, WordPress/PHP/database versions, language, whether it's a multisite, user/post/page/media counts, the web server's name (without its version), the theme name and the PHP memory limit. The site address can identify a person or business, so it's treated as personal data. Counts of what the plugin itself has done are a separate question with their own yes, and never include content. Opting out or deleting the plugin asks for the site's data to be erased, retrying for up to a day; anything left is deleted after 12 months without a report. Full details: the External services section of `readme.txt` and <https://plugin-telemetry.haydenoneill.co.uk/privacy>. The code is in `includes/telemetry.php`.

## Development

The QR library ([chillerlan/php-qrcode](https://github.com/chillerlan/php-qrcode) 6) is bundled and prefixed under `Honeill\QrCodes\Vendor` with [Strauss](https://github.com/BrianHenryIE/strauss), so it can't clash with another plugin that bundles a different version ([ADR 0001](docs/decisions/0001-qr-library-and-bundling.md)). `vendor-prefixed/` is committed and ships; `vendor/`, `composer.json` and `composer.lock` are dev-time only.

```bash
composer install     # dev dependencies, including Strauss
composer prefix      # rebuild vendor-prefixed/ after changing composer.lock
php tests/run.php    # logic and Public API checks, no WordPress needed
```

CI fails if `vendor-prefixed/` doesn't match what `composer prefix` produces from `composer.lock`.

## Licence

GPLv2 or later. The bundled library is MIT / Apache-2.0; its licences are in `vendor-prefixed/chillerlan/`.
