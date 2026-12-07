<?php

/**
 * RegexCacheExclusions Service
 *
 * Advanced cache exclusion using regex patterns
 * Inspired by WP Rocket advanced cache control
 *
 * @package VNSPO
 */

namespace VNSPO\Services\Edge;

defined('ABSPATH') || exit;

class RegexCacheExclusions
{

	/**
	 * Boot the service
	 */
	public function boot()
	{
		// Hook into cache should_cache check
		\add_filter('vnspo_should_cache', array($this, 'check_exclusions'), 10, 1);
	}

	/**
	 * Check if current URL should be excluded from cache
	 *
	 * @param bool $should_cache Current cache decision.
	 * @return bool Modified cache decision.
	 */
	public function check_exclusions($should_cache)
	{
		if (! $should_cache) {
			return $should_cache;
		}

		$options = \get_option('vnspo_options', array());

		if (empty($options['regex_cache_exclusions'])) {
			return $should_cache;
		}

		// Get current request URI
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized below
		$request_uri = isset($_SERVER['REQUEST_URI']) ? \esc_url_raw(\wp_unslash($_SERVER['REQUEST_URI'])) : '';

		if (empty($request_uri)) {
			return $should_cache;
		}

		// Parse exclusion patterns (one per line)
		$patterns = array_map('trim', explode("\n", $options['regex_cache_exclusions']));
		$patterns = array_filter($patterns);

		foreach ($patterns as $pattern) {
			// Skip comments
			if (strpos($pattern, '#') === 0) {
				continue;
			}

			// Add delimiters if not present
			if (substr($pattern, 0, 1) !== '/') {
				$pattern = '/' . $pattern . '/i';
			}

			// Test pattern
			if (@preg_match($pattern, $request_uri)) {
				// Matched exclusion pattern, don't cache
				return false;
			}
		}

		// Auto-exclude WooCommerce critical pages
		if ($this->is_woocommerce_critical_page($request_uri)) {
			return false;
		}

		return $should_cache;
	}

	/**
	 * Check if URL is WooCommerce critical page
	 *
	 * @param string $uri Request URI.
	 * @return bool True if critical page.
	 */
	private function is_woocommerce_critical_page($uri)
	{
		if (! class_exists('WooCommerce')) {
			return false;
		}

		// Auto-exclude cart, checkout, my-account
		$woo_pages = array(
			'/cart/',
			'/checkout/',
			'/my-account/',
			'/wc-api/',
		);

		foreach ($woo_pages as $page) {
			if (strpos($uri, $page) !== false) {
				return true;
			}
		}

		return false;
	}
}
