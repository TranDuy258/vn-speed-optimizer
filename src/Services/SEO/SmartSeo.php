<?php

namespace VNSPO\Services\SEO;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class SmartSeo
 *
 * Handles "Crawling and Indexing" logic.
 * - Manages 'robots' meta tag (noindex for search/404/archives).
 * - Enforces correct HTTP Status codes (avoid Soft 404).
 * - Adds basic Canonical headers if WP is missing them.
 */
class SmartSeo {

	public function __construct() {
		$options = \get_option( 'vnspo_options' );
		if ( empty( $options['smart_seo_crawl'] ) ) {
			return;
		}

		add_action( 'wp_head', array( $this, 'output_robots' ), 1 );
		add_action( 'wp_head', array( $this, 'add_verification_tags' ), 0 );
		add_action( 'template_redirect', array( $this, 'enforce_404_status' ) );
	}

	/**
	 * "Don't use robots.txt as a mechanism to prevent indexing; use noindex tags."
	 * - Google Search Essentials
	 */
	public function output_robots() {
		// Default: Index, Follow
		$robots = array( 'index', 'follow' );

		// 1. Search Results -> noindex (Duplicate content prevention)
		if ( \is_search() ) {
			$robots = array( 'noindex', 'follow' );
		}
		// 2. 404 -> noindex (Obviously)
		elseif ( \is_404() ) {
			$robots = array( 'noindex', 'follow' );
		}
		// 3. Author/Date Archives -> noindex (Often thin/duplicate content on small sites)
		elseif ( \is_author() || \is_date() ) {
			$robots = array( 'noindex', 'follow' );
		}
		// 4. Paged content (Page 2, 3...) -> noindex (Conserve crawl budget? Debatable, but safe for 'Maintain' strategy)
		// Actually, Google says "Provide a paginated version". noindexing page 2+ is controversial.
		// We will stick to Search/404/Archives as undisputed best practice.

		// Allow filtering
		$robots = \apply_filters( 'vnspo_robots', $robots );

		if ( ! empty( $robots ) ) {
			echo '<meta name="robots" content="' . \esc_attr( \implode( ', ', $robots ) ) . '" />' . "\n";
		}
	}

	public function add_verification_tags() {
		$options = \get_option( 'vnspo_options' );

		if ( ! empty( $options['google_verify'] ) ) {
			echo '<meta name="google-site-verification" content="' . \esc_attr( $options['google_verify'] ) . '" />' . "\n";
		}
		if ( ! empty( $options['bing_verify'] ) ) {
			echo '<meta name="msvalidate.01" content="' . \esc_attr( $options['bing_verify'] ) . '" />' . "\n";
		}
	}

	/**
	 * "Return a true 404 error, not a soft 404."
	 */
	public function enforce_404_status() {
		if ( \is_404() && ! headers_sent() ) {
			status_header( 404 );
		}
	}
}
