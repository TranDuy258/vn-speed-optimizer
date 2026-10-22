<?php

namespace VNSPO\Services\Optimization\Rendering;

use VNSPO\Services\BaseService;

if (! defined('ABSPATH')) {
	exit;
}

/**
 * Critical CSS Service
 *
 * Extracts and inlines critical above-the-fold CSS to improve FCP and LCP.
 *
 * Features:
 * - Automatic critical CSS extraction
 * - Per-page-type critical CSS (homepage, single, archive)
 * - Manual critical CSS input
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
	 * Constructor
	 */
	public function __construct()
	{
		$upload_dir        = \wp_upload_dir();
		$this->storage_dir = $upload_dir['basedir'] . '/vnspo-cache/critical-css/';

		// Ensure directory exists
		if (! file_exists($this->storage_dir)) {
			wp_mkdir_p($this->storage_dir);
		}

		parent::__construct('critical_css');
	}

	/**
	 * Initialize service hooks
	 *
	 * @return void
	 */
	protected function init()
	{
		// Inject critical CSS in head
		\add_action('wp_head', array($this, 'injectCriticalCSS'), 1);

		// Make non-critical CSS async
		\add_filter('style_loader_tag', array($this, 'makeStylesAsync'), 10, 4);
	}

	/**
	 * Inject critical CSS into head
	 *
	 * @return void
	 */
	public function injectCriticalCSS()
	{
		$critical_css = $this->getCriticalCSS();

		if (empty($critical_css)) {
			return;
		}

		// Debug comment removed for security
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo '<style id="vnspo-critical-css">' . \wp_strip_all_tags($critical_css) . '</style>' . "\n";
	}

	/**
	 * Get critical CSS for current page
	 *
	 * @return string Critical CSS
	 */
	private function getCriticalCSS()
	{
		// Check for manual critical CSS first
		$manual_css = $this->getOption('critical_css_manual');
		if (! empty($manual_css)) {
			return $manual_css;
		}

		// Determine page type
		$page_type = $this->getPageType();

		// Check cache for this page type
		$cache_key = 'critical_css_' . $page_type;
		$cached    = $this->getCache($cache_key);

		if ($cached) {
			return $cached;
		}

		// Try to load from storage
		$file_path = $this->storage_dir . $page_type . '.css';

		if (file_exists($file_path)) {
			$css = file_get_contents($file_path);

			if ($css !== false) {
				$this->setCache($cache_key, $css, WEEK_IN_SECONDS);
				return $css;
			}
		}

		// Fallback to extracting CSS (expensive operation)
		return $this->extractCriticalCSS($page_type);
	}

	/**
	 * Get current page type
	 *
	 * @return string Page type slug
	 */
	private function getPageType()
	{
		if (is_front_page()) {
			return 'homepage';
		} elseif (is_home()) {
			return 'blog';
		} elseif (is_single()) {
			return 'single';
		} elseif (is_page()) {
			return 'page';
		} elseif (is_archive()) {
			return 'archive';
		} elseif (is_category()) {
			return 'category';
		} elseif (is_tag()) {
			return 'tag';
		} elseif (is_search()) {
			return 'search';
		} elseif (is_404()) {
			return '404';
		}

		return 'default';
	}

	/**
	 * Extract critical CSS using Cloud API
	 *
	 * @param string $page_type Page type
	 * @return string Critical CSS
	 */
	private function extractCriticalCSS($page_type)
	{
		// Check if Cloud API is enabled and key exists
		$api_key = $this->getOption('vnspo_cloud_api_key'); // Assume global option

		if (empty($api_key)) {
			// Fallback to basic heuristics if no API key
			return $this->getCommonCriticalCSS();
		}

		// Prepare API request
		$api_url     = 'https://api.vn-nexus.com/v1/critical-css'; // Placeholder URL
		$current_url = $this->getCurrentUrl();

		$response = wp_remote_post(
			$api_url,
			array(
				'body'    => array(
					'url'       => $current_url,
					'key'       => $api_key,
					'page_type' => $page_type,
				),
				'timeout' => 30, // Wait up to 30s for generation
			)
		);

		if (is_wp_error($response) || wp_remote_retrieve_response_code($response) !== 200) {
			// Log error and fallback
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
			error_log('VNSPO Cloud Critical CSS Error: ' . (is_wp_error($response) ? $response->get_error_message() : wp_remote_retrieve_response_code($response)));
			return $this->getCommonCriticalCSS();
		}

		$body         = json_decode(wp_remote_retrieve_body($response), true);
		$critical_css = isset($body['css']) ? $body['css'] : '';

		if (empty($critical_css)) {
			return $this->getCommonCriticalCSS();
		}

		// Save to file for future use
		$file_path = $this->storage_dir . $page_type . '.css';
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Caching critical CSS
		file_put_contents($file_path, $critical_css);

		// Cache
		$cache_key = 'critical_css_' . $page_type;
		$this->setCache($cache_key, $critical_css, WEEK_IN_SECONDS);

		return $critical_css;
	}

	/**
	 * Get current URL
	 */
	private function getCurrentUrl()
	{
		global $wp;
		return home_url(add_query_arg(array(), $wp->request));
	}

	/**
	 * Get common critical CSS (heuristic-based)
	 *
	 * @return string Common critical CSS
	 */
	private function getCommonCriticalCSS()
	{
		// Common patterns for WordPress sites
		return <<<'CSS'
body{margin:0;padding:0;font-family:system-ui,-apple-system,sans-serif;}
.site-header{display:block;width:100%;}
.site-branding{display:flex;align-items:center;}
.site-title{margin:0;font-size:1.5rem;}
.main-navigation{display:block;}
.main-navigation ul{list-style:none;margin:0;padding:0;}
.main-navigation li{display:inline-block;}
.main-navigation a{display:block;padding:0.5rem 1rem;text-decoration:none;}
.entry-header{margin-bottom:1rem;}
.entry-title{margin:0;font-size:2rem;}
.entry-content{line-height:1.6;}
CSS;
	}

	/**
	 * Make non-critical stylesheets async
	 *
	 * @param string $html Style tag HTML
	 * @param string $handle Style handle
	 * @param string $href Style URL
	 * @param string $media Media attribute
	 * @return string
	 */
	public function makeStylesAsync($html, $handle, $href, $media)
	{
		// Don't async critical stylesheets
		$critical_handles = array('vnspo-critical-css');

		if (in_array($handle, $critical_handles)) {
			return $html;
		}

		// Convert to async load with media="print" trick
		$html = str_replace("media='$media'", "media='print' onload=\"this.media='$media'\"", $html);
		$html = str_replace('media="' . $media . '"', 'media="print" onload="this.media=\'' . $media . '\'"', $html);

		// Add noscript fallback
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped,WordPress.WP.EnqueuedResources.NonEnqueuedStylesheet -- Noscript fallback, already escaped
		$html .= '<noscript><link rel="stylesheet" href="' . esc_url($href) . '" media="' . esc_attr($media) . '"></noscript>';

		return $html;
	}

	/**
	 * Clear critical CSS cache
	 *
	 * @return bool
	 */
	public function clearCache()
	{
		// Clear cache
		$page_types = array('homepage', 'blog', 'single', 'page', 'archive', 'category', 'tag', 'search', '404', 'default');

		foreach ($page_types as $type) {
			$this->deleteCache('critical_css_' . $type);
		}

		// Clear storage files
		if (file_exists($this->storage_dir)) {
			$files = glob($this->storage_dir . '*.css');

			foreach ($files as $file) {
				// phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink
				@unlink($file);
			}
		}

		return true;
	}
}
