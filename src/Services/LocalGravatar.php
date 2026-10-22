<?php

namespace VNSPO\Services;

if (! defined('ABSPATH')) {
	exit;
}

/**
 * Class LocalGravatar
 *
 * Caches Gravatar images locally to improve privacy and reduce external DNS lookups.
 *
 * @package VNSPO\Services
 * @since 1.2.0
 */
class LocalGravatar
{


	private $cache_dir;
	private $cache_url;
	private $ttl = 604800; // 7 days

	/**
	 * Boot the service
	 */
	public function boot()
	{
		$options = \get_option('vnspo_options', array());

		if (empty($options['local_gravatar'])) {
			return;
		}

		$upload_dir      = \wp_upload_dir();
		$this->cache_dir = $upload_dir['basedir'] . '/vnspo-gravatar/';
		$this->cache_url = $upload_dir['baseurl'] . '/vnspo-gravatar/';

		\add_filter('get_avatar_url', array($this, 'replace_avatar_url'), 10, 3);
	}

	/**
	 * Replace Gravatar URL with local cache URL
	 *
	 * @param string $url The avatar URL.
	 * @param mixed  $id_or_email The avatar identifier.
	 * @param array  $args Arguments.
	 * @return string Modified URL.
	 */
	public function replace_avatar_url($url, $id_or_email, $args)
	{
		// Only handle Gravatar URLs
		if (false === strpos($url, 'gravatar.com/avatar/')) {
			return $url;
		}

		// Create cache directory if needed
		if (! \file_exists($this->cache_dir)) {
			\wp_mkdir_p($this->cache_dir);
		}

		// Parse Gravatar hash
		$parsed_url = \wp_parse_url($url);
		$path_parts = \explode('/', $parsed_url['path']);
		$hash       = \end($path_parts);

		// Handle query args (s=size, d=default, r=rating)
		$query      = isset($parsed_url['query']) ? $parsed_url['query'] : '';
		$filename   = $hash . '-' . \md5($query) . '.jpg';
		$local_file = $this->cache_dir . $filename;
		$local_url  = $this->cache_url . $filename;

		// Serve from cache if exists and fresh
		if (\file_exists($local_file) && (\time() - \filemtime($local_file) < $this->ttl)) {
			return $local_url;
		}

		// Fetch and cache asynchronously (conceptually - here simplified to on-demand for now)
		// To avoid blocking, we verify if we can fetch.
		// For MVP: Fetch on demand but check file_exists first to avoid repeated fails.
		// A better approach would be cron-based, but on-demand is acceptable for v1.

		$response = \wp_remote_get(
			$url,
			array(
				'timeout'   => 5,
				'sslverify' => false,
			)
		);

		if (! \is_wp_error($response) && 200 === \wp_remote_retrieve_response_code($response)) {
			$body = \wp_remote_retrieve_body($response);
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Caching gravatar image
			\file_put_contents($local_file, $body);
			return $local_url;
		}

		return $url;
	}
}
