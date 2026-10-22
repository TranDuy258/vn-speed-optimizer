<?php

namespace VNSPO\Services\Media;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MobileOptimizer {


	protected $options;

	public function __construct() {
		$this->options = \get_option( 'vnspo_options' );

		if ( ! empty( $this->options['mobile_client_hints'] ) ) {
			\add_filter( 'wp_headers', array( $this, 'add_client_hints' ) );
		}

		if ( ! empty( $this->options['mobile_fix_viewport'] ) ) {
			\add_action( 'wp_head', array( $this, 'ensure_viewport_meta' ), 1 );
		}
	}

	public function add_client_hints( $headers ) {
		// D: Device Pixel Ratio, W: Width, VH: Viewport-Height, VW: Viewport-Width
		$headers['Accept-CH'] = 'DPR, Width, Viewport-Width';
		return $headers;
	}

	public function ensure_viewport_meta() {
		// Check if theme already adds it (this is a basic check)
		// Ideally we rely on user enabling this if their theme is broken
		if ( ! \current_theme_supports( 'title-tag' ) && ! \has_action( 'wp_head', '_wp_render_title_tag' ) ) {
			// This check is proxy; viewport is often hardcoded.
			// We will force output secure viewport if enabled.
		}

		// Output clean viewport tag
		echo '<meta name="viewport" content="width=device-width, initial-scale=1, minimum-scale=1">' . "\n";
	}
}
