<?php

namespace VNSPO\Services\Security;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Firewall {


	private $limit  = 300; // Requests per minute (Global)
	private $window = 60; // Seconds

	public function __construct() {
		// Global Rate Limit (Frontend + API)
		\add_action( 'init', array( $this, 'checkGlobalRateLimit' ) );
	}

	public function checkGlobalRateLimit() {
		if ( \is_admin() || \is_user_logged_in() ) {
			return;
		}

		$ip = $this->getIP();
		// Anonymize IP to respect privacy but keep uniqueness
		$hash = md5( $ip . \wp_salt( 'auth' ) );
		$key  = 'vnspo_rl_' . $hash;

		$requests = (int) \get_transient( $key );

		if ( $requests > $this->limit ) {
			$this->blockRequest();
		}

		// Increment (Atomic-ish)
		if ( $requests === 0 ) {
			\set_transient( $key, 1, $this->window );
		} else {
			// Check if we can use increment or just update
			// WP Transients don't support atomic increment easily without DB calls,
			// but for global DoS protection, loose consistency is acceptable vs perf.
			// For stricter logic, we'd use the DB atomic method from BaseService.
			// adhering to "Performance First" mantra.
			\set_transient( $key, $requests + 1, $this->window );
		}
	}

	private function blockRequest() {
		status_header( 429 );
		header( 'Retry-After: 60' );
		die( '<h1>429 Too Many Requests</h1><p>You have exceeded the rate limit. Please try again later.</p>' );
	}

	private function getIP() {
		if ( ! empty( $_SERVER['HTTP_CLIENT_IP'] ) ) {
			return \sanitize_text_field( \wp_unslash( $_SERVER['HTTP_CLIENT_IP'] ) );
		} elseif ( ! empty( $_SERVER['HTTP_X_FORWARDED_FOR'] ) ) {
			$forwarded = explode( ',', \sanitize_text_field( \wp_unslash( $_SERVER['HTTP_X_FORWARDED_FOR'] ) ) );
			return trim( $forwarded[0] );
		}

		return isset( $_SERVER['REMOTE_ADDR'] ) ? \sanitize_text_field( \wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '127.0.0.1';
	}
}
