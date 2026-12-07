<?php

namespace VNSPO\Services\Security;

if (! defined('ABSPATH')) {
	exit;
}

/**
 * Class RestApiShield
 *
 * Protects server resources by caching public GET REST API responses (bypassing heavy SQL queries)
 * and blocking user enumeration endpoints (/wp/v2/users) from unauthenticated visitors/bots.
 *
 * @package VNSPO\Services\Security
 * @since 1.2.4
 */
class RestApiShield
{
	private array $options;

	public function __construct()
	{
		$this->options = (array) \get_option('vnspo_options', array());

		\add_action('init', array($this, 'init_hooks'));
	}

	public function init_hooks(): void
	{
		// 1. User Enumeration Protection (Default enabled for safety)
		$block_users = !isset($this->options['block_user_enumeration']) || !empty($this->options['block_user_enumeration']);
		if ($block_users) {
			\add_filter('rest_authentication_errors', array($this, 'prevent_user_enumeration'));
		}

		// 2. Public REST API Response Caching
		$enable_rest_cache = !empty($this->options['rest_api_cache']) || !empty($this->options['rest_api_shield']);
		if ($enable_rest_cache) {
			\add_filter('rest_pre_dispatch', array($this, 'serve_cached_rest_response'), 10, 3);
			\add_filter('rest_post_dispatch', array($this, 'cache_rest_response'), 10, 3);

			// Invalidate REST cache when content changes
			\add_action('save_post', array($this, 'invalidate_rest_cache'));
			\add_action('deleted_post', array($this, 'invalidate_rest_cache'));
		}
	}

	/**
	 * Block unauthenticated access to /wp/v2/users to prevent username harvesting.
	 *
	 * @param mixed $result
	 * @return mixed
	 */
	public function prevent_user_enumeration($result)
	{
		if (!empty($result)) {
			return $result;
		}

		if (\is_user_logged_in()) {
			return $result;
		}

		$current_uri = isset($_SERVER['REQUEST_URI']) ? \sanitize_text_field(\wp_unslash($_SERVER['REQUEST_URI'])) : '';
		if (empty($current_uri)) {
			return $result;
		}

		// Detect REST requests targeting users endpoint
		if (preg_match('#/wp-json/wp/v2/users(\/|\?|$)#i', $current_uri)) {
			return new \WP_Error(
				'vnspo_rest_forbidden',
				'User enumeration is restricted by VN Speed Optimizer for security.',
				array('status' => 403)
			);
		}

		return $result;
	}

	/**
	 * Serve cached REST API response if available.
	 *
	 * @param mixed            $result
	 * @param \WP_REST_Server  $server
	 * @param \WP_REST_Request $request
	 * @return mixed
	 */
	public function serve_cached_rest_response($result, $server, $request)
	{
		if (!empty($result) || \is_user_logged_in()) {
			return $result;
		}

		if ($request->get_method() !== 'GET') {
			return $result;
		}

		$route = $request->get_route();

		// Only cache public safe core routes (posts, pages, categories, tags)
		if (!preg_match('#^/wp/v2/(posts|pages|categories|tags)#', $route)) {
			return $result;
		}

		$cache_key = $this->get_cache_key($request);
		$cached    = \get_transient($cache_key);

		if ($cached !== false && is_array($cached) && isset($cached['data'], $cached['status'])) {
			$response = new \WP_REST_Response($cached['data'], (int) $cached['status']);
			if (!empty($cached['headers']) && is_array($cached['headers'])) {
				$response->set_headers($cached['headers']);
			}
			$response->header('X-VNSPO-REST-Cache', 'HIT');
			return $response;
		}

		return $result;
	}

	/**
	 * Cache successful GET REST API responses.
	 *
	 * @param \WP_REST_Response $response
	 * @param \WP_REST_Server   $server
	 * @param \WP_REST_Request  $request
	 * @return \WP_REST_Response
	 */
	public function cache_rest_response($response, $server, $request)
	{
		if (\is_user_logged_in() || $request->get_method() !== 'GET') {
			return $response;
		}

		if (!($response instanceof \WP_REST_Response) || $response->get_status() !== 200) {
			return $response;
		}

		$route = $request->get_route();
		if (!preg_match('#^/wp/v2/(posts|pages|categories|tags)#', $route)) {
			return $response;
		}

		$cache_key = $this->get_cache_key($request);
		$payload   = array(
			'data'    => $response->get_data(),
			'status'  => $response->get_status(),
			'headers' => $response->get_headers(),
		);

		// Cache for 15 minutes
		\set_transient($cache_key, $payload, 15 * \MINUTE_IN_SECONDS);
		$response->header('X-VNSPO-REST-Cache', 'MISS');

		return $response;
	}

	/**
	 * Generate a unique transient cache key including cache version.
	 *
	 * @param \WP_REST_Request $request
	 * @return string
	 */
	private function get_cache_key(\WP_REST_Request $request): string
	{
		$version = (int) \get_option('vnspo_rest_cache_version', 1);
		$route   = $request->get_route();
		$params  = $request->get_params();
		ksort($params);

		$raw_key = $version . '|' . $route . '|' . serialize($params);
		return 'vnspo_rst_' . substr(md5($raw_key), 0, 32);
	}

	/**
	 * Invalidate all REST response caches instantly by incrementing version.
	 */
	public function invalidate_rest_cache(): void
	{
		\update_option('vnspo_rest_cache_version', time(), false);
	}
}
