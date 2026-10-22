<?php

namespace VNSPO\Services\SEO;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class ImageSeo
 *
 * Automatically adds ALT and TITLE attributes to images in content.
 * Helps accessibility and SEO without manual effort.
 *
 * @package VNSPO\Services\SEO
 * @since 1.2.0
 */
class ImageSeo {


	public function __construct() {
		$options = \get_option( 'vnspo_options', array() );

		if ( empty( $options['image_seo'] ) ) {
			return;
		}

		// Filter content with low priority to run after builders
		\add_filter( 'the_content', array( $this, 'add_missing_attributes' ), 20 );
	}

	/**
	 * Add missing Alt and Title attributes to images.
	 *
	 * @param string $content The post content.
	 * @return string Modified content.
	 */
	public function add_missing_attributes( $content ) {
		// regex to find img tags
		if ( ! preg_match_all( '/<img\s[^>]*>/i', $content, $matches ) ) {
			return $content;
		}

		foreach ( $matches[0] as $img_tag ) {
			$new_img_tag = $img_tag;
			$src         = '';

			// Get Source
			if ( preg_match( '/src=["\']([^"\']+)["\']/i', $img_tag, $src_match ) ) {
				$src = $src_match[1];
			}

			// 1. Handle ALT Attribute
			if ( ! preg_match( '/alt=["\']([^"\']*)["\']/i', $img_tag, $alt_match ) || empty( $alt_match[1] ) ) {
				$alt_text = $this->generate_alt_from_src( $src );

				// Keep existing empty alt if present? No, we want to fill it.
				// If NO alt tag exists
				if ( false === strpos( $img_tag, 'alt=' ) ) {
					$new_img_tag = str_replace( '<img', '<img alt="' . \esc_attr( $alt_text ) . '"', $new_img_tag );
				} else {
					// If alt="" exists
					$new_img_tag = str_replace( 'alt=""', 'alt="' . \esc_attr( $alt_text ) . '"', $new_img_tag );
					$new_img_tag = str_replace( "alt=''", 'alt="' . \esc_attr( $alt_text ) . '"', $new_img_tag );
				}
			}

			// 2. Handle TITLE Attribute
			if ( ! preg_match( '/title=["\'][^"\']*["\']/i', $img_tag ) ) {
				$title_text  = $this->generate_alt_from_src( $src ); // Recycle same logic
				$new_img_tag = str_replace( '<img', '<img title="' . \esc_attr( $title_text ) . '"', $new_img_tag );
			}

			if ( $new_img_tag !== $img_tag ) {
				$content = str_replace( $img_tag, $new_img_tag, $content );
			}
		}

		return $content;
	}

	/**
	 * Generate human-readable text from filename.
	 *
	 * @param string $src Image URL.
	 * @return string
	 */
	private function generate_alt_from_src( $src ) {
		$filename = pathinfo( $src, PATHINFO_FILENAME );
		// Replace dashes/underscores with spaces
		$text = preg_replace( '/[-_]/', ' ', $filename );
		// Capitalize first letter
		return ucwords( $text );
	}
}
