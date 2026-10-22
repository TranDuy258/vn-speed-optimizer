<?php

namespace VNSPO\Services\SEO;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class SmartMaps
 *
 * Replaces heavy Google Maps Iframes with a lightweight "Click to Load" placeholder.
 * improving initial page load time and PageSpeed scores.
 */
class SmartMaps {


	public function __construct() {
		$options = \get_option( 'vnspo_options', array() );

		if ( empty( $options['smart_maps'] ) ) {
			return;
		}

		\add_filter( 'the_content', array( $this, 'lazy_load_maps' ), 999 );
		\add_action( 'wp_footer', array( $this, 'output_script' ) );
		\add_action( 'wp_head', array( $this, 'output_css' ) );
	}

	/**
	 * Replace Google Maps Iframes
	 */
	public function lazy_load_maps( $content ) {
		// Regex for Google Maps Embed
		// Matches: <iframe ... src="...google...maps..." ...></iframe>
		return preg_replace_callback(
			'/<iframe[^>]*src=["\']([^"\']*(?:google\.com\/maps|maps\.google\.com)[^"\']*)["\'][^>]*>(?:<\/iframe>)?/i',
			array( $this, 'replace_callback' ),
			$content
		);
	}

	public function replace_callback( $matches ) {
		$original_tag = $matches[0];
		$src          = $matches[1];

		// Preserve width/height/style if present
		$width  = '100%';
		$height = '450px';
		$style  = '';

		if ( preg_match( '/width=["\'](\d+%?)["\']/', $original_tag, $w_match ) ) {
			$width = $w_match[1];
		}
		if ( preg_match( '/height=["\'](\d+%?)["\']/', $original_tag, $h_match ) ) {
			$height = $h_match[1];
		}
		if ( preg_match( '/style=["\']([^"\']+)["\']/', $original_tag, $s_match ) ) {
			$style = $s_match[1];
		}

		// CSS Variables for dynamic sizing
		$css_vars = "width:{$width}; height:{$height}; $style";

		// Placeholder HTML
		$placeholder = '
		<div class="vnspo-smart-map" style="' . \esc_attr( $css_vars ) . '" data-src="' . \esc_url( $src ) . '">
			<div class="vnspo-map-overlay">
				<div class="vnspo-map-marker"></div>
				<button class="vnspo-load-map-btn" aria-label="Load Google Map">Load Map</button>
			</div>
		</div>';

		return $placeholder;
	}

	public function output_css() {
		?>
		<style>
			.vnspo-smart-map {
				position: relative;
				background: #f0f0f0;
				display: flex;
				align-items: center;
				justify-content: center;
				cursor: pointer;
				overflow: hidden;
				border-radius: 4px;
				min-height: 300px;
			}

			.vnspo-map-overlay {
				text-align: center;
			}

			.vnspo-map-marker {
				width: 48px;
				height: 48px;
				background: url('data:image/svg+xml;utf8,<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="%23db4437"><path d="M12 2C8.13 2 5 5.13 5 9c0 5.25 7 13 7 13s7-7.75 7-13c0-3.87-3.13-7-7-7zm0 9.5c-1.38 0-2.5-1.12-2.5-2.5s1.12-2.5 2.5-2.5 2.5 1.12 2.5 2.5-1.12 2.5-2.5 2.5z"/></svg>') no-repeat center center;
				background-size: contain;
				margin: 0 auto 15px;
			}

			.vnspo-load-map-btn {
				background: #fff;
				border: 1px solid #ccc;
				padding: 10px 20px;
				border-radius: 20px;
				font-weight: 600;
				cursor: pointer;
				color: #333;
				box-shadow: 0 2px 6px rgba(0, 0, 0, 0.1);
				transition: all 0.2s;
			}

			.vnspo-load-map-btn:hover {
				background: #f8f8f8;
				transform: translateY(-1px);
				box-shadow: 0 4px 8px rgba(0, 0, 0, 0.15);
			}
		</style>
		<?php
	}

	public function output_script() {
		?>
		<script>
			document.addEventListener('DOMContentLoaded', function() {
				var maps = document.querySelectorAll('.vnspo-smart-map');
				maps.forEach(function(map) {
					function loadMap() {
						var src = map.getAttribute('data-src');
						var iframe = document.createElement('iframe');
						iframe.src = src;
						iframe.width = '100%';
						iframe.height = '100%';
						iframe.frameBorder = '0';
						iframe.style.border = '0';
						iframe.setAttribute('allowfullscreen', '');
						iframe.setAttribute('loading', 'lazy');

						map.innerHTML = '';
						map.appendChild(iframe);
					}

					map.addEventListener('click', loadMap);

					// Optional: Load on hover (Desktop) for faster UX
					// map.addEventListener('mouseenter', loadMap);
				});
			});
		</script>
		<?php
	}
}
