<?php

namespace VNSPO\Providers;

use VNSPO\Core\ServiceProvider;
use VNSPO\Services\System\SecurityHeadersService;
use VNSPO\Services\Security\CommunityThreatShield;

defined( 'ABSPATH' ) || exit;

class SecurityServiceProvider extends ServiceProvider {

	public function register() {
		$this->app->singleton( 'security.threat_shield', function () {
			return new CommunityThreatShield();
		} );
	}

	public function boot() {
		$securityHeaders = new SecurityHeadersService();
		$securityHeaders->boot();

		$options = \get_option( 'vnspo_options', array() );
		if ( \is_array( $options ) && ! empty( $options['disable_xmlrpc'] ) ) {
			\add_filter( 'xmlrpc_enabled', '__return_false' );
			\add_filter( 'xmlrpc_methods', '__return_empty_array' );
			\add_filter( 'wp_headers', static function ( $headers ) {
				if ( \is_array( $headers ) && isset( $headers['X-Pingback'] ) ) {
					unset( $headers['X-Pingback'] );
				}
				return $headers;
			} );
			\add_action( 'init', static function () {
				if ( \defined( 'XMLRPC_REQUEST' ) && XMLRPC_REQUEST ) {
					\status_header( 403 );
					exit( 'XML-RPC is disabled.' );
				}
			}, 0 );
		}

		$this->app->make( 'security.threat_shield' );
	}
}
