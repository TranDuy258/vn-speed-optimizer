<?php

/**
 * DNSPrefetch Service
 *
 * Auto-detects and adds DNS prefetch hints for external domains
 * Pattern from WP Rocket resource hints
 *
 * @package VNSPO
 */

namespace VNSPO\Services\Optimization\Network;

defined('ABSPATH') || exit;

class DNSPrefetch
{


	/**
	 * Detected external domains
	 *
	 * @var array
	 */
	private $domains = array();

	/**
	 * Boot the service
	 */
	public function boot()
	{
		$options = get_option('vnspo_options', array());

		if (empty($options['dns_prefetch'])) {
			return;
		}

		if ( is_admin() ) {
			return;
		}

		// Add DNS prefetch hints
		add_action('wp_head', array($this, 'add_dns_prefetch'), 1);
	}

	/**
	 * Add DNS prefetch link tags
	 */
	public function add_dns_prefetch()
	{
		$options = get_option('vnspo_options', array());

		// Default domains to prefetch
		$default_domains = array(
			'//fonts.googleapis.com',
			'//fonts.gstatic.com',
			'//www.google-analytics.com',
			'//www.googletagmanager.com',
		);

		// Custom domains from settings
		$custom_domains = array();
		if (! empty($options['dns_prefetch_urls'])) {
			$custom_domains = array_map('trim', explode("\n", $options['dns_prefetch_urls']));
			$custom_domains = array_filter($custom_domains);
		}

		// Merge and dedupe
		$domains = array_unique(array_merge($default_domains, $custom_domains));

		// Output DNS prefetch hints
		foreach ($domains as $domain) {
			$domain = esc_url($domain);

			if (empty($domain)) {
				continue;
			}

			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			echo '<link rel="dns-prefetch" href="' . $domain . '">' . "\n";
		}
	}
}
