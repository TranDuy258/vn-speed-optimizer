<?php

namespace VNSPO\Services\Media;

defined( 'ABSPATH' ) || exit;

/**
 * ImageDimensionsFixer
 * Automatically adds width and height attributes to images
 * Fixes Cumulative Layout Shift (CLS) - Core Web Vitals improvement
 *
 * Inspired by WP Rocket's ImageDimensions engine
 */
class ImageDimensionsFixer {


	/**
	 * Constructor
	 */
	public function __construct() {
		// Hook into output buffer if feature is enabled
		if ( $this->is_enabled() ) {
			add_action( 'template_redirect', array( $this, 'start_buffer' ), 2 );
		}
	}

	/**
	 * Check if feature is enabled
	 *
	 * @return bool
	 */
	private function is_enabled() {
		$options = get_option( 'vnspo_options', array() );
		return ! empty( $options['image_dimensions_fix'] );
	}

	/**
	 * Start output buffering
	 */
	public function start_buffer() {
		// Skip admin, AJAX, feeds
		if ( is_admin() || wp_doing_ajax() || is_feed() ) {
			return;
		}

		ob_start( array( $this, 'process_html' ) );
	}

	/**
	 * Process HTML and add dimensions to images
	 *
	 * @param string $html Page HTML
	 * @return string Modified HTML
	 */
	public function process_html( $html ) {
		if ( empty( $html ) ) {
			return $html;
		}

		// Find all <img> tags that lack width OR height attributes
		$html = preg_replace_callback(
			'/<img\s+([^>]*?)>/i',
			array( $this, 'add_dimensions_to_image' ),
			$html
		);

		return $html;
	}

	/**
	 * Add dimensions callback for preg_replace_callback
	 *
	 * @param array $matches Regex matches
	 * @return string Modified <img> tag
	 */
	private function add_dimensions_to_image( $matches ) {
		$img_tag = $matches[0];
		$attrs   = $matches[1];

		// LCP Optimization (Phase 11 Update)
		$options = \get_option( 'vnspo_options', array() );
		if ( ! empty( $options['lcp_preload_url'] ) ) {
			// Check if this image tag contains the LCP URL
			if ( strpos( $img_tag, $options['lcp_preload_url'] ) !== false ) {
				// Remove loading="lazy" if present
				$img_tag = preg_replace( '/\s+loading=["\']lazy["\']/i', '', $img_tag );

				// Add fetchpriority="high" if not present
				if ( strpos( $img_tag, 'fetchpriority' ) === false ) {
					$img_tag = str_replace( '<img ', '<img fetchpriority="high" ', $img_tag );
				}

				// Ensure width/height checks still run, but update attrs from modified tag
				// Re-parsing somewhat inefficient but safe
				if ( preg_match( '/<img\s+([^>]*?)>/i', $img_tag, $new_matches ) ) {
					$attrs = $new_matches[1];
				}
			}
		}

		// Check if both width AND height already exist
		if (
			preg_match( '/\s+width\s*=\s*["\']?[\d]+/i', $attrs ) &&
			preg_match( '/\s+height\s*=\s*["\']?[\d]+/i', $attrs )
		) {
			return $img_tag; // Already has dimensions
		}

		// Extract src
		if ( ! preg_match( '/src\s*=\s*["\']([^"\']+)["\']/', $attrs, $src_match ) ) {
			return $img_tag; // No src found
		}

		$src = $src_match[1];

		// Skip external images (performance consideration)
		$home_url = home_url();
		if ( strpos( $src, $home_url ) === false && strpos( $src, '/' ) === 0 ) {
			// Relative URL - prepend home URL
			$src = $home_url . $src;
		} elseif ( strpos( $src, 'http' ) !== 0 && strpos( $src, '//' ) !== 0 ) {
			// Also relative
			$src = $home_url . '/' . ltrim( $src, '/' );
		} elseif ( strpos( $src, $home_url ) === false ) {
			// Truly external
			return $img_tag;
		}

		// Convert URL to local path
		$upload_dir  = wp_upload_dir();
		$upload_url  = $upload_dir['baseurl'];
		$upload_path = $upload_dir['basedir'];

		if ( strpos( $src, $upload_url ) === 0 ) {
			$file_path = str_replace( $upload_url, $upload_path, $src );
		} else {
			// Not in uploads, try ABSPATH
			$file_path = str_replace( $home_url, ABSPATH, $src );
		}

		// Remove query strings
		$file_path = preg_replace( '/\?.*$/', '', $file_path );

		// Get image dimensions
		if ( ! file_exists( $file_path ) || ! is_readable( $file_path ) ) {
			return $img_tag;
		}

		$size = @getimagesize( $file_path );
		if ( ! $size || ! isset( $size[0] ) || ! isset( $size[1] ) ) {
			return $img_tag;
		}

		list($width, $height) = $size;

		// Add missing attributes
		$new_attrs = $attrs;
		if ( ! preg_match( '/\s+width\s*=/i', $attrs ) ) {
			$new_attrs .= sprintf( ' width="%d"', $width );
		}
		if ( ! preg_match( '/\s+height\s*=/i', $attrs ) ) {
			$new_attrs .= sprintf( ' height="%d"', $height );
		}

		return '<img ' . trim( $new_attrs ) . '>';
	}
}
