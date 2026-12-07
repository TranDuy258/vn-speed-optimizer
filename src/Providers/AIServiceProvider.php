<?php

namespace VNSPO\Providers;

use VNSPO\Core\ServiceProvider;
use VNSPO\Services\AI\SmartEyes;
use VNSPO\Services\AI\NeuralCore;
use VNSPO\Services\SEO\AeoFrontend;

defined( 'ABSPATH' ) || exit;

class AIServiceProvider extends ServiceProvider {

	public function register() {

		if ( class_exists( SmartEyes::class ) ) {
			$this->app->singleton( 'smart.eyes', function () {
				return new SmartEyes();
			} );
		}

		if ( class_exists( NeuralCore::class ) ) {
			$this->app->singleton( 'neural.core', function () {
				return new NeuralCore();
			} );
		}

		$this->app->singleton( 'aeo.frontend', function () {
			$aeo = new AeoFrontend();
			$aeo->init();
			return $aeo;
		} );
	}

	public function boot() {

		// Keep review/rollback and opt-in admin integrations available independently
		// from whether background AI optimization is enabled on this site.
		(new \VNSPO\Services\AI\ReviewQueue())->boot();
		(new \VNSPO\Services\Admin\SearchConsoleController())->boot();

		self::ensureDefaultAiFlags();
		$opts = \get_option( 'vnspo_options', array() );

		// Smart Eyes / Visual AI can be stored either as standalone flags or dashboard aliases.
		$smart_eyes_enabled = (bool) \get_option( 'vnspo_smart_eyes_enabled' )
			|| ! empty( $opts['vnspo_smart_eyes_enabled'] )
			|| ! empty( $opts['smart_eyes'] )
			|| ! empty( $opts['smart_eyes_enabled'] )
			|| ! empty( $opts['visual_ai'] )
			|| ! empty( $opts['visual_ai_enabled'] );

		if ( $smart_eyes_enabled && class_exists( SmartEyes::class ) ) {
			$this->app->make( 'smart.eyes' );
		}

		// Neural Core can be toggled by legacy standalone option or dashboard aliases.
		$neural_core_enabled = (bool) \get_option( 'vnspo_neural_core_enabled' )
			|| ! empty( $opts['vnspo_neural_core_enabled'] )
			|| ! empty( $opts['neural_core'] )
			|| ! empty( $opts['neural_core_enabled'] );

		if ( $neural_core_enabled && class_exists( NeuralCore::class ) ) {
			$this->app->make( 'neural.core' );
		}

		// AI AutoPilot (v2.0) - reads 'ai_autopilot_enabled' (fixed from 'enable_autopilot').
		if ( ! empty( $opts['ai_autopilot_enabled'] ) ) {
			if ( class_exists( \VNSPO\Services\AI\AIAutoPilot::class ) ) {
				$autopilot = new \VNSPO\Services\AI\AIAutoPilot();
				$autopilot->boot();
			}
		}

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
