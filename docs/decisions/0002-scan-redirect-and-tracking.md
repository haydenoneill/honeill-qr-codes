# 0002: Scan redirect and tracking

- **Date:** 2026-12-11
- **Status:** Accepted
- **Deciders:** Hayden

## Context

F9 to F12 need printed codes that can change destination after printing and report how often they're scanned, attributed in GA4. The redirect path is fixed at `/qr/<slug>` (resolved question 1), and only managed codes are tracked (resolved question 2). The privacy requirement is strict: no IP addresses, user agents, cookies or per-scan records. Sites using the plugin will often sit behind full-page caches (SiteGround's dynamic cache, Cloudflare, caching plugins), which can serve a cached redirect without WordPress ever counting it.

## Problem

How does a scan reach the destination, get counted exactly once and appear in GA4, safely and without personal data?

## Options considered

**Routing**

1. **A rewrite rule plus handling on `parse_request`.** WordPress knows about the route (so clashes can be detected), and the handler exits before the main query runs.
2. **Matching `REQUEST_URI` on `init`.** Slightly earlier, but invisible to WordPress's rewrite system, it breaks under subdirectory installs, and clashes can't be detected.
3. **A real page with a shortcode.** It works with no rewrite, but loads a whole theme, gets cached, and an editor can delete it.

**Counting**

- **A. A daily counter table** `(code_id, day, scans)` updated with `INSERT … ON DUPLICATE KEY UPDATE`: one indexed write per scan, and it can't hold personal data.
- **B. Post meta counters:** race conditions under concurrent scans, and no daily history.
- **C. A row per scan:** richer, but it grows without limit and invites storing more than we should.

**GA4 attribution**

- **i. UTM parameters only:** works everywhere, including off-site destinations, with no code on the landing page.
- **ii. UTM plus a `qr_scan` dataLayer event** on own-site landing pages, triggered by `utm_medium=qr` and `utm_content=<slug>`. No cookie, and cache-friendly, because page caches ignore UTM parameters.
- **iii. A cookie or query flag set by the redirect.** A cookie breaks the no-cookies rule. A custom query flag splits page caches.

## Decision

Routing **1**, counting **A**, attribution **ii** (UTM always, plus the optional event).
- **Response:** the redirect is a `302` with `Cache-Control: no-store, max-age=0`, `X-Robots-Tag: noindex` and `DONOTCACHEPAGE`.
- **What isn't counted:** `HEAD` requests and well-known preview and crawler user agents. They're still redirected. The user agent is only compared in memory, never stored.
- **Destinations:** always read from the code's saved meta, never from the request. They're limited to `http`, `https`, `mailto`, `tel`, `sms` and `geo`, and validated on save by a user who can edit the code.

## Reasons

- **Routing:** option 1 is the WordPress-native route and gives Site Health something real to check for clashes.
- **Counting:** option A is the smallest structure that answers "how many scans per code per day", and the privacy promise holds by construction.
- **Attribution:** UTM is how GA4 attributes traffic from print anyway. The event adds an explicit `qr_scan` signal without a cookie.
- **302 and no-store:** a `301` or a cacheable `302` would be remembered by browsers and caches. Counts would stop and destination changes wouldn't take effect, which defeats the point of a dynamic code.

## Trade-offs

- Counts are indicative, not exact. Unknown prefetchers and repeat scans by the same person both count. GA4 sessions remain the authoritative measure; the readme says so.
- No device or location breakdown on the site, by design; GA4 has that where the visitor consented.
- A CDN set to cache everything, ignoring `no-store`, would still swallow scans. The Site Health self-test catches the common case.

## Implications

- **Security:** no open redirect, because the target never comes from the request. Slugs are validated, so a bad slug can't reach the database query. Destinations can only be saved by users with `edit_posts` on that code. Unknown slugs return a 404, so slugs can't be probed for content.
- **Performance:** one cached slug lookup and one indexed write per scan, without loading the theme.
- **Operations:** the rewrite rules are flushed on activation and deactivation, and there's a "Repair redirect" button in Diagnostics.

## Consequences

- `includes/redirect.php` and the scans table (created with `dbDelta`, dropped on uninstall).
- The Site Health clash check and redirect self-test.
- An optional `view.js` for the event, enqueued only when that setting is on.
- Privacy policy text that describes the counts and the event.
- The readme warns that deleting the plugin stops printed tracked codes from redirecting.

## Revisit when

- People need breakdowns that daily totals can't give. Any richer tracking would need its own privacy review and ADR.
- WordPress gains a native short-link or redirect API.
