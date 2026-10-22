<?php

namespace VNSPO\Services;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class SmartFacade
 *
 * "Smart Facade" - Lazy load heavy iframes (YouTube, Google Maps)
 * by replacing them with static preview images until interaction.
 *
 * @package VNSPO
 * @since 1.2.0
 */
class SmartFacade {



	/**
	 * Initialize the service.
	 */
	public function __construct() {
		$options = get_option( 'vnspo_options', array() );

		// Hook if YouTube Lazy Load is enabled
		if ( ! empty( $options['youtube_lazy'] ) ) {
			add_filter( 'the_content', array( $this, 'replaceYouTube' ), 99 );
		}

		// Hook if Google Maps Lazy Load is enabled
		if ( ! empty( $options['google_maps_lazy'] ) ) {
			add_filter( 'the_content', array( $this, 'replaceGoogleMaps' ), 99 );
		}

		if ( ! empty( $options['youtube_lazy'] ) || ! empty( $options['google_maps_lazy'] ) ) {
			add_action( 'wp_enqueue_scripts', array( $this, 'enqueueAssets' ) );
		}
	}

	/**
	 * Replace YouTube iframes with preview images.
	 *
	 * @param string $content Post content.
	 * @return string Modified content.
	 */
	public function replaceYouTube( $content ) {
		// Regex to find YouTube iframes.
		$pattern = '/<iframe[^>]+src=["\'](?:https?:)?\/\/(?:www\.)?(?:youtube\.com\/embed\/|youtube-nocookie\.com\/embed\/)([a-zA-Z0-9_-]+)([^"\']*)["\'][^>]*><\/iframe>/i';

		return preg_replace_callback(
			$pattern,
			function ( $matches ) {
				$video_id = $matches[1];
				// High quality thumbnail.
				$thumbnail = "https://i.ytimg.com/vi/{$video_id}/sddefault.jpg";

				// Return placeholder structure.
				return sprintf(
					'<div class="vnspo-facade vnspo-yt-facade" data-type="youtube" data-src="%s">
						<img src="%s" alt="YouTube Video Preview" />
						<button class="vnspo-facade-btn" aria-label="Play Video">
							<svg viewBox="0 0 68 48"><path d="M66.52,7.74c-0.78-2.93-2.49-5.41-5.42-6.19C55.79,.13,34,0,34,0S12.21,.13,6.9,1.55 C3.97,2.33,2.27,4.81,1.48,7.74C0.06,13.05,0,24,0,24s0.06,10.95,1.48,16.26c0.78,2.93,2.49,5.41,5.42-6.19 C12.21,47.87,34,48,34,48s21.79-0.13,27.1-1.55c2.93-0.78,4.64-3.26,5.42-6.19C67.94,34.95,68,24,68,24S67.94,13.05,66.52,7.74z M27,34V14l17,10L27,34z"></path></svg>
						</button>
					 </div>',
					esc_url( 'https://www.youtube.com/embed/' . $video_id . '?autoplay=1' . $matches[2] ),
					esc_url( $thumbnail )
				);
			},
			$content
		);
	}

	/**
	 * Replace Google Maps iframes with placeholder.
	 *
	 * @param string $content Post content.
	 * @return string Modified content.
	 */
	public function replaceGoogleMaps( $content ) {
		// VNSPO: Disabled Facade for Maps to prevent "Click to Load" issues.
		// Users prefer the map to just load. SmartImages.php already handles skipping lazyload for maps.
		return $content;

		/*
		// Regex to find Google Maps.
		// Matches embed/v1/place, embed?pb, etc.
		$pattern = '/<iframe[^>]+src=["\'](https:\/\/www\.google\.com\/maps\/embed[^"\']+)["\'][^>]*>.*?<\/iframe>/i';

		return preg_replace_callback(
			$pattern,
			function ( $matches ) {
				$src = $matches[1];

				// Return placeholder structure.
				return sprintf(
					'<div class="vnspo-facade vnspo-map-facade" data-type="map" data-src="%s">
						<div class="vnspo-map-placeholder">
							<span class="vnspo-map-icon">📍</span>
							<span class="vnspo-map-text">Click to Load Map</span>
						</div>
						<button class="vnspo-facade-btn" aria-label="Load Map">
							Download Map
						</button>
					</div>',
					esc_url( $src )
				);
			},
			$content
		);
		*/
	}

	/**
	 * Enqueue frontend assets.
	 */
	public function enqueueAssets() {
		wp_enqueue_script( 'vnspo-smart-facade', VNSPO_URL . 'assets/js/smart-facade.js', array(), VNSPO_VERSION, true );
		wp_enqueue_style( 'vnspo-smart-facade', VNSPO_URL . 'assets/css/smart-facade.css', array(), VNSPO_VERSION );
	}
}
