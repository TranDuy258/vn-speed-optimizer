<?php

namespace VNSPO\Providers;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use VNSPO\Core\ServiceProvider;

/**
 * PageSpeedOptimizationProvider v1.2.1
 *
 * Wires up PHP-side PageSpeed optimization services.
 * All services are registered via class_exists() guard so missing
 * classes degrade gracefully without fatal errors.
 */
class PageSpeedOptimizationProvider extends ServiceProvider {

	public function register() {

		// Core PageSpeed services
		$this->try_singleton( 'html_cache_headers',   'VNSPO\\Services\\Edge\\HtmlCacheHeaders' );
		$this->try_singleton( 'litespeed_page_cache', 'VNSPO\\Services\\Edge\\LiteSpeedPageCache' );

		// Media
		$this->try_singleton( 'image_gateway',         'VNSPO\\Services\\Media\\ImageGateway' );
		$this->try_singleton( 'smart_images',          'VNSPO\\Services\\Media\\SmartImages' );
		$this->try_singleton( 'browser_detector',      'VNSPO\\Services\\Media\\BrowserDetector' );
		$this->try_singleton( 'image_dimensions_fixer','VNSPO\\Services\\Media\\ImageDimensionsFixer' );

		// Edge / asset services
		$this->try_singleton( 'font_optimizer',            'VNSPO\\Services\\Edge\\FontOptimizer' );
		$this->try_singleton( 'critical_css_inliner',      'VNSPO\\Services\\Edge\\CriticalCSSInliner' );
		$this->try_singleton( 'critical_css_generator',    'VNSPO\\Services\\Edge\\CriticalCSSGenerator' );
		$this->try_singleton( 'external_script_selfhoster','VNSPO\\Services\\Edge\\ExternalScriptSelfHoster' );
		$this->try_singleton( 'html_minifier',             'VNSPO\\Services\\Edge\\HtmlMinifier' );
		$this->try_singleton( 'preload_link_injector',     'VNSPO\\Services\\Edge\\PreloadLinkInjector' );
		$this->try_singleton( 'htaccess_cache_writer',     'VNSPO\\Services\\Edge\\HtaccessCacheWriter' );
		$this->try_singleton( 'lcp_detector',              'VNSPO\\Services\\Edge\\LCPDetector' );
		$this->try_singleton( 'instant_touch',             'VNSPO\\Services\\Edge\\InstantTouch' );

		// Optimization namespace
		$this->try_singleton( 'lcp_optimizer',             'VNSPO\\Services\\Optimization\\LCPOptimizer' );
		$this->try_singleton( 'inp_optimizer',             'VNSPO\\Services\\Optimization\\INPOptimizer' );
		$this->try_singleton( 'image_dim_fixer',           'VNSPO\\Services\\Optimization\\ImageDimensionFixer' );
		$this->try_singleton( 'render_blocker_optimizer',  'VNSPO\\Services\\Optimization\\RenderBlockerOptimizer' );
		$this->try_singleton( 'sw_cache',                  'VNSPO\\Services\\Optimization\\ServiceWorkerCache' );
		$this->try_singleton( 'http3_quic',                'VNSPO\\Services\\Optimization\\HTTP3QUIC' );
		$this->try_singleton( 'brotli_fallback',           'VNSPO\\Services\\Optimization\\BrotliFallback' );
		$this->try_singleton( 'predictive_prefetch',       'VNSPO\\Services\\Optimization\\PredictivePrefetch' );
		$this->try_singleton( 'resource_hints_audit',      'VNSPO\\Services\\Optimization\\ResourceHintsAudit' );
		$this->try_singleton( 'cdn_health_check',          'VNSPO\\Services\\Optimization\\CDNHealthCheck' );
		$this->try_singleton( 'svg_sprite',                'VNSPO\\Services\\Optimization\\SVGSpriteOptimizer' );
		$this->try_singleton( 'font_preload_enhancer',     'VNSPO\\Services\\Optimization\\FontPreloadEnhancer' );
		$this->try_singleton( 'critical_js_preloader',     'VNSPO\\Services\\Optimization\\CriticalJSPreloader' );
		$this->try_singleton( 'object_cache_manager',      'VNSPO\\Services\\Optimization\\ObjectCacheManager' );
		$this->try_singleton( 'webworker_optimizer',       'VNSPO\\Services\\Optimization\\WebWorkerOptimizer' );
		$this->try_singleton( 'font_subset_optimizer',     'VNSPO\\Services\\Optimization\\FontSubsetOptimizer' );
		$this->try_singleton( 'opcache_tuner',             'VNSPO\\Services\\Optimization\\OPCacheTuner' );
		$this->try_singleton( 'paint_contain_optimizer',   'VNSPO\\Services\\Optimization\\PaintContainOptimizer' );
		$this->try_singleton( 'speculation_optimizer',     'VNSPO\\Services\\Optimization\\SpeculationRulesOptimizer' );
		$this->try_singleton( 'edge_cache_optimizer',      'VNSPO\\Services\\Optimization\\EdgeCacheOptimizer' );
		$this->try_singleton( 'semantic_cache',            'VNSPO\\Services\\Optimization\\SemanticCacheLayer' );
		$this->try_singleton( 'bot_intel',                 'VNSPO\\Services\\Optimization\\BotIntelligence' );
		$this->try_singleton( 'privacy_edge',              'VNSPO\\Services\\Optimization\\PrivacyEdge' );
		$this->try_singleton( 'hero_image_optimizer',      'VNSPO\\Services\\Optimization\\HeroImageOptimizer' );
	}

	public function boot() {

		if ( defined( 'VNSPO_DISABLE_OPTIMIZATIONS' ) && VNSPO_DISABLE_OPTIMIZATIONS ) {
			return;
		}

		$options   = \get_option( 'vnspo_options', array() );
		$on        = static function ( $k ) use ( $options ) {
			return ! empty( $options[ $k ] );
		};
		$community_edge_enabled = \VNSPO\Services\Core\CommunitySettings::isEnabled( $options );

		$this->safe_boot( 'html_cache_headers',        $on( 'html_cache_headers' ) );
		$this->safe_boot( 'image_gateway',             $community_edge_enabled );
		$this->safe_boot( 'smart_images',              $on( 'smart_images' ) );
		$this->safe_boot( 'image_dimensions_fixer',    $on( 'image_dimensions_fixer' ) );
		$this->safe_boot( 'font_optimizer',            $on( 'smart_fonts' ) );
		$this->safe_boot( 'critical_css_inliner',      $on( 'critical_css' ) );
		$this->safe_boot( 'html_minifier',             $on( 'html_minifier' ) );
		$this->safe_boot( 'preload_link_injector',     $on( 'preload_link_injector' ) );
		$this->safe_boot( 'htaccess_cache_writer',     $on( 'htaccess_cache_writer' ) );
		$this->safe_boot( 'external_script_selfhoster',$on( 'external_script_selfhoster' ) );
		$this->safe_boot( 'lcp_detector',              $on( 'lcp_detector' ) );
		$this->safe_boot( 'sw_cache',                  $on( 'sw_enabled' ) );
		$this->safe_boot( 'http3_quic',                $on( 'http3_enabled' ) );
		$this->safe_boot( 'brotli_fallback',           $on( 'brotli_enabled' ) );
		$this->safe_boot( 'predictive_prefetch',       $on( 'predictive_prefetch_enabled' ) );
		$this->safe_boot( 'resource_hints_audit',      $on( 'resource_hints_audit_enabled' ) );
		$this->safe_boot( 'cdn_health_check',          $on( 'cdn_health_enabled' ) );
		$this->safe_boot( 'svg_sprite',                $on( 'svg_sprite_enabled' ) );
		$this->safe_boot( 'font_preload_enhancer',     $on( 'font_preload_enabled' ) );
		$this->safe_boot( 'critical_js_preloader',     $on( 'critical_js_preload_enabled' ) );
		$this->safe_boot( 'object_cache_manager',      $on( 'object_cache_manager_enabled' ) );
		$this->safe_boot( 'webworker_optimizer',       $on( 'webworker_enabled' ) );
		$this->safe_boot( 'font_subset_optimizer',     $on( 'font_subset_enabled' ) );
		$this->safe_boot( 'opcache_tuner',             $on( 'opcache_tuner_enabled' ) );
		$this->safe_boot( 'paint_contain_optimizer',   $on( 'paint_contain_enabled' ) );
		$this->safe_boot( 'speculation_optimizer',     $on( 'speculation_enabled' ) );
		$this->safe_boot( 'edge_cache_optimizer',      $on( 'edge_cache_enabled' ) );
		$this->safe_boot( 'semantic_cache',            $on( 'semantic_cache_enabled' ) );
		$this->safe_boot( 'bot_intel',                 $on( 'bot_intel_enabled' ) );
		$this->safe_boot( 'privacy_edge',              $on( 'privacy_edge_enabled' ) );
		$this->safe_boot( 'hero_image_optimizer',      $on( 'hero_image_enabled' ) );

		$this->litespeed_boot();
	}

	// ── Helpers ───────────────────────────────────────────────────────────────

	/**
	 * Register a lazy singleton closure without eager class_exists() autoloading during register().
	 */
	private function try_singleton( string $key, string $class ): void {
		$this->app->singleton( $key, function () use ( $class ) {
			return class_exists( $class ) ? new $class() : null;
		} );
	}

	/**
	 * Make and optionally boot a service, catching any Throwable.
	 */
	private function safe_boot( string $key, bool $enabled ): void {
		if ( ! $enabled || ! $this->app->bound( $key ) ) {
			return;
		}
		try {
			$svc = $this->app->make( $key );
			if ( $svc && method_exists( $svc, 'boot' ) ) {
				$svc->boot();
			}
		} catch ( \Throwable $e ) {
			if ( defined( 'WP_DEBUG' ) && WP_DEBUG && defined( 'WP_DEBUG_LOG' ) && WP_DEBUG_LOG ) {
				// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
				\error_log( "[VNSPO] {$key} boot FAIL: " . $e->getMessage() );
			}
		}
	}

	/**
	 * LiteSpeed page cache has special status-check logic.
	 */
	private function litespeed_boot(): void {
		if ( ! $this->app->bound( 'litespeed_page_cache' ) ) {
			return;
		}
		try {
			$lscache = $this->app->make( 'litespeed_page_cache' );
			if ( ! $lscache ) {
				return;
			}
			$status  = method_exists( $lscache, 'get_cache_status' )
				? $lscache->get_cache_status()
				: 'unknown';
			if ( $status === 'disabled' ) {
				\set_transient( 'vnspo_litespeed_disabled_notice', 1, HOUR_IN_SECONDS );
			} elseif ( in_array( $status, array( 'not_installed', 'unknown' ), true ) ) {
				$lscache->boot();
			}
		} catch ( \Throwable $e ) {
			if ( defined( 'WP_DEBUG' ) && WP_DEBUG && defined( 'WP_DEBUG_LOG' ) && WP_DEBUG_LOG ) {
				// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
				\error_log( '[VNSPO] LiteSpeedPageCache boot FAIL: ' . $e->getMessage() );
			}
		}
	}
}
