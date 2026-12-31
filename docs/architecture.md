# HONeill QR Codes: architecture

- **Stage:** Released (0.1.2) · **Last updated:** 2026-12-31
- **Requirements:** [requirements.md](requirements.md) · **Decisions:** [0001 library and bundling](decisions/0001-qr-library-and-bundling.md), [0002 scan redirect and tracking](decisions/0002-scan-redirect-and-tracking.md)
- **Standard:** workspace `docs/wordpress-plugin-standard.md` (naming, layout and help: §8 and workspace ADR 0013)

Approved 2026-12-11, together with both ADRs. Built to it since; this file describes the plugin as it is.

## Overview

```
 Editor (block / shortcode / admin screen)
        │ content + style options
        ▼
 Payload::build()  ──▶  "WIFI:T:WPA;S:…;;", "BEGIN:VCARD…", URL + UTM, …
        │
        ▼
 Renderer  (chillerlan/php-qrcode 6, prefixed by Strauss)
   ├─ svg()   ──▶ inline SVG on the front end, SVG download        (no extension needed)
   ├─ png()   ──▶ PNG download at print size                       (GD)
   └─ check() ──▶ raster + decode, contrast, logo and size rules   (GD)
        │
 Managed codes (private CPT honeill_qr) ── tracked ──▶ /qr/<slug>
                                                        │ 302, no-store
                                                        ▼
                                  scans table +1 (code, day) ──▶ destination + UTM
```

## Files

```
honeill-qr-codes.php            header, version constant, requires, boot, activation, requirements check
includes/upgrade.php            one-time moves of names saved by earlier versions (shared file)
includes/payload.php            content types → QR payload strings (pure functions)
includes/renderer.php           SVG, PNG, logo, scannability check, cache
includes/codes.php              CPT honeill_qr, its edit screen, meta, slug rules, downloads, privacy text
includes/redirect.php           /qr/<slug> rewrite, counting, the scans table, GA4 script
includes/reports.php            admin list columns, per-code chart, dashboard widget, CSV, feature counts
includes/rest.php               preview, download and saved-code routes for the block
includes/block.php              block registration, render callback, shortcode, honeill_qr_svg()
includes/health.php             Site Health test and its self-check route
includes/admin.php              Tools → HONeill QR Codes: tabs, Settings (UTM defaults, GA4 event), Diagnostics
includes/help.php               the Help tab (shared renderer, this plugin's sections)
includes/cli.php                wp honeill-qr generate | stats | diagnostics
includes/logger.php, telemetry.php, uninstall.php   shared files (prefixed); the last is for uninstall.php only
assets/admin.css, admin.js      the plugin's own admin screens; nothing inline beyond small data
blocks/qr-code/                 block.json, index.js, index.asset.php, style.css, view.js (GA4 only)
vendor-prefixed/                Strauss output, with a notice at the top of each changed file (tests/prefix-notice.php), committed (see ADR 0001)
composer.json, composer.lock    dev-time only; not shipped
uninstall.php                   removes everything, under current and earlier names
tests/run.php                   logic, upgrade, consent and Public API checks
tests/block.test.js             the block's Scan tracking panel, with stand-ins for the editor packages
tests/view.test.js              what the landing page adds to the dataLayer
tests/check.sh                  every check in one command (the ones CI runs)
tests/guards.sh, package.sh, ships.txt   what the repository may hold, and exactly what ships
tests/tools/                    PHP_CodeSniffer and PHPStan, pinned with Composer
tests/e2e/                      browser tests on a throwaway WordPress (Playwright)
```

The JavaScript is plain, hand-written ES5 (but for one Unicode pattern in `view.js`) using `wp.element.createElement`, the same as the City add-on, so there's no JS build step.

## What is stored

| Where | Name | Notes |
|---|---|---|
| Post type | `honeill_qr`, meta `_honeill_qr_type`, `_fields`, `_style`, `_utm`, `_slug`, `_tracked`, `_on_site`, `_logo` | A saved code: what it opens, how it looks, its short link name, whether scans are counted and, for Wi-Fi, whether it may stand on the website |
| Post meta | `_honeill_qr_svg`, `_svg_hash` | The rendered code, cached until what it holds or how it looks changes |
| Table | `{prefix}honeill_qr_scans` | Scan counts: one row per code per day. No IP address, user agent or identifier |
| Table | `{prefix}honeill_qr_log` | Diagnostics (the shared logger), 30 days and 1,000 rows |
| Option | `honeill_qr_settings` | The UTM defaults and the Google Analytics switch |
| Option | `honeill_qr_rules`, `_scans_db`, `_version` | The version the rewrite rules and the scans table were last set up for; the version the one-time upgrade last ran for |
| Option | `honeill_qr_log_level`, `_log_db`, `_telemetry`, `_telemetry_counts`, `_telemetry_counts_list`, `_telemetry_counts_asked`, `_telemetry_forget`, `_install_id` | The shared logger and telemetry (`_counts_list` is which list of feature counts the site agreed to, `_counts_asked` the newest list it has answered about) |
| Object cache | group `honeill_qr` | Short link lookups and scan totals |
| Transients | `honeill_qr_notice_{user}`, `honeill_qr_save_{user}`, `honeill_qr_unknown_logged` | One-shot notices, and a limit on how often an unknown short link is logged |
| Transients | `honeill_qr_log_refused`, `honeill_qr_scans_refused` | Set for an hour when the database refuses the log's or the scans' table, so it isn't asked for on every request |
| Cron | `honeill_qr_daily`, `_telemetry_send`, `_telemetry_forget` | Prunes the diagnostics log each day; the others only when usage statistics are on |

Nothing about the person scanning is stored.

## Requirements check

The plugin header says `Requires PHP: 8.2` and `Requires at least: 6.5`, so WordPress refuses to activate it on older PHP. WordPress only looks at that on activation, so the bootstrap checks the PHP version again on every request, for a site that is moved to an older PHP later, along with `ext-mbstring`. Without either it loads nothing and says why on the Plugins screen only (WordPress.org guideline 11 asks for notices to be limited in scope). `tests/run.php` fails if a library update needs a newer PHP than the one checked for. Without GD, it still works for SVG output. PNG downloads and the decode check are then unavailable, and Site Health says why.

## Payloads (F3)

`Payload::build(string $type, array $fields): string` is a set of pure functions, which makes them the bulk of the unit tests.

| Type | Payload | Notes |
|---|---|---|
| page, url | `https://…` + UTM (F10) | http/https with a host and no spaces |
| text | as entered | length capped so it fits version 40 at the chosen error correction |
| wifi | `WIFI:T:WPA;S:<ssid>;P:<pass>;H:<hidden>;;` | escape `\ ; , : "` with `\`; T is WPA, WEP or nopass |
| vcard | vCard 3.0, CRLF line endings | escape `, ; \` and newlines; folding is unnecessary (scanners accept long lines) |
| email | `mailto:a@b?subject=…&body=…` | `is_email`; parameters `rawurlencode`d |
| phone | `tel:+44…` | digits, `+`, spaces stripped |
| sms | `SMSTO:<number>:<message>` | widest scanner support |
| map | `https://www.google.com/maps/search/?api=1&query=<lat>,<lng>` by default; `https://maps.apple.com/?ll=…&q=…` or `geo:<lat>,<lng>` on request | lat −90..90, lng −180..180. Not every iPhone camera opens `geo:` (one scanned on 15 December 2026 did), so a maps web link is the default: both phones open it in a maps app |
| event | `BEGIN:VEVENT…END:VEVENT` | UTC times (`…Z`), escape per RFC 5545 |

Wi-Fi passwords live only in the code's post meta and the payload. They're excluded from logs (the logger's redaction list gains `password` and `pass`), from CSV exports and REST responses, and from the `wp honeill-qr` output.

## Rendering (F1, F4, F5, F7)

**SVG** uses `QRMarkupSVG` with `drawLightModules` off and a single background `<rect>`. Measured on a 41-character URL at error correction H: 12 KB raw and 1.7 KB gzipped for square modules, 37 KB and 2.1 KB for dots. Leaving the light modules in would make the dots version 111 KB, which is why they're off.

**Styling** covers:
- foreground and background colours (`moduleValues`);
- an optional linear gradient (an SVG `<linearGradient>` in `svgDefs`, filled by URL);
- module shape: square, rounded (connected paths) or dots (`drawCircularModules`);
- finder "eyes" always kept square or rounded via `keepAsSquare`, because they matter most for detection;
- quiet zone of 2 to 6 modules, default 4.

**Logo:**
- `addLogoSpace` clears the centre modules. The logo is resized with `wp_get_image_editor` (to at most 256 px) and embedded as a base64 `<image>`, so a downloaded SVG is self-contained.
- A logo forces error correction H.
- The resized copy is kept with the image. It is made again when the image or its details change, by whichever request needs it first, a visitor's page included.
- In a page's content, the logo is drawn if the image is public (WordPress counts an unattached one as public) or the person looking may see it, as somebody previewing their own draft may; otherwise the code is drawn without it. The block's preview and downloads check the person asking, and a saved code's logo is checked when the code is saved.
- The logo's width is capped at 25% of the code's width. Measured: a logo covering 24% at H decodes; 32% at L doesn't.

**PNG** comes from GD (`QRGdImagePNG`), with the logo composited in. Download sizes are 2, 5 and 10 cm at 300 dpi (236, 591 and 1,181 px); WP-CLI takes any size. Each download goes through a nonce- and capability-checked `admin-post` handler (managed codes) or the REST route (block), and is sent as an attachment. Nothing is written to the uploads folder.

**Accessibility (F13):**
- Every SVG gets `role="img"` and an `aria-label` (the editor's alt text, or a sensible default such as "QR code: link to Summer menu").
- An optional visible caption shows the destination as a real link, or the text, contact or event details as text, so the code is never the only route to the content.
- For Wi-Fi codes, the caption never shows the password unless the editor ticks "Include the password in the caption".

**Cache.** Output is cached in the object cache under `sha256(plugin version, payload, options)`. Managed codes also keep their SVG in post meta, regenerated on save. Without a persistent object cache, an inline code is drawn again on each page view, and full-page caching covers repeat visits. That took 2 ms for a short link, 10 to 12 ms for a contact card or a long link and 68 ms for 1,280 characters (measured on 28 December 2026). Drawings are never kept in the options table: 0.1.0 kept each for a week, which on a site with a code on every post would have come to hundreds of megabytes.

## Scannability check (F6)

The editor shows warnings as the options change. The final gate runs on save and on download.

1. **Contrast:** WCAG relative luminance contrast between foreground and background below 4:1 is a warning, below 3:1 an error. A light-on-dark code is a warning, because some scanners don't handle inverted codes. Gradients are checked at both end colours.
2. **Logo:** the size setting is clamped to 10–25% of the code; above 20% is a warning.
3. **Printed size:** the module size is the print width divided by the module count. Below 0.5 mm is a warning, shown beside the downloads for the largest size on offer that is too small.
4. **Decode:** the code is rendered to a raster with its logo and colours, then read back with the library's decoder. If the result doesn't match the payload exactly, that's an error. The decoder misses about one good code in a hundred at any one size, so a code it can't read is tried at two smaller ones first. This proved itself in a spike: it read a plain code and a 24% logo at H correctly, and rejected a 32% logo at L and a low-contrast code, in about 60 ms each.

Errors block producing a download, with a plain-language reason. Saving a managed code with errors keeps it as a draft, except a published code that currently works: then the change isn't saved and the code keeps working exactly as before, so printed copies never break. A code that has been scanned also can't lose its short link or switch to something that can't be counted. The block shows the same messages as editor notices and still renders, because a draft may be mid-edit.

## Managed codes (F8)

`honeill_qr` is a private post type: `public` and `publicly_queryable` false, `show_ui` true, one menu item, Tools → HONeill QR Codes, whose QR codes, Settings and Diagnostics tabs join the list and the settings page, `capability_type` `post` mapped to `edit_posts` for editing and `manage_options` for settings. The title is the code's name. Meta, all prefixed `_honeill_qr_`:
- `type`, `fields` (the type's fields as an array), `style`;
- `tracked`, `slug`, `destination`, `utm` (overrides);
- `on_site` ("Show on the website", Wi-Fi only, off by default);
- `svg` and `svg_hash` (the cache).

**Slugs** are lowercase `a-z0-9-`, 3 to 64 characters, and unique across codes, the bin included, so a restored code still has the name it was printed with; they're validated on save. A slug can't be changed once a code has scans, because it's printed on paper. If two codes share one all the same (a copy made by another plugin, an import), the first opens. A code that leaves the bin gets the status it had, so its printed copies work again.

A block or shortcode can reference a managed code by ID (`codeId`), in which case it renders the stored code and ignores its own options. A Wi-Fi code holds a password, so it is only drawn there if `on_site` says so, whoever wrote the page and whoever is looking. The page's author can't be the test: WordPress mixes other people's text into a page (comments, synced patterns, loops over other posts) and runs shortcodes over all of it.

Block and shortcode values are kept as HTML, because WordPress filters a block's settings as HTML when someone without `unfiltered_html` saves it: the block's script writes `&`, `<` and `>` as entities and `honeill_qr_typed()` reads them back. The block's "Track scans" toggle creates a managed code from the block's current options, titled after the post, and stores its ID in the block (resolved question 2).

## Scan redirect (F9, F10, F12): see ADR 0002

- **Rewrite rule:** `^qr/([a-z0-9-]{3,64})/?$` → `index.php?honeill_qr=$1`, registered on `init` and flushed on activation, deactivation and on demand from Diagnostics.
- **Handling:** on `parse_request` (before the main query), the code is looked up by slug through an indexed meta query, cached in the object cache.
- **If it can't redirect:** an unknown, trashed or untracked slug gets a 404 with the theme's template.
- **Counting:** `INSERT … ON DUPLICATE KEY UPDATE scans = scans + 1` into `{prefix}honeill_qr_scans (code_id, day, scans)` with primary key `(code_id, day)`. The day is the site's local date, so the reports match the site's clock.
- **What isn't counted:** `HEAD` requests and well-known link-preview and crawler user agents (Slackbot, facebookexternalhit, WhatsApp, Twitterbot, LinkedInBot, Googlebot, bingbot, Applebot). They get the redirect but no count. The user agent is checked in memory and never stored.
- **Address:** `home_url( '/qr/<slug>/' )`, through `index.php/` where WordPress's permalinks go that way because the server can't rewrite addresses.
- **Response:** `302` to the destination with UTM applied, in a `Location` header of the plugin's own (`wp_redirect()` drops characters such as `'`, `$` and `|` and every encoded line break; what other plugins' `wp_redirect` filters change or cancel still counts), `Cache-Control: no-store, max-age=0`, `X-Robots-Tag: noindex`, and `DONOTCACHEPAGE` defined for caching plugins that honour it.
- **Destinations:** only ever read from the code's saved meta, never from the request. Allowed schemes are `http`, `https`, `mailto`, `tel`, `sms` and `geo`. Destinations are validated on save (web addresses must be http or https with a host). Redirects use `wp_redirect` (not `wp_safe_redirect`), because a saved off-site destination is deliberate; the protection is that only people who can publish posts can put one live.
- **UTM (F10):** site-wide defaults `utm_source` (the site name, slugified), `utm_medium=qr` and `utm_campaign` (empty). Each code can override them and adds `utm_content=<slug>`. Existing query parameters are kept; UTM keys already in the URL win.
- **GA4 event (F12):** if the destination is on the site's own host and the setting is on, `view.js` (enqueued site-wide, about 0.5 KB, only when the setting is on) reads `utm_medium=qr` and `utm_content` on page load. If consent allows (`wp_has_consent('statistics')`, or no consent plugin), it pushes `{event: 'qr_scan', qr_code: '<slug>'}` once per page load. Anyone can write such an address, so a `utm_content` that doesn't read like a name (1 to 64 letters, numbers, spaces and `. _ ~ -`) is ignored. No cookies or storage are used, and caches still work because page caches ignore UTM parameters.
- **Site Health:** says first if the database refused the table for scan counts. Then a clash check warns if a page, post or term has the `qr` slug, or if another rewrite rule matches `qr/…`. It also checks that a test request to `/qr/<missing>` returns the plugin's 404 (it carries an `X-Honeill-QR` header), and not a cached 200 or the web server's own 404.

## Reporting (F11)

- **Codes list:** columns for type, tracked URL, scans in the last 30 days and the total.
- **Edit screen:** a 90-day daily chart as an accessible SVG bar chart with a data table beneath; no chart library.
- **Dashboard widget:** total scans over the last 7 and 30 days, and the top five codes.
- **CSV export:** code, slug, day, scans; nonce- and capability-checked. Values starting with `= + - @` are prefixed with `'` against CSV injection.
- **Retention:** daily rows are kept indefinitely, because they're tiny: one row per code per day with scans.

## PHP, REST and CLI (F14, F15)

- **PHP:** `honeill_qr_svg( string|array $data, array $args = array() ): string`. A string is treated as raw text, an array as `['type' => …, …fields]`. It returns an empty string, and logs, on failure.
- **REST** (`honeill-qr-codes/v1`, for the block editor): `POST /preview` (`edit_posts`) returns `{svg, print, warnings[], errors[]}` (`print`: the size warning); `POST /download` (`edit_posts`) returns the SVG or PNG; `POST /codes` (permission to create codes) saves the block's code; `GET /codes/<id>` (permission to edit that code) reads one. `GET /health` answers the Site Health self-check.
- **WP-CLI:**
  - `wp honeill-qr generate <data> [--type] [--format=svg|png] [--size] [--output]`
  - `wp honeill-qr stats [<id|slug>] [--days=30] [--format]`
  - `wp honeill-qr diagnostics [clear]`
- **Hooks:**
  - filters `honeill_qr_payload`, `honeill_qr_destination` and `honeill_qr_count_scan` (return false to skip counting);
  - action `honeill_qr_scanned` (code ID, slug), after counting and before the redirect.

## Logging, privacy, uninstall

- **Logging:** the shared logger, with table `{prefix}honeill_qr_log`. It records decode-check failures, renderer exceptions, logo problems, unknown slugs (at Info, slug only), redirect clashes and download errors. It never logs payloads for Wi-Fi codes, IPs or user agents.
- **Privacy policy text:** explains that scan counts are per code per day, with no IP address, user agent, cookie or identifier stored. If the GA4 event is on, it says the landing page sends a `qr_scan` event to the site's own analytics when consent allows. No third-party QR service is involved.
- **Uninstall** removes everything, as the standard requires: codes, meta, the scans and log tables, options and the rewrite rules. That means printed tracked codes stop redirecting. The readme and the Help tab say so, and what to do first: export the CSV and redirect the `/qr/` addresses another way. Uninstall works per site and network-wide.

## Names and upgrades

Every code name uses the `honeill_qr_` prefix (`Honeill_QR_` / `HONEILL_QR_` for classes and constants, `honeill-qr-` for CSS, HTML ids and handles), as workspace ADR 0013 and standard §8.1 set out. The slug `honeill-qr-codes` remains only where it is a URL or stored content: the folder, text domain, admin page, REST namespace and block name.

Development builds before the first release stored their options, tables and cron events as `honeill_qr_codes_…`. `honeill_qr_upgrade()` runs at the top of the main file on every request, costs one autoloaded option read once it has run, and on the first request after the files change:

1. moves each old option to its new name (keeping its autoload setting, and never over a value already saved under the new name), user meta, and scheduled events with their time, schedule and arguments;
2. renames the scans and log tables, or, if the database refuses, clears their "installed" flags so the installers create them;
3. makes sure the log level option exists and is autoloaded, so a log call below the current level never costs a query;
4. records the running version in `honeill_qr_version`.

Every step checks before it acts, so two requests arriving together, or a second run, change nothing. The routine and its tests are shared by every HONeill plugin; only `honeill_qr_renamed()` differs.

## Help

**Tools → HONeill QR Codes → Help** is open to anyone who can make codes (the Settings and Diagnostics tabs stay administrator-only). It has six sections: Getting started, Settings explained, Troubleshooting, Privacy and your data, For developers and Get help. Error messages link to the matching section with `honeill_qr_help_url()`. Code samples, hooks and WP-CLI are shown there and in `README.md`, not on the site-owner screens.

The shared telemetry and logger files keep their few layout styles and one-line scripts inline, so they stay self-contained and identical across plugins. Everything else is in `assets/`.

## Testing

- **`tests/check.sh`:** everything below but the staging site, in one command, stopping at the first failure; `--quick` leaves the browser tests out, and a check's name runs it alone. CI runs the same checks, one a job.
- **`tests/run.php`:**
  - every payload type, including escaping edge cases such as `;` in an SSID and `,` in a vCard name;
  - UTM merging;
  - destination validation, including rejecting `javascript:` and `data:`;
  - slug rules, which logos and Wi-Fi codes show to whom, on a page and in the block's preview, and what saving never changes in a scanned code;
  - the contrast maths against WCAG examples;
  - module-size maths;
  - the bot list, and that `honeill_qr_scanned` runs only for a counted scan;
  - a render-and-decode round trip for each type (CI has GD);
  - contract tests for the Public API.
- **`tests/upgrade.php`, `tests/telemetry.php`, `tests/logger.php`, `tests/uninstall.php`:** the shared one-time upgrade, the shared consent steps for usage statistics, the shared Diagnostics tab and the shared part of deleting the plugin, each with its own WordPress stand-ins. `tests/run.php` runs all four.
- **`tests/block.test.js`:** what the block's "Scan tracking" panel says for a saved code that counts scans and for one that doesn't, published or not. It loads `blocks/qr-code/index.js` with stand-ins for the editor packages.
- **`tests/view.test.js`:** what `blocks/qr-code/view.js` adds to the dataLayer for different landing addresses, and with consent refused. `tests/run.php` runs both of these when Node is installed, and says so when it isn't.
- **Coding standards and static analysis**, with the tools pinned in `tests/tools` (`composer.lock`): PHPCompatibilityWP from the plugin's `Requires PHP` up, WordPress's checks as `.phpcs.xml.dist` selects them, and PHPStan as `phpstan.neon.dist` sets it (level 5, read as the oldest PHP in `tests/e2e/plugin.json`, with the WordPress and WP-CLI stubs; `phpstan-baseline.neon` holds the findings known and not fixed yet).
- **`tests/guards.sh`:** no file is named like a confidential document, an environment file, a database export or a private key, none names a staging host, and the package is exactly the files in `tests/ships.txt`. `tests/package.sh` builds the package from this folder the way `git archive` does, through the `export-ignore` rules in `.gitattributes`.
- **`tests/e2e`:** Playwright in Chromium against a throwaway WordPress. `boot.sh` builds the site with the plugin installed from its package, and a must-use plugin (`test-site.php`) answers every request to another host itself and sends no email. `plugin.json` lists the plugin's screens, admin-post actions and REST routes with who may use them. The specs check:
  - that the plugin activates with nothing in the debug log;
  - this plugin's journeys (`specs/02-journeys.spec.js`): codes with a logo as a visitor sees them, before and after the logo's title and alt text are edited, each read back from the screen; a saved code scanned, counted, printed, sent somewhere else, put in the bin and restored; the block in the editor; what was typed is what the code holds; what visitors, a contributor and an administrator see of a saved Wi-Fi code and a private image; the settings and the scan event;
  - that every screen opens with no error and no axe violation of WCAG 2.0, 2.1 or 2.2 at levels A and AA, each of the plugin's own with one `h1`, and every control reachable with Tab and showing its focus;
  - that visitors, subscribers and editors are turned away from what isn't theirs, and an administrator without a valid nonce from every action and route; and that the code registers no action or route `plugin.json` doesn't list;
  - that uninstalling removes everything the plugin stored (options, transients, meta, posts, tables, scheduled events), with no PHP error in the whole run and no request sent to another site.
- **CI (`.github/workflows/ci.yml`)**, on every pull request and push to `main`, once a week, and before a release: PHP syntax and the tests on PHP 8.2 and 8.4, coding standards, static analysis, the guards, WordPress Plugin Check on the packaged build, the browser tests on the latest WordPress, and a job that runs `composer install && strauss` and fails if `vendor-prefixed/` differs from what's committed. The weekly run also tries WordPress nightly.
- **Before raising `Tested up to`,** or after changing a screen, a form or `uninstall.php`: `tests/check.sh`. A new screen, admin-post or AJAX action or REST route is added to `tests/e2e/plugin.json` in the same change, and a new shipped file to `tests/ships.txt`.
- **On the staging site:**
  - every content type scanned with a real iPhone and Android camera;
  - the logo at the limit;
  - a print test at 2 cm;
  - a redirect through SiteGround's dynamic cache, checking that counts rise on every scan;
  - the GA4 event in Tag Assistant;
  - uninstall.

## Releases

- **0.1.0:** F1 to F13, plus the PHP function, REST and WP-CLI (they're small once the renderer exists).
- **0.2.0:** F16 (the post sidebar panel) and anything staging feedback raises.

## Open risks

- **PHP 8.2 floor:** sites on PHP 7.4 to 8.1 can't use it. The other HONeill plugins keep 7.4. Accepted in the standard; revisit if WordPress.org reviewers or users push back.
- **Page caches holding the redirect:** handled with headers and `DONOTCACHEPAGE`, and verified by the Site Health self-test and the staging test with SiteGround's cache.
- **Inflated counts:** prefetchers that aren't on the bot list, and people deliberately reloading. The counts are indicative, and the readme's FAQ says so; GA4 sessions via UTM are the better measure.
- **Plugin review of bundled code:** the library is MIT/Apache-2.0 (GPL-compatible), prefixed, with licences kept in `vendor-prefixed/`.
