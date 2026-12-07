<?php

namespace VNSPO\Services\System\Security;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SecurityEnhancer {


	protected $options;

	public function __construct() {
		$this->options = \get_option( 'vnspo_options' );

		if ( ! empty( $this->options['security_hide_version'] ) ) {
			\add_filter( 'the_generator', '__return_empty_string' );
		}

		if ( ! empty( $this->options['security_disable_xmlrpc'] ) ) {
			\add_filter( 'xmlrpc_enabled', '__return_false' );
			\add_filter( 'wp_headers', array( $this, 'remove_x_pingback' ) );
		}

		if ( ! empty( $this->options['security_headers'] ) ) {
			\add_action( 'send_headers', array( $this, 'add_security_headers' ) );
		}
	}

	public function remove_x_pingback( $headers ) {
		unset( $headers['X-Pingback'] );
		return $headers;
	}

	public function add_security_headers() {
		if ( ! headers_sent() ) {
			header( 'X-Content-Type-Options: nosniff' );
			header( 'X-Frame-Options: SAMEORIGIN' );
			header( 'Referrer-Policy: strict-origin-when-cross-origin' );
			// header( 'X-XSS-Protection: 1; mode=block' ); // Deprecated in modern browsers but still used by some
		}
	}
}
