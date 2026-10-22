<?php

namespace VNSPO\Services\Media;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class ImageCaptionAutofill {

	public function __construct() {
		$options = \get_option( 'vnspo_options', array() );
		if ( empty( $options['auto_image_caption'] ) ) {
			return;
		}

		\add_filter( 'image_add_caption_shortcode', array( $this, 'addCaption' ), 10, 3 );
	}

	public function addCaption( $shcode, $html, $id ) {
		// If caption exists, return it
		if ( strpos( $shcode, '<figcaption' ) !== false ) {
			return $shcode;
		}

		// Otherwise try to generate one
		$caption = $this->generateCaption( $id );

		if ( $caption ) {
			return str_replace( '[/caption]', ' ' . $caption . '[/caption]', $shcode );
			// Note: This matches the WP shortcode structure: [caption ...]<img ... />[/caption]
			// We need to inject text before [/caption]
		}

		return $shcode;
	}

	private function generateCaption( $attachment_id ) {
		$post = get_post( $attachment_id );
		if ( ! $post ) {
			return '';
		}

		// Use logic similar to Auto Alt: Title -> Filename
		$title = $post->post_title;
		if ( $title ) {
			return $title;
		}

		$filename = basename( $post->guid );
		$clean    = preg_replace( '/[-_]/', ' ', pathinfo( $filename, PATHINFO_FILENAME ) );
		return ucwords( $clean );
	}
}
