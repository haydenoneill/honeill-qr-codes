# 0001: QR library and how it's bundled

- **Date:** 2026-12-11
- **Status:** Accepted
- **Deciders:** Hayden

## Context

The requirements need QR encoding with styling (colours, gradient, module shapes, logo space), SVG and PNG output, and a server-side decode to prove a styled code still scans (F6). Codes must be made on the site's own server: no third-party QR API. Other plugins on the same site may bundle the same library at a different version, and PHP loads whichever class arrives first. The suite's release pipeline (`wp-release`, then the GitHub Actions deploy) ships `git archive` of the tag, with no build step.

## Problem

Which library generates and checks the codes, and how is it shipped without clashing with other plugins or adding a build step to releases?

## Options considered

**Library**

1. **chillerlan/php-qrcode 6.0.1** (March 2026; MIT and Apache-2.0). It's an encoder and a decoder (a port of ZXing) in one package, with SVG, GD and Imagick output, built-in logo space, circular modules and per-module colours. It needs PHP 8.2+ and `ext-mbstring`, and has one dependency (`php-settings-container`).
   - **Pros:** everything in the requirements, including F6, from one maintained package. A spike on 11 Dec 2026 rendered SVG in about 10 ms and decoded correctly, rejecting an oversized logo and a low-contrast code.
   - **Cons:** the PHP 8.2 floor; the v6 API differs from most online examples, which are for 5.x.
2. **chillerlan/php-qrcode 5.0.5**: the same library on PHP 7.4+.
   - **Pros:** matches the other plugins' PHP floor.
   - **Cons:** an older line with no stated support status, so we'd start on a branch that's winding down.
3. **endroid/qr-code**, built on bacon/bacon-qr-code.
   - **Pros:** popular, with good logo handling.
   - **Cons:** more dependencies to prefix and no decoder, so F6 would need a second library.
4. **Client-side JavaScript generation.**
   - **Pros:** no PHP dependency.
   - **Cons:** no server-made SVG for cached pages or feeds, no PNG downloads from WP-CLI, no server decode. Codes would depend on JavaScript to exist at all, which fails F13's spirit.
5. **Write an encoder.**
   - **Pros:** a great learning exercise.
   - **Cons:** Reed–Solomon, masking and version selection are easy to get subtly wrong, and a wrong code fails silently on paper.

**Bundling**

- **A. Strauss, with `vendor-prefixed/` committed to Git.** Classes become `Honeill\QrCodes\Vendor\chillerlan\…`.
  - **Pros:** releases stay `git archive`, and CI proves the committed copy matches `composer.lock`.
  - **Cons:** about 840 KB of third-party code in the repository.
- **B. Strauss run in the release workflow**, with nothing third-party in Git.
  - **Pros:** a cleaner repository.
  - **Cons:** the shipped code isn't in Git, and the shared release workflow grows a build step that only one plugin needs.
- **C. PHP-Scoper.**
  - **Pros:** the tool big plugins such as Yoast use.
  - **Cons:** heavier configuration and a separate build tool, for one small library.
- **D. No prefixing.**
  - **Cons:** a fatal error or wrong behaviour whenever another plugin loads a different version first.

## Decision

Use **chillerlan/php-qrcode ^6.0**, prefixed with **Strauss** into `vendor-prefixed/` and **committed to Git** (option A).
- **Prefixes:** namespace `Honeill\QrCodes\Vendor\`, class map `Honeill_Qr_Codes_`, constants `HONEILL_QR_CODES_`.
- **Excluded when copying:** the library's tests, examples, docs and dot-folders.
- **Not shipped:** `composer.json` and `composer.lock` stay in the repository but are excluded from the release.

## Reasons

It's the only option that covers F1 to F7 with one dependency, including the decode check that makes F6 more than guesswork. Committing the prefixed output keeps Git the source of truth and keeps the release pipeline identical across all four plugins. The PHP 8.2 floor was already accepted in the plugin standard.

## Trade-offs

- No PHP 7.4 to 8.1 support for this plugin.
- Library updates are a deliberate step: `composer update`, then Strauss, then commit. They're reviewed like any other change, and Dependabot raises them.
- The repository carries vendor code; its diffs are noise in pull requests, so `vendor-prefixed/` is marked `linguist-generated`.

## Implications

- **Security:** the library's own updates matter. Dependabot watches `composer.lock`, and a security release of the library triggers a patch release of the plugin.
- **Performance:** about 10 ms per SVG without cache; the decode check, about 60 ms, only runs on save and download.
- **Operations:** none; no service and no cost.

## Consequences

- `composer.json` with Strauss configuration, `vendor-prefixed/` committed, `.gitattributes` for `linguist-generated` and export rules.
- A CI job that reruns `composer install` and Strauss, then runs `git diff --exit-code vendor-prefixed`.
- The CI PHP matrix for this repository is 8.2 and 8.4; PHPCompatibility runs with `testVersion 8.2-`.
- The README lists the bundled library and its licences, and the readme credits it.

## Revisit when

- The library is abandoned or has an unpatched security issue.
- WordPress.org review objects to the bundling.
- Supporting PHP below 8.2 becomes important; option 2 is the fallback.
