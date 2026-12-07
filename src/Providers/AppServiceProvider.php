<?php

namespace VNSPO\Providers;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use VNSPO\Core\ServiceProvider;

class AppServiceProvider extends ServiceProvider {

	public function register() {
		$this->app->singleton( 'config', function () {
			return array();
		} );
	}

	public function boot() {
		\add_action( 'init', function () {
			// Boot logic
		} );
	}
}
