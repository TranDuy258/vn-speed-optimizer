<?php

namespace VNSPO\Services\Security;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SecurityHeaders {

	public function __construct() {
		// 1. Info Disclosure Protection (Always Active)
		\add_action( 'init', array( $this, 'removeSensitiveHeaders' ) );

		// 2. Smart Security Headers (Toggleable)
		$options = \get_option( 'vnspo_options' );
		if ( ! empty( $options['smart_security_headers'] ) ) {
			\add_action( 'template_redirect', array( $this, 'setSecurityHeaders' ), 1 );
		}
	}

	public function removeSensitiveHeaders() {
		if ( headers_sent() ) {
			return;
		}

		// Remove WP Version and PHP Info
		header_remove( 'X-Powered-By' );
		header_remove( 'X-Pingback' );

		// Disable XML-RPC (Partial)
		\add_filter( 'xmlrpc_enabled', '__return_false' );
	}

	public function setSecurityHeaders() {
		if ( headers_sent() ) {
			return;
		}

		// HSTS (HTTP Strict Transport Security) - 1 Year
		if ( \is_ssl() ) {
			header( 'Strict-Transport-Security: max-age=31536000; includeSubDomains' );
		}

		// X-Content-Type-Options
		header( 'X-Content-Type-Options: nosniff' );

		// X-Frame-Options (Clickjacking Protection)
		header( 'X-Frame-Options: SAMEORIGIN' );

		// Referrer-Policy
		header( 'Referrer-Policy: strict-origin-when-cross-origin' );

		// X-XSS-Protection (Legacy browsers)
		header( 'X-XSS-Protection: 1; mode=block' );

		// Permissions Policy (Floc, Camera, Mic - Privacy)
		header( 'Permissions-Policy: camera=(), microphone=(), geolocation=(), interest-cohort=()' );
	}
}
