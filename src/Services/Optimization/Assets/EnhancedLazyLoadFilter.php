<?php

namespace VNSPO\Services\Optimization\Assets;

defined('ABSPATH') || exit;

/**
 * EnhancedLazyLoadFilter Trait
 *
 * Handles filtering of WordPress attachment image attributes and output buffering
 * adhering to Modern Native Lazy Loading standards.
 *
 * @since 1.2.0
 */
trait EnhancedLazyLoadFilter
{
	/**
	 * Filter WordPress attachment image attributes.
	 *
	 * @param array $attr       Image attributes.
	 * @param object $attachment Attachment object.
	 * @param string $size      Image size.
	 * @return array
	 */
	public function filterImageAttributes($attr, $attachment, $size)
	{
		$options = \get_option('vnspo_options', array());

		// Check if VPI (viewport images priority) is enabled — those images should NOT be lazy loaded
		if (! empty($options['lazy_vpi'])) {
			// First 3 images on a page are considered above-the-fold
			static $vpi_count = 0;
			++$vpi_count;

			// Allow up to 3 above-the-fold images to load eagerly
			if ($vpi_count <= 3) {
				$attr['loading'] = 'eager';
				$attr['fetchpriority'] = ($vpi_count === 1) ? 'high' : 'auto';
				$attr['decoding'] = 'async';
				return $attr;
			}
		}

		// Native Lazy Loading Standard:
		// Preserve original src & srcset intact so browser Preload Scanner works.
		// Apply native loading="lazy" and decoding="async".
		$attr['loading'] = 'lazy';
		$attr['decoding'] = 'async';
		unset($attr['fetchpriority']);

		return $attr;
	}

	/**
	 * Start output buffer to process full page HTML (catches Elementor/page-builder images).
	 */
	public function startOutputBuffer()
	{
		if ( defined( 'VNSPO_LAZYLOAD_BUFFERING' ) ) {
			return;
		}
		\ob_start( array( $this, 'processFullPage' ) );
		define( 'VNSPO_LAZYLOAD_BUFFERING', true );
	}

	/**
	 * Process full page HTML — clean up legacy placeholder states if present and ensure native attributes.
	 *
	 * @param string $html Full page HTML.
	 * @return string
	 */
	public function processFullPage( $html )
	{
		if ( empty( $html ) ) {
			return $html;
		}

		$options = \get_option( 'vnspo_options', array() );
		if ( empty( $options['lazy_images'] ) ) {
			return $html;
		}

		$html = preg_replace_callback(
			'/<img\s[^>]*>/i',
			function ( $matches ) {
				$tag = $matches[0];

				// Get current src
				$src = '';
				if ( preg_match( '/\ssrc=["\']([^"\']*)["\']/', $tag, $src_m ) ) {
					$src = $src_m[1];
				}

				// Get data-src
				$data_src = '';
				if ( preg_match( '/data-src=["\']([^"\']*)["\']/', $tag, $ds_m ) ) {
					$data_src = $ds_m[1];
				}

				// If src was previously turned into a placeholder, restore real src immediately
				if ( $this->isPlaceholderSrc( $src ) && ! empty( $data_src ) && ! $this->isPlaceholderSrc( $data_src ) ) {
					$tag = preg_replace( '/\ssrc=["\'][^"\']*["\']/', ' src="' . esc_attr( $data_src ) . '"', $tag );
					$tag = preg_replace( '/\sdata-src=["\'][^"\']*["\']/', '', $tag );
					$tag = preg_replace( '/\sclass=["\']([^"\']*)\svnspo-lazy-placeholder\b([^"\']*)["\']/', ' class="$1$2"', $tag );
					if ( preg_match( '/data-srcset=["\']([^"\']+)["\']/', $tag, $srcset_m ) ) {
						$tag = preg_replace( '/\sdata-srcset=["\'][^"\']*["\']/', ' srcset="' . esc_attr( $srcset_m[1] ) . '"', $tag );
					}
				}

				return $tag;
			},
			$html
		);

		return $html;
	}
}
