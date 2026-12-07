=== VN Speed Optimizer ===
Contributors: tranduy258
Tags: speed, performance, cache, optimization, lcp
Requires at least: 6.0
Tested up to: 7.1
Requires PHP: 8.0
Stable tag: 1.2.2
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

Pro / Agency (5+ sites, White-Label) is a separately installed add-on connected to VN-Nexus Global Edge. Paid Pro/Agency does not require resource sharing. This WordPress.org plugin contains no hidden Pro code and never downloads or runs remote PHP. See [VN Speed Optimizer Pro / Agency](https://vn-nexus.com/vnspo-pro) for details, terms, and data handling.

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

Choose an initial preset: **Safe**, **Balanced**, **Aggressive**, or **WooCommerce**.

== Frequently Asked Questions ==

= Does Free require Edge pairing or resource sharing? =

No. Local features work without Edge pairing. Community asset sharing stays off until an administrator pairs the site, enables sharing, selects eligible public files, and confirms redistribution rights. The origin server uploads those selected files to Edge; visitor browsers are not used to transfer assets.

= Why is image conversion unavailable? =

Conversion requires PHP GD or Imagick with support for the selected format. WebP needs WebP support in the image library; AVIF needs GD's imageavif() or Imagick AVIF support. Ask the host to enable the required capability; the plugin cannot install PHP extensions.

= Can this affect the site? =

Yes. Cache and asset settings may interact with themes, plugins, or checkout flows. Start with Safe settings and verify on staging. Disable another page-cache plugin while comparing results.

= Where can I get Pro or Agency? =

A separate Pro / Agency (5+ sites, White-Label) add-on is available at [vn-nexus.com/vnspo-pro](https://vn-nexus.com/vnspo-pro).

== Screenshots ==

1. Dashboard overview with Cache Hit Rate, server readiness, and Live TTFB Before/After Speed Proof.
2. Quick Speed Presets (Safe, Balanced, Aggressive, WooCommerce) and Simple/Advanced controls.
3. CSS, JavaScript optimization, media, font, and preload controls.
4. Site Diagnostics and Free vs Pro capability overview.
5. WooCommerce and dynamic-request bypass status.
6. Live LiteSpeed shared-hosting N=15 TTFB and tail-latency benchmark proof (2.81x median speedup, -64.42% TTFB).
7. WooCommerce & authenticated 4/4 dynamic bypass verification and WordPress.org Plugin Check (0 errors).
8. Closed-loop RUM to PreloadQueue architecture and Free 1.2.2 vs Pro 3.x capability overview.

== Changelog ==

= 1.2.2 - 2026-12-06 =
* Hardened LiteSpeed/Apache `server-cache-v4` rewrite rules with consistent WooCommerce bypass conditions and `Header merge Vary Accept-Encoding`.
* Added closed-loop RUM hot-path sanitization (`vnspo_rum_path_recorded`) feeding adaptive `PreloadQueue` load throttling and Live TTFB Before/After Speed Proof in Admin.
* Added real-data Site Diagnostics, Free vs Pro overview, opt-in Vietnam Speed Radar stats, Per-Script Auto-Heal Exclusion, 4 Speed Presets, Safe-Preview rollback, and security hardening (SSRF, CSV export, REST nonces, `uninstall.php`).

== Upgrade Notice ==

= 1.2.2 =
Adds live site diagnostics, local RUM Auto-Priority Elements, opt-in Speed Radar, Safe-Preview rollback, and WordPress.org compliance hardening.

== External Services ==

Local optimization works without remote services. No background Edge policy polling occurs. Remote services run only after the administrator enables a listed feature or starts the described action.

= 1. VN-Nexus Edge & Speed Radar (https://edge.vn-nexus.com, https://vn-nexus.com/radar) =
* Used for pairing, opt-in aggregate metrics, Speed Radar stats (`/api/v1/radar/stats`), admin-selected public assets, and script rules.
* Pairing sends a one-time code, random site reference, and version. Policy/Radar requests send no visitor PII. Privacy: https://vn-nexus.com/vnspo-pro/privacy | Terms: https://vn-nexus.com/vnspo-pro/terms

= 2. AloNet administrator workspace (https://alonet.vn-nexus.com) =
* Opens in a separate tab when clicked. Sends no Matrix messages or keys. Privacy: https://vn-nexus.com/vnspo-pro/privacy | Terms: https://vn-nexus.com/vnspo-pro/terms

= 3. YouTube embeds (https://www.youtube-nocookie.com) =
* Requested only when a visitor clicks play (video ID + connection metadata). Privacy: https://policies.google.com/privacy | Terms: https://www.youtube.com/t/terms

= 4. Optional aggregate metrics & Speed Radar =
* Local RUM is off by default; stored locally without full URLs. Edge metrics and Speed Radar require opt-in consent (`vnspeed_edge_metrics_consent`) and pairing, sending a smoothed site LCP summary at most daily. Disabling stops future sends.

= 5. Google Fonts and Analytics (https://fonts.googleapis.com, https://www.googletagmanager.com, https://www.google-analytics.com) =
* Fonts/Analytics load only when enabled by the administrator. Privacy: https://policies.google.com/privacy | Terms: https://policies.google.com/terms

= 6. Gravatar (https://www.gravatar.com) =
* With Local Gravatar enabled, caches avatars using email hashes. Privacy: https://automattic.com/privacy/ | Terms: https://wordpress.com/tos/

= 7. WebPageTest (https://www.webpagetest.org) =
* Public URL is sent only when an admin triggers a test. Privacy: https://www.webpagetest.org/privacy.php

= 8. Google Search Console (https://search.google.com/search-console) =
* Optional read-only connection on explicit admin action; tokens stay on Edge and are not shared with telemetry/AI. Disconnecting clears stored site tokens/reports. Privacy: https://policies.google.com/privacy | Terms: https://policies.google.com/terms

= Privacy Controls =
* Local features do not require pairing, telemetry, or resource sharing.
* Remote features are optional and described above; services receive ordinary connection metadata when used.
* Uninstall removes plugin options, transients, and plugin tables. Shared assets already accepted by Edge may require a separate revocation request.
