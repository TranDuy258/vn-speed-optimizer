<?php

namespace VNSPO\Services\Optimization\Assets;

defined('ABSPATH') || exit;

/**
 * DelayJS Smart Exclusions Config
 * Provides compatibility exclusions for popular WordPress plugins
 * Inspired by WP Rocket's dynamic-lists-delayjs.json
 */
class DelayJsConfig
{

	/**
	 * Get smart exclusions list
	 * These patterns prevent DelayJS from breaking popular plugins
	 *
	 * @return array Array of regex patterns to exclude from DelayJS
	 */
	public static function get_exclusions()
	{
		return apply_filters(
			'vnspo_delayjs_smart_exclusions',
			array(
				// Page Builders
				'/elementor-frontend/',
				'/elementor-pro-frontend/',
				'/elementor-animations/',
				'/divi-builder/',
				'/fusion-builder/',
				'/fl-builder/',
				'/vc_',
				'/js_composer/',

				// WooCommerce Critical
				'/wc-',
				'/woocommerce/',
				'/wc_add_to_cart',
				'/add-to-cart',
				'/wc-cart-fragments/',

				// Forms (Critical for functionality)
				'/contact-form-7/',
				'/gravity',
				'/wpforms/',
				'/formidable/',
				'/ninja-forms/',
				'/fluentform/',

				// Security & Auth
				'/recaptcha/',
				'/google.com/recaptcha/',
				'/gstatic.com/recaptcha/',
				'/wordfence/',

				// Social Sharing (often inline)
				'/addtoany/',
				'/sharethis/',
				'/shareaholic/',

				// Comments
				'/disqus/',
				'/jetpack-mu-wpcom-settings/',

				// Sliders (timing critical)
				'/revolution/',
				'/revslider/',
				'/layerslider/',
				'/metaslider/',

				// Performance Plugins (avoid conflicts)
				'/autoptimize/',
				'/wp-rocket/',
				'/litespeed-cache/',
				'/w3-total-cache/',
				'/wp-super-cache/',

				// Popular Tech
				'/jquery-migrate/',
				'/jquery.min.js', // Core jQuery itself
				'/jquery-core/',

				// CDNs & Common Libraries
				'/cloudflare.com/',
				'/jsdelivr.net/',
				'/cdnjs.cloudflare.com/',

				// WordPress Core Critical
				'/wp-includes/js/dist/',
				'/wp-polyfill/',

				// Others
				'/lazyload/', // Avoid conflicts with other lazy load
				'/lazysizes/',
			)
		);
	}

	/**
	 * Check if a script should be excluded
	 *
	 * @param string $handle Script handle
	 * @param string $src Script source URL
	 * @return bool True if should be excluded
	 */
	public static function should_exclude($handle, $src)
	{
		$exclusions = self::get_exclusions();

		foreach ($exclusions as $pattern) {
			// Remove leading/trailing slashes for pattern matching
			$pattern = trim($pattern, '/');

			// Check both handle and src
			if (stripos($handle, $pattern) !== false || stripos($src, $pattern) !== false) {
				return true;
			}
		}

		return false;
	}
}

