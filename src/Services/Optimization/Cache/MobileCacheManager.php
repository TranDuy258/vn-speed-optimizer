<?php

namespace VNSPO\Services\Optimization\Cache;

if (! defined('ABSPATH')) {
	exit;
}

/**
 * MobileCacheManager
 *
 * Manages separate cache versions for mobile and desktop.
 * Mirrors WP Rocket's mobile caching system with enhancements:
 * - Separate mobile cache directory
 * - Tablet-aware caching (serve desktop to tablets by default)
 * - Mobile-specific UA detection
 * - .mobile-active marker file management
 * - Mobile CPCSS support
 *
 * Features:
 * - Detect mobile vs tablet vs desktop
 * - Separate cache subdirectories
 * - Mobile user-agent bypass for specific pages
 * - Per-device cache warming
 *
 * @since 1.3.0
 */
class MobileCacheManager {

	/**
	 * Device types
	 */
	const DEVICE_DESKTOP = 'desktop';
	const DEVICE_MOBILE  = 'mobile';
	const DEVICE_TABLET  = 'tablet';

	/**
	 * Cache subdirectory names
	 */
	const DIR_DESKTOP = '';
	const DIR_MOBILE  = 'mobile-';
	const DIR_TABLET  = 'tablet-';

	/**
	 * Current device type
	 */
	private $device_type;

	/**
	 * Cache options
	 */
	private $options;

	/**
	 * Singleton instance
	 */
	private static $instance;

	/**
	 * Get singleton
	 */
	public static function getInstance() {
		if (null === self::$instance) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Constructor
	 */
	public function __construct() {
		$this->options = get_option('vnspo_options', []);
		$this->device_type = $this->detectDeviceType();
		$this->registerHooks();
	}

	/**
	 * Detect current device type
	 *
	 * @return string
	 */
	public function detectDeviceType() {
		// Check for mobile caching disabled
		if (empty($this->options['cache_mobile'])) {
			return self::DEVICE_DESKTOP;
		}

		// Check for mobile request
		if (! $this->isMobileUserAgent()) {
			return self::DEVICE_DESKTOP;
		}

		// Check for tablet
		if ($this->isTablet()) {
			$tablet_mode = $this->options['cache_tablet_as_desktop'] ?? false;
			return $tablet_mode ? self::DEVICE_DESKTOP : self::DEVICE_TABLET;
		}

		return self::DEVICE_MOBILE;
	}

	/**
	 * Check if user agent is mobile
	 *
	 * @return bool
	 */
	public function isMobileUserAgent() {
		$user_agent = isset($_SERVER['HTTP_USER_AGENT']) ? sanitize_text_field(wp_unslash($_SERVER['HTTP_USER_AGENT'])) : '';

		$mobile_patterns = [
			'mobile|android|iphone|ipod|iemobile|windows phone|blackberry|opera mini|opera mobi',
			'googlebot-mobile|adsbot-google-mobile',
			'kindle|silk|playbook',
			'up.browser|up.link|blazer',
			'avantgo|palmos|palmscape|xiino',
			'elaine/3.0|opera',
			'windows ce; ppc;|windows ce; smartphone;|windows ce; iemobile',
			'cldc|midp|wap|java|nokia|sonyericsson|lg|lenovo|bird|zte-|dopod|amoi|gionee',
		];

		$delim = '~';

		foreach ($mobile_patterns as $pattern) {
			if (preg_match($delim . $pattern . $delim . 'i', $user_agent)) {
				return true;
			}
		}

		// Check X-Wap-Profile header
		if (isset($_SERVER['HTTP_X_WAP_PROFILE'])) {
			return true;
		}

		// Check Profile header
		if (isset($_SERVER['HTTP_PROFILE'])) {
			return true;
		}

		return false;
	}

	/**
	 * Check if user agent is tablet
	 *
	 * @return bool
	 */
	public function isTablet() {
		$user_agent = isset($_SERVER['HTTP_USER_AGENT']) ? sanitize_text_field(wp_unslash($_SERVER['HTTP_USER_AGENT'])) : '';

		$tablet_patterns = [
			'tablet|ipad|playbook|kindle|silk|android(?!.*mobile)',
			'GT-P10|SM-T|nexus 7|nexus 9|nexus 10',
			'ipad|tablet|android(?!.*mobile)',
		];

		$delim2 = '~';

		foreach ($tablet_patterns as $pattern) {
			if (preg_match($delim2 . $pattern . $delim2 . 'i', $user_agent)) {
				return true;
			}
		}

		// Tablets also match mobile but with specific indicators
		if ($this->isMobileUserAgent()) {
			// Tablet = mobile UA + NOT phone-like dimensions
			// This is approximate; real detection needs viewport width
			$screen_width = isset($_SERVER['HTTP_UA_WIDTH']) ? (int) $_SERVER['HTTP_UA_WIDTH'] : 0;
			$screen_height = isset($_SERVER['HTTP_UA_HEIGHT']) ? (int) $_SERVER['HTTP_UA_HEIGHT'] : 0;

			if ($screen_width >= 600 || $screen_height >= 600) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Get current device type
	 *
	 * @return string
	 */
	public function getDeviceType() {
		return $this->device_type;
	}

	/**
	 * Get cache directory suffix for current device
	 *
	 * @return string
	 */
	public function getCacheDirSuffix() {
		switch ($this->device_type) {
			case self::DEVICE_MOBILE:
				return self::DIR_MOBILE;
			case self::DEVICE_TABLET:
				return self::DIR_TABLET;
			default:
				return self::DIR_DESKTOP;
		}
	}

	/**
	 * Get cache directory path for current device
	 *
	 * @param string $base Base cache directory
	 * @return string
	 */
	public function getCacheDir($base = '') {
		if (empty($base)) {
			$upload_dir = wp_upload_dir();
			$base = $upload_dir['basedir'] . '/vnspo-cache/';
		}

		return $base . $this->getCacheDirSuffix();
	}

	/**
	 * Check if current request should use mobile cache
	 *
	 * @return bool
	 */
	public function shouldUseMobileCache() {
		if (empty($this->options['cache_mobile'])) {
			return false;
		}

		// If doing mobile files separately
		if (! empty($this->options['do_caching_mobile_files'])) {
			return $this->device_type !== self::DEVICE_DESKTOP;
		}

		// Default: serve same cache to all devices
		return false;
	}

	/**
	 * Get cache filename for current request
	 *
	 * @param string $url URL
	 * @param string $suffix Optional suffix override
	 * @return string
	 */
	public function getCacheFilename($url, $suffix = '') {
		if (empty($suffix)) {
			$suffix = $this->getCacheDirSuffix();
		}

		$parsed = wp_parse_url($url);
		$path = isset($parsed['path']) ? $parsed['path'] : '/';
		$query = isset($parsed['query']) && ! empty($parsed['query']) ? '_' . md5($parsed['query']) : '';

		$is_ssl = is_ssl() || (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');

		return $suffix . 'index' . ($is_ssl ? '-https' : '') . $query . '.html';
	}

	/**
	 * Mark cache as mobile-active
	 *
	 * @param string $cache_path Path to cache directory
	 * @return void
	 */
	public function markMobileActive($cache_path) {
		$marker_file = $cache_path . '/.mobile-active';
		if (! function_exists('WP_Filesystem')) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}
		WP_Filesystem();
		global $wp_filesystem;
		if ($wp_filesystem instanceof \WP_Filesystem_Base) {
			$wp_filesystem->touch($marker_file);
		}
	}

	/**
	 * Check if cache is mobile-active
	 *
	 * @param string $cache_path Path to cache directory
	 * @return bool
	 */
	public function isMobileActive($cache_path) {
		$marker_file = $cache_path . '/.mobile-active';
		return file_exists($marker_file);
	}

	/**
	 * Get cached URL for device
	 *
	 * @param string $url Original URL
	 * @param string $device Device type
	 * @return string|null
	 */
	public function getCachedUrlForDevice($url, $device = self::DEVICE_MOBILE) {
		$upload_dir = wp_upload_dir();
		$base_cache = $upload_dir['basedir'] . '/vnspo-cache/';

		$suffix = '';
		switch ($device) {
			case self::DEVICE_MOBILE:
				$suffix = self::DIR_MOBILE;
				break;
			case self::DEVICE_TABLET:
				$suffix = self::DIR_TABLET;
				break;
		}

		$parsed = wp_parse_url($url);
		$cache_file = $base_cache . $parsed['host'] . $parsed['path'] . '/' . $this->getCacheFilename($url, $suffix);

		if (file_exists($cache_file)) {
			return $cache_file;
		}

		return null;
	}

	/**
	 * Register WordPress hooks
	 */
	private function registerHooks() {
		// Add mobile cache vars for rewrite rules
		add_filter('vnspo_cache_rewrite_vars', function ($vars) {
			$vars['device'] = $this->device_type;
			return $vars;
		});

		// Exclude mobile UA from cache conditionally
		add_filter('vnspo_cache_reject_ua', function ($ua_list) {
			$options = get_option('vnspo_options', []);
			$reject_mobile = ! empty($options['cache_mobile']) && ! empty($options['do_caching_mobile_files']);

			if ($reject_mobile && $this->device_type !== self::DEVICE_DESKTOP) {
				// Don't cache for mobile when separate files not enabled
			}

			return $ua_list;
		});

		// Mobile-specific preload
		if (! empty($this->options['preloader_enabled'])) {
			add_filter('vnspo_preload_device', function ($device) {
				// Could return current device for targeted warming
				return $device;
			});
		}

		// Edge cache device header
		add_filter('vnspo_edge_cache_headers', function ($headers) {
			$headers['X-VNSPO-Device'] = $this->device_type;
			return $headers;
		});
	}

	/**
	 * Get list of known mobile user agents for htaccess rules
	 *
	 * @return array
	 */
	public static function getMobileUserAgents() {
		return [
			// Smartphones
			'iPhone', 'iPod', 'Android', 'Mobile', 'Windows Phone', 'BlackBerry',
			// Mobile bots
			'Googlebot-Mobile', 'AdsBot-Google-Mobile',
			// Specific smartphone models
			'iphone', 'ipod', 'android', 'mobile', 'windows ce', 'iemobile',
			'blackberry', 'opera mini', 'opera mobi',
		];
	}

	/**
	 * Get htaccess mobile detection rules (for Apache mod_rewrite)
	 *
	 * @return string
	 */
	public static function getHtaccessMobileRules() {
		$rules  = "# VNSPO Mobile Detection\n";
		$rules .= "RewriteCond %{HTTP:X-Wap-Profile} !^[a-z0-9\"]+ [NC]\n";
		$rules .= "RewriteCond %{HTTP:Profile} !^[a-z0-9\"]+ [NC]\n";

		// Mobile UA patterns
		$mobile_ua = implode('|', self::getMobileUserAgents());
		$rules .= "RewriteCond %{HTTP_USER_AGENT} !^(" . $mobile_ua . ").* [NC]\n";

		return $rules;
	}

	/**
	 * Preload cache for specific device
	 *
	 * @param string $device Device type
	 * @param array  $urls URLs to preload
	 * @return void
	 */
	public function preloadForDevice($device, $urls = []) {
		if (empty($urls)) {
			$sitemap_url = get_option('vnspo_sitemap_url') ?: home_url('/sitemap_index.xml');
			$urls = $this->extractUrlsFromSitemap($sitemap_url);
		}

		// Set device header for preload requests
		foreach ($urls as $url) {
			wp_remote_get($url, [
				'timeout'   => 5,
				'blocking'  => false,
				'headers'   => [
					'User-Agent' => 'VNSPO-Preload/' . ucfirst($device) . '/1.0',
					'X-VNSPO-Preload-Device' => $device,
				],
			]);
		}
	}

	/**
	 * Extract URLs from sitemap (simplified)
	 */
	private function extractUrlsFromSitemap($url) {
		$response = wp_remote_get($url, ['timeout' => 10]);
		if (is_wp_error($response)) {
			return [];
		}

		$body = wp_remote_retrieve_body($response);
		preg_match_all('~<loc>(.*?)</loc>~', $body, $matches);

		return $matches[1] ?? [];
	}
}
