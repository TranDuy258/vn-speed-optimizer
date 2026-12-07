=== VN Speed Optimizer ===
Contributors: tranduy258
Tags: speed, performance, cache, optimization, lcp
Requires at least: 6.0
Tested up to: 7.1
Requires PHP: 8.0
Stable tag: 1.2.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html
Text Domain: vn-speed-optimizer
Domain Path: /languages

Local-first WordPress performance tools including page cache, asset controls, lazy loading, and technical diagnostics.

== Description ==

VN Speed Optimizer Free is a local-first WordPress performance plugin. Its cache and optimization controls work without a VN-Nexus account or Edge contribution. Exact results depend on the web server, theme, plugins, and enabled settings; verify changes on staging.

= Free Edition =

* **Page cache and purge controls** - Generate cached HTML and clear affected cache after content changes. Direct web-server delivery depends on compatible hosting rules.
* **CSS and JavaScript controls** - Configure minification, deferred or delayed loading, and related optimizations where supported. Test exclusions and interactions on the site.
* **Media and font controls** - Configure lazy loading, image format support, font handling, and preload behavior.
* **WooCommerce-aware cache rules** - Bypass personalized cart, checkout, account, and other excluded requests.
* **Database maintenance** - Review and run supported cleanup actions from WordPress administration.
* **Technical SEO and schema tools** - Inspect technical settings and structured-data output. These tools do not guarantee indexing or rankings.
* **Optional Global Edge connection** - Local optimization remains available when remote services are unpaired or unavailable.

= Community sharing and Pro / Agency =

Community asset sharing is optional and off by default. After pairing, enabling sharing, and confirming redistribution rights, an administrator may select eligible public raster images or WOFF2 files. The origin server uploads only those selected files and basic asset metadata to VN-Nexus Edge; quotas apply. Turning sharing off stops new uploads and queues revocation. This release does not share HTML, CSS, JavaScript, shop/customer/visitor data, or visitor-browser resources, and does not provide browser-to-browser delivery.

Pro / Agency will be a separately installed add-on connected to VN-Nexus Global Edge. Paid Pro will not require resource sharing. This WordPress.org plugin does not contain hidden Pro code and does not download, install, or update executable Pro code. The Pro add-on and its account/download service are not available yet. Check the [VN Speed Optimizer product page](https://vn-nexus.com/vnspo-pro) for availability. Edge AI, package delivery, and other remote features remain subject to service terms, explicit setup, and documented data handling.

= Compatibility and verification =

* Page-cache bypass rules are intended to protect logged-in, cart, checkout, account, and other personalized requests.
* Server-level cache delivery is host-dependent. A plugin cache marker alone does not prove PHP is bypassed.
* Optimization settings can affect layout or interactions. Change them incrementally and keep a staging copy for verification.
* Performance gains, search indexing, and ranking changes depend on the site and are not guaranteed.

== Installation ==

1. Upload the `vn-speed-optimizer` folder to `/wp-content/plugins/`
2. Activate through the Plugins menu in WordPress
3. Follow the Setup Wizard to choose an initial configuration
4. Or navigate to Settings > VN Speed Optimizer to configure manually

= Setup Wizard =

The Setup Wizard guides you through initial configuration with three presets:

* **Safe** - Minimal optimizations for compatibility
* **Balanced** - A middle-ground starting point
* **Aggressive** - More changes; test compatibility carefully

== Frequently Asked Questions ==

= Does Free require Edge pairing or resource sharing? =

No. Local features work without Edge pairing. Community asset sharing stays off until an administrator pairs the site, enables sharing, selects eligible public files, and confirms redistribution rights. The origin server uploads those selected files to Edge; visitor browsers are not used to transfer assets.

= Why is image conversion unavailable? =

Conversion requires PHP GD or Imagick with support for the selected format. WebP needs WebP support in the image library; AVIF needs GD's imageavif() or Imagick AVIF support. Ask the host to enable the required capability; the plugin cannot install PHP extensions.

= Can this affect the site? =

Yes. Cache and asset settings may interact with themes, plugins, or checkout flows. Start with Safe settings and verify on staging. Disable another page-cache plugin while comparing results.

= Where can I get Pro? =

A separate Pro add-on is planned and is not available yet. See the [product page](https://vn-nexus.com/vnspo-pro).

== Changelog ==

= 1.2.0 - 2026-11-17 =
* Added local page cache, cache controls, media tools, technical diagnostics, and optional Edge features.

== Upgrade Notice ==

= 1.2.0 =
Local-first performance tools with optional, administrator-initiated remote services.

== External Services ==

Local optimization works without remote services. No background Edge policy polling occurs. Remote services run only after the administrator enables a listed feature or starts the described action.

= 1. VN-Nexus Edge (https://edge.vn-nexus.com) =
* Used for pairing, optional aggregate metrics, selected public assets and admin-requested script rules. It receives standard connection data such as origin IP; policy requests contain no page URL/content.
* Pairing sends a one-time code, random site reference and version. Asset sharing sends only files an administrator selects and confirms they may redistribute.
* Privacy: https://vn-nexus.com/vnspo-pro/privacy

= 2. AloNet administrator workspace (https://alonet.vn-nexus.com) =
* Opens in a separate tab after an administrator clicks. The plugin sends no Matrix messages or session keys; the browser connects directly to AloNet. Privacy: https://vn-nexus.com/vnspo-pro/privacy

= 3. YouTube embeds (https://www.youtube-nocookie.com) =
* The browser requests the selected video only after a visitor clicks play. YouTube receives the video ID and ordinary connection metadata. Privacy: https://policies.google.com/privacy

= 4. Optional aggregate metrics =
* Local RUM is off by default. When enabled, configured browser samples go to this WordPress site; URLs are not stored. Edge sharing separately requires consent and pairing, then sends a smoothed site-level LCP summary at most daily. Edge receives standard connection metadata, including origin IP, but no URL, page content, customer data or visitor IP.
* Turn off Local RUM to stop new samples; turn off Aggregate metrics to stop Edge sends. Previously stored local history remains until retention or uninstall.

= 5. Google Fonts and Analytics (https://fonts.googleapis.com, https://www.googletagmanager.com, https://www.google-analytics.com) =
* Fonts are requested when an administrator uses a Google Fonts feature. Local Analytics downloads Google's script only when enabled; configured analytics tags may send visitor events to Google. Privacy: https://policies.google.com/privacy

= 6. Gravatar (https://www.gravatar.com) =
* With Local Gravatar enabled, this site requests and caches avatars. Gravatar receives the avatar hash and ordinary connection metadata. Privacy: https://automattic.com/privacy/

= 7. WebPageTest (https://www.webpagetest.org) =
* A public page URL is sent only when the administrator starts a test. The service returns browser performance results under its own terms. Privacy: https://www.webpagetest.org/privacy.php

= 8. Google Search Console (https://search.google.com/search-console) =
* Optional read-only connection. Nothing is sent until an administrator connects an account or requests a property list or URL inspection. The plugin sends the site origin, selected property, and selected public URL to VN-Nexus Edge; Edge calls the Google Search Console API and keeps Google tokens on the Edge service. Google receives the API request for the selected property or URL.
* Search Console reports are not added to community telemetry or AI prompts. Disconnecting removes this site's stored Edge tokens and reports, but does not revoke a Google application grant shared with other sites. Privacy: https://policies.google.com/privacy

= Privacy Controls =
* Local features do not require pairing, telemetry, or resource sharing.
* Remote features are optional and described above; services receive ordinary connection metadata when used.
* Uninstall removes plugin options, transients, and plugin tables. Shared assets already accepted by Edge may require a separate revocation request.
