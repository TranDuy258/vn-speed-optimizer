<?php

namespace VNSPO\Services\Optimization\Assets;

use VNSPO\Services\Core\BaseService;

if (! defined('ABSPATH')) {
	exit;
}

/**
 * Asset Manager Service
 *
 * Handles CSS and JavaScript optimization:
 * - Minification
 * - Concatenation
 * - Async/Defer loading
 * - Critical CSS extraction
 * - Head cleanup
 *
 * @package VNSPO\Services
 * @since 1.2.0
 */
class AssetManager extends BaseService
{


	/**
	 * Minified assets cache directory
	 *
	 * @var string
	 */
	private $cache_dir;

	/**
	 * Minified assets cache URL
	 *
	 * @var string
	 */
	private $cache_url;

	/**
	 * Constructor
	 */
	public function __construct()
	{
		// Initialize cache directories
		$upload_dir      = \wp_upload_dir();
		$this->cache_dir = $upload_dir['basedir'] . '/vnspo-cache/assets/';
		$this->cache_url = $upload_dir['baseurl'] . '/vnspo-cache/assets/';

		// Ensure cache directory exists
		if (! file_exists($this->cache_dir)) {
			wp_mkdir_p($this->cache_dir);
		}

		parent::__construct(''); // Always enabled
	}

	/**
	 * Initialize service hooks
	 *
	 * @return void
	 */
	protected function init()
	{
		// Head cleanup (always enabled)
		\add_action('after_setup_theme', array($this, 'cleanupHead'));
		\add_action('wp_enqueue_scripts', array($this, 'dequeueUnusedAssets'), 100);

		// CSS Optimization
		if ($this->getOption('minify_css')) {
			\add_filter('style_loader_tag', array($this, 'optimizeStyleTag'), 10, 4);
		}

		// JS Optimization
		if ($this->getOption('minify_js')) {
			\add_filter('script_loader_tag', array($this, 'optimizeScriptTag'), 10, 4);
		}

		// Defer non-critical JS
		if ($this->getOption('defer_js')) {
			\add_filter('script_loader_tag', array($this, 'deferJavaScript'), 20, 2);
		}

		// Remove query strings from static resources
		if ($this->getOption('remove_query_strings')) {
			\add_filter('script_loader_src', array($this, 'removeQueryStrings'), 15, 1);
			\add_filter('style_loader_src', array($this, 'removeQueryStrings'), 15, 1);
		}

		// Inline Critical CSS
		if ($this->getOption('critical_css')) {
			\add_action('wp_head', array($this, 'injectCriticalCSS'), 1);
		}

		// Preload LCP Image
		if ($this->getOption('preload_lcp_url')) {
			\add_action('wp_head', array($this, 'injectLCPPreload'), 0);
		}

		// Preconnect Hints
		if ($this->getOption('preconnect_domains')) {
			\add_filter('wp_resource_hints', array($this, 'injectPreconnectHints'), 10, 2);
		}

		// Optimize LCP Image Tag (Fetch Priority + No Lazy Load)
		if ($this->getOption('preload_lcp_url')) {
			\add_filter('wp_content_img_tag', array($this, 'optimizeLCPImageTag'), 10, 3);
		}
	}

	/**
	 * Cleanup WordPress head
	 *
	 * @return void
	 */
	public function cleanupHead()
	{
		// Remove emoji script
		remove_action('wp_head', 'print_emoji_detection_script', 7);
		remove_action('wp_print_styles', 'print_emoji_styles');

		// Remove WP Version
		remove_action('wp_head', 'wp_generator');

		// Remove wlwmanifest
		remove_action('wp_head', 'wlwmanifest_link');

		// Remove RSD link
		remove_action('wp_head', 'rsd_link');

		// Remove shortlink
		remove_action('wp_head', 'wp_shortlink_wp_head');
	}

	/**
	 * Dequeue unused assets
	 *
	 * @return void
	 */
	public function dequeueUnusedAssets()
	{
		// Dequeue Gutenberg blocks on frontend if not needed
		if (! is_singular() || ! has_blocks()) {
			wp_dequeue_style('wp-block-library');
			wp_dequeue_style('wp-block-library-theme');
			wp_dequeue_style('wc-block-style'); // WooCommerce blocks
		}
	}

	/**
	 * Optimize style tag
	 *
	 * @param string $html Style tag HTML
	 * @param string $handle Style handle
	 * @param string $href Style URL
	 * @param string $media Media attribute
	 * @return string
	 */
	public function optimizeStyleTag($html, $handle, $href, $media)
	{
		// Critical: Do not touch Admin scripts
		if (\is_admin()) {
			return $html;
		}

		// Skip if external or already minified
		if ($this->isExternalAsset($href) || strpos($href, '.min.css') !== false) {
			return $html;
		}

		$minified_url = $this->minifyCSS($href, $handle);

		if ($minified_url) {
			$html = str_replace($href, $minified_url, $html);
		}

		return $html;
	}

	/**
	 * Optimize script tag
	 *
	 * @param string $html Script tag HTML
	 * @param string $handle Script handle
	 * @param string $src Script URL (optional in WP 6.9+)
	 * @return string
	 */
	public function optimizeScriptTag($html, $handle, $src = '')
	{
		// Critical: Do not touch Admin scripts
		if (\is_admin()) {
			return $html;
		}

		// WP 6.9+ may only pass 3 args, older versions pass 4
		if (empty($src)) {
			// Extract src from HTML if not provided
			if (preg_match('/src=["\']([^"\']+)["\']/', $html, $matches)) {
				$src = $matches[1];
			} else {
				return $html;
			}
		}
		// Skip if external or already minified
		if ($this->isExternalAsset($src) || strpos($src, '.min.js') !== false) {
			return $html;
		}

		$minified_url = $this->minifyJS($src, $handle);

		if ($minified_url) {
			$html = str_replace($src, $minified_url, $html);
		}

		return $html;
	}

	/**
	 * Defer JavaScript execution
	 *
	 * @param string $tag Script tag
	 * @param string $handle Script handle
	 * @return string
	 */
	public function deferJavaScript($tag, $handle)
	{
		if (\is_admin()) {
			return $tag;
		}

		// Don't defer jQuery or critical scripts
		$excluded = array(
			'jquery',
			'jquery-core',
			'jquery-migrate',
			'wp-i18n',
			'wp-hooks',
			'wp-api-fetch',
			'wp-data', // Core WP deps
			'lodash',
			'underscore', // Utils
			'flatsome-js',
			'flatsome-theme-js', // Theme specific criticals
			'contact-form-7', // Common plugin
			'google-maps',
			'google-map',
			'gmaps', // Google Maps Handles
		);

		if (in_array($handle, $excluded)) {
			return $tag;
		}

		// Exclude Google Maps by Source (Catch-all)
		if (strpos($tag, 'maps.googleapis.com') !== false || strpos($tag, 'google.com/maps') !== false) {
			return $tag;
		}

		// Don't defer if already has async/defer
		if (strpos($tag, 'defer') !== false || strpos($tag, 'async') !== false) {
			return $tag;
		}

		return str_replace(' src', ' defer src', $tag);
	}

	/**
	 * Remove query strings from static resources
	 *
	 * @param string $src Asset URL
	 * @return string
	 */
	public function removeQueryStrings($src)
	{
		if (strpos($src, '?ver=') !== false) {
			$src = remove_query_arg('ver', $src);
		}

		return $src;
	}

	/**
	 * Inject Critical CSS into head
	 *
	 * @return void
	 */
	public function injectCriticalCSS()
	{
		$css = $this->getOption('critical_css_data');

		if (! empty($css)) {
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			echo '<style id="vnspo-critical-css">' . \wp_strip_all_tags($css) . '</style>';
		}
	}

	/**
	 * Inject LCP Preload link
	 *
	 * @return void
	 */
	public function injectLCPPreload()
	{
		$url = $this->normalizePreloadUrl($this->getOption('preload_lcp_url'));

		if (! empty($url)) {
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			echo '<link rel="preload" href="' . \esc_url($url) . '" as="image" />';
		}
	}

	/**
	 * Inject Preconnect Headers
	 *
	 * @param array  $urls          URLs to print for resource hints.
	 * @param string $relation_type The relation type the URLs are printed for.
	 * @return array
	 */
	public function injectPreconnectHints($urls, $relation_type)
	{
		if ('preconnect' === $relation_type) {
			$domains = $this->getOption('preconnect_domains');
			if (! empty($domains)) {
				$lines = explode("\n", $domains);
				foreach ($lines as $line) {
					$line = trim($line);
					if (! empty($line)) {
						$urls[] = $line;
					}
				}
			}
		}
		return $urls;
	}

	/**
	 * Optimize LCP Image Tag
	 *
	 * - Removes loading="lazy"
	 * - Adds fetchpriority="high"
	 * - Adds loading="eager"
	 *
	 * @param string $filtered_image The full img tag.
	 * @param string $context        The context.
	 * @param int    $attachment_id  The attachment ID.
	 * @return string
	 */
	public function optimizeLCPImageTag($filtered_image, $context, $attachment_id)
	{
		$lcp_url = $this->normalizePreloadUrl($this->getOption('preload_lcp_url'));

		if (empty($lcp_url) || strpos($filtered_image, $lcp_url) === false) {
			return $filtered_image;
		}

		// Remove loading="lazy"
		$filtered_image = str_replace('loading="lazy"', 'loading="eager"', $filtered_image);

		// Add fetchpriority="high" if missing
		if (strpos($filtered_image, 'fetchpriority') === false) {
			$filtered_image = str_replace('<img ', '<img fetchpriority="high" ', $filtered_image);
		}

		return $filtered_image;
	}

	/**
	 * Normalize and validate preload URLs.
	 *
	 * @param string $url Resource URL.
	 * @return string
	 */
	private function normalizePreloadUrl($url)
	{
		$url = trim((string) $url);
		if ($url === '') {
			return '';
		}

		if (strpos($url, '//') === 0) {
			$url = \is_ssl() ? 'https:' . $url : 'http:' . $url;
		} elseif (strpos($url, '/') === 0) {
			$url = \home_url($url);
		}

		$parts = wp_parse_url($url);
		if (empty($parts['scheme']) || empty($parts['host']) || ! in_array(strtolower($parts['scheme']), array('http', 'https'), true)) {
			return '';
		}

		$host = strtolower($parts['host']);
		if ($host === 'localhost' || $host === '0.0.0.0' || $host === '0.0.0.1' || ctype_digit($host)) {
			return '';
		}

		if (filter_var($host, FILTER_VALIDATE_IP) && ! filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
			return '';
		}

		return \esc_url_raw($url);
	}

	/**
	 * Minify CSS file
	 *
	 * @param string $url CSS file URL
	 * @param string $handle CSS handle
	 * @return string|false Minified URL or false on failure
	 */
	private function minifyCSS($url, $handle)
	{
		// Get file path
		$file_path = $this->urlToPath($url);

		if (! $file_path || ! file_exists($file_path)) {
			return false;
		}

		// Check cache
		$cache_key  = 'css_' . md5($file_path . filemtime($file_path));
		$cached_url = $this->getCache($cache_key);

		if ($cached_url) {
			return $cached_url;
		}

		// Read CSS content
		$css = file_get_contents($file_path);

		if ($css === false) {
			return false;
		}

		// Minify CSS
		$minified = $this->minifyCSSContent($css);

		// Save minified version
		$minified_file = $this->cache_dir . $handle . '-' . md5($css) . '.min.css';

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Saving minified CSS cache
		if (file_put_contents($minified_file, $minified) === false) {
			return false;
		}

		$minified_url = $this->cache_url . basename($minified_file);

		// Cache URL
		$this->setCache($cache_key, $minified_url, DAY_IN_SECONDS);

		return $minified_url;
	}

	/**
	 * Minify JavaScript file
	 *
	 * @param string $url JS file URL
	 * @param string $handle JS handle
	 * @return string|false Minified URL or false on failure
	 */
	private function minifyJS($url, $handle)
	{
		// Get file path
		$file_path = $this->urlToPath($url);

		if (! $file_path || ! file_exists($file_path)) {
			return false;
		}

		// Check cache
		$cache_key  = 'js_' . md5($file_path . filemtime($file_path));
		$cached_url = $this->getCache($cache_key);

		if ($cached_url) {
			return $cached_url;
		}

		// Read JS content
		$js = file_get_contents($file_path);

		if ($js === false) {
			return false;
		}

		// Minify JS
		$minified = $this->minifyJSContent($js);

		// Save minified version
		$minified_file = $this->cache_dir . $handle . '-' . md5($js) . '.min.js';

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Saving minified JS cache
		if (file_put_contents($minified_file, $minified) === false) {
			return false;
		}

		$minified_url = $this->cache_url . basename($minified_file);

		// Cache URL
		$this->setCache($cache_key, $minified_url, DAY_IN_SECONDS);

		return $minified_url;
	}

	/**
	 * Minify CSS content
	 *
	 * @param string $css CSS content
	 * @return string Minified CSS
	 */
	private function minifyCSSContent($css)
	{
		// Remove comments
		$css = preg_replace('!/\*[^*]*\*+([^/][^*]*\*+)*/!', '', $css);

		// Remove whitespace
		$css = str_replace(array("\r\n", "\r", "\n", "\t", '  ', '    ', '    '), '', $css);

		// Remove space after colons
		$css = str_replace(': ', ':', $css);

		// Remove space before and after {, }, ;, ,
		$css = str_replace(array(' {', '{ ', ' }', '} ', ' ;', '; ', ' ,', ', '), array('{', '{', '}', '}', ';', ';', ',', ','), $css);

		return trim($css);
	}

	/**
	 * Minify JavaScript content
	 *
	 * @param string $js JavaScript content
	 * @return string Minified JavaScript
	 */
	private function minifyJSContent($js)
	{
		// Remove single-line comments (//...)
		$js = preg_replace('~//[^\n]*~', '', $js);

		// Remove multi-line comments (/* ... */)
		$js = preg_replace('~/\*.*?\*/~s', '', $js);

		// Remove whitespace
		$js = preg_replace('~\s+~', ' ', $js);

		// Remove space around operators
		$js = preg_replace('~\s*([\{\}\(\)\;\,\:\=\+\-\*\/\&\|\!\<\>])\s*~', '$1', $js);

		return trim($js);
	}

	/**
	 * Convert URL to file path
	 *
	 * @param string $url Asset URL
	 * @return string|false File path or false
	 */
	private function urlToPath($url)
	{
		// Remove query string
		$url = strtok($url, '?');

		// Get site URL and ABSPATH
		$site_url = $this->getSafeSiteUrl();
		$abspath  = ABSPATH;

		// Check if URL is from this site
		if (strpos($url, $site_url) !== 0) {
			return false;
		}

		// Convert URL to path
		$path = str_replace($site_url, $abspath, $url);
		$path = str_replace('/', DIRECTORY_SEPARATOR, $path);

		return $path;
	}

	/**
	 * Get site URL with fallback validation.
	 * Prevents returning 0.0.0.1 or other invalid URLs when WordPress home option is misconfigured.
	 *
	 * @return string
	 */
	private function getSafeSiteUrl()
	{
		$site_url = site_url();

		// If site URL resolves to a placeholder/misconfigured IP, use home_url as fallback
		if (preg_match('/^https?:\/\/0\.0\.0\.1(?::\d+)?/', $site_url)) {
			$home_url = home_url();
			if (! preg_match('/^https?:\/\/0\.0\.0\.1(?::\d+)?/', $home_url)) {
				return rtrim($home_url, '/');
			}
			// Both broken — return site_url as-is but flag the issue
			if (defined('WP_DEBUG') && WP_DEBUG && defined('WP_DEBUG_LOG') && WP_DEBUG_LOG) {
				// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
				error_log('[VNSPO AssetManager] Warning: site_url/home_url return invalid address. Please update WordPress Site URL settings.');
			}
		}

		return rtrim($site_url, '/');
	}

	/**
	 * Check if asset is external
	 *
	 * @param string $url Asset URL
	 * @return bool
	 */
	private function isExternalAsset($url)
	{
		$site_url = $this->getSafeSiteUrl();
		return strpos($url, $site_url) !== 0 && (strpos($url, '//') === 0 || strpos($url, 'http') === 0);
	}

	/**
	 * Clear asset cache
	 *
	 * @return bool
	 */
	public function clearCache()
	{
		if (! file_exists($this->cache_dir)) {
			return true;
		}

		$files = glob($this->cache_dir . '*');

		foreach ($files as $file) {
			if (is_file($file)) {
				// phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink
				@unlink($file);
			}
		}

		return true;
	}
}
