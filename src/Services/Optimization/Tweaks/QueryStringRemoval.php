<?php

/**
 * QueryStringRemoval Service
 *
 * Removes version query strings from static assets for better caching
 * Pattern from WP Rocket optimization
 *
 * @package VNSPO
 */

namespace VNSPO\Services\Optimization\Tweaks;

defined('ABSPATH') || exit;

class QueryStringRemoval
{


	/**
	 * Boot the service
	 */
	public function boot()
	{
		$options = get_option('vnspo_options', array());

		if (empty($options['remove_query_strings'])) {
			return;
		}

		// Remove query strings from static resources
		add_filter('script_loader_src', array($this, 'remove_query_string'), 15, 1);
		add_filter('style_loader_src', array($this, 'remove_query_string'), 15, 1);
	}

	/**
	 * Remove query string from URL
	 *
	 * @param string $src Asset URL.
	 * @return string Modified URL.
	 */
	public function remove_query_string($src)
	{
		if (empty($src)) {
			return $src;
		}

		// Skip if it's a Google Fonts URL (needs query params)
		if (strpos($src, 'fonts.googleapis.com') !== false) {
			return $src;
		}

		// Remove version query string
		$parts = explode('?ver', $src);

		if (isset($parts[1])) {
			// Keep other query params if they exist (not just ver)
			$query = \wp_parse_url($src, PHP_URL_QUERY);

			if ($query && strpos($query, '&') !== false) {
				// Has multiple params, only remove ver
				$src = preg_replace('/(\?|&)ver=[^&]*&?/', '$1', $src);
				$src = rtrim($src, '?&');
			} else {
				// Only has ver param, remove completely
				$src = $parts[0];
			}
		}

		return $src;
	}
}
