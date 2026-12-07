<?php

namespace VNSPO\Services\System\Security;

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

		// HSTS (HTTP Strict Transport Security) - 1 Year + preload (P2 #21).
		if ( \is_ssl() ) {
			header( 'Strict-Transport-Security: max-age=31536000; includeSubDomains; preload' );
		}

		header( 'X-Content-Type-Options: nosniff' );
		header( 'X-Frame-Options: SAMEORIGIN' );
		header( 'Referrer-Policy: strict-origin-when-cross-origin' );
		header( 'X-XSS-Protection: 1; mode=block' );
		header( 'Permissions-Policy: camera=(), microphone=(), geolocation=(), interest-cohort=()' );
		header( 'Cross-Origin-Opener-Policy: same-origin' );

		// CSP — Report-Only by default so admins can tune before enforcing.
		// frame-src includes Google Maps, YouTube, Facebook, Stripe, reCAPTCHA.
		$csp = \apply_filters(
			'vnspo_content_security_policy',
			"default-src 'self'; " .
			"img-src 'self' data: blob: https:; " .
			"script-src 'self' 'unsafe-inline' 'unsafe-eval'" .
				" https://www.googletagmanager.com https://www.google-analytics.com" .
				" https://connect.facebook.net https://static.cloudflareinsights.com" .
				" https://js.stripe.com https://accounts.google.com; " .
			"style-src 'self' 'unsafe-inline' https://fonts.googleapis.com; " .
			"font-src 'self' data: https://fonts.gstatic.com; " .
			"connect-src 'self' https: wss:; " .
			"frame-src 'self'" .
				" https://maps.google.com https://www.google.com" .
				" https://www.youtube.com https://youtube.com https://www.youtube-nocookie.com" .
				" https://www.facebook.com https://facebook.com" .
				" https://js.stripe.com https://accounts.google.com" .
				" https://www.recaptcha.net; " .
			"media-src 'self' blob: https:; " .
			"worker-src 'self' blob:; " .
			"frame-ancestors 'self'; " .
			"form-action 'self'; " .
			"base-uri 'self';"
		);
		$enforce = (bool) \apply_filters( 'vnspo_content_security_policy_enforce', false );
		header( ( $enforce ? 'Content-Security-Policy' : 'Content-Security-Policy-Report-Only' ) . ': ' . $csp );
	}
}
