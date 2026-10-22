<?php

namespace VNSPO\Services\Media;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class LazyRender
 *
 * Implements content-visibility: auto for potentially off-screen elements.
 * Improves initial rendering performance by skipping layout for elements not yet viewed.
 *
 * @package VNSPO\Services
 * @since 1.2.0
 */
class LazyRender {


	/**
	 * Boot the service
	 */
	public function boot() {
		$options = \get_option( 'vnspo_options', array() );

		// Default: Disabled (User must opt-in)
		if ( empty( $options['lazy_render'] ) ) {
			return;
		}

		\add_action( 'wp_head', array( $this, 'add_content_visibility_css' ) );
	}

	/**
	 * Add content-visibility CSS
	 */
	public function add_content_visibility_css() {
		// Apply to footer, comments, and common heavy sections
		// Use 'contain-intrinsic-size' to prevent scroll bar jumping (CLS)
		// We set a safe default height estimate
		?>
		<style>
			/* Lazy Render Control */
			#comments,
			.comments-area,
			footer,
			.site-footer,
			#colophon,
			.lazy-render {
				content-visibility: auto;
				contain-intrinsic-size: 1px 1000px;
			}
		</style>
		<?php
	}
}
