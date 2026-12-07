<?php

namespace VNSPO\Providers;

use VNSPO\Core\ServiceProvider;
use VNSPO\Services\Core\ConfigService;
use VNSPO\Services\Media\SmartImages;
use VNSPO\Services\Media\WebPConverterService;
use VNSPO\Services\PageCache;
use VNSPO\Services\Optimization\Network\BrowserCache;
use VNSPO\Services\Optimization\Assets\AssetOptimizer;
use VNSPO\Services\Media\ImageOptimizer;
use VNSPO\Services\Ecommerce\WooCommerceBridge;
use VNSPO\Services\Analytics\PerformanceMonitor;

defined( 'ABSPATH' ) || exit;

class OptimizationServiceProvider extends ServiceProvider {

	// =========================================================================
	// REGISTER
	// =========================================================================

	public function register() {

		// Core services
		$this->app->singleton( 'config', function () {
			return new ConfigService( new \VNSPO\Services\Core\AutoPilotService() );
		} );

		$this->app->singleton( 'browser.cache', function () {
			return new BrowserCache();
		} );

		$this->app->singleton( 'page.cache', function () {
			return new PageCache();
		} );

		$this->app->singleton( 'asset.optimizer', function ( $app ) {
			return new AssetOptimizer( $app->make( 'config' ) );
		} );

		$this->app->singleton( 'smart.images', function () {
			return new SmartImages();
		} );

		$this->app->singleton( 'image.optimizer', function ( $app ) {
			return new ImageOptimizer( $app->make( 'config' ) );
		} );

		// Rendering services
		$this->app->singleton( \VNSPO\Services\Optimization\Rendering\NativeLazyRender::class, function () {
			return new \VNSPO\Services\Optimization\Rendering\NativeLazyRender();
		} );

		$this->app->singleton( \VNSPO\Services\Optimization\Assets\InteractionDelay::class, function () {
			return new \VNSPO\Services\Optimization\Assets\InteractionDelay();
		} );

		$this->app->singleton( \VNSPO\Services\Optimization\Rendering\CriticalCSS::class, function () {
			return new \VNSPO\Services\Optimization\Rendering\CriticalCSS();
		} );

		$this->app->singleton( \VNSPO\Services\Optimization\Rendering\NoJSFallback::class, function () {
			return new \VNSPO\Services\Optimization\Rendering\NoJSFallback();
		} );

		// Asset services
		$this->app->singleton( \VNSPO\Services\Optimization\Assets\AssetLocalizer::class, function () {
			return new \VNSPO\Services\Optimization\Assets\AssetLocalizer();
		} );

		$this->app->singleton( \VNSPO\Services\Optimization\Assets\SmartFonts::class, function () {
			return new \VNSPO\Services\Optimization\Assets\SmartFonts();
		} );

		$this->app->singleton( \VNSPO\Services\Optimization\Assets\FontDisplaySwap::class, function () {
			return new \VNSPO\Services\Optimization\Assets\FontDisplaySwap();
		} );

		$this->app->singleton( \VNSPO\Services\Optimization\Assets\SmartFontLoader::class, function () {
			return new \VNSPO\Services\Optimization\Assets\SmartFontLoader();
		} );

		$this->app->singleton( \VNSPO\Services\Optimization\Assets\AssetManager::class, function () {
			return new \VNSPO\Services\Optimization\Assets\AssetManager();
		} );

		$this->app->singleton( \VNSPO\Services\Optimization\Assets\SmartAssetManager::class, function () {
			return new \VNSPO\Services\Optimization\Assets\SmartAssetManager();
		} );

		$this->app->singleton( \VNSPO\Services\Optimization\Assets\AssetPreloader::class, function () {
			return new \VNSPO\Services\Optimization\Assets\AssetPreloader();
		} );

		$this->app->singleton( \VNSPO\Services\Optimization\Assets\DelayJsConfig::class, function () {
			return new \VNSPO\Services\Optimization\Assets\DelayJsConfig();
		} );

		$this->app->singleton( \VNSPO\Services\Optimization\Assets\LocalAnalytics::class, function () {
			return new \VNSPO\Services\Optimization\Assets\LocalAnalytics();
		} );

		$this->app->singleton( \VNSPO\Services\Optimization\Assets\ScriptManager::class, function () {
			return new \VNSPO\Services\Optimization\Assets\ScriptManager();
		} );

		// Network services
		$this->app->singleton( \VNSPO\Services\Optimization\Network\PreconnectHints::class, function () {
			return new \VNSPO\Services\Optimization\Network\PreconnectHints();
		} );

		$this->app->singleton( \VNSPO\Services\Optimization\Network\DNSPrefetch::class, function () {
			return new \VNSPO\Services\Optimization\Network\DNSPrefetch();
		} );

		$this->app->singleton( \VNSPO\Services\Optimization\Network\CachePreloader::class, function () {
			return new \VNSPO\Services\Optimization\Network\CachePreloader();
		} );

		$this->app->singleton( \VNSPO\Services\Optimization\Network\SpeculationRules::class, function () {
			return new \VNSPO\Services\Optimization\Network\SpeculationRules();
		} );

		// Tier 1 upgrades
		$this->app->singleton( \VNSPO\Services\Optimization\Assets\AsyncCSS::class, function () {
			return new \VNSPO\Services\Optimization\Assets\AsyncCSS();
		} );

		$this->app->singleton( \VNSPO\Services\Optimization\Assets\EnhancedLazyLoad::class, function () {
			return new \VNSPO\Services\Optimization\Assets\EnhancedLazyLoad();
		} );

		$this->app->singleton( \VNSPO\Services\Media\YouTubeLazyLoad::class, function () {
			return new \VNSPO\Services\Media\YouTubeLazyLoad();
		} );

		$this->app->singleton( \VNSPO\Services\Media\LQIPPlaceholder::class, function () {
			return new \VNSPO\Services\Media\LQIPPlaceholder();
		} );

		$this->app->singleton( \VNSPO\Services\Media\ImageDimensionsFixer::class, function () {
			return new \VNSPO\Services\Media\ImageDimensionsFixer();
		} );

		// Tweaks
		$this->app->singleton( \VNSPO\Services\Optimization\Tweaks\InstantTouch::class, function () {
			return new \VNSPO\Services\Optimization\Tweaks\InstantTouch();
		} );

		$this->app->singleton( \VNSPO\Services\Optimization\Tweaks\AccessibilityFixer::class, function () {
			return new \VNSPO\Services\Optimization\Tweaks\AccessibilityFixer();
		} );

		$this->app->singleton( \VNSPO\Services\Optimization\Tweaks\BloatControl::class, function () {
			return new \VNSPO\Services\Optimization\Tweaks\BloatControl();
		} );

		$this->app->singleton( \VNSPO\Services\Optimization\Tweaks\QueryStringRemoval::class, function () {
			return new \VNSPO\Services\Optimization\Tweaks\QueryStringRemoval();
		} );

		$this->app->singleton( \VNSPO\Services\Optimization\Tweaks\DisableEmojiDNS::class, function () {
			return new \VNSPO\Services\Optimization\Tweaks\DisableEmojiDNS();
		} );

		// Tier 2: Preload Queue
		$this->app->singleton( \VNSPO\Services\Optimization\Preload\PreloadQueue::class, function () {
			return new \VNSPO\Services\Optimization\Preload\PreloadQueue();
		} );

		// Tier 2: WebP + Responsive Image
		$this->app->singleton( \VNSPO\Services\Media\WebPOptimizer::class, function () {
			return new \VNSPO\Services\Media\WebPOptimizer();
		} );

		$this->app->singleton( \VNSPO\Services\Media\ResponsiveImageCompressor::class, function () {
			return new \VNSPO\Services\Media\ResponsiveImageCompressor();
		} );

		// Tier 3: Asset Combiner + Local CDN + Organizer + Smart Prefetch
		$this->app->singleton( \VNSPO\Services\Optimization\Assets\AssetCombiner::class, function () {
			return new \VNSPO\Services\Optimization\Assets\AssetCombiner();
		} );

		$this->app->singleton( \VNSPO\Services\Optimization\Assets\LocalCDN::class, function () {
			return new \VNSPO\Services\Optimization\Assets\LocalCDN();
		} );

		$this->app->singleton( \VNSPO\Services\Optimization\Assets\AssetOrganizer::class, function () {
			return new \VNSPO\Services\Optimization\Assets\AssetOrganizer();
		} );

		$this->app->singleton( \VNSPO\Services\Optimization\Network\SmartPrefetch::class, function () {
			return new \VNSPO\Services\Optimization\Network\SmartPrefetch();
		} );

		$this->app->singleton( \VNSPO\Services\Optimization\Network\DNSPrefetchEnhancer::class, function () {
			return new \VNSPO\Services\Optimization\Network\DNSPrefetchEnhancer();
		} );

		// Tier 4: Cloudflare + E-commerce + Analytics
		if ( class_exists( \VNSPO\Services\Cloud\CloudflareService::class ) ) {
			$this->app->singleton( \VNSPO\Services\Cloud\CloudflareService::class, function () {
				return new \VNSPO\Services\Cloud\CloudflareService();
			} );
			if ( interface_exists( \VNSPO\Contracts\Services\CloudflareClientInterface::class ) ) {
				$this->app->alias( \VNSPO\Services\Cloud\CloudflareService::class, \VNSPO\Contracts\Services\CloudflareClientInterface::class );
			}
			$this->app->alias( \VNSPO\Services\Cloud\CloudflareService::class, \VNSPO\Services\Integration\CloudflareIntegration::class );
			$this->app->alias( \VNSPO\Services\Cloud\CloudflareService::class, \VNSPO\Services\Cloud\CloudflareIntegration::class );
		}

		$this->app->singleton( \VNSPO\Services\Ecommerce\WooCommerceBridge::class, function () {
			return \VNSPO\Services\Ecommerce\WooCommerceBridge::getInstance();
		} );

		$this->app->singleton( \VNSPO\Services\Analytics\PerformanceMonitor::class, function () {
			return \VNSPO\Services\Analytics\PerformanceMonitor::getInstance();
		} );

		$this->app->singleton( \VNSPO\Services\Optimization\Rendering\HTMLMinifier::class, function () {
			return new \VNSPO\Services\Optimization\Rendering\HTMLMinifier();
		} );

		// Phase 1: Core Web Vitals
		$this->app->singleton( \VNSPO\Services\Optimization\LCPOptimizer::class, function () {
			return new \VNSPO\Services\Optimization\LCPOptimizer();
		} );

		$this->app->singleton( \VNSPO\Services\Optimization\INPOptimizer::class, function () {
			return new \VNSPO\Services\Optimization\INPOptimizer();
		} );

		$this->app->singleton( \VNSPO\Services\Optimization\RenderBlockerOptimizer::class, function () {
			return new \VNSPO\Services\Optimization\RenderBlockerOptimizer();
		} );

		// Phase 2: CLS, FCP, TBT
		$this->app->singleton( \VNSPO\Services\Optimization\CLSOptimizer::class, function () {
			return new \VNSPO\Services\Optimization\CLSOptimizer();
		} );

		$this->app->singleton( \VNSPO\Services\Optimization\FCPOptimizer::class, function () {
			return new \VNSPO\Services\Optimization\FCPOptimizer();
		} );

		$this->app->singleton( \VNSPO\Services\Optimization\TBTOptimizer::class, function () {
			return new \VNSPO\Services\Optimization\TBTOptimizer();
		} );

		// Phase 3: Edge Caching + AI AutoPilot
		$this->app->singleton( \VNSPO\Services\Integration\EdgeCachingIntegration::class, function () {
			return new \VNSPO\Services\Integration\EdgeCachingIntegration();
		} );

		$this->app->singleton( \VNSPO\Services\AI\AIAutoPilot::class, function () {
			return new \VNSPO\Services\AI\AIAutoPilot();
		} );
	}

	// =========================================================================
	// BOOT
	// =========================================================================

	public function boot() {

		$config = $this->app->make( 'config' );

		// Network layer
		if ( $config->isEnabled( 'enable_browser_cache' ) ) {
			$this->app->make( 'browser.cache' );
		}

		if ( $config->isEnabled( 'enable_page_cache' ) ) {
			$this->app->make( 'page.cache' );
		}

		// Asset optimisation
		if ( $config->isEnabled( 'enable_asset_minify' )
			|| $config->isEnabled( 'enable_defer_js' )
			|| $config->isEnabled( 'preload_lcp' )
		) {
			$this->app->make( 'asset.optimizer' );
		}

		if ( $config->isEnabled( 'enable_smart_images' ) ) {
			$this->app->make( 'smart.images' );
		}

		if ( $config->isEnabled( 'enable_auto_resize' ) ) {
			$this->app->make( 'image.optimizer' );
		}

		// WebP/AVIF converter
		$webpService = new WebPConverterService();
		$webpService->boot();

		// Rendering tier
		if ( $config->isEnabled( 'enable_lazy_render' ) ) {
			$this->app->make( \VNSPO\Services\Optimization\Rendering\NativeLazyRender::class );
		}

		if ( $config->isEnabled( 'critical_css' ) ) {
			$this->app->make( \VNSPO\Services\Optimization\Rendering\CriticalCSS::class );
		}

		$this->app->make( \VNSPO\Services\Optimization\Rendering\NoJSFallback::class );

		// Asset tier
		if ( $config->isEnabled( 'local_analytics' ) || $config->isEnabled( 'enable_local_analytics' ) || ( defined( 'DOING_CRON' ) && DOING_CRON ) ) {
			$this->app->make( \VNSPO\Services\Optimization\Assets\LocalAnalytics::class );
		}

		if ( $config->isEnabled( 'enable_local_analytics' ) ) {
			$this->app->make( \VNSPO\Services\Optimization\Assets\AssetLocalizer::class );
		}

		if ( $config->isEnabled( 'font_display_swap' ) ) {
			$this->app->make( \VNSPO\Services\Optimization\Assets\FontDisplaySwap::class );
		}

		if ( $config->isEnabled( 'smart_fonts' ) ) {
			$this->app->make( \VNSPO\Services\Optimization\Assets\SmartFonts::class );
		}

		if ( $config->isEnabled( 'smart_font_loader' ) ) {
			$this->app->make( \VNSPO\Services\Optimization\Assets\SmartFontLoader::class );
		}

		if ( $config->isEnabled( 'smart_asset_manager' ) ) {
			$this->app->make( \VNSPO\Services\Optimization\Assets\SmartAssetManager::class );
		}

		// Script Manager (Visual per-URL Bloat Control)
		$this->app->make( \VNSPO\Services\Optimization\Assets\ScriptManager::class );

		if ( $config->isEnabled( 'asset_preloader' ) ) {
			$this->app->make( \VNSPO\Services\Optimization\Assets\AssetPreloader::class );
		}

		if ( $config->isEnabled( 'delay_js_config' ) ) {
			$this->app->make( \VNSPO\Services\Optimization\Assets\DelayJsConfig::class );
		}

		// Network tier
		if ( $config->isEnabled( 'preconnect_hints' ) ) {
			$this->app->make( \VNSPO\Services\Optimization\Network\PreconnectHints::class );
		}

		if ( $config->isEnabled( 'dns_prefetch' ) ) {
			$this->app->make( \VNSPO\Services\Optimization\Network\DNSPrefetch::class );
		}

		if ( $config->isEnabled( 'preloader_enabled' ) ) {
			$this->app->make( \VNSPO\Services\Optimization\Network\CachePreloader::class );
		}

		if ( $config->isEnabled( 'speculation_rules' ) ) {
			$this->app->make( \VNSPO\Services\Optimization\Network\SpeculationRules::class );
		}

		// Tweaks tier
		if ( $config->isEnabled( 'instant_touch' ) ) {
			$this->app->make( \VNSPO\Services\Optimization\Tweaks\InstantTouch::class );
		}

		if ( $config->isEnabled( 'fix_empty_links' )
			|| $config->isEnabled( 'fix_img_dimensions' )
			|| $config->isEnabled( 'fix_touch_targets' )
		) {
			$this->app->make( \VNSPO\Services\Optimization\Tweaks\AccessibilityFixer::class );
		}

		$this->app->make( \VNSPO\Services\Optimization\Tweaks\BloatControl::class );

		if ( $config->isEnabled( 'remove_query_strings' ) ) {
			$this->app->make( \VNSPO\Services\Optimization\Tweaks\QueryStringRemoval::class );
		}

		if ( $config->isEnabled( 'disable_emojis' ) ) {
			$this->app->make( \VNSPO\Services\Optimization\Tweaks\DisableEmojiDNS::class );
		}

		// Tier 1 upgrades
		if ( $config->isEnabled( 'async_css' ) || $config->isEnabled( 'async_css_v2' ) ) {
			$this->app->make( \VNSPO\Services\Optimization\Assets\AsyncCSS::class );
		}

		if ( $config->isEnabled( 'lazy_load_v2' ) ) {
			$this->app->make( \VNSPO\Services\Optimization\Assets\EnhancedLazyLoad::class );
		}

		if ( function_exists( 'do_action' ) ) {
			\do_action( 'vnspo_boot_pro_assets', $config );
		}

		if ( ( $config->isEnabled( 'interaction_delay_v2' ) || $config->isEnabled( 'enable_interaction_delay' ) )
			&& ! \apply_filters( 'vnspo_enhanced_delay_js_active', false )
		) {
			$this->app->make( \VNSPO\Services\Optimization\Assets\InteractionDelay::class );
		}

		if ( $config->isEnabled( 'youtube_lazy' ) ) {
			$this->app->make( \VNSPO\Services\Media\YouTubeLazyLoad::class );
		}

		if ( $config->isEnabled( 'lqip_placeholder' ) ) {
			$this->app->make( \VNSPO\Services\Media\LQIPPlaceholder::class );
		}

		if ( $config->isEnabled( 'fix_img_dimensions' ) || $config->isEnabled( 'lqip_placeholder' ) ) {
			$this->app->make( \VNSPO\Services\Media\ImageDimensionsFixer::class );
		}

		// Tier 2
		if ( $config->isEnabled( 'preload_queue_enabled' ) ) {
			$this->app->make( \VNSPO\Services\Optimization\Preload\PreloadQueue::class );
		}

		if ( $config->isEnabled( 'webp_auto_convert' ) || $config->isEnabled( 'webp_converter' ) ) {
			$this->app->make( \VNSPO\Services\Media\WebPOptimizer::class );
		}

		if ( $config->isEnabled( 'responsive_compression' ) ) {
			$this->app->make( \VNSPO\Services\Media\ResponsiveImageCompressor::class )->boot();
		}

		// Tier 3
		if ( $config->isEnabled( 'asset_combination' ) ) {
			$this->app->make( \VNSPO\Services\Optimization\Assets\AssetCombiner::class );
		}

		if ( $config->isEnabled( 'local_cdn_enabled' ) ) {
			$this->app->make( \VNSPO\Services\Optimization\Assets\LocalCDN::class );
		}

		if ( $config->isEnabled( 'asset_organizer' ) ) {
			$this->app->make( \VNSPO\Services\Optimization\Assets\AssetOrganizer::class );
		}

		if ( $config->isEnabled( 'smart_prefetch' ) ) {
			$this->app->make( \VNSPO\Services\Optimization\Network\SmartPrefetch::class );
		}

		if ( $config->isEnabled( 'dns_prefetch_enhancer' ) ) {
			$this->app->make( \VNSPO\Services\Optimization\Network\DNSPrefetchEnhancer::class );
		}

		if ( $config->isEnabled( 'fast_llms_txt' ) ) {
			new \VNSPO\Services\Optimization\Network\FastLlmsTxt();
		}

		// Tier 4: Cloudflare
		if ( defined( 'VNSPO_ALLOW_CUSTOM_CLOUDFLARE' ) && VNSPO_ALLOW_CUSTOM_CLOUDFLARE && $config->isEnabled( 'cloudflare_integration' ) && class_exists( \VNSPO\Services\Cloud\CloudflareService::class ) ) {
			$this->app->make( \VNSPO\Services\Cloud\CloudflareService::class );
		}

		// HTML Minification
		if ( $config->isEnabled( 'enable_html_minify' ) ) {
			$this->app->make( \VNSPO\Services\Optimization\Rendering\HTMLMinifier::class );
		}

		// Phase 1: Core Web Vitals
		if ( $config->isEnabled( 'lcp_optimizer' ) ) {
			$this->app->make( \VNSPO\Services\Optimization\LCPOptimizer::class )->boot();
		}

		if ( $config->isEnabled( 'inp_optimizer' ) ) {
			$this->app->make( \VNSPO\Services\Optimization\INPOptimizer::class )->boot();
		}

		if ( $config->isEnabled( 'render_blocker_optimizer' ) ) {
			$this->app->make( \VNSPO\Services\Optimization\RenderBlockerOptimizer::class )->boot();
		}

		// Phase 2: CLS, FCP, TBT
		if ( $config->isEnabled( 'cls_enabled' ) ) {
			$this->app->make( \VNSPO\Services\Optimization\CLSOptimizer::class )->boot();
		}

		if ( $config->isEnabled( 'fcp_enabled' ) ) {
			$this->app->make( \VNSPO\Services\Optimization\FCPOptimizer::class )->boot();
		}

		if ( $config->isEnabled( 'tbt_enabled' ) ) {
			$this->app->make( \VNSPO\Services\Optimization\TBTOptimizer::class )->boot();
		}

		// Phase 3: Edge Caching + AI AutoPilot
		if ( $config->isEnabled( 'edge_caching_enabled' ) ) {
			$this->app->make( \VNSPO\Services\Integration\EdgeCachingIntegration::class )->boot();
		}

		if ( $config->isEnabled( 'ai_autopilot_enabled' ) && class_exists( \VNSPO\Services\AI\AIAutoPilot::class ) ) {
			$this->app->make( \VNSPO\Services\AI\AIAutoPilot::class )->boot();
		}

		// E-commerce: WooCommerce Bridge
		if ( $config->isEnabled( 'woo_optimize_scripts' ) ) {
			$this->app->make( \VNSPO\Services\Ecommerce\WooCommerceBridge::class );
		}

		// Analytics: Performance Monitor (always)
		$this->app->make( \VNSPO\Services\Analytics\PerformanceMonitor::class );

		// Admin Tracker (frontend, admins only)
		\add_action( 'wp_enqueue_scripts', function () {
			if ( \current_user_can( 'manage_options' ) ) {
				$plugin_url = \defined( 'VNSPO_PLUGIN_URL' ) ? VNSPO_PLUGIN_URL : ( \defined( 'VNSPEED_PLUGIN_URL' ) ? VNSPEED_PLUGIN_URL : '' );
				$version    = \defined( 'VNSPO_VERSION' ) ? VNSPO_VERSION : ( \defined( 'VNSPEED_VERSION' ) ? VNSPEED_VERSION : '1.2.2' );
				\wp_enqueue_script(
					'vnspo-admin-tracker',
					$plugin_url . 'assets/js/admin-tracker.js',
					array( 'jquery' ),
					$version,
					true
				);
				\wp_localize_script( 'vnspo-admin-tracker', 'vnspo_tracker', array(
					'ajaxurl' => \admin_url( 'admin-ajax.php' ),
					'nonce'   => \wp_create_nonce( 'vnspo_tracker' ),
				) );
			}
		} );
	}
}
