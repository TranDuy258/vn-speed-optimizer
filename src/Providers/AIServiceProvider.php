<?php

namespace VNSPO\Providers;

use VNSPO\Core\ServiceProvider;
use VNSPO\Services\SEO\AeoFrontend;

defined( 'ABSPATH' ) || exit;

class AIServiceProvider extends ServiceProvider {

	public function register() {
		$this->app->singleton( 'aeo.frontend', function () {
			$aeo = new AeoFrontend();
			$aeo->init();
			return $aeo;
		} );
	}

	public function boot() {
		self::ensureDefaultAiFlags();

		// AEO Frontend (answer engine markup).
		$this->app->make( 'aeo.frontend' );
	}

	public static function ensureDefaultAiFlags(): void {
		if ( null === \get_option( 'vnspo_smart_eyes_enabled', null ) ) {
			\update_option( 'vnspo_smart_eyes_enabled', 0, false );
		}

		if ( null === \get_option( 'vnspo_neural_core_enabled', null ) ) {
			\update_option( 'vnspo_neural_core_enabled', 0, false );
		}
	}
}
