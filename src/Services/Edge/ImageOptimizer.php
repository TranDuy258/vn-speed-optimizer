<?php

namespace VNSPO\Services\Media;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class ImageOptimizer {


	private $config;
	private $max_width;

	public function __construct( $config ) {
		$this->config    = $config;
		$this->max_width = (int) $this->config->get( 'upload_max_width' );

		// Hook into upload process if enabled
		if ( $this->config->isEnabled( 'enable_auto_resize' ) ) {
			add_filter( 'wp_handle_upload', array( $this, 'handle_upload' ) );
		}
	}

	/**
	 * Handle file upload and resize if necessary
	 */
	public function handle_upload( $file ) {
		// Validations
		if ( ! isset( $file['type'] ) || strpos( $file['type'], 'image' ) === false ) {
			return $file;
		}

		$file_path = $file['file'];

		// Attempt Resize
		$this->resize_image( $file_path );

		return $file;
	}

	/**
	 * Core Resize Logic
	 */
	/**
	 * Core Resize Logic
	 */
	private function resize_image( $path, $override_width = null ) {
		if ( ! file_exists( $path ) ) {
			return false;
		}

		// Determine effective max width
		$limit = $override_width ? $override_width : $this->max_width;

		// Check dimensions
		$editor = wp_get_image_editor( $path );
		if ( is_wp_error( $editor ) ) {
			return false;
		}

		$size = $editor->get_size();
		if ( ! $size ) {
			return false;
		}

		// Only resize if width exceeds limit
		if ( $size['width'] > $limit ) {
			$editor->resize( $limit, null ); // null for proportional height
			$editor->save( $path ); // Overwrite original
			return true;
		}

		return false;
	}

	/**
	 * Scan library for oversized images
	 *
	 * @return array { count: int, ids: array }
	 */
	public function scan_library() {
		global $wpdb;

		// Query for attachments that are images and likely oversized
		// Note: We can't query dimensions easily from meta without heavy deserialization.
		// So we query ALL images and check meta (SLOW) or trust metadata (better).
		// Faster approach: Get IDs, check metadata in PHP loop (batching).

		// Implementation for "Count" only is tricky without checking metadata.
		// We will stick to a simpler approach: Return ALL Image IDs, then let AJAX worker check dimensions.

		$ids = $wpdb->get_col( "SELECT ID FROM {$wpdb->posts} WHERE post_type = 'attachment' AND post_mime_type LIKE 'image/%'" );

		return array(
			'total_images' => count( $ids ),
			'candidates'   => $ids, // Return all, let the processor filter
		);
	}

	/**
	 * Process a specific attachment ID
	 *
	 * @param int $attachment_id
	 * @return string status
	 */
	public function process_attachment( $attachment_id ) {
		$path = get_attached_file( $attachment_id );
		if ( ! $path ) {
			return 'skipped_missing';
		}

		// Check for Smart Scale (Real-Time Usage)
		$observed     = get_post_meta( $attachment_id, '_vnspo_max_observed_width', true );
		$target_width = null;

		if ( $observed && is_numeric( $observed ) ) {
			// Smart Scale Logic: "Exact Fit" (User Preference)
			// Prioritizes Google PageSpeed score over Retina sharpness.
			// Resize to exactly the observed width (with small safety minimum).
			$target_width = intval( intval( $observed ) * 1.0 );

			// Safety: Don't go below 600px to prevent layout breakages on responsive resize
			if ( $target_width < 600 ) {
				$target_width = 600;
			}
		}

		if ( $this->resize_image( $path, $target_width ) ) {
			// Update Metadata
			$meta = wp_generate_attachment_metadata( $attachment_id, $path );
			if ( ! is_wp_error( $meta ) ) {
				wp_update_attachment_metadata( $attachment_id, $meta );
			}

			return $target_width ? "smart_scaled_to_{$target_width}px" : 'optimized_global';
		}

		return 'skipped_size_ok';
	}
}
