# HONeill QR Codes

QR codes made on the site's own server: a block and shortcode for links, text, Wi-Fi, contacts, events and more, styled to match the brand, checked so they scan, with optional scan counts on the site's own `/qr/<slug>` short links.

[![WordPress.org](https://img.shields.io/wordpress/plugin/v/honeill-qr-codes?label=WordPress.org)](https://wordpress.org/plugins/honeill-qr-codes/)
![Requires WordPress 6.5+](https://img.shields.io/badge/WordPress-6.5%2B-21759b)
![Requires PHP 8.2+](https://img.shields.io/badge/PHP-8.2%2B-777bb4)
![License GPLv2+](https://img.shields.io/badge/license-GPLv2%2B-blue)

**Install it from WordPress.org:** <https://wordpress.org/plugins/honeill-qr-codes/>

This file is for developers. Site owners: the WordPress.org description and FAQs are in [`readme.txt`](readme.txt), and the plugin has a **Help** tab under **Tools → HONeill QR Codes**. How the plugin is put together is in [`docs/architecture.md`](docs/architecture.md), with its requirements and decisions beside it in [`docs/`](docs/).

## What it does

- **Codes** for links, pages, text, email, phone, SMS, Wi-Fi, contacts, events and map locations, from a block, a shortcode or **Tools → HONeill QR Codes**, styled with your colours, shape and logo (chosen from the media library).
- **Test-scanned** while you edit: anything that wouldn't scan, or wouldn't be readable at the chosen size, is flagged before you print.
- **Scan counts** (optional) through the site's own short links, `/qr/<slug>` (or `?honeill_qr=<slug>` on plain permalinks). Link previewers and crawlers are sent on but not counted, and counts are kept per day with no visitor data.
- **Printed codes keep working.** A published code is never unpublished by an edit: a change that would break it isn't saved. Once a code has been scanned, its short link and scan counting can't be switched off: only binning or unpublishing the code stops it. A code in the bin keeps its short link name, and comes back from it as it was.
- **Locked down:** only people who can publish codes can make short links (others' codes wait for review), redirects only go to checked http(s) addresses, a saved Wi-Fi code stays off the website until "Show on the website" is ticked on it, a logo on a page only shows if the image is public or the person looking may see it, and the Dashboard box and the CSV export only hold codes the viewer can edit.
- Event times use the site's time zone, rendered codes and logos are cached, and short links work on multisite sites that never opened the dashboard.

## Using it

Site owners use the **QR Code** block or **Tools → HONeill QR Codes**. From code (the full list is under Public API):

```php
if ( function_exists( 'honeill_qr_svg' ) ) {
    echo honeill_qr_svg(
        array( 'type' => 'url', 'url' => 'https://example.com/menu' ),
        array( 'fg' => '#1d2327', 'shape' => 'rounded', 'label' => 'Our menu' )
    );
}
```

```
[honeill_qr type="url" url="https://example.com" caption="1" size="200"]
[honeill_qr id="123"]

wp honeill-qr generate https://example.com --format=png --size=10 --output=menu.png
wp honeill-qr stats
```

## Public API

These names are a contract: they aren't renamed or removed in a minor release, and `tests/run.php` checks them.

| Kind | Name | Notes |
|---|---|---|
| Function | `honeill_qr_svg( string\|array $data, array $args = array() ): string` | A string is raw text; an array is `array( 'type' => 'url', 'url' => '…' )`. Style keys: `fg`, `bg`, `gradient`, `shape` (`square`, `rounded`, `dots`), `eye` (`square`, `rounded`), `quiet`, `logo` (attachment ID), `logo_size`; `label` sets the accessible name. Returns `''` and logs the reason if the code can't be made. |
| Shortcode | `[honeill_qr]` | `type`, any content field as an attribute, `caption`, `size`, `label`, `show_password`, the style keys, `utm_source` / `utm_medium` / `utm_campaign` / `utm_content`, or `id` for a saved code (a Wi-Fi code only with "Show on the website" ticked). |
| Block | `honeill-qr-codes/qr-code` | Server-rendered; the same options as the shortcode. |
| Filter | `honeill_qr_payload` | `( string $payload, string $type, array $fields )`: the text a code holds. |
| Filter | `honeill_qr_destination` | `( string $destination, array $code )`: where a short link sends people. |
| Filter | `honeill_qr_count_scan` | `( bool $count, int $code_id )`: return false to redirect without counting. |
| Filter | `honeill_qr_log_days`, `honeill_qr_log_max_rows` | Log retention: 30 days, 1,000 rows. |
| Filter | `honeill_qr_telemetry_metrics` | `( array $metrics )`: the feature counts sent with usage statistics, when shared. |
| Action | `honeill_qr_scanned` | `( int $code_id, string $slug )`: after a scan is counted, before the redirect. |
| Post type | `honeill_qr` | Private; meta keys start `_honeill_qr_`. |
| Query var / rewrite | `honeill_qr`, `/qr/<slug>` | The short link. |
| REST | `honeill-qr-codes/v1` | `POST /preview`, `POST /download`, `POST /codes`, `GET /codes/<id>` for the block editor (logged-in users who can edit posts; a saved code needs permission to edit it), and `GET /health` for the Site Health test. |
| WP-CLI | `wp honeill-qr generate\|stats\|diagnostics` | See `wp help honeill-qr`. |
| dataLayer | `{ event: 'qr_scan', qr_code: '<slug>' }` | Only when the Google Analytics setting is on, on the landing page, after statistics consent if a WP Consent API plugin is active, and when the address's `utm_content` reads like a name (1 to 64 letters, numbers, spaces and `. _ ~ -`). |

## Naming and layout

Every HONeill plugin follows the same standard (workspace `docs/wordpress-plugin-standard.md` §8):

- **One prefix:** `honeill_qr_` for functions, options, transients, cron hooks, hooks, nonce and admin-post actions and tables; `Honeill_QR_` / `HONEILL_QR_` for classes and constants; `honeill-qr-` for CSS classes, HTML ids and script and style handles; `honeillQr…` for JavaScript globals. Names that are URLs or stored content keep the slug or their existing form: the folder and main file, the text domain, the admin page slug (`honeill-qr-codes`), the REST namespace, the block name, the shortcode, the post type and the WP-CLI command.
- **Layout:** a short main file, then one file per area in `includes/`; admin CSS and JS in `assets/`; the block in `blocks/qr-code/`. `includes/logger.php`, `includes/telemetry.php`, `includes/uninstall.php` and `includes/upgrade.php` are shared across the HONeill plugins and differ only in the prefix (and, for the upgrade, its list of names). `includes/help.php` shares its renderer; its sections are this plugin's own.
- **Stored names** from before the short prefix (`honeill_qr_codes_…`) are moved once per site by `includes/upgrade.php`, and `uninstall.php` removes both.

The file-by-file map is in [`docs/architecture.md`](docs/architecture.md).

## Diagnostics

Tools → HONeill QR Codes → **Diagnostics**, from the shared HONeill logger (`includes/logger.php`, table `{prefix}honeill_qr_log`): codes that failed their scan check, renderer errors, logo problems, unknown short links (the name only), redirect clashes and download errors. Errors and warnings by default; debug switches itself off after 24 hours, and entries are kept for 30 days (at most 1,000). It never records what a Wi-Fi code holds, an IP address or a user agent. Site Health checks that short links work.

## Privacy

Scan counts are kept per code per day: no IP address, user agent, cookie or other identifier is stored, and link previewers and crawlers aren't counted. Codes are made on the site's own server, so no QR service sees them. With the Google Analytics setting on, the landing page pushes a `qr_scan` event to the site's own dataLayer: once the visitor allows statistics if a WP Consent API plugin is active, otherwise straight away. Suggested privacy policy text is added for the site owner. The only outside connection is the opt-in usage statistics below.

## Usage statistics (opt-in)

Off by default, and nothing is sent until an administrator says yes. Then, once a week, the plugin sends its author a short technical report: the plugin version, a random ID for the site, WordPress/PHP/database versions, language, whether it's a multisite or a test site, post and media counts, the web server's name (without its version) and the PHP memory limit. Neither the report nor the request's headers say which site it is. Counts of what the plugin itself has done are a separate question with their own yes, and never include content. When a version adds to those counts, a site that already agreed is asked again, with the addition named, and sends it only after a yes. Opting out asks for what was sent to be erased, retrying for up to a day; deleting the plugin asks once. Anything left is deleted after 12 months without a report. Full details: the External services section of `readme.txt`, the [privacy policy](https://plugin-telemetry.haydenoneill.co.uk/privacy?utm_source=honeill-qr-codes&utm_medium=github&utm_campaign=usage-statistics) and [terms](https://plugin-telemetry.haydenoneill.co.uk/terms?utm_source=honeill-qr-codes&utm_medium=github&utm_campaign=usage-statistics). The code is in `includes/telemetry.php`.

## Development

The QR library ([chillerlan/php-qrcode](https://github.com/chillerlan/php-qrcode) 6) is bundled and prefixed under `Honeill\QrCodes\Vendor` with [Strauss](https://github.com/BrianHenryIE/strauss), so it can't clash with another plugin that bundles a different version ([ADR 0001](docs/decisions/0001-qr-library-and-bundling.md)). `vendor-prefixed/` is committed and ships; `vendor/`, `composer.json` and `composer.lock` are dev-time only.

```bash
composer install     # dev dependencies, including Strauss
composer prefix      # rebuild vendor-prefixed/ after changing composer.lock
tests/check.sh       # every check, before every push
```

`tests/check.sh` runs every check CI runs except WordPress's Plugin Check, in one command, and stops at the first that fails:

- PHP syntax, and the logic, upgrade and Public API checks that don't need WordPress (`php tests/run.php`), with the checks of the block's scripts when Node is installed.
- PHPCompatibility from PHP 8.2 up, WordPress's security, database, translation and API checks (`.phpcs.xml.dist`) and PHPStan (`phpstan.neon.dist`), with the tools pinned in `tests/tools`.
- Guards on what this repository holds and what the plugin ships: the package has to be exactly the files in `tests/ships.txt`, and the version the same everywhere (`tests/guards.sh`).
- Browser tests of the plugin as it ships, on a real WordPress (`tests/e2e`): activation, the main journeys, accessibility and keyboard use of every screen, also in a window 320 pixels wide, who may do what, and a clean uninstall.

`tests/check.sh --quick` leaves the browser tests out, and `tests/check.sh --help` lists the checks. It needs Git, PHP 8.2 or newer and Composer; the browser tests also need Node 22.12 or newer with pnpm, and a MySQL or MariaDB server that is running. They look for it at `127.0.0.1:3306` and sign in as `root` with no password unless `WP_DB_HOST`, `WP_DB_USER` and `WP_DB_PASSWORD` say otherwise, build a throwaway WordPress in `~/.cache/honeill-e2e`, and use a database of their own. The first run installs the pinned tools into `tests/tools/vendor` and `tests/e2e/node_modules`. None of this ships.

CI runs the same checks, on PHP 8.2 and 8.4 where that matters. It adds WordPress Plugin Check on the packaged build, and fails if `vendor-prefixed/` doesn't match what `composer prefix` produces from `composer.lock`. The release workflow runs all of it before it deploys.

## Security

Please report a vulnerability privately: see [SECURITY.md](SECURITY.md).

## Licence

GPLv2 or later. The bundled library is MIT / Apache-2.0; its licences are in `vendor-prefixed/chillerlan/`.

You're free to change it and pass it on. If you publish a changed copy, please give it a name of its own, and take out the usage statistics (`includes/telemetry.php`) or point them at a service and a privacy policy of your own: as they are, they come to me.

QR Code is a registered trademark of DENSO WAVE INCORPORATED.
