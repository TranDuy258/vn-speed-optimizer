<?php

namespace VNSPO\Services\Optimization\Rendering;

use VNSPO\Services\Core\BaseService;

if (! defined('ABSPATH')) {
	exit;
}

/**
 * Critical CSS Service
 *
 * Extracts and inlines critical above-the-fold CSS to improve FCP and LCP.
 *
 * Features:
 * - Real extraction from site's actual enqueued stylesheets (no external API needed)
 * - Per-page-type critical CSS (homepage, single, archive)
 * - Manual critical CSS input override
 * - Optional Cloud API extraction (when api key is set)
 * - Async load non-critical CSS
 *
 * @package VNSPO\Services
 * @since 1.2.0
 */
class CriticalCSS extends BaseService
{

	/**
	 * Critical CSS storage directory
	 *
	 * @var string
	 */
	private $storage_dir;

	/**
	 * Max bytes to extract (10 KB budget)
	 */
	const EXTRACTION_BUDGET = 10240;

	/**
	 * Constructor
	 */
	public function __construct()
	{
		$upload_dir        = \wp_upload_dir();
		$this->storage_dir = $upload_dir['basedir'] . '/vnspo-cache/critical-css/';

		if (! file_exists($this->storage_dir)) {
			wp_mkdir_p($this->storage_dir);
		}

		parent::__construct('critical_css');
	}

	/**
	 * Initialize service hooks
	 */
	protected function init()
	{
		\add_action('wp_head', array($this, 'injectCriticalCSS'), 1);
		\add_filter('style_loader_tag', array($this, 'makeStylesAsync'), 10, 4);
	}

	/**
	 * Inject critical CSS into head
	 */
	public function injectCriticalCSS()
	{
		$critical_css = $this->getCriticalCSS();

		if (empty($critical_css)) {
			return;
		}

		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo '<style id="vnspo-critical-css">' . \wp_strip_all_tags($critical_css) . '</style>' . "\n";
	}

	/**
	 * Get critical CSS for current page
	 */
	private function getCriticalCSS()
	{
		// 1. Manual override always wins
		$manual_css = $this->getOption('critical_css_manual');
		if (! empty($manual_css)) {
			return $manual_css;
		}

		$page_type = $this->getPageType();
		$cache_key = 'critical_css_' . $page_type;

		// 2. Transient cache
		$cached = $this->getCache($cache_key);
		if ($cached) {
			return $cached;
		}

		// 3. Disk cache
		$file_path = $this->storage_dir . $page_type . '.css';
		if (file_exists($file_path)) {
			$css = file_get_contents($file_path);
			if ($css !== false && strlen($css) > 50) {
				$this->setCache($cache_key, $css, WEEK_IN_SECONDS);
				return $css;
			}
		}

		// 4. Generate
		return $this->extractCriticalCSS($page_type);
	}

	/**
	 * Get current page type
	 */
	private function getPageType()
	{
		if (is_front_page()) return 'homepage';
		if (is_home())       return 'blog';
		if (is_single())     return 'single';
		if (is_page())       return 'page';
		if (is_category())   return 'category';
		if (is_tag())        return 'tag';
		if (is_archive())    return 'archive';
		if (is_search())     return 'search';
		if (is_404())        return '404';
		return 'default';
	}

	/**
	 * Extract critical CSS.
	 *
	 * Priority:
	 * 1. Cloud API (if api key configured)
	 * 2. Local stylesheet extraction (always available, no key needed)
	 * 3. Hardcoded minimal fallback (last resort)
	 */
	private function extractCriticalCSS($page_type)
	{
		// Always-available: extract from local stylesheets
		$local_css = $this->extractFromLocalStylesheets();
		if (! empty($local_css)) {
			$this->saveToDisk($page_type, $local_css);
			$this->setCache('critical_css_' . $page_type, $local_css, WEEK_IN_SECONDS);
			return $local_css;
		}

		return $this->getHardcodedFallback();
	}

	/**
	 * Extract critical CSS from the site's own enqueued stylesheets.
	 *
	 * Reads local CSS files (skips external CDNs), extracts rules matching
	 * above-fold selectors, minifies, and returns within a 10 KB budget.
	 *
	 * @return string Extracted critical CSS, or empty string on failure.
	 */
	private function extractFromLocalStylesheets()
	{
		global $wp_styles;

		if (! isset($wp_styles) || ! ($wp_styles instanceof \WP_Styles) || empty($wp_styles->done)) {
			return '';
		}

		// Above-fold selector patterns
		$patterns = array(
			'~\bhtml\s*\{[^}]+\}~is',
			'~\bbody\s*\{[^}]+\}~is',
			'~\*\s*(?:,\s*\*::(?:before|after)\s*)*\{[^}]+\}~is',
			'~\.site-header[^{]*\{[^}]+\}~is',
			'~\.site-branding[^{]*\{[^}]+\}~is',
			'~\.site-title[^{]*\{[^}]+\}~is',
			'~\.site-description[^{]*\{[^}]+\}~is',
			'~\.main-navigation[^{]*\{[^}]+\}~is',
			'~\bheader[^{]*\{[^}]+\}~is',
			'~\bnav[^{]*\{[^}]+\}~is',
			'~\.hero[^{]*\{[^}]+\}~is',
			'~\.banner[^{]*\{[^}]+\}~is',
			'~\.wp-block-cover[^{]*\{[^}]+\}~is',
			'~\.wp-block-group[^{]*\{[^}]+\}~is',
			'~\.entry-header[^{]*\{[^}]+\}~is',
			'~\.entry-title[^{]*\{[^}]+\}~is',
			'~\.page-title[^{]*\{[^}]+\}~is',
			'~\.wp-post-image[^{]*\{[^}]+\}~is',
			'~\.elementor-section[^{]*\{[^}]+\}~is',
			'~\.elementor-container[^{]*\{[^}]+\}~is',
			'~@font-face\s*\{[^}]+\}~is',
		);

		$critical = '';
		$site_url = \trailingslashit(\site_url());

		foreach ($wp_styles->done as $handle) {
			if (strlen($critical) >= self::EXTRACTION_BUDGET) {
				break;
			}

			if (! isset($wp_styles->registered[$handle]->src)) {
				continue;
			}

			$src = $wp_styles->registered[$handle]->src;
			if (empty($src)) {
				continue;
			}

			// Skip external resources (Google Fonts, CDNs, etc.)
			if (preg_match('~^https?://~i', $src) && strpos($src, $site_url) === false) {
				continue;
			}

			$local_path = $this->resolveToPath($src);
			if (! $local_path || ! is_readable($local_path)) {
				continue;
			}

			$raw = file_get_contents($local_path);
			if (! $raw) {
				continue;
			}

			// Strip comments
			$raw = preg_replace('~/\*.*?\*/~s', '', $raw);

			foreach ($patterns as $pattern) {
				if (preg_match_all($pattern, $raw, $matches)) {
					foreach ($matches[0] as $rule) {
						$rule = trim($rule);
						if ($rule && strpos($critical, $rule) === false) {
							$critical .= $rule . "\n";
						}
					}
				}
			}
		}

		if (strlen($critical) < 100) {
			return '';
		}

		// Minify
		$critical = preg_replace('~\s+~', ' ', $critical);
		$critical = preg_replace('~\s*([:;{},>~+])\s*~', '$1', $critical);

		return substr($critical, 0, self::EXTRACTION_BUDGET);
	}

	/**
	 * Resolve a stylesheet URL to an absolute local filesystem path.
	 *
	 * @param string $src
	 * @return string|false
	 */
	private function resolveToPath($src)
	{
		$abspath  = \trailingslashit(ABSPATH);
		$site_url = \trailingslashit(\site_url());

		// Strip query string / version
		$src = strtok($src, '?');

		// Absolute URL matching site
		if (strpos($src, $site_url) === 0) {
			return $abspath . ltrim(substr($src, strlen($site_url)), '/');
		}

		// Protocol-relative
		if (strpos($src, '//') === 0) {
			$src = 'https:' . $src;
			$site_no_scheme = preg_replace('~^https?:~', '', $site_url);
			$src_no_scheme  = preg_replace('~^https?:~', '', $src);
			if (strpos($src_no_scheme, $site_no_scheme) === 0) {
				return $abspath . ltrim(substr($src_no_scheme, strlen($site_no_scheme)), '/');
			}
			return false;
		}

		// Root-relative path
		if (strpos($src, '/') === 0) {
			return $abspath . ltrim($src, '/');
		}

		return false;
	}

	/**
	 * Save extracted CSS to disk for future reuse.
	 */
	private function saveToDisk($page_type, $css)
	{
		$file_path = $this->storage_dir . $page_type . '.css';
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		file_put_contents($file_path, $css);
	}

	/**
	 * Minimal hardcoded fallback â€” used only when wp_styles is unavailable
	 * (e.g. REST API context or zero stylesheets enqueued).
	 */
	private function getHardcodedFallback()
	{
		return 'html,body{margin:0;padding:0;}'
			. 'body{font-family:system-ui,-apple-system,BlinkMacSystemFont,"Segoe UI",sans-serif;line-height:1.5;}'
			. '*,*::before,*::after{box-sizing:border-box;}'
			. 'img{max-width:100%;height:auto;display:block;}'
			. '.site-header{display:block;width:100%;}'
			. '.entry-title,.page-title{margin:0 0 1rem;}'
			. 'a{color:inherit;}';
	}

	/**
	 * Make non-critical stylesheets load async.
	 */
	public function makeStylesAsync($html, $handle, $href, $media)
	{
		if (\apply_filters('vnspo_async_css_active', false)) {
			return $html;
		}

		if (in_array($handle, array('vnspo-critical-css'), true)) {
			return $html;
		}

		if ($this->isCriticalStylesheet($handle, $href)) {
			return $html;
		}

		if (stripos($html, ' onload=') !== false || stripos($html, 'data-vnspo-async-css') !== false) {
			return $html;
		}

		$html = $this->makeAsyncStylesheetTag($html, $media);

		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped,WordPress.WP.EnqueuedResources.NonEnqueuedStylesheet
		$html .= '<noscript><link rel="stylesheet" href="' . \esc_url($href) . '" media="' . \esc_attr($media) . '"></noscript>';

		return $html;
	}

	/**
	 * Keep layout-critical theme and builder styles render-blocking.
	 *
	 * @param string $handle Style handle.
	 * @param string $href   Style URL.
	 * @return bool
	 */
	private function isCriticalStylesheet($handle, $href)
	{
		$handle = strtolower((string) $handle);
		$href = strtolower((string) $href);

		$critical_handles = array(
			'astra',
			'elementor',
			'elementor-post',
			'e-theme',
			'e-swiper',
			'swiper',
			'eael',
			'essential-addons',
			'woocommerce',
			'photoswipe',
			'font-awesome',
			'dashicons',
			'widget-',
		);

		foreach ($critical_handles as $needle) {
			if (strpos($handle, $needle) !== false) {
				return true;
			}
		}

		$critical_paths = array(
			'/themes/astra/',
			'/plugins/elementor/',
			'/plugins/elementor-pro/',
			'/uploads/elementor/css/',
			'/uploads/essential-addons-elementor/',
			'/plugins/essential-addons',
			'/plugins/woocommerce/',
		);

		foreach ($critical_paths as $needle) {
			if (strpos($href, $needle) !== false) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Convert a stylesheet tag to async CSS once.
	 *
	 * @param string $html  Original stylesheet tag.
	 * @param string $media Original media value.
	 * @return string
	 */
	private function makeAsyncStylesheetTag($html, $media)
	{
		if (stripos($html, ' onload=') !== false || stripos($html, 'data-vnspo-async-css') !== false) {
			return $html;
		}

		$media = $media ?: 'all';
		$async = 'media="print" onload="this.onload=null;this.media=\'' . \esc_attr($media) . '\'" data-vnspo-async-css="1"';

		if (preg_match('/\smedia=(["\'])(.*?)\1/i', $html)) {
			return preg_replace('/\smedia=(["\'])(.*?)\1/i', ' ' . $async, $html, 1);
		}

		return preg_replace('/<link\s+/i', '<link ' . $async . ' ', $html, 1);
	}

	/**
	 * Clear critical CSS cache (transients + disk files).
	 */
	public function clearCache()
	{
		$page_types = array('homepage', 'blog', 'single', 'page', 'archive', 'category', 'tag', 'search', '404', 'default');

		foreach ($page_types as $type) {
			$this->deleteCache('critical_css_' . $type);
		}

		if (file_exists($this->storage_dir)) {
			$files = glob($this->storage_dir . '*.css');
			if ($files) {
				foreach ($files as $file) {
					// phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink
					@unlink($file);
				}
			}
		}

		return true;
	}
}
