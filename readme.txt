=== VN Speed Optimizer ===
Contributors: tranduy258
Tags: speed, performance, cache, optimization, lcp
Requires at least: 5.8
Tested up to: 6.9
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

High-performance optimization: Static Cache, Async CSS, LCP Preload.

== Description ==

VN Speed Optimizer accelerates your WordPress site by:
 
 * **Static Page Cache**: Generates static HTML to bypass PHP/MySQL for instant page loads.
 * **Asset Optimization**: Asynchronously loads CSS and defers JavaScript to fix render-blocking resources.
 * **Critical CSS**: Inlines essential styles to improve Largest Contentful Paint (LCP).
 * **Preload LCP**: Manually preload key resources (banners, hero images) to boost Core Web Vitals.
 * **Database Detox**: Automatically cleans transients and revisions.

== Installation ==

1. Upload the plugin folder to `/wp-content/plugins/`
2. Activate the plugin
3. Go to Settings → VN Speed
4. Enter your Edge Worker URL and HMAC Secret
5. Enable auto-upload

== Frequently Asked Questions ==

= What is Edge CDN? =

Edge CDN is Cloudflare's global network that serves your assets from locations closest to your visitors.

= Do I need a Cloudflare account? =

Yes, you need a Cloudflare Workers account with R2 storage enabled.

== Changelog ==

= 2.3.0 =
* NEW: Static HTML Page Cache engine.
* NEW: Asset Optimizer (Async CSS, Defer JS).
* NEW: Manual LCP Preload field.
* FIX: Removed experimental CDN features for stability.

= 1.0.0 =
* Initial release.

== External Services ==

This plugin optimizes assets locally. It may connect to:

1. **Google Fonts/Typekit**: If Font Optimization is enabled, we add `preconnect` hints to these services.
2. **CDN Resources**: If you manually configure the LCP Preload URL to an external specific asset.

* [Documentation](https://vn-speed.ttpdn.com/docs.html)
* [Privacy Policy](https://vn-speed.ttpdn.com/privacy.html)
* [Terms of Service](https://vn-speed.ttpdn.com/terms.html)
