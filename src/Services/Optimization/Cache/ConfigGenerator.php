<?php

namespace VNSPO\Services\Optimization\Cache;

if (! defined('ABSPATH')) {
	exit;
}

/**
 * ConfigGenerator
 *
 * Generates per-domain configuration files (like WP Rocket's config file system).
 * These config files are included by the page cache system for fast,
 * file-based configuration without database queries.
 *
 * Generates: wp-content/vnspo-config/{domain}.php
 *
 * Contains:
 * - Cookie hash
 * - Dynamic cookie names
 * - Mandatory cookies
 * - Rejected cookies/URIs/UAs
 * - Permalink structure
 * - Mobile cache settings
 * - WebP cache settings
 * - SSL settings
 *
 * @since 1.3.0
 */
class ConfigGenerator {

	/**
	 * Config directory path
	 */
	private $config_dir;

	/**
	 * Constructor
	 */
	public function __construct() {
		$upload_dir    = wp_upload_dir();
		$this->config_dir = WP_CONTENT_DIR . '/vnspo-config/';
	}

	/**
	 * Generate configuration file content for current domain
	 *
	 * @return string PHP file content
	 */
	public function generate() {
		$options = get_option('vnspo_options', []);
		$buffer  = "<?php\n";
		$buffer .= "defined( 'ABSPATH' ) || exit;\n\n";

		// Cookie hash
		$buffer .= "define( 'VNSPO_COOKIE_HASH', '" . COOKIEHASH . "' );\n";

		// Logged-in cookie
		$buffer .= "define( 'VNSPO_LOGGED_IN_COOKIE', '" . LOGGED_IN_COOKIE . "' );\n";

		// Common cache for logged-in users
		if (! empty($options['cache_common_logged_users'])) {
			$buffer .= "define( 'VNSPO_COMMON_CACHE_LOGGED_USERS', 1 );\n";
		}

		// Mobile settings
		$buffer .= "define( 'VNSPO_CACHE_MOBILE', " . (int) (! empty($options['cache_mobile'])) . " );\n";
		$buffer .= "define( 'VNSPO_CACHE_TABLET', '" . (! empty($options['cache_tablet_as_desktop']) ? 'desktop' : 'mobile') . "' );\n";
		$buffer .= "define( 'VNSPO_DO_CACHING_MOBILE_FILES', " . (int) (! empty($options['do_caching_mobile_files'])) . " );\n";

		// WebP
		$webp_disabled = apply_filters('vnspo_disable_webp_cache', false);
		if ($webp_disabled) {
			$buffer .= "define( 'VNSPO_CACHE_WEBP', 0 );\n";
		} else {
			$buffer .= "define( 'VNSPO_CACHE_WEBP', " . (int) (! empty($options['cache_webp'])) . " );\n";
		}

		// SSL
		if (is_ssl()) {
			$buffer .= "define( 'VNSPO_CACHE_SSL', 1 );\n";
		} else {
			$buffer .= "define( 'VNSPO_CACHE_SSL', " . (int) (! empty($options['cache_ssl'])) . " );\n";
		}

		// Secret cache key
		$secret_key = get_option('vnspo_secret_cache_key', '');
		if (empty($secret_key)) {
			$secret_key = wp_generate_password(32, true, true);
			update_option('vnspo_secret_cache_key', $secret_key);
		}
		$buffer .= "define( 'VNSPO_SECRET_CACHE_KEY', '" . $secret_key . "' );\n";

		// Rejected cookies (pipe-separated)
		$rejected_cookies = $this->getRejectedCookies($options);
		$buffer .= "define( 'VNSPO_REJECTED_COOKIES', '" . $rejected_cookies . "' );\n";

		// Rejected URIs (pipe-separated)
		$rejected_uri = $this->getRejectedUri($options);
		$buffer .= "define( 'VNSPO_REJECTED_URI', '" . $rejected_uri . "' );\n";

		// Rejected UAs (pipe-separated)
		$rejected_ua = $this->getRejectedUa($options);
		$buffer .= "define( 'VNSPO_REJECTED_UA', '" . $rejected_ua . "' );\n";

		// Query strings to cache
		$query_strings = $this->getQueryStrings($options);
		$buffer .= "define( 'VNSPO_QUERY_STRINGS', " . var_export($query_strings, true) . " );\n"; // phpcs:ignore Universal.Operators.DisallowShortTernary.Found

		// Dynamic cookies (plugins/themes that set cookies dynamically)
		$dynamic_cookies = $this->getDynamicCookies($options);
		$buffer .= "define( 'VNSPO_DYNAMIC_COOKIES', " . var_export($dynamic_cookies, true) . " );\n"; // phpcs:ignore Universal.Operators.DisallowShortTernary.Found

		// Mandatory cookies (cookies that must bypass cache)
		$mandatory_cookies = $this->getMandatoryCookies($options);
		$buffer .= "define( 'VNSPO_MANDATORY_COOKIES', " . var_export($mandatory_cookies, true) . " );\n"; // phpcs:ignore Universal.Operators.DisallowShortTernary.Found

		// Permalink structure
		$buffer .= "define( 'VNSPO_PERMALINK_STRUCTURE', '" . get_option('permalink_structure') . "' );\n";

		// Cache lifespan (in seconds)
		$lifespan = ! empty($options['cache_lifespan'])
			? (int) $options['cache_lifespan']
			: DAY_IN_SECONDS * 24; // Default: 24 hours
		$buffer .= "define( 'VNSPO_CACHE_LIFESPAN', " . $lifespan . " );\n";

		// URL no-dots mode (shared hosting)
		if (apply_filters('vnspo_url_no_dots', false)) {
			$buffer .= "define( 'VNSPEED_URL_NO_DOTS', 1 );\n";
		}

		// Minify settings
		$buffer .= "define( 'VNSPO_MINIFY_CSS', " . (int) (! empty($options['minify_css'])) . " );\n";
		$buffer .= "define( 'VNSPO_MINIFY_JS', " . (int) (! empty($options['minify_js'])) . " );\n";

		// CDN
		$buffer .= "define( 'VNSPO_CDN_ENABLED', " . (int) (! empty($options['cdn_enabled'])) . " );\n";
		if (! empty($options['cdn_cnames'])) {
			$cnames = is_array($options['cdn_cnames']) ? implode(',', $options['cdn_cnames']) : $options['cdn_cnames'];
			$buffer .= "define( 'VNSPO_CDN_CNAMES', '" . $cnames . "' );\n";
		}

		// Google Fonts optimization
		$buffer .= "define( 'VNSPO_GOOGLE_FONTS', " . (int) (! empty($options['google_fonts_optimize'])) . " );\n";

		// Lazy load
		$buffer .= "define( 'VNSPO_LAZY_LOAD', " . (int) (! empty($options['lazy_load'])) . " );\n";

		// Preload
		$buffer .= "define( 'VNSPO_PRELOAD_ENABLED', " . (int) (! empty($options['preloader_enabled'])) . " );\n";

		return $buffer;
	}

	/**
	 * Get rejected cookies
	 */
	private function getRejectedCookies($options) {
		$defaults = [
			'wordpress_logged_in',
			'wp-postpass',
			'wptouch_switch_toggle',
			'wptouch-custom-content',
		];

		$rejected = isset($options['cache_reject_cookies'])
			? (array) $options['cache_reject_cookies']
			: [];

		$all = array_merge($defaults, $rejected);

		// Ensure logged-in cookie is always rejected
		if (! in_array('wordpress_logged_in', $all)) {
			$all[] = 'wordpress_logged_in';
		}

		return implode('|', array_filter($all));
	}

	/**
	 * Get rejected URIs
	 */
	private function getRejectedUri($options) {
		$defaults = [
			'wp-login.php',
			'wp-register.php',
			'xmlrpc.php',
			'checkout',
			'cart',
			'my-account',
			'wc-api',
			'feed',
			'embed',
		];

		$rejected = isset($options['cache_reject_uri'])
			? (array) $options['cache_reject_uri']
			: [];

		$all = array_merge($defaults, $rejected);

		return implode('|', array_filter(array_map('trim', $all)));
	}

	/**
	 * Get rejected user agents
	 */
	private function getRejectedUa($options) {
		$defaults = [
			'facebookexternalhit',
			'Googlebot',
			'Bingbot',
			'Slurp',
			'DuckDuckBot',
			'Baiduspider',
			'YandexBot',
			'facebot',
			'ia_archiver',
		];

		$rejected = isset($options['cache_reject_ua'])
			? (array) $options['cache_reject_ua']
			: [];

		$all = array_merge($defaults, $rejected);

		return implode('|', array_filter($all));
	}

	/**
	 * Get query strings to cache
	 */
	private function getQueryStrings($options) {
		$defaults = [];

		$custom = isset($options['cache_query_strings'])
			? (array) $options['cache_query_strings']
			: [];

		return array_merge($defaults, $custom);
	}

	/**
	 * Get dynamic cookies (set by plugins/themes at runtime)
	 */
	private function getDynamicCookies($options) {
		// These are cookies that plugins/themes might set dynamically
		// and need to be whitelisted
		$dynamic = isset($options['dynamic_cookies'])
			? (array) $options['dynamic_cookies']
			: [];

		// Common e-commerce dynamic cookies
		$common = [
			'woocommerce_cart_hash',
			'woocommerce_items_in_cart',
			'store_notice',
			'edd_in_cart',
			'it_exchange_session',
		];

		return array_unique(array_merge($common, $dynamic));
	}

	/**
	 * Get mandatory cookies (cache should never serve when these exist)
	 */
	private function getMandatoryCookies($options) {
		$mandatory = isset($options['mandatory_cookies'])
			? (array) $options['mandatory_cookies']
			: [];

		// Always include logged-in cookie
		$mandatory[] = LOGGED_IN_COOKIE;

		return array_unique($mandatory);
	}

	/**
	 * Get config file path for current domain
	 *
	 * @return string
	 */
	public function getConfigFilePath() {
		$host = wp_parse_url(home_url(), PHP_URL_HOST);
		$path = wp_parse_url(home_url(), PHP_URL_PATH);
		$path = ! empty($path) ? str_replace('/', '.', rtrim($path, '/')) : '';

		$domain_file = strtolower($host) . $path . '.php';

		return $this->config_dir . $domain_file;
	}

	/**
	 * Get all config file paths (for all subdomains/language variants)
	 *
	 * @return array
	 */
	public function getAllConfigFilePaths() {
		$urls   = [home_url()];
		$paths  = [$this->getConfigFilePath()];

		// WPML subdomain language support
		if (defined('ICL_LANGUAGE_CODE')) {
			$urls[] = get_home_url(ICL_LANGUAGE_CODE);
		}

		// Polylang support
		if (function_exists('pll_languages_list')) {
			$langs = pll_languages_list();
			if ($langs && ! is_wp_error($langs)) {
				foreach ($langs as $lang) {
					$lang_url = pll_home_url($lang);
					if ($lang_url) {
						$urls[] = $lang_url;
					}
				}
			}
		}

		foreach ($urls as $url) {
			$parsed = wp_parse_url($url);
			$host  = isset($parsed['host']) ? $parsed['host'] : '';
			$path  = isset($parsed['path']) ? str_replace('/', '.', rtrim($parsed['path'], '/')) : '';
			$paths[] = $this->config_dir . strtolower($host) . $path . '.php';
		}

		return array_unique($paths);
	}

	/**
	 * Generate all config files
	 *
	 * @return void
	 */
	public function generateAll() {
		$this->ensureConfigDir();

		$content = $this->generate();
		$paths   = $this->getAllConfigFilePaths();

		foreach ($paths as $path) {
			$this->writeConfigFile($path, $content);
		}

		do_action('vnspo_config_generated', $paths);
	}

	/**
	 * Write a single config file
	 *
	 * @param string $path File path
	 * @param string $content PHP content
	 * @return bool
	 */
	private function writeConfigFile($path, $content) {
		$dir = dirname($path);
		if (! file_exists($dir)) {
			wp_mkdir_p($dir);
		}

		$result = file_put_contents($path, $content); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		if ($result !== false) {
			chmod($path, 0644); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_chmod
		}

		return $result !== false;
	}

	/**
	 * Ensure config directory exists
	 *
	 * @return void
	 */
	private function ensureConfigDir() {
		if (! file_exists($this->config_dir)) {
			wp_mkdir_p($this->config_dir);
		}

		$index = $this->config_dir . 'index.html';
		if (! file_exists($index)) {
			if (! function_exists('WP_Filesystem')) {
				require_once ABSPATH . 'wp-admin/includes/file.php';
			}
			WP_Filesystem();
			global $wp_filesystem;
			if ($wp_filesystem instanceof \WP_Filesystem_Base) {
				$wp_filesystem->touch($index);
			}
		}

		$htaccess = $this->config_dir . '.htaccess';
		if (! file_exists($htaccess)) {
			file_put_contents($htaccess, "Order deny,allow\nDeny from all\n");
		}
	}

	/**
	 * Delete all config files
	 *
	 * @return void
	 */
	public function deleteAll() {
		if (! is_dir($this->config_dir)) {
			return;
		}

		$files = glob($this->config_dir . '*.php');
		if ($files) {
			foreach ($files as $file) {
				if (is_file($file) && basename($file) !== 'index.html') {
					wp_delete_file($file);
				}
			}
		}
	}

	/**
	 * Check if config file exists and is current
	 *
	 * @return bool
	 */
	public function isConfigCurrent() {
		$path = $this->getConfigFilePath();

		if (! file_exists($path)) {
			return false;
		}

		// Check if generated today
		$modified = @filemtime($path); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_filemtime
		if ($modified && (time() - $modified) < DAY_IN_SECONDS) {
			return true;
		}

		return false;
	}

	/**
	 * Regenerate config on option changes
	 *
	 * @return void
	 */
	public function registerHooks() {
		// Regenerate on options update
		add_action('added_option', [$this, 'onOptionChange']);
		add_action('updated_option', [$this, 'onOptionChange']);

		// Regenerate on permalink change
		add_action('permalink_structure_changed', [$this, 'onPermalinkChange']);

		// Regenerate on plugin/theme activation
		add_action('activated_plugin', [$this, 'onPluginChange']);
		add_action('deactivated_plugin', [$this, 'onPluginChange']);
	}

	/**
	 * Handle option changes
	 *
	 * @param string $option Option name
	 * @return void
	 */
	public function onOptionChange($option) {
		if ($option === 'vnspo_options') {
			$this->generateAll();
		}
	}

	/**
	 * Handle permalink changes
	 *
	 * @return void
	 */
	public function onPermalinkChange() {
		$this->deleteAll();
		$this->generateAll();
	}

	/**
	 * Handle plugin changes
	 *
	 * @param string $plugin Plugin path
	 * @return void
	 */
	public function onPluginChange($plugin) {
		// Only regenerate for plugins that might set cookies
		$cookie_plugins = [
			'woocommerce/woocommerce.php',
			'edd/edd.php',
			'cartpauj-single-membership/cartpauj-single-membership.php',
		];

		if (in_array($plugin, $cookie_plugins, true)) {
			$this->generateAll();
		}
	}
}
