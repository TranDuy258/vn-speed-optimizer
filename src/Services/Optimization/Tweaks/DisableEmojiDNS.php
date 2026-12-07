<?php

/**
 * DisableEmojiDNS Service
 *
 * Removes wp_resource_hints for emoji DNS prefetch (s.w.org)
 * Inspired by WP Rocket optimization
 *
 * @package VNSPO
 */

namespace VNSPO\Services\Optimization\Tweaks;

defined( 'ABSPATH' ) || exit;

class DisableEmojiDNS {


	/**
	 * Boot the service
	 */
	public function boot() {
		$options = get_option( 'vnspo_options', array() );

		if ( empty( $options['disable_emoji_dns'] ) ) {
			return;
		}

		// Remove emoji DNS prefetch hint
		add_filter( 'emoji_svg_url', '__return_false' );
		add_filter( 'wp_resource_hints', array( $this, 'remove_emoji_dns_prefetch' ), 10, 2 );
	}

	/**
	 * Remove emoji DNS prefetch from resource hints
	 *
	 * @param array  $urls          URLs to print for resource hints.
	 * @param string $relation_type The relation type (dns-prefetch, preconnect).
	 * @return array Modified URLs.
	 */
	public function remove_emoji_dns_prefetch( $urls, $relation_type ) {
		if ( 'dns-prefetch' !== $relation_type ) {
			return $urls;
		}

		// Remove s.w.org (emoji CDN)
		$urls = array_filter(
			$urls,
			function ( $url ) {
				// phpcs:ignore PluginCheck.CodeAnalysis.Offloading.OffloadedContent -- URL pattern used for localizing/preconnect/blocking, not offloading.
				return false === strpos( $url, 's.w.org' );
			}
		);

		return $urls;
	}
}
