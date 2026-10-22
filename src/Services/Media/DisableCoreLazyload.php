<?php

namespace VNSPO\Services\Media;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class DisableCoreLazyload {

	public function __construct() {
		$options = \get_option( 'vnspo_options', array() );

		// Only run if the user explicitly wants to disable core lazyload
		// OR if VNSPO's own Lazy Load is active (to avoid conflicts)
		if ( empty( $options['disable_core_lazyload'] ) && empty( $options['smart_images'] ) ) {
			return;
		}

		\add_filter( 'wp_lazy_loading_enabled', array( $this, 'maybeDisable' ), 10, 3 );
	}

	public function maybeDisable( $default, $tag_name = 'img', $context = '' ) {
		// If it's an image and our Smart Images (Lazy Load) is on, disable core
		if ( $tag_name === 'img' ) {
			return false;
		}

		return $default;
	}
}
