<?php

namespace VNSPO\Providers;

defined( 'ABSPATH' ) || exit;

use VNSPO\Core\ServiceProvider;
use VNSPO\Services\Optimization\Network\BrowserCache;
use VNSPO\Services\PageCache;
use VNSPO\Services\Optimization\Assets\AssetOptimizer;
use VNSPO\Services\Media\SmartImages;
use VNSPO\Services\ConfigService;
use VNSPO\Services\Media\ImageOptimizer;

class OptimizationServiceProvider extends ServiceProvider {



	public function register() {
		// Bind Core Services
		$this->app->singleton(
			'config',
			function () {
				return new ConfigService( new \VNSPO\Services\AutoPilotService() );
			}
		);

		$this->app->singleton(
			'browser.cache',
			function () {
				return new BrowserCache();
			}
		);

		$this->app->singleton(
			'page.cache',
			function () {
				return new PageCache();
			}
		);

		$this->app->singleton(
			'asset.optimizer',
			function ( $app ) {
				return new AssetOptimizer( $app->make( 'config' ) );
			}
		);

		$this->app->singleton(
			'smart.images',
			function () {
				return new SmartImages();
			}
		);

		$this->app->singleton(
			'image.optimizer',
			function ( $app ) {
				return new ImageOptimizer( $app->make( 'config' ) );
			}
		);

		// Tier 3 Services
		$this->app->singleton(
			\VNSPO\Services\Optimization\Rendering\NativeLazyRender::class,
			function () {
				return new \VNSPO\Services\Optimization\Rendering\NativeLazyRender();
			}
		);

		$this->app->singleton(
			\VNSPO\Services\Optimization\Assets\InteractionDelay::class,
			function () {
				return new \VNSPO\Services\Optimization\Assets\InteractionDelay();
			}
		);
	}

	public function boot() {
		// Init services that need to hook immediately
		$config = $this->app->make( 'config' );

		if ( $config->isEnabled( 'enable_browser_cache' ) ) {
			$this->app->make( 'browser.cache' );
		}

		if ( $config->isEnabled( 'enable_page_cache' ) ) {
			$this->app->make( 'page.cache' );
		}

		// Asset Optimizer (Resource Heavy)
		if ( $config->isEnabled( 'enable_asset_minify' ) || $config->isEnabled( 'enable_defer_js' ) || $config->isEnabled( 'preload_lcp' ) ) {
			$this->app->make( 'asset.optimizer' );
		}

		if ( $config->isEnabled( 'enable_smart_images' ) ) {
			$this->app->make( 'smart.images' );
		}

		if ( $config->isEnabled( 'enable_auto_resize' ) ) {
			$this->app->make( 'image.optimizer' );
		}

		// Real-Time Image Tracker (Frontend, Admins Only)
		add_action(
			'wp_enqueue_scripts',
			function () {
				if ( current_user_can( 'manage_options' ) ) {
					wp_enqueue_script(
						'vnspo-admin-tracker',
						VNSPO_PLUGIN_URL . 'assets/js/admin-tracker.js',
						array( 'jquery' ),
						VNSPO_VERSION,
						true
					);
					wp_localize_script(
						'vnspo-admin-tracker',
						'vnspo_tracker',
						array(
							'ajaxurl' => admin_url( 'admin-ajax.php' ),
							'nonce'   => wp_create_nonce( 'vnspo_tracker' ),
						)
					);
				}
			}
		);

		// Boot Tier 3 Performance Services
		if ( $config->isEnabled( 'enable_lazy_render' ) ) {
			$this->app->make( \VNSPO\Services\Optimization\Rendering\NativeLazyRender::class );
		}

		if ( $config->isEnabled( 'enable_interaction_delay' ) ) {
			$this->app->make( \VNSPO\Services\Optimization\Assets\InteractionDelay::class );
		}

		if ( $config->isEnabled( 'enable_local_analytics' ) ) {
			// AssetLocalizer might need to be made/booted
			// Assuming it hooks itself in constructor like others
			new \VNSPO\Services\Optimization\Assets\AssetLocalizer();
		}

		// Font Display Swap (PRO)
		if ( $config->isEnabled( 'font_display_swap' ) ) {
			new \VNSPO\Services\Optimization\Assets\FontDisplaySwap();
		}

		// Preconnect Hints (PRO)
		if ( $config->isEnabled( 'preconnect_hints' ) ) {
			new \VNSPO\Services\Optimization\Tweaks\PreconnectHints();
		}

		// Instant Touch (New)
		if ( $config->isEnabled( 'instant_touch' ) ) {
			new \VNSPO\Services\Optimization\Tweaks\InstantTouch();
		}

		// HTML Minification (New)
		if ( $config->isEnabled( 'enable_html_minify' ) ) {
			new \VNSPO\Services\Optimization\Rendering\HTMLMinifier();
		}
	}
}
