# Honeill QR Codes

QR codes made on the site's own server, with optional scan counts through `/qr/<slug>` short links. One of the Honeill plugins, all built to the same standard (workspace `docs/wordpress-plugin-standard.md`; naming, layout and help are §8 and ADR 0013).

- Read first: `README.md` (Public API, never renamed or removed in a minor release), `readme.txt`, `docs/requirements.md`, `docs/architecture.md` and the ADRs in `docs/decisions/`.
- Documents: `README.md`, `readme.txt`, the Help tab, `docs/architecture.md` and this file keep the layout every Honeill plugin uses (standard §8.3 to §8.5). Update them in the same change as the code they describe.
- Names: `honeill_qr_` for every code name (functions, options, hooks, nonce and admin-post actions, cron, tables), `Honeill_QR_` / `HONEILL_QR_` for classes and constants, `honeill-qr-` for CSS, HTML ids and handles. The slug `honeill-qr-codes` stays for the text domain, admin page, REST namespace and block name; the post type, shortcode and query var are `honeill_qr`; WP-CLI is `wp honeill-qr`.
- Layout: a short main file, one area per file in `includes/`, admin CSS and JS in `assets/`, the block in `blocks/qr-code/`. No inline CSS or JS beyond small data, and no file over about 800 lines.
- Shared files: `includes/logger.php`, `includes/telemetry.php`, `includes/upgrade.php`, `tests/upgrade.php`, `tests/telemetry.php` and the renderer at the top of `includes/help.php` are the same in every Honeill plugin apart from the prefix. Change them in all five together, never here alone.
- Admin forms: capability check, `check_admin_referer()`, sanitise, act, notice, `wp_safe_redirect()`, exit. Print nonces with `honeill_qr_nonce_field()` and give submit buttons `array( 'id' => '' )` (or a unique id), so ids never repeat on a screen.
- Help: anything a site owner could get stuck on gets an entry in `includes/help.php` (Settings explained or Troubleshooting), and error messages link there with `honeill_qr_help_url()`. Code samples and WP-CLI live on the Help tab only.
- Stored names: add an option, cron hook, table or user meta key to `uninstall.php` when you add it. Renaming one needs an entry in `honeill_qr_renamed()` in `includes/upgrade.php`.
- The QR library is bundled under `Honeill\QrCodes\Vendor` (ADR 0001). After changing `composer.lock`, run `composer prefix` and commit `vendor-prefixed/`.
- Privacy: nothing about the person scanning is stored, and Wi-Fi passwords, IP addresses and user agents never reach the log.
- Checks: `php tests/run.php` (CI also runs PHP 8.2 and 8.4 syntax, PHPCompatibility, Plugin Check and the vendor-prefixed check). `.phpcs.xml.dist` runs WordPress's security, database, translation and API checks without its layout and comment rules (this plugin keeps its own style); CI fails on any finding, so a deliberate exception gets a `phpcs:ignore` naming the rule and saying why.
- Style: match the existing code and `.editorconfig` (4 spaces in PHP and CSS, tabs in JS, no `=` or `=>` lined up in columns), no comments that restate the code, British English in user-facing text, every string translatable with the `honeill-qr-codes` text domain.
- Releases: bump `Version:` and `HONEILL_QR_VERSION` in the main file, `Stable tag:` and the changelog in `readme.txt` in one PR; after merging, Hayden runs `wp-release`.
