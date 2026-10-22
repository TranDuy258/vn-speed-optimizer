<?php

/**
 * PreconnectHints Service
 *
 * Adds preconnect hints for critical external resources
 * Pattern from WP Rocket resource optimization
 *
 * @package VNSPO
 */

namespace VNSPO\Services\Optimization\Network;

defined('ABSPATH') || exit;

class PreconnectHints
{


	/**
	 * Boot the service
	 */
	public function boot()
	{
		$options = get_option('vnspo_options', array());

		if (empty($options['preconnect_hints'])) {
			return;
		}

		// Add preconnect hints
		add_action('wp_head', array($this, 'add_preconnect_hints'), 1);
	}

	/**
	 * Add preconnect link tags
	 */
	public function add_preconnect_hints()
	{
		$options = get_option('vnspo_options', array());

		// Default preconnect URLs
		$default_urls = array(
			'https://fonts.gstatic.com'    => true,  // Needs crossorigin
			'https://fonts.googleapis.com' => false, // CSS entry point (no crossorigin usually needed for CSS file itself, but good practice to check)
		);

		// Custom URLs from settings
		$custom_urls = array();
		if (! empty($options['preconnect_urls'])) {
			$lines = array_map('trim', explode("\n", $options['preconnect_urls']));

			foreach ($lines as $line) {
				if (empty($line)) {
					continue;
				}

				// Format: URL or URL|crossorigin
				$parts       = explode('|', $line);
				$url         = trim($parts[0]);
				$crossorigin = isset($parts[1]) && trim($parts[1]) === 'crossorigin';

				$custom_urls[$url] = $crossorigin;
			}
		}

		// Merge
		$urls = array_merge($default_urls, $custom_urls);

		// Output preconnect hints
		foreach ($urls as $url => $crossorigin) {
			$url = esc_url($url);

			if (empty($url)) {
				continue;
			}

			// 1. Preconnect (High Priority)
			$crossorigin_attr = $crossorigin ? ' crossorigin' : '';
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			echo '<link rel="preconnect" href="' . $url . '"' . $crossorigin_attr . '>' . "\n";

			// 2. DNS-Prefetch (Fallback)
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			echo '<link rel="dns-prefetch" href="' . $url . '">' . "\n";
		}
	}
}
