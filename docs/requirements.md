# Honeill QR Codes: requirements

- **Stage:** Released (0.1.0) · **Requirements approved:** 2026-12-11 · **Last updated:** 2026-12-23
- **Decision:** [workspace ADR 0012](https://github.com/haydenoneill/personal-workspace/blob/main/docs/decisions/0012-plugin-suite-expansion-and-standard.md) · **Standard:** [WordPress plugin standard](https://github.com/haydenoneill/personal-workspace/blob/main/docs/wordpress-plugin-standard.md)
- **Slug:** `honeill-qr-codes` (provisional until WordPress.org review)

## Problem

Sites need QR codes for posters, menus, business cards, events and packaging. Most people use an online generator, which gives a static image with no branding, no record of scans and no way to change where it points once it's printed. Many "dynamic QR" services are paid subscriptions that hold the redirect hostage. A WordPress site can do all of this itself.

## Users

- **Editors:** add a QR code to any page with a block or shortcode, style it to match the brand and download it for print.
- **Marketers:** see how many times each printed code was scanned and attribute visits in GA4 through UTM parameters.
- **Developers:** generate codes in PHP or through a REST endpoint.
- **People scanning:** a code that scans first time, goes somewhere safe, and has a text alternative.

## Comparable products

- **Online generators (QR Code Monkey, QR Code Generator Pro):** good styling; dynamic codes and scan stats are paid and hosted elsewhere.
- **Existing WordPress QR plugins:** mostly a shortcode producing a plain PNG, often through a third-party API (which leaks the URL to that service).
- **This plugin:** codes made on the site's own server, branded, tracked on the site's own redirect, and free.

## Learning objectives

- How QR encoding works: versions, error correction, masking, quiet zone, and why a logo can cover part of a code.
- Building a dynamic block with a live server-rendered preview.
- Redirect services done safely (open-redirect prevention, caching headers, counting without personal data).

## Functional requirements (MVP)

| ID | Requirement | Acceptance criteria | Priority |
|---|---|---|---|
| F1 | QR Code block | An editor inserts the block, picks content and style in the sidebar and sees a live preview; the front end outputs inline SVG | Must |
| F2 | Shortcode | `[honeill_qr]` with the same options as the block | Must |
| F3 | Content types | Current page URL, custom URL, text, Wi-Fi (SSID, security, password), vCard contact, email, phone, SMS, map location, calendar event | Must |
| F4 | Logo | Site icon or any media image in the centre; error correction raised to H automatically; logo size limited to keep the code scannable | Must |
| F5 | Styling | Foreground and background colours, optional gradient, module shape (square, rounded, dots), corner eye style, quiet zone size | Must |
| F6 | Scannability check | Warns in the editor when contrast is too low, the logo is too big, colours are inverted or the printed size is too small for the data; the generated code is decoded server-side as a final check where a decoder is available | Must |
| F7 | Downloads | SVG and PNG at print sizes (for example 2, 5 and 10 cm at 300 dpi) from the block and the admin screen | Must |
| F8 | Managed codes | An admin screen to create named, reusable codes (stored as a private post type) that blocks and shortcodes can reference | Must |
| F9 | Scan tracking | A managed code can point at a short redirect on the site at the fixed path `/qr/<slug>` (Site Health warns if a page or rewrite already uses `/qr/`); the block's "Track scans" toggle creates a managed code and links it, so it appears in the QR list; each scan increments a daily count; the destination can be changed after printing | Must |
| F10 | UTM | Optional `utm_source`, `utm_medium` (default `qr`) and `utm_campaign` added to URL destinations, with per-code overrides | Must |
| F11 | Reporting | Scans per code per day on the admin screen, totals in a dashboard widget, CSV export | Must |
| F12 | GA4 | Optional consent-aware `qr_scan` dataLayer event on the landing page after a tracked redirect | Should |
| F13 | Accessibility | Every code has alt text and, optionally, the destination shown as a visible link or text beside it | Must |
| F14 | PHP and REST | `honeill_qr_svg($data, $args)` and an authenticated REST endpoint for previews | Should |
| F15 | WP-CLI | `wp honeill-qr generate` and `wp honeill-qr stats` | Could |
| F16 | Automatic page code | Optional "QR for this page" panel in the post sidebar with a download button | Could |

## Non-functional requirements

- **Standard:** meets every item in the WordPress plugin standard checklist.
- **Security:** redirects only go to destinations saved by a user who can publish codes (codes made from the block by people who can't publish wait for review); destinations are validated (`http`, `https`, `mailto`, `tel`, `sms`, `geo` only); redirect responses are `302` with `Cache-Control: no-store` so counts stay accurate and destinations can change; Wi-Fi passwords are only embedded in the code itself, never in logs or exports.
- **Privacy:** scan tracking stores code ID, date and count only: no IP addresses, user agents or cookies. Privacy policy text explains this. No third-party QR APIs.
- **Performance:** generated SVGs are cached per option set and invalidated on change; a redirect does one indexed database write.
- **Accessibility:** WCAG 2.2 AA in the editor and front end; codes are never the only way to reach their content.
- **Compatibility:** PHP 8.2+ (chillerlan/php-qrcode 6), WordPress 6.5+, multisite.
- **Dependencies:** chillerlan/php-qrcode 6 bundled via Composer, prefixed to avoid clashes with other plugins that bundle it (for example with PHP-Scoper or Strauss).

## Out of scope

- Hosted short links on a separate domain.
- Personal scan analytics (location, device, individual scans).
- Bulk generation from CSV (candidate for a later version).

## Resolved questions (2026-12-11)

1. **Redirect path:** fixed at `/qr/<slug>`, not configurable. Site Health warns about a clash.
2. **Inline codes:** only managed codes are tracked; the block's "Track scans" toggle creates the managed code automatically.
