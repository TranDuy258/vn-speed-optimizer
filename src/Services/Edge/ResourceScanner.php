<?php

namespace VNSPO\Services\Edge;

defined( 'ABSPATH' ) || exit;

/**
 * Resource Scanner
 *
 * Scans homepage and extracts external domains for auto-preconnect
 * Inspired by WP Rocket's automatic optimization detection
 *
 * @package VNSPO\\Services\\Edge
 * @since 1.2.0
 */
class ResourceScanner {


	/**
	 * Scan external domains from homepage
	 *
	 * @return array Array of unique external domains
	 */
	public function scan_external_domains() {
		$html = $this->fetch_homepage();

		if ( empty( $html ) ) {
			return array();
		}

		$domains = array();
		$home_host = strtolower( (string) wp_parse_url( home_url( '/' ), PHP_URL_HOST ) );

		// Extract CSS links
		preg_match_all( '/<link[^>]+href=["\'](https?:\/\/[^"\']+)["\']/', $html, $css_matches );

		// Extract JS scripts
		preg_match_all( '/<script[^>]+src=["\'](https?:\/\/[^"\']+)["\']/', $html, $js_matches );

		// Extract inline @import in <style>
		preg_match_all( '/@import\s+url\(["\']?(https?:\/\/[^\)]+)["\']?\)/', $html, $import_matches );

		// Extract preconnect hints (already exist)
		preg_match_all( '/<link[^>]+rel=["\']preconnect["\'][^>]+href=["\'](https?:\/\/[^"\']+)["\']/', $html, $preconnect_matches );

		// Merge all URLs
		$all_urls = array_merge(
			$css_matches[1] ?? array(),
			$js_matches[1] ?? array(),
			$import_matches[1] ?? array(),
			$preconnect_matches[1] ?? array()
		);

		// Extract unique domains
		foreach ( $all_urls as $url ) {
			$parsed = wp_parse_url( $url );
			if ( ! is_array( $parsed ) ) {
				continue;
			}

			$host   = strtolower( (string) ( $parsed['host'] ?? '' ) );
			$scheme = strtolower( (string) ( $parsed['scheme'] ?? '' ) );

			if ( '' === $host || ! in_array( $scheme, array( 'http', 'https' ), true ) || $host === $home_host ) {
				continue;
			}

			$scheme_host = esc_url_raw( $scheme . '://' . $host );
			if ( '' === $scheme_host ) {
				continue;
			}

			// Check if this is a font domain (needs crossorigin).
			$is_font = $this->is_font_domain( $host );

			$domains[ $scheme_host ] = $is_font;
		}

		return $domains;
	}

	/**
	 * Fetch homepage HTML
	 *
	 * @return string HTML content
	 */
	private function fetch_homepage() {
		$home_url = home_url( '/' );

		$response = wp_remote_get(
			$home_url,
			array(
				'timeout' => 30,
				'headers' => array(
					'User-Agent' => 'VN-Speed-Optimizer/1.2 ResourceScanner',
				),
			)
		);

		if ( is_wp_error( $response ) ) {
			return '';
		}

		return wp_remote_retrieve_body( $response );
	}

	/**
	 * Check if domain is a font provider (needs crossorigin)
	 *
	 * @param string $host Domain hostname
	 * @return bool
	 */
	private function is_font_domain( $host ) {
		$font_domains = array(
			'fonts.googleapis.com',
			'fonts.gstatic.com',
			'use.typekit.net',
			// phpcs:ignore PluginCheck.CodeAnalysis.Offloading.OffloadedContent -- URL pattern used for localizing/preconnect/blocking, not offloading.
			'use.fontawesome.com',
			'fonts.bunny.net',
			'fonts.adobe.com',
		);

		foreach ( $font_domains as $font_domain ) {
			if ( strpos( $host, $font_domain ) !== false ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Format domains for admin display
	 *
	 * @param array $domains Domains array with crossorigin flags
	 * @return string  Formatted textarea content
	 */
	public function format_for_textarea( $domains ) {
		$lines = array();

		foreach ( $domains as $domain => $needs_crossorigin ) {
			if ( $needs_crossorigin ) {
				$lines[] = $domain . '|crossorigin';
			} else {
				$lines[] = $domain;
			}
		}

		return implode( "\n", $lines );
	}

	/**
	 * Auto-populate preconnect URLs
	 *
	 * Used by admin panel "Scan Now" button
	 *
	 * @return bool Success status
	 */
	public function auto_populate_preconnect() {
		$domains = $this->scan_external_domains();

		if ( empty( $domains ) ) {
			return false;
		}

		$formatted = $this->format_for_textarea( $domains );

		// Save to options
		$options                    = get_option( 'vnspo_options', array() );
		$options['preconnect_urls'] = $formatted;
		update_option( 'vnspo_options', $options );

		return true;
	}
}
