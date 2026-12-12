# Honeill QR Codes

QR codes made on the site's own server: a block and shortcode for links, text, Wi-Fi, contacts, events and more, styled to match the brand, checked so they scan, with optional scan counts on the site's own `/qr/<slug>` short links.

![Requires WordPress 6.5+](https://img.shields.io/badge/WordPress-6.5%2B-21759b)
![Requires PHP 8.2+](https://img.shields.io/badge/PHP-8.2%2B-777bb4)
![License GPLv2+](https://img.shields.io/badge/license-GPLv2%2B-blue)

Requirements, architecture and decisions are in [`docs/`](docs/); the WordPress.org description and FAQs are in [`readme.txt`](readme.txt).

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
