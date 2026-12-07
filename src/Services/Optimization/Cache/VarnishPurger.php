<?php

namespace VNSPO\Services\Optimization\Cache;

if (! defined('ABSPATH')) {
	exit;
}

/**
 * VarnishPurger
 *
 * Sends PURGE requests to Varnish cache servers.
 * Mirrors WP Rocket's Varnish addon (inc/Addon/Varnish/Varnish.php).
 *
 * Features:
 * - Multiple Varnish IP support
 * - Custom purge headers (X-Purge-Method)
 * - Regex purge support
 * - Configurable scheme (http/https)
 * - Filter hooks for customization
 *
 * @since 1.3.0
 */
class VarnishPurger {

	/**
	 * PURGE method: default (all URLs matching)
	 */
	const PURGE_DEFAULT = 'default';

	/**
	 * PURGE method: regex (pattern matching)
	 */
	const PURGE_REGEX = 'regex';

	/**
	 * Send PURGE request for a URL
	 *
	 * @param string $url URL to purge
	 * @param string $method PURGE method (default|regex)
	 * @return void
	 */
	public function purge($url, $method = self::PURGE_DEFAULT) {
		$parsed = wp_parse_url($url);

		$x_purge_method = $method === self::PURGE_REGEX ? self::PURGE_REGEX : self::PURGE_DEFAULT;
		$regex = $method === self::PURGE_REGEX ? '.*' : '';

		/**
		 * Filter the HTTP scheme (http/https)
		 *
		 * @param string $scheme
		 */
		$scheme = apply_filters('vnspo_varnish_http_purge_scheme', 'http');

		/**
		 * Filter the headers sent with Varnish purge request
		 *
		 * @param array $headers
		 */
		$headers = apply_filters(
			'vnspo_varnish_purge_headers',
			[
				'host'           => $this->getPurgeHost($parsed),
				'X-Purge-Method' => $x_purge_method,
			]
		);

		/**
		 * Filter the arguments passed to Varnish purge request
		 *
		 * @param array $args
		 */
		$args = apply_filters(
			'vnspo_varnish_purge_request_args',
			[
				'method'      => 'PURGE',
				'blocking'   => false,
				'redirection' => 0,
				'headers'   => $headers,
				'sslverify'  => apply_filters('https_local_ssl_verify', true),
			]
		);

		foreach ($this->getVarnishIps() as $ip) {
			$host = ! empty($ip) ? $ip : str_replace('*', '', $parsed['host']);
			$purge_url_main = $scheme . '://' . $host . $parsed['path'];

			/**
			 * Filter the full purge URL
			 *
			 * @param string $purge_url Full URL with regex pattern
			 * @param string $purge_url_main Main URL without regex
			 * @param string $regex Regex string
			 */
			$purge_url = apply_filters(
				'vnspo_varnish_purge_url',
				$purge_url_main . $regex,
				$purge_url_main,
				$regex
			);

			// Don't wait for response (non-blocking)
			wp_remote_request($purge_url, $args);
		}
	}

	/**
	 * Purge all URLs matching a pattern (regex)
	 *
	 * @param string $url URL or pattern
	 * @return void
	 */
	public function purgeRegex($url) {
		$parsed = wp_parse_url($url);
		$parsed['query'] = 'regex';
		$full_url = $parsed['scheme'] . '://' . $parsed['host'] . $parsed['path'];
		$this->purge($full_url, self::PURGE_REGEX);
	}

	/**
	 * Purge homepage
	 *
	 * @return void
	 */
	public function purgeHome() {
		$this->purge(home_url('/'));
	}

	/**
	 * Purge by post ID
	 *
	 * @param int $post_id Post ID
	 * @return void
	 */
	public function purgePost($post_id) {
		$permalink = get_permalink($post_id);
		if ($permalink && ! is_wp_error($permalink)) {
			$this->purge($permalink);
		}
	}

	/**
	 * Purge by term ID
	 *
	 * @param int $term_id Term ID
	 * @param string $taxonomy Taxonomy slug
	 * @return void
	 */
	public function purgeTerm($term_id, $taxonomy) {
		$term = get_term($term_id, $taxonomy);
		if ($term && ! is_wp_error($term)) {
			$link = get_term_link($term, $taxonomy);
			if ($link && ! is_wp_error($link)) {
				$this->purge($link);
			}
		}
	}

	/**
	 * Get purge host header value
	 *
	 * @param array $parsed Parsed URL
	 * @return string
	 */
	private function getPurgeHost($parsed) {
		/**
		 * Filter the host value for Varnish purge request
		 *
		 * @param string $host
		 */
		return apply_filters('vnspo_varnish_purge_request_host', $parsed['host']);
	}

	/**
	 * Get list of Varnish IPs
	 *
	 * @return array
	 */
	private function getVarnishIps() {
		/**
		 * Filter the Varnish IP(s) to call
		 *
		 * @param string|array $varnish_ip
		 */
		$varnish_ip = apply_filters('vnspo_varnish_ip', []);

		// Check for constant override
		$constant = defined('VNSPO_VARNISH_IP') ? VNSPO_VARNISH_IP : '';

		if (! empty($constant) && empty($varnish_ip)) {
			$varnish_ip = $constant;
		}

		if (empty($varnish_ip)) {
			$varnish_ip = ['']; // Default to empty (localhost)
		}

		if (is_string($varnish_ip)) {
			$varnish_ip = (array) $varnish_ip;
		}

		return $varnish_ip;
	}

	/**
	 * Check if Varnish is detected/available
	 *
	 * @return bool
	 */
	public function isAvailable() {
		$ips = $this->getVarnishIps();
		$constant = defined('VNSPO_VARNISH_IP') ? VNSPO_VARNISH_IP : '';

		return ! empty($ips) || ! empty($constant) || apply_filters('vnspo_varnish_available', false);
	}

	/**
	 * Send PURGE request directly (low-level)
	 *
	 * @param string $url Full URL
	 * @param array $args Request args
	 * @return array|\WP_Error
	 */
	public function request($url, $args = []) {
		$defaults = [
			'method'      => 'PURGE',
			'blocking'    => true,
			'redirection' => 0,
			'timeout'     => 5,
		];

		$args = wp_parse_args($args, $defaults);

		return wp_remote_request($url, $args);
	}

	/**
	 * Register WordPress hooks
	 *
	 * @return void
	 */
	public function registerHooks() {
		// Auto-purge on post publish/update
		add_action('publish_post', function ($post_id) {
			if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) {
				return;
			}
			$this->purgePost($post_id);
		});

		// Auto-purge on post delete
		add_action('deleted_post', function ($post_id) {
			$this->purgePost($post_id);
		});

		// Auto-purge on term changes
		add_action('edited_term', function ($term_id, $tt_id, $taxonomy) {
			$this->purgeTerm($term_id, $taxonomy);
		}, 10, 3);
		add_action('delete_term', function ($term, $tt_id, $taxonomy) {
			$term_id = is_object($term) ? $term->term_id : $term;
			$this->purgeTerm($term_id, $taxonomy);
		}, 10, 3);

		// Admin bar purge button
		if (is_admin()) {
			add_action('admin_post_vnspo_varnish_purge', [$this, 'handleAdminPurge']);
		}
	}

	/**
	 * Handle admin Varnish purge action
	 *
	 * @return void
	 */
	public function handleAdminPurge() {
		if (! current_user_can('manage_options')) {
			wp_die('Unauthorized');
		}

		check_admin_referer('vnspo_varnish_purge');

		$url = isset($_GET['url']) ? esc_url_raw(wp_unslash($_GET['url'])) : home_url('/');

		$this->purge($url);

		wp_safe_redirect(wp_get_referer());
		exit;
	}
}
