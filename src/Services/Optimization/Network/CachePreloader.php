<?php

namespace VNSPO\Services\Optimization\Network;

use VNSPO\Services\BaseService;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class CachePreloader
 *
 * Crawls the XML Sitemap to warm up the cache.
 */
class CachePreloader extends BaseService {


	public function __construct() {
		parent::__construct( 'cache_preloader' );
	}

	protected function init() {
		$options = get_option( 'vnspo_options', array() );

		if ( empty( $options['preloader_enabled'] ) ) {
			return;
		}

		// Cron Hook
		add_action( 'vnspo_run_preloader', array( $this, 'run_preload_batch' ) );

		// Schedule if not scheduled
		if ( ! wp_next_scheduled( 'vnspo_run_preloader' ) ) {
			wp_schedule_event( time(), 'hourly', 'vnspo_run_preloader' );
		}
	}

	/**
	 * Run Preload Batch
	 * Fetches sitemap, extracts URLs, and requests them.
	 */
	public function run_preload_batch() {
		$sitemap_url = get_option( 'vnspo_sitemap_url' );

		// Auto-detect sitemap if not set
		if ( ! $sitemap_url ) {
			$sitemap_url = home_url( '/sitemap_index.xml' );
		}

		// Get URLs (Cache this list for performance?)
		// For MVP: Parse sitemap on every run is okay if hourly.
		$urls = $this->get_sitemap_urls( $sitemap_url );

		if ( empty( $urls ) ) {
			return; // Nothing found or error
		}

		// Process max 20 URLs per batch to avoid timeout
		// Randomize or sequential?
		// Real impl needs queue system.
		// V1 Shortcut: Shuffle and pick 10 random pages to keep warm.
		// NOTE: This isn't "Full Preload" but "Keep Warm".
		// Full Preload requires persistent queue logic (like WP Rocket uses).

		shuffle( $urls );
		$batch = array_slice( $urls, 0, 10 );

		foreach ( $batch as $url ) {
			wp_remote_get(
				$url,
				array(
					'timeout'    => 5,
					'blocking'   => false, // Async
					'sslverify'  => false,
					'user-agent' => 'VNSPO-Preloader/1.1',
					'headers'    => array(
						'X-VNSPO-Preload' => '1', // Internal flag
					),
				)
			);
		}

		$this->log( 'Preloaded ' . count( $batch ) . ' URLs.' );
	}

	/**
	 * Extract URLs from Sitemap
	 */
	private function get_sitemap_urls( $url ) {
		$response = wp_remote_get( $url );
		if ( is_wp_error( $response ) ) {
			return array();
		}

		$body = wp_remote_retrieve_body( $response );

		// If index sitemap, recursive fetch (limit depth 1)
		$urls = array();

		if ( strpos( $body, '<sitemap>' ) !== false ) {
			// It's an index
			preg_match_all( '/<loc>(.*?)<\/loc>/', $body, $matches );
			if ( ! empty( $matches[1] ) ) {
				foreach ( $matches[1] as $sub_sitemap ) {
					// Recursively fetch sub sitemap (Only 1 level deep for safety)
					$sub_urls = $this->extract_urls_from_xml_url( $sub_sitemap );
					$urls     = array_merge( $urls, $sub_urls );
				}
			}
		} else {
			// Direct sitemap
			$urls = $this->extract_urls_from_xml( $body );
		}

		// Limit to 500 URLs total for memory safety
		return array_slice( $urls, 0, 500 );
	}

	private function extract_urls_from_xml_url( $url ) {
		$response = wp_remote_get( $url );
		if ( is_wp_error( $response ) ) {
			return array();
		}
		return $this->extract_urls_from_xml( wp_remote_retrieve_body( $response ) );
	}

	private function extract_urls_from_xml( $xml ) {
		preg_match_all( '/<loc>(.*?)<\/loc>/', $xml, $matches );
		return isset( $matches[1] ) ? $matches[1] : array();
	}
}
