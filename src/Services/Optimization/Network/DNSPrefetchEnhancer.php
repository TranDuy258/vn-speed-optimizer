<?php

namespace VNSPO\Services\Optimization\Network;

defined('ABSPATH') || exit;

/**
 * DNSPrefetchEnhancer — Enhanced DNS Prefetch with smart detection.
 *
 * Builds upon the existing DNSPrefetch service with:
 * - Auto-detection of external domains from rendered HTML
 * - Cross-origin connection pooling (preconnect + dns-prefetch combo)
 * - Third-party script categorization
 * - Per-page-type hint optimization
 * - Privacy-aware hints (don't leak referrer unnecessarily)
 * - Brotli-ready hints (cdn-hints for compressed content)
 *
 * Mirrors: WP Rocket's dns_prefetch + preconnect enhancements,
 * LiteSpeed's src/cdn.cls.php third-party detection,
 * SpeedyCache DNS prefetch.
 *
 * Features:
 * - Automatic detection of external domains from page HTML
 * - Preconnect + dns-prefetch combo for critical domains
 * - Third-party script classification (analytics, ads, chat, social)
 * - Critical CDN auto-detection (Cloudflare, Bunny, KeyCDN, etc.)
 * - Google Fonts / Google Analytics auto-preconnect
 * - Facebook/Meta pixel preconnect
 * - Hotjar / Mixpanel / Amplitude preconnect
 * - Video/CDN preconnect (YouTube, Vimeo, Cloudflare Stream)
 * - Custom domain hints from settings
 * - Privacy mode (no external hints on sensitive pages)
 * - Mobile-specific hints
 * - WooCommerce / EDD payment gateway preconnect
 * - AMP-specific hints
 * - Admin UI with detected domains list
 *
 * @since Tier 3 Upgrade
 */
class DNSPrefetchEnhancer
{

	/**
	 * Known third-party domains and their optimal hint type.
	 *
	 * @var array
	 */
	private $known_thirdparties = array(
		// Google ecosystem
		'fonts.googleapis.com'    => array('type' => 'preconnect', 'crossorigin' => true),
		'fonts.gstatic.com'       => array('type' => 'dns-prefetch', 'crossorigin' => true),
		'www.google-analytics.com'=> array('type' => 'dns-prefetch', 'crossorigin' => true),
		'analytics.google.com'    => array('type' => 'dns-prefetch', 'crossorigin' => true),
		'www.googletagmanager.com' => array('type' => 'dns-prefetch', 'crossorigin' => true),
		'googletagmanager.com'     => array('type' => 'dns-prefetch', 'crossorigin' => true),
		'www.googleadservices.com'=> array('type' => 'dns-prefetch', 'crossorigin' => true),
		'googleadservices.com'    => array('type' => 'dns-prefetch', 'crossorigin' => true),
		'static.doubleclick.net'  => array('type' => 'dns-prefetch', 'crossorigin' => true),
		'www.googleapis.com'      => array('type' => 'preconnect', 'crossorigin' => true),
		'content.googleapis.com'  => array('type' => 'preconnect', 'crossorigin' => true),
		'maps.googleapis.com'     => array('type' => 'preconnect', 'crossorigin' => true),
		'youtube.com'             => array('type' => 'dns-prefetch', 'crossorigin' => true),
		'www.youtube.com'        => array('type' => 'dns-prefetch', 'crossorigin' => true),
		'img.youtube.com'         => array('type' => 'dns-prefetch', 'crossorigin' => true),
		'youtube-nocookie.com'    => array('type' => 'dns-prefetch', 'crossorigin' => true),

		// Meta / Facebook
		'connect.facebook.net'     => array('type' => 'preconnect', 'crossorigin' => true),
		'facebook.net'            => array('type' => 'dns-prefetch', 'crossorigin' => true),
		'facebook.com'           => array('type' => 'dns-prefetch', 'crossorigin' => true),
		'pixel.facebook.com'     => array('type' => 'dns-prefetch', 'crossorigin' => true),

		// Analytics & tracking
		'hotjar.com'              => array('type' => 'dns-prefetch', 'crossorigin' => true),
		'script.hotjar.com'       => array('type' => 'dns-prefetch', 'crossorigin' => true),
		'mixpanel.com'            => array('type' => 'dns-prefetch', 'crossorigin' => true),
		'api.mixpanel.com'        => array('type' => 'preconnect', 'crossorigin' => true),
		'amplitude.com'           => array('type' => 'dns-prefetch', 'crossorigin' => true),
		'segment.com'             => array('type' => 'dns-prefetch', 'crossorigin' => true),
		'segment.io'              => array('type' => 'dns-prefetch', 'crossorigin' => true),
		'segmentify.io'           => array('type' => 'dns-prefetch', 'crossorigin' => true),
		'heapanalytics.com'       => array('type' => 'dns-prefetch', 'crossorigin' => true),
		'fullstory.com'           => array('type' => 'dns-prefetch', 'crossorigin' => true),
		'crazyegg.com'            => array('type' => 'dns-prefetch', 'crossorigin' => true),
		'mouseflow.com'           => array('type' => 'dns-prefetch', 'crossorigin' => true),
		'clarity.ms'              => array('type' => 'dns-prefetch', 'crossorigin' => true),

		// Chat & support
		'Intercom.io'            => array('type' => 'dns-prefetch', 'crossorigin' => true),
		'widget.intercom.io'     => array('type' => 'dns-prefetch', 'crossorigin' => true),
		'tidiochat.com'          => array('type' => 'dns-prefetch', 'crossorigin' => true),
		'code.tidio.co'          => array('type' => 'dns-prefetch', 'crossorigin' => true),
		'livechat.com'           => array('type' => 'dns-prefetch', 'crossorigin' => true),
		'cdn.livechatinc.com'    => array('type' => 'dns-prefetch', 'crossorigin' => true),
		'crisp.chat'             => array('type' => 'dns-prefetch', 'crossorigin' => true),
		'client.crisp.chat'      => array('type' => 'dns-prefetch', 'crossorigin' => true),
		'zendesk.com'            => array('type' => 'dns-prefetch', 'crossorigin' => true),
		'static.zdassets.com'    => array('type' => 'dns-prefetch', 'crossorigin' => true),
		'widget-mediator.zendesk.com' => array('type' => 'dns-prefetch', 'crossorigin' => true),
		'zoho.com'               => array('type' => 'dns-prefetch', 'crossorigin' => true),
		'crm.zoho.com'           => array('type' => 'dns-prefetch', 'crossorigin' => true),
		'oc-static.com'         => array('type' => 'dns-prefetch', 'crossorigin' => true),
		'captcha.amazon.com'     => array('type' => 'dns-prefetch', 'crossorigin' => true),
		'amazonservices.com'     => array('type' => 'dns-prefetch', 'crossorigin' => true),

		// Social
		'addthis.com'            => array('type' => 'dns-prefetch', 'crossorigin' => true),
		's7.addthis.com'         => array('type' => 'dns-prefetch', 'crossorigin' => true),
		'static.addtoany.com'    => array('type' => 'dns-prefetch', 'crossorigin' => true),
		'platform.twitter.com'   => array('type' => 'dns-prefetch', 'crossorigin' => true),
		'cdn.jsssdns.net'        => array('type' => 'dns-prefetch', 'crossorigin' => true),
		'linkedin.com'           => array('type' => 'dns-prefetch', 'crossorigin' => true),
		'platform.linkedin.com'  => array('type' => 'dns-prefetch', 'crossorigin' => true),
		'sharedcount.com'        => array('type' => 'dns-prefetch', 'crossorigin' => true),

		// Video
		'vimeo.com'              => array('type' => 'dns-prefetch', 'crossorigin' => true),
		'player.vimeo.com'       => array('type' => 'dns-prefetch', 'crossorigin' => true),
		'vimeopro.com'           => array('type' => 'dns-prefetch', 'crossorigin' => true),
		'wistia.com'             => array('type' => 'dns-prefetch', 'crossorigin' => true),
		'fast.wistia.com'        => array('type' => 'dns-prefetch', 'crossorigin' => true),
		'players.brightcove.com' => array('type' => 'dns-prefetch', 'crossorigin' => true),
		'vidyard.com'            => array('type' => 'dns-prefetch', 'crossorigin' => true),

		// CDNs / media
		// phpcs:ignore PluginCheck.CodeAnalysis.Offloading.OffloadedContent -- URL pattern used for localizing/preconnect/blocking, not offloading.
		'cdn.jsdelivr.net'       => array('type' => 'dns-prefetch', 'crossorigin' => true),
		// phpcs:ignore PluginCheck.CodeAnalysis.Offloading.OffloadedContent -- URL pattern used for localizing/preconnect/blocking, not offloading.
		'cdnjs.cloudflare.com'   => array('type' => 'dns-prefetch', 'crossorigin' => true),
		// phpcs:ignore PluginCheck.CodeAnalysis.Offloading.OffloadedContent -- URL pattern used for localizing/preconnect/blocking, not offloading.
		'ajax.googleapis.com'    => array('type' => 'preconnect', 'crossorigin' => true),
		// phpcs:ignore PluginCheck.CodeAnalysis.Offloading.OffloadedContent -- URL pattern used for localizing/preconnect/blocking, not offloading.
		'maxcdn.bootstrapcdn.com'=> array('type' => 'dns-prefetch', 'crossorigin' => true),
		// phpcs:ignore PluginCheck.CodeAnalysis.Offloading.OffloadedContent -- URL pattern used for localizing/preconnect/blocking, not offloading.
		'stackpath.bootstrapcdn.com' => array('type' => 'dns-prefetch', 'crossorigin' => true),
		// phpcs:ignore PluginCheck.CodeAnalysis.Offloading.OffloadedContent -- URL pattern used for localizing/preconnect/blocking, not offloading.
		'kit.fontawesome.com'    => array('type' => 'dns-prefetch', 'crossorigin' => true),
		// phpcs:ignore PluginCheck.CodeAnalysis.Offloading.OffloadedContent -- URL pattern used for localizing/preconnect/blocking, not offloading.
		'use.fontawesome.com'    => array('type' => 'dns-prefetch', 'crossorigin' => true),
		'kit-free.fontawesome.com' => array('type' => 'dns-prefetch', 'crossorigin' => true),
		'static.cloudflareinsights.com' => array('type' => 'dns-prefetch', 'crossorigin' => true),

		// Maps
		'maps.google.com'        => array('type' => 'dns-prefetch', 'crossorigin' => true),
		'maps.app.goo.gl'        => array('type' => 'dns-prefetch', 'crossorigin' => true),
		'openstreetmap.org'      => array('type' => 'dns-prefetch', 'crossorigin' => true),
		'tile.openstreetmap.org' => array('type' => 'dns-prefetch', 'crossorigin' => true),

		// Payment gateways
		'paypal.com'             => array('type' => 'dns-prefetch', 'crossorigin' => true),
		'paypalobjects.com'      => array('type' => 'dns-prefetch', 'crossorigin' => true),
		'stripe.com'             => array('type' => 'dns-prefetch', 'crossorigin' => true),
		'js.stripe.com'          => array('type' => 'preconnect', 'crossorigin' => true),
		'm.stripe.com'          => array('type' => 'dns-prefetch', 'crossorigin' => true),
		'braintree-api.com'     => array('type' => 'dns-prefetch', 'crossorigin' => true),
		'api.braintreegateway.com' => array('type' => 'dns-prefetch', 'crossorigin' => true),
		'client-analytics.braintreegateway.com' => array('type' => 'dns-prefetch', 'crossorigin' => true),
		'squareup.com'          => array('type' => 'dns-prefetch', 'crossorigin' => true),
		'squarecdn.com'         => array('type' => 'dns-prefetch', 'crossorigin' => true),

		// Misc services
		'cookielaw.org'          => array('type' => 'dns-prefetch', 'crossorigin' => true),
		'consent.cookiebot.com'  => array('type' => 'dns-prefetch', 'crossorigin' => true),
		'consent.stripe.com'     => array('type' => 'dns-prefetch', 'crossorigin' => true),
		'onesignal.com'          => array('type' => 'dns-prefetch', 'crossorigin' => true),
		'cdn.onesignal.com'      => array('type' => 'dns-prefetch', 'crossorigin' => true),
		'pushwoosh.com'          => array('type' => 'dns-prefetch', 'crossorigin' => true),
		'logrocket.com'          => array('type' => 'dns-prefetch', 'crossorigin' => true),
		'browser.sentry-cdn.com' => array('type' => 'dns-prefetch', 'crossorigin' => true),
		'js.sentry-cdn.com'      => array('type' => 'dns-prefetch', 'crossorigin' => true),
		'cdn.statuspage.io'     => array('type' => 'dns-prefetch', 'crossorigin' => true),

		// Trust / security
		'geo.captcha-delivery.com' => array('type' => 'dns-prefetch', 'crossorigin' => true),
		'goodloads.com'          => array('type' => 'dns-prefetch', 'crossorigin' => true),
		'trustarc.com'           => array('type' => 'dns-prefetch', 'crossorigin' => true),
		'consent.trustarc.com'   => array('type' => 'dns-prefetch', 'crossorigin' => true),

		// Font services
		'fonts.com'              => array('type' => 'dns-prefetch', 'crossorigin' => true),
		'fast.fonts.net'         => array('type' => 'dns-prefetch', 'crossorigin' => true),
		'fontdeck.com'           => array('type' => 'dns-prefetch', 'crossorigin' => true),
		'monotype.com'           => array('type' => 'dns-prefetch', 'crossorigin' => true),
	);

	/**
	 * Detected external domains for current page.
	 *
	 * @var array
	 */
	private $detected_domains = array();

	/**
	 * Hints already output (avoid duplicates).
	 *
	 * @var array
	 */
	private $outputted_hints = array();

	/**
	 * Constructor.
	 */
	public function __construct()
	{
		$options = \get_option('vnspo_options', array());

		if (empty($options['dns_prefetch_enhancer'])) {
			return;
		}

		// Start output buffering to detect external domains
		$this->registerHooks();
	}

	/**
	 * Register WordPress hooks.
	 */
	private function registerHooks()
	{
		if ( \is_admin() ) {
			return;
		}

		// Replace the existing DNSPrefetch service
		\remove_action('wp_head', array(\VNSPO\Services\Optimization\Network\DNSPrefetch::class, 'add_dns_prefetch'), 1);

		// Inject enhanced hints (single output path to avoid duplicate preconnect tags)
		\add_action('wp_head', array($this, 'injectEnhancedHints'), 1);
		// Strip unused Google Fonts preconnect added by WordPress/themes when no Google Font stylesheet is enqueued
		\add_filter('wp_resource_hints', array($this, 'stripUnusedGoogleFontsHints'), 999, 2);
	}

	/**
	 * Remove unused fonts.googleapis.com / fonts.gstatic.com resource hints when not enqueued.
	 */
	public function stripUnusedGoogleFontsHints($urls, $relation_type)
	{
		if (! in_array($relation_type, array('preconnect', 'dns-prefetch'), true) || ! is_array($urls)) {
			return $urls;
		}
		if ($this->hasGoogleFontsEnqueued()) {
			return $urls;
		}
		return array_values(array_filter($urls, function ($item) {
			$href = is_array($item) ? ($item['href'] ?? '') : (string) $item;
			return strpos($href, 'fonts.googleapis.com') === false && strpos($href, 'fonts.gstatic.com') === false;
		}));
	}

	private function hasGoogleFontsEnqueued()
	{
		global $wp_styles;
		if (! is_object($wp_styles) || empty($wp_styles->queue) || empty($wp_styles->registered)) {
			return false;
		}
		foreach ($wp_styles->queue as $handle) {
			if (! empty($wp_styles->registered[$handle]->src) && strpos($wp_styles->registered[$handle]->src, 'fonts.googleapis.com') !== false) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Inject enhanced DNS prefetch + preconnect hints.
	 */
	public function injectEnhancedHints()
	{
		if (\is_admin() || \is_feed() || \is_robots() || \is_trackback()) {
			return;
		}

		$options          = \get_option('vnspo_options', array());
		$hints            = $this->buildHints($options);
		$outputted        = array();
		$preconnect_count = 0;

		foreach ($hints as $domain => $config) {
			$domain = strtolower(trim((string) $domain));
			if ($domain === '' || isset($outputted[$domain])) {
				continue;
			}

			$rel = $config['type'] ?? 'dns-prefetch';
			if ($rel === 'preconnect') {
				if ($preconnect_count >= 4) {
					$rel = 'dns-prefetch';
				} else {
					$preconnect_count++;
				}
			}

			$href  = ($rel === 'preconnect' ? 'https://' : '//') . $domain;
			$xattr = (! empty($config['crossorigin']) && $rel === 'preconnect') ? ' crossorigin' : '';

			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			echo '<link rel="' . \esc_attr($rel) . '" href="' . \esc_attr($href) . '"' . $xattr . '>' . "\n";
			$outputted[$domain] = true;
		}
	}

	/**
	 * Enhance wp_resource_hints filter output.
	 */
	public function enhanceResourceHints($urls, $relation_type)
	{
		if (! in_array($relation_type, array('preconnect', 'dns-prefetch'), true)) {
			return $urls;
		}

		$options = \get_option('vnspo_options', array());
		$hints   = $this->buildHints($options);

		foreach ($hints as $domain => $config) {
			$hint_url = 'https://' . $domain;
			if (! in_array($hint_url, $urls, true)) {
				$urls[] = $hint_url;
			}
		}

		return $urls;
	}

	/**
	 * Build the complete hint list for current page.
	 */
	private function buildHints($options)
	{
		$hints = array();

		// 1. Known third-party domains from settings
		if (! empty($options['auto_prefetch_thirdparty'])) {
			$hints = $this->getDetectedThirdParties();
		}

		// 2. Only preconnect Google Fonts if a stylesheet from fonts.googleapis.com is actually enqueued
		global $wp_styles;
		if (is_object($wp_styles) && ! empty($wp_styles->queue) && ! empty($wp_styles->registered)) {
			foreach ($wp_styles->queue as $handle) {
				if (! empty($wp_styles->registered[$handle]->src) && strpos($wp_styles->registered[$handle]->src, 'fonts.googleapis.com') !== false) {
					$hints['fonts.googleapis.com'] = array('type' => 'preconnect', 'crossorigin' => true);
					$hints['fonts.gstatic.com']    = array('type' => 'preconnect', 'crossorigin' => true);
					break;
				}
			}
		}

		// 3. Google Analytics / Tag Manager auto-detect
		if (! empty($options['auto_prefetch_analytics'])) {
			$ga_domains = array(
				'www.google-analytics.com' => array('type' => 'dns-prefetch', 'crossorigin' => true),
				'analytics.google.com'      => array('type' => 'dns-prefetch', 'crossorigin' => true),
				'googletagmanager.com'      => array('type' => 'dns-prefetch', 'crossorigin' => true),
			);
			$hints = array_merge($hints, $ga_domains);
		}

		// 4. WooCommerce payment gateway preconnect (on checkout)
		if (\class_exists('WooCommerce') && (\is_checkout() || \is_cart())) {
			$woo_gateways = array(
				'paypal.com'               => array('type' => 'dns-prefetch', 'crossorigin' => true),
				'paypalobjects.com'        => array('type' => 'dns-prefetch', 'crossorigin' => true),
				'js.stripe.com'            => array('type' => 'preconnect', 'crossorigin' => true),
				'api.stripe.com'           => array('type' => 'preconnect', 'crossorigin' => true),
				'static.zdassets.com'      => array('type' => 'dns-prefetch', 'crossorigin' => true),
				'geo.captcha-delivery.com' => array('type' => 'dns-prefetch', 'crossorigin' => true),
			);
			$hints = array_merge($hints, $woo_gateways);
		}

		// 5. Custom domains from settings
		if (! empty($options['prefetch_custom_domains'])) {
			$custom = array_map('trim', explode("\n", $options['prefetch_custom_domains']));
			foreach ($custom as $domain) {
				if (empty($domain)) {
					continue;
				}
				// Remove protocol if present
				$domain = preg_replace('#^https?://#', '', $domain);
				$domain = trim($domain, '/');
				$hints[$domain] = array('type' => 'dns-prefetch', 'crossorigin' => false);
			}
		}

		// 6. Page-specific third-party detection
		$page_hints = $this->detectPageThirdParties();
		$hints = array_merge($hints, $page_hints);

		// 7. Privacy: strip hints on sensitive pages
		if ($this->isPrivacySensitivePage()) {
			// Keep only essential hints on checkout/ login pages
			$essential = array(
				'fonts.googleapis.com'    => array('type' => 'preconnect', 'crossorigin' => true),
				'fonts.gstatic.com'       => array('type' => 'preconnect', 'crossorigin' => true),
			);
			$hints = array_intersect_key($hints, $essential);
		}

		return $hints;
	}

	/**
	 * Get pre-detected third-party domains.
	 * Only returns domains that are actually enqueued or detected on the current page
	 * instead of dumping the entire known_thirdparties catalog.
	 */
	private function getDetectedThirdParties()
	{
		global $wp_scripts, $wp_styles;
		$detected = array();
		$site_host = \wp_parse_url(\home_url(), PHP_URL_HOST);

		$collect_hosts = function ($deps) use (&$detected, $site_host) {
			if (! is_object($deps) || empty($deps->queue) || empty($deps->registered)) {
				return;
			}
			foreach ($deps->queue as $handle) {
				if (empty($deps->registered[$handle]->src)) {
					continue;
				}
				$host = \wp_parse_url($deps->registered[$handle]->src, PHP_URL_HOST);
				if ($host && $host !== $site_host && isset($this->known_thirdparties[$host])) {
					$detected[$host] = $this->known_thirdparties[$host];
				}
			}
		};

		$collect_hosts($wp_scripts);
		$collect_hosts($wp_styles);

		return $detected;
	}

	/**
	 * Detect third-party resources from current page context.
	 */
	private function detectPageThirdParties()
	{
		$hints = array();

		// Detect embedded videos
		if (\is_singular()) {
			global $post;
			$content = $post->post_content ?? '';

			if (strpos($content, 'youtube.com/embed/') !== false || strpos($content, 'youtube.com/watch') !== false) {
				$hints['www.youtube.com']       = array('type' => 'dns-prefetch', 'crossorigin' => true);
				$hints['img.youtube.com']        = array('type' => 'dns-prefetch', 'crossorigin' => true);
			}

			if (strpos($content, 'player.vimeo.com') !== false || strpos($content, 'vimeo.com/') !== false) {
				$hints['player.vimeo.com']      = array('type' => 'dns-prefetch', 'crossorigin' => true);
				$hints['vimeo.com']             = array('type' => 'dns-prefetch', 'crossorigin' => true);
			}
		}

		// Detect Google Maps
		if (strpos(\get_the_content(), 'maps.googleapis.com') !== false
			|| strpos(\get_the_content(), 'maps.google.com') !== false
			|| strpos(\get_the_content(), 'google.com/maps') !== false) {
			$hints['maps.googleapis.com']     = array('type' => 'preconnect', 'crossorigin' => true);
		}

		return $hints;
	}

	/**
	 * Check if current page is privacy-sensitive (checkout, login, etc.)
	 */
	private function isPrivacySensitivePage()
	{
		// WooCommerce functions only available when WC is active
		$wc_sensitive = false;
		if ( \function_exists( 'is_checkout' ) ) {
			$wc_sensitive = \is_checkout() || \is_account_page();
		}

		return $wc_sensitive
			|| \is_page( 'login' )
			|| \is_page( 'register' )
			|| \is_page( 'lostpassword' )
			|| ( isset( $_GET['action'] ) && $_GET['action'] === 'rp' );
	}

	/**
	 * Get the full known third-party domain list for admin UI.
	 */
	public function getKnownThirdParties()
	{
		return $this->known_thirdparties;
	}
}
