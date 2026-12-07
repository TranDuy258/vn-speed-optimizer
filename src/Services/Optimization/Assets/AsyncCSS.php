<?php

namespace VNSPO\Services\Optimization\Assets;

defined('ABSPATH') || exit;

/**
 * AsyncCSS — Asynchronous CSS Loading via preload + onload pattern.
 *
 * Mirrors the approach used by SpeedyCache Pro, WP Rocket, and LiteSpeed:
 * 1. Converts <link rel="stylesheet"> to <link rel="preload" as="style"> in <head>
 * 2. Adds onload handler to swap rel="stylesheet" when loaded
 * 3. Falls back to noscript for no-JS environments
 *
 * This eliminates render-blocking CSS and improves FCP/LCP significantly.
 *
 * @since Tier 1 Upgrade
 */
class AsyncCSS
{

	/**
	 * Excluded handles from async CSS loading.
	 *
	 * @var array
	 */
	private $excluded_handles = array(
		'wp-block-library',
		'wp-block-library-theme',
		'wc-block-style',
		'wc-blocks-style',
		'wp-mediaelement',
		'jquery-ui-style',
		'dashicons',
		// WordPress admin bar (visible on frontend for admins) — MUST stay sync
		'admin-bar',
		// Flatsome theme — must load synchronously or page goes blank
		'flatsome',
		'flatsome-main',
		'flatsome-shop',
		'flatsome-woocommerce',
		'flatsome-style',
		// WooCommerce inline/critical
		'woocommerce-inline',
		'woocommerce-general',
		// Contact Form 7
		'contact-form-7',
	);

	/**
	 * Excluded URL patterns.
	 *
	 * @var array
	 */
	private $excluded_patterns = array(
		'admin-bar',
		'admin-bar.min',
		'flatsome',
		'flatsome-shop',
		'flatsome-child',
		'elementor',
		'vc_',
		'bsf-core',
		'font-awesome',
		'fontawesome',
		'woocommerce',
		'wc-',
		'style.css',
		'/themes/',
		'dashicons',
		'contact-form-7',
	);

	/**
	 * Constructor.
	 */
	public function __construct()
	{
		$options = \get_option('vnspo_options', array());

		if (empty($options['async_css']) && empty($options['async_css_v2'])) {
			return;
		}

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

		\add_filter('style_loader_tag', array($this, 'processStyleTag'), 10, 4);
		\add_action('wp_head', array($this, 'injectPolyfillScript'), 999);

		// Signal that AsyncCSS is active so other services skip style_loader_tag
		\add_filter('vnspo_async_css_active', '__return_true');
	}

	/**
	 * Process style tag to make it async.
	 *
	 * @param string $tag    Style tag HTML.
	 * @param string $handle Style handle.
	 * @param string $href   Style URL.
	 * @param string $media  Media attribute.
	 * @return string
	 */
	public function processStyleTag($tag, $handle, $href, $media)
	{
		// is_feed() must not be called before the query is run — use did_action guard
		if (\is_admin() || \is_embed()) {
			return $tag;
		}
		if (\did_action('wp') && \is_feed()) {
			return $tag;
		}

		// Skip if excluded handle
		if ($this->isExcludedHandle($handle)) {
			return $tag;
		}

		// Skip if excluded pattern
		if ($this->isExcludedPattern($href)) {
			return $tag;
		}

		// Skip external stylesheets
		if ($this->isExternalUrl($href)) {
			return $tag;
		}

		// Skip already processed
		if (
			strpos($tag, 'rel="preload"') !== false ||
			strpos($tag, "rel='preload'") !== false ||
			strpos($tag, 'onload=') !== false ||
			strpos($tag, 'data-vnspo-async') !== false
		) {
			return $tag;
		}

		// Skip inline CSS (no href)
		if (empty($href) || $href === '') {
			return $tag;
		}

		$clean_href  = esc_url($href);
		$media_attr  = ! empty($media) && $media !== 'all' ? ' media="' . esc_attr($media) . '"' : '';
		$handle_attr = ' id="' . esc_attr($handle) . '-css"';

		$async_tag = '<link rel="preload" as="style"' . $handle_attr
			. ' href="' . $clean_href . '"'
			. $media_attr
			. ' onload="this.onload=null;this.rel=&#39;stylesheet&#39;"'
			. ' data-vnspo-async="1">' . "\n";

		// phpcs:ignore WordPress.WP.EnqueuedResources.NonEnqueuedStylesheet -- Noscript fallback for already-enqueued stylesheet.
		$noscript_fallback = '<noscript><link rel="stylesheet"' . $handle_attr
			. ' href="' . $clean_href . '"' . $media_attr . '></noscript>' . "\n";

		return $async_tag . $noscript_fallback;
	}

	/**
	 * @deprecated No longer used — FOUC via opacity:0 is too dangerous.
	 */
	public function injectFallbackNoscriptStyle()
	{
		// no-op: removed to prevent page going invisible on JS errors
	}

	/**
	 * Inject the CSS-loaded polyfill directly into wp_head at priority 999
	 * (after all stylesheets are printed). Using wp_head avoids the script
	 * being buffered/cut mid-output which caused SyntaxError: Unexpected end of input.
	 *
	 * @return void
	 */
	public function injectPolyfillScript()
	{
		if (\is_admin()) {
			return;
		}

		// Simple polyfill: swap preload -> stylesheet once loaded.
		// NO opacity/visibility hiding — safe even if JS fails.
		$polyfill  = '(function(){';
		$polyfill .= 'var links=document.querySelectorAll("link[rel=preload][as=style]");';
		$polyfill .= 'if(!links.length){return;}';
		$polyfill .= 'links.forEach(function(link){';
		$polyfill .= 'if(link.sheet){link.rel="stylesheet";return;}';
		$polyfill .= 'link.addEventListener("load",function(){link.rel="stylesheet";});';
		$polyfill .= '});';
		$polyfill .= '})();';

		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Safe internal HTML/asset output.
		echo '<script id="vnspo-async-css-polyfill">' . $polyfill . '</script>' . "\n";
	}

	/**
	 * @deprecated Use injectPolyfillScript (wp_head) instead.
	 */
	public function enqueuePolyfillScript()
	{
		// no-op: moved to injectPolyfillScript() on wp_head hook
	}

	/**
	 * Check if handle is excluded.
	 *
	 * @param string $handle Style handle.
	 * @return bool
	 */
	private function isExcludedHandle($handle)
	{
		foreach ($this->excluded_handles as $excluded) {
			if (stripos($handle, $excluded) !== false) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Check if URL matches excluded pattern.
	 *
	 * @param string $href Style URL.
	 * @return bool
	 */
	private function isExcludedPattern($href)
	{
		foreach ($this->excluded_patterns as $pattern) {
			if (stripos($href, $pattern) !== false) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Check if URL is external.
	 *
	 * @param string $href Style URL.
	 * @return bool
	 */
	private function isExternalUrl($href)
	{
		if (empty($href)) {
			return true;
		}
		$site_url = $this->getSafeSiteUrl();
		return (
			strpos($href, '//') === 0
			|| (strpos($href, 'http') === 0 && strpos($href, $site_url) !== 0)
		);
	}

	/**
	 * Get site URL with fallback validation.
	 *
	 * @return string
	 */
	private function getSafeSiteUrl()
	{
		$site_url = \site_url();
		if (preg_match('/^https?:\/\/0\.0\.0\.1(?::\d+)?/', $site_url)) {
			$home_url = \home_url();
			if (! preg_match('/^https?:\/\/0\.0\.0\.1(?::\d+)?/', $home_url)) {
				return rtrim($home_url, '/');
			}
		}
		return rtrim($site_url, '/');
	}
}
