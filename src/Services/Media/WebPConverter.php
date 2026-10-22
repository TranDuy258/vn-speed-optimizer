<?php

namespace VNSPO\Services\Media;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WebPConverter {


	public function __construct() {
		// PRO Lock
		$validator = new \VNSPO\Services\PRO\LicenseValidator();
		if ( ! $validator->is_pro_active() ) {
			return;
		}

		$options = \get_option( 'vnspo_options', array() );

		// Check if enabled (Tier 2 feature)
		if ( empty( $options['webp_converter'] ) ) {
			return;
		}

		\add_filter( 'wp_generate_attachment_metadata', array( $this, 'convert_to_webp' ), 10, 2 );

		// Batch Processing Hook
		\add_action( 'wp_ajax_vnspo_bulk_webp', array( $this, 'ajax_bulk_convert' ) );

		// Frontend WebP Replacement (Phase 11 Update)
		\add_action( 'template_redirect', array( $this, 'start_buffering' ), 2 );
	}

	public function start_buffering() {
		if ( \is_admin() || \is_feed() || \wp_doing_ajax() ) {
			return;
		}
		\ob_start( array( $this, 'replace_webp_in_html' ) );
	}

	public function replace_webp_in_html( $html ) {
		// Don't process if no HTMLTagProcessor
		if ( ! class_exists( 'WP_HTML_Tag_Processor' ) ) {
			return $html;
		}

		$tags       = new \WP_HTML_Tag_Processor( $html );
		$upload_dir = \wp_upload_dir();
		$base_url   = $upload_dir['baseurl'];
		$base_path  = $upload_dir['basedir'];

		while ( $tags->next_tag( array( 'tag_name' => 'img' ) ) ) {
			$src = $tags->get_attribute( 'src' );
			if ( ! $src ) {
				continue;
			}

			// Check if internal image
			if ( strpos( $src, $base_url ) !== 0 ) {
				continue;
			}

			// Check extension
			$ext = strtolower( pathinfo( $src, PATHINFO_EXTENSION ) );
			if ( ! in_array( $ext, array( 'jpg', 'jpeg', 'png' ) ) ) {
				continue;
			}

			// Check if WebP exists
			$rel_path   = str_replace( $base_url, '', $src );
			$local_path = $base_path . $rel_path;
			$webp_path  = $local_path . '.webp';

			if ( file_exists( $webp_path ) ) {
				$tags->set_attribute( 'src', $src . '.webp' );
				$tags->set_attribute( 'data-vnspo-webp', '1' );
			}
		}

		return $tags->get_updated_html();
	}

	/**
	 * AJAX: Bulk Convert
	 */
	public function ajax_bulk_convert() {
		// Security Check
		\check_ajax_referer( 'vnspo_bulk_webp_nonce', 'security' );

		if ( ! \current_user_can( 'upload_files' ) ) {
			\wp_send_json_error( 'Unauthorized' );
		}

		$offset = isset( $_POST['offset'] ) ? \absint( $_POST['offset'] ) : 0;
		$batch  = 10; // Process 10 images per batch

		// Query Attachments
		$args = array(
			'post_type'      => 'attachment',
			'post_mime_type' => array( 'image/jpeg', 'image/png' ),
			'post_status'    => 'inherit',
			'posts_per_page' => $batch,
			'offset'         => $offset,
			'fields'         => 'ids',
			'orderby'        => 'ID',
			'order'          => 'DESC',
		);

		$query = new \WP_Query( $args );
		$ids   = $query->posts;

		if ( empty( $ids ) ) {
			\wp_send_json_success(
				array(
					'done'    => true,
					'message' => 'All Done!',
				)
			);
		}

		$converted = 0;
		foreach ( $ids as $id ) {
			$metadata = \wp_get_attachment_metadata( $id );
			if ( $metadata ) {
				// Reuse existing conversion logic
				$this->convert_to_webp( $metadata, $id );
				++$converted;
			}
		}

		\wp_send_json_success(
			array(
				'done'      => false,
				'offset'    => $offset + $batch,
				'processed' => $converted,
				'message'   => "Processed batch starting at $offset...",
			)
		);
	}

	/**
	 * Convert uploaded images to WebP
	 */
	public function convert_to_webp( $metadata, $attachment_id ) {
		$file = \get_attached_file( $attachment_id );

		if ( ! file_exists( $file ) ) {
			return $metadata;
		}

		// 1. Check if server supports WebP
		$image_editor = \wp_get_image_editor( $file );
		if ( \is_wp_error( $image_editor ) || ! $image_editor->supports_mime_type( 'image/webp' ) ) {
			return $metadata; // GD/Imagick missing or no WebP support
		}

		// 2. Convert Main Image
		$this->generate_webp( $file );

		// 3. Convert All Sizes (Thumbnails)
		if ( isset( $metadata['sizes'] ) && is_array( $metadata['sizes'] ) ) {
			$path_info = pathinfo( $file );
			$dirname   = $path_info['dirname'];

			foreach ( $metadata['sizes'] as $size_info ) {
				if ( empty( $size_info['file'] ) ) {
					continue;
				}
				$size_file = $dirname . '/' . $size_info['file'];
				$this->generate_webp( $size_file );
			}
		}

		return $metadata;
	}

	/**
	 * Helper to save a file as WebP
	 */
	private function generate_webp( $file_path ) {
		if ( ! file_exists( $file_path ) ) {
			return false;
		}

		// Avoid re-converting
		if ( strpos( $file_path, '.webp' ) !== false ) {
			return false;
		}

		$image_editor = \wp_get_image_editor( $file_path );
		if ( \is_wp_error( $image_editor ) ) {
			return false;
		}

		// Generate Path: image.jpg -> image.jpg.webp (WP Rocket Style)
		// This matches our .htaccess rule: RewriteRule ^/?(.+)\.(jpe?g|png)$ $1.$2.webp
		$webp_path = $file_path . '.webp';

		$image_editor->save( $webp_path, 'image/webp' );

		return true;
	}
}
