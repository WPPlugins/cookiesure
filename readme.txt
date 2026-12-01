=== CookieSure ===
Contributors: cookiesure
Tags: cookie banner, gdpr, google fonts, privacy, cookie consent
Requires at least: 6.9
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 1.0.5
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Fewer cookies, lighter banner. Local Google Fonts, click-to-load embeds, cookieless stats and a cookie banner only when you need one.

== Description ==

CookieSure scans your site, fixes the common privacy problems for you and tells you in plain words whether you need a cookie banner at all.

**Scan.** Opens up to 50 of your pages in your own browser and lists every outside service, cookie and font they load. Nothing is sent to us.

**Fix.** One click each, or Fix all:

* Google Fonts hosted on your own site (or removed).
* YouTube, Vimeo, Google Maps, Spotify, SoundCloud, X, Instagram and TikTok embeds become click-to-load, with a local preview image. Works with the Elementor video widget too.
* Gravatar, WordPress emoji and the WordPress.org DNS prefetch can be switched off.

**Banner, only if you still need one.** Six modern designs (float bar, corner card, bottom sheet, centre with choices, toast, top line), Reject always as big as Accept, categories, Google Consent Mode v2, WP Consent API, rules per region (EU/UK/CH ask first, US opt-out with Global Privacy Control), a consent log without IP addresses and CSV export. Customise colours, font, corners, size, button style, position and texts, or click Match my site. The floating privacy button has its own icon, side and optional label.

**Cookieless stats.** Visitors, page views, bounce rate, who is online now, top pages and entry pages with time on page, sources, countries, devices, browsers and systems, for today, 7 days, 30 days or 12 months, each compared with the period before. No cookies, no IP addresses stored. Plus a dashboard widget.

**Cookie declaration.** A block and the [cookiesure_declaration] shortcode, built from your last scan.

The banner title, message and button texts can be changed in the customizer. Translations come from translate.wordpress.org.

== External services ==

CookieSure does not call home and loads nothing from other servers in your visitors' browsers. Your server contacts these services only when you turn on the matching fix:

* **Google Fonts** (fonts.googleapis.com, fonts.gstatic.com), when "Host Google Fonts on this site" is on: the font CSS and font files your site already uses are downloaded once and then served from your site. Google receives your server's IP address and a browser user agent. [Terms](https://policies.google.com/terms), [Privacy](https://policies.google.com/privacy).
* **YouTube** (i.ytimg.com), when YouTube is click-to-load: the preview image of each video on your pages is downloaded once and stored on your site. [Terms](https://www.youtube.com/t/terms), [Privacy](https://policies.google.com/privacy).
* **Vimeo** (vimeo.com oEmbed API and its image server), when Vimeo is click-to-load: the video's preview image address is looked up and the image is downloaded once. [Terms](https://vimeo.com/terms), [Privacy](https://vimeo.com/privacy).

When a visitor clicks a click-to-load embed, their browser loads that video, map or post from its provider, as your page would have done anyway.

== Source code ==

The admin screens are built with @wordpress/scripts; their unminified source ships in the plugin's src/ folder. The visitor scripts in assets/front/ ship both readable (guard.js, banner.js, embed.js) and minified with terser (*.min.js). To rebuild: `npm install`, then `npm run build`.

The country flags on the Stats screen (assets/flags.webp) are built from flag-icons by Panayiotis Lipiridis (MIT licence, https://github.com/lipis/flag-icons) with src/tools/build-flags.js.

== Installation ==

1. Install CookieSure from Plugins > Add New, or upload the zip.
2. Activate it. The setup opens under CookieSure: start the scan.
3. Apply the fixes you want, then decide on the banner.

To show the cookie declaration, add the "Cookie declaration" block or the [cookiesure_declaration] shortcode to your privacy or cookie page. A "Privacy settings" button anywhere: [cookiesure_settings].

== Privacy ==

CookieSure stores everything in your own WordPress database and sends nothing to us.

* Consent log: an anonymous consent ID, the choice, the allowed categories, the region group, the page path and the time. No IP address, no browser details. Kept for the period you choose (12 months by default).
* Visitor cookie: cookiesure_consent stores the visitor's choice for 12 months. Only set when the banner is on and the visitor makes a choice.
* Stats: daily counts per page, referring site, device type, country, browser and operating system, plus hourly totals and the average time on a page. The country comes from a header your host or CDN sets, or else from the time zone the browser reports; it is never looked up from the IP address. Unique visitors are counted with a hash of IP address and browser using a random key that is replaced every day; the IP address is never stored and the hashes are deleted after two days.

== Screenshots ==

1. Privacy health: what to fix, what is already fine, and Fix all.
2. Scan results: every outside service and cookie your pages load.
3. Fixes: local Google Fonts and click-to-load embeds.
4. Banner customizer with live preview and Match my site.
5. The banner on your site: Reject is always as big as Accept.
6. Privacy settings for visitors, per category.
7. Click-to-load video with a local preview image.
8. Cookieless stats: visitors, pages, sources, countries and devices, compared with the period before.
9. Consent log with CSV export.
10. Setup wizard: Scan, Fix, Banner.

== Frequently Asked Questions ==

= Do I need a cookie banner? =

Run the scan. If nothing on your site needs consent after the fixes, CookieSure says so and you can leave the banner off.

= Does CookieSure make my site legally compliant? =

No plugin can promise that. CookieSure removes common problems and gives you the tools; please check your own situation.

== Changelog ==

= 1.0.5 =
* Scan: trackers the banner holds until consent (scripts with an address, pixels and frames) are found again by the server part of the scan, so the verdict and the cookie declaration stay complete while the banner is on.

= 1.0.4 =
* The banner now also holds tracking pixels and frames (for example the Meta Pixel image and the Tag Manager frame) until the visitor agrees, not only scripts.
* Behind a trusted proxy, X-Forwarded-For is read from the right, so a forged address at the start of the header is ignored.

= 1.0.3 =
* Banner: the "Privacy by CookieSure" link sits on the left under the text.
* Bottom bar design is more compact: less padding, slightly smaller text and buttons.

= 1.0.2 =
* Requires WordPress 6.9: front-end fixes now run through the WordPress template enhancement output buffer instead of an own output buffer.
* Stats table: a short row key replaces the long four-column unique index, so the tables are created on older MySQL setups too; the database version is only saved when every table exists, and an admin notice explains a failure.
* Rate limits of the public stats and consent endpoints use proxy headers only for requests that really come through Cloudflare or a trusted proxy (filter cookiesure_trusted_proxies).

= 1.0.1 =
* Scan: Cloudflare Web Analytics is now recognised (cookieless, no consent needed).
* Scan: cookies that were already in your browser and that no scanned page set are shown as "Only in your browser" and no longer count as unknown.
* Scan: mark an unknown cookie or outside service as Necessary or Ignore; the verdict, privacy health and cookie declaration follow your answer.

= 1.0.0 =
* First release: privacy scan, privacy health with Fix all, local Google Fonts, click-to-load embeds (also the Elementor video widget), Gravatar, emoji and prefetch switches, cookie banner with customizer, Google Consent Mode v2, WP Consent API, region rules with Global Privacy Control, consent log with CSV export, cookieless stats with dashboard widget, cookie declaration block and shortcode, setup wizard, settings export and import.
