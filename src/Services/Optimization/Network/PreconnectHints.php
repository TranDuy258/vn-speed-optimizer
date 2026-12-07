<?php

namespace VNSPO\Services\Optimization\Network;

defined( 'ABSPATH' ) || exit;

/**
 * Preconnect Hints Service
 *
 * Auto-add preconnect hints for critical external resources.
 *
 * @package VNSPO\Services\Optimization\Network
 */
class PreconnectHints {


	public function __construct() {
		add_action( 'wp_head', array( $this, 'add_preconnect_hints' ), 1 );
	}

	public function add_preconnect_hints() {
		$options = get_option( 'vnspo_options', array() );

		if ( empty( $options['preconnect_hints'] ) ) {
			return;
		}

		// Common critical domains to preconnect
		$defaults = array(
			'https://fonts.googleapis.com',
			'https://fonts.gstatic.com',
			// phpcs:ignore PluginCheck.CodeAnalysis.Offloading.OffloadedContent -- URL pattern used for localizing/preconnect/blocking, not offloading.
			'https://ajax.googleapis.com',
			'https://www.google-analytics.com',
			'https://www.googletagmanager.com',
		);

		// Merge with user defined if any (though currently no UI for custom list in Pro requirements, assume defaults + smart detection)
		// User requirement: "Auto-add preconnect hints for critical external resources (fonts, CDNs)."

		// If custom CDN is enabled
		if ( ! empty( $options['smart_images_url'] ) ) {
			$defaults[] = $options['smart_images_url'];
		}

		// Filter unique
		$urls = array_unique( $defaults );

		foreach ( $urls as $url ) {
			echo '<link rel="preconnect" href="' . esc_url( $url ) . '" crossorigin>' . "\n";
		}
	}
}
