=== HONeill QR Codes ===
Contributors: honeill
Tags: qr code, qr code generator, vcard, short links, scan tracking
Requires at least: 6.5
Tested up to: 7.2
Requires PHP: 8.2
Stable tag: 0.1.2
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

Every code is test-scanned as you edit it (when the server has the GD image library, which almost all do). You're warned straight away if the colours are too close, the logo is too big, or the code would be too dense at the size you're printing, so you find out before the poster goes to print.

**Count your scans (optional)**

Save a code under **Tools → HONeill QR Codes** and turn on scan counting. The code then opens a short link on your own site, like `example.com/qr/summer-menu`, which counts the scan and sends people on. You can:

* see scans per day for each code, with totals on your dashboard, and export them as CSV
* change where a printed code sends people, without reprinting it
* add UTM campaign tags to links automatically, so your analytics shows which poster brought each visitor
* send a `qr_scan` event to Google Analytics through your tag manager, honouring visitors' choices when a WP Consent API consent plugin is active

Counting stores one number per code per day: no IP addresses, cookies or anything else about the person scanning.

**Accessible**

Every code has a text description for screen readers, and can show what it contains underneath (a link people can click, for example), so people who can't scan it aren't left out. A Wi-Fi password is only shown if you choose to.

**An example**

A café prints a "Scan for our menu" poster. The code is saved under Tools → HONeill QR Codes with scan counting on, so it opens `yourcafe.com/qr/menu`. In the summer the owner points the same code at the new menu without reprinting anything, and the dashboard shows how many people scanned it each day.

**Disclaimer:** This plugin is free software, provided as is and with no warranty, as its GPL licence says. Try it on a staging site first and keep current backups. To the extent the law allows, the author accepts no liability for any loss or damage from using it.

QR Code is a registered trademark of DENSO WAVE INCORPORATED.

== How to use it ==

**A code on a page**

1. Edit the page and add the **QR Code** block.
2. Choose what the code opens (a link, this page, Wi-Fi, a contact, an event and so on) and fill in the details.
3. Pick your colours and shape if you want them. The preview is test-scanned as you go.
4. Update the page and check the code with your phone's camera.

**A code to print, reuse or count**

1. Go to **Tools → HONeill QR Codes** and click **Add QR Code**.
2. Choose what it opens and how it looks.
3. To count scans, tick **Count scans with a short link** before you print.
4. Publish, then download the code as SVG or as a PNG at the size you'll print it.
5. Print one copy and scan it before you print the rest.

Every setting is explained on the plugin's **Help** tab, along with fixes for the common problems.

== For developers ==

There's a `[honeill_qr]` shortcode, a `honeill_qr_svg()` function for themes, filters and an action around scan counting, and `wp honeill-qr` commands for WP-CLI. Examples are on the plugin's Help tab, and the full reference is in the [developer documentation on GitHub](https://github.com/haydenoneill/honeill-qr-codes#readme).

== External services ==

The QR codes are made on your own server: no QR code service is contacted, and nothing you put in a code leaves your site.

If you turn on the Google Analytics scan event, the plugin only adds the event to your page's data layer. Your own Google Tag Manager or Google Analytics setup decides whether and where it's sent, under your cookie consent settings.

Optional usage statistics:

* **Service:** HONeill plugin usage statistics (`https://plugin-telemetry.haydenoneill.co.uk/api/v1/report` and `/api/v1/forget`), run by the plugin's author, Hayden O'Neill.
* **Only if you opt in.** HONeill QR Codes sends nothing until an administrator clicks "Allow" on the one-time notice (or turns it on in the plugin settings). It is off by default and can be turned off at any time.
* **When it connects:** shortly after you opt in, again about an hour later, then once a week, and when you change what you share. When you opt out, it asks for what it sent about your site to be erased, and keeps asking for up to a day if the request fails; when you delete the plugin, it asks once. Anything not erased that way is deleted automatically after 12 months without a report.
* **What is sent:** the plugin name and version, a random ID created for your site, WordPress/PHP/database versions, site language, whether it is a multisite, whether it is a test site (a staging or local copy), the number of published posts and media items, the web server type (for example Apache or nginx, without its version) and the PHP memory limit. Your site's address is not sent, and neither is any content, password or information about your users or visitors. Like every request, it comes from your server's IP address, which is not stored with the report; the company that hosts the service may keep it in its request logs.
* **Feature counts, only with a separate yes (asked as its own question after you allow usage statistics):** how many QR codes the site has and how many of each kind (link, Wi-Fi, contact card and so on), how many are tracked or have a logo, the total number of scans in the past week, and whether the Google Analytics scan event is on. Never what the codes contain or who scanned them.
* **Privacy policy:** https://plugin-telemetry.haydenoneill.co.uk/privacy?utm_source=honeill-qr-codes&utm_medium=wordpress-org&utm_campaign=usage-statistics
* **Terms of use:** https://plugin-telemetry.haydenoneill.co.uk/terms?utm_source=honeill-qr-codes&utm_medium=wordpress-org&utm_campaign=usage-statistics

== Installation ==

1. In your WordPress dashboard, go to **Plugins → Add New**, search for "HONeill QR Codes", then click **Install Now** and **Activate**.
2. Add the **QR Code** block to a page, or go to **Tools → HONeill QR Codes** to save a code you'll reuse or want to count scans for.
3. Optional: set your campaign (UTM) labels and the Google Analytics event on the **Settings** tab.

The plugin needs PHP 8.2 or later with the mbstring extension. PNG downloads and the test scan also need the GD extension, which almost every host has.

== Frequently Asked Questions ==

= Will my codes keep working if I delete the plugin? =

Codes that open something directly (a link without scan counting, Wi-Fi, a contact and so on) keep working forever: everything is inside the code. Codes with scan counting open a short link on your site that only the plugin answers, so they stop working as soon as it is switched off or deleted. Changing where they go first doesn't help. If printed copies are still in use, keep the plugin, or first redirect each `/qr/` address with another plugin or your host. Export your scans as CSV before you delete it.

= What happens to printed codes if my site moves to another address? =

They keep the old address. Codes with scan counting work for as long as the old address sends people on to the new one, so keep the old domain and its redirects. Choosing "Plain" under Settings → Permalinks also stops codes that were printed with a `/qr/` address.

= Can I change where a printed code goes? =

Yes, if it counts scans: edit the code under Tools → HONeill QR Codes and change its link. The printed code opens your short link, which sends people wherever the code now points. The short link name itself is locked once the code has been scanned, so it can't be changed by accident. A code in the bin, or back to draft, doesn't open until you restore or publish it.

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

Go to Tools → HONeill QR Codes → Diagnostics and click "Repair short links". If they still don't work, check Tools → Site Health: it warns if a page or another plugin uses /qr/, or if a page cache is in the way.

= Where can I see what went wrong? =

Tools → HONeill QR Codes → Diagnostics. It records problems by default, and you can record more detail for 24 hours while looking into one. "Copy for support" gives you a plain-text version with secrets removed. Wi-Fi passwords, IP addresses and browser details are never recorded.

= Where do I find help? =

On the Help tab under Tools → HONeill QR Codes: getting started, every setting explained, and fixes for common problems. If you're still stuck, ask on the plugin's support forum on WordPress.org.

== Screenshots ==

1. The QR Code block in the editor, with its size and caption settings.
2. Editing a saved code: what it opens, its colours and shape, a preview, and downloads as SVG or print-ready PNG.
3. Your saved codes, with their short links and how often each has been scanned.
4. Settings: campaign tracking for your analytics, and the scan event for Google Analytics.
5. The Dashboard box with the most-scanned codes.

== Bundled libraries ==

* chillerlan/php-qrcode 6 (MIT / Apache-2.0), with its dependency chillerlan/php-settings-container, prefixed under `Honeill\QrCodes\Vendor` so it can't clash with other plugins. The tool that adds the prefix (Strauss) made the only changes to their files, and each changed file says so at the top. Licences are kept in `vendor-prefixed/`.

== Changelog ==

= 0.1.2 =
* Fixed: if the site's database refused to create the table for the Diagnostics tab, the plugin took it for made and never tried again. It now tries again after an hour, and the Diagnostics tab says so meanwhile.
* Fixed: the same for the table that counts scans. Site Health and Diagnostics now say when scans can't be counted for that reason.
* Fixed: on a site that shows errors on its pages (debug mode), a scan that couldn't be counted could stop the short link from opening.

= 0.1.1 =
* Tidier: the drawing of a code made in a block or with the shortcode was kept in the database for a week, a row for each. It is now made when it is needed, which takes a few thousandths of a second for a link and about a hundredth for a contact card, and kept in the site's object cache if there is one.
* Fixed: pressed before the page had finished loading, or with JavaScript off, "Clear diagnostics" went ahead without asking. The question now comes whatever happens.
* Fixed: beside another plugin that makes a certain mistake with WordPress's lists, every page of the admin stopped with a critical error in this one.
* The Help tab and the suggested privacy text say that a code can hold somebody's contact details, and that WordPress's tools for personal data don't look inside codes.
* The plugin's name is now written HONeill. Nothing else about it changes: its address, settings and code names stay as they were.

= 0.1.0 =
* First release: the QR Code block, shortcode and PHP function; ten content types; colours, shapes and logos; SVG and print-quality PNG downloads; a test scan before you print; saved codes with optional scan counting through short links, UTM tags, a Google Analytics event, reports and CSV export; WP-CLI commands; Site Health checks; a Help tab with getting started, every setting explained and troubleshooting.

== Upgrade Notice ==

= 0.1.2 =
For sites whose database refused the plugin a table. Nothing changes for others.

= 0.1.1 =
Drawings of codes no longer take up room in the database. Nothing needs doing: every code looks and scans as before.

= 0.1.0 =
First release.
