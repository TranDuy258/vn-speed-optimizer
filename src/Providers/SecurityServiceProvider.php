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

		$this->app->make( 'security.threat_shield' );
	}
}
