<?php

namespace VNSPO\Providers;

use VNSPO\Services\Admin\AdminPage;
use VNSPO\Core\ServiceProvider;
use VNSPO\Services\Database\DatabaseOptimizer;
use VNSPO\Services\Media\ImageGateway;

if ( ! defined( 'ABSPATH' ) ) exit;

class MainServiceProvider extends ServiceProvider {

	// =========================================================================
	// REGISTER
	// =========================================================================

	public function register() {

		// Static Facade bootstrap
		\VNSPO\Services\Core\SmartFacade::setApplication( $this->app );

		// â”€â”€ Core helpers â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€

		$this->app->singleton( 'db.optimizer', function () {
			return new DatabaseOptimizer();
		} );

		$this->app->singleton( 'auto.seo', function () {
			return new \VNSPO\Services\SEO\AutoSeo();
		} );

		$this->app->singleton( 'aeo.metabox', function () {
			return new \VNSPO\Services\SEO\AeoMetabox();
		} );

		$this->app->singleton( 'schema.stacker', function () {
			return new \VNSPO\Services\SEO\SchemaStacker();
		} );

		$this->app->singleton( 'security.enhancer', function ( $app ) {
			return new \VNSPO\Services\System\Security\SecurityEnhancer();
		} );

		$this->app->singleton( 'scheduled.actions', function ( $app ) {
			$class = '\\VNSPO\\Services\\Database\\ScheduledActions';
			return \class_exists( $class ) ? new $class() : null;
		} );

		$this->app->singleton( 'avatar.alt.text', function ( $app ) {
			return new \VNSPO\Services\Media\AvatarAltText();
		} );

		$this->app->singleton( 'image.caption.autofill', function ( $app ) {
			return new \VNSPO\Services\Media\ImageCaptionAutofill();
		} );

		// â”€â”€ Network / Edge â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€

		$this->app->singleton( 'dns.prefetch', function ( $app ) {
			return new \VNSPO\Services\Optimization\Network\DNSPrefetch();
		} );

		$this->app->singleton( 'preconnect.hints', function ( $app ) {
			return new \VNSPO\Services\Optimization\Tweaks\PreconnectHints();
		} );

		// â”€â”€ PRO Services (gated by option) â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€

		if ( $this->getOption( 'auto_optimization' ) ) {

			$this->app->singleton( 'lcp.detector', function ( $app ) {
				$detector = new \VNSPO\Services\Edge\LCPDetector();
				$detector->boot();
				return $detector;
			} );

			$this->app->singleton( 'resource.scanner', function ( $app ) {
				return new \VNSPO\Services\Edge\ResourceScanner();
			} );

			$this->app->singleton( 'critical.css', function ( $app ) {
				$generator = new \VNSPO\Services\Edge\CriticalCSSGenerator();
				\add_action( 'wp_head', array( $generator, 'inline_critical_css' ), 1 );
				return $generator;
			} );

			$bg_optimizer = new \VNSPO\Services\Edge\BackgroundOptimizer();
			$bg_optimizer->boot();

			$auto_css = new \VNSPO\Services\Edge\AutoCriticalCSS();
			$auto_css->boot();

			$page_meta = new \VNSPO\Services\Edge\PageOptimizationMeta();
			$page_meta->boot();
		}

		// â”€â”€ AJAX handlers (always registered) â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€

		$ajax = new \VNSPO\Services\Edge\AjaxHandlers();
		$ajax->boot();

		// â”€â”€ Redirect logger â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€

		$this->app->singleton( 'redirect.logger', function ( $app ) {
			return new \VNSPO\Services\SEO\RedirectLogger();
		} );

		// â”€â”€ Smart services â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€

		$this->app->singleton( 'regex.cache.exclusions', function ( $app ) {
			return new \VNSPO\Services\Edge\RegexCacheExclusions();
		} );

		$this->app->singleton( 'separate.mobile.cache', function ( $app ) {
			return new \VNSPO\Services\Edge\Cache\SeparateMobileCache();
		} );

		$this->app->singleton( 'smart.facade', function ( $app ) {
			return new \VNSPO\Services\Core\SmartFacade();
		} );

		$this->app->singleton( 'smart.images', function ( $app ) {
			return new \VNSPO\Services\Media\SmartImages();
		} );

		$this->app->singleton( 'ObjectCache', function ( $app ) {
			return new \VNSPO\Services\Database\ObjectCache();
		} );

		$this->app->singleton( 'CloudflareCleaner', function ( $app ) {
			$class = '\\VNSPO\\Services\\Cloud\\CloudflareCleaner';
			return \class_exists( $class ) ? new $class() : null;
		} );

		$this->app->singleton( 'GenericCdn', function ( $app ) {
			return new \VNSPO\Services\Cloud\GenericCdn();
		} );

		$this->app->singleton( 'CachePreloader', function ( $app ) {
			return new \VNSPO\Services\Optimization\Network\CachePreloader();
		} );

		$this->app->singleton( 'preload.queue.v2', function ( $app ) {
			return new \VNSPO\Services\Optimization\Preload\PreloadQueueV2();
		} );

		$this->app->singleton( 'webp.optimizer', function ( $app ) {
			return new \VNSPO\Services\Media\WebPOptimizer();
		} );

		$this->app->singleton( 'LocalGravatar', function ( $app ) {
			return new \VNSPO\Services\Media\LocalGravatar();
		} );

		$this->app->singleton( 'smart.embeds', function ( $app ) {
			return new \VNSPO\Services\Media\SmartEmbeds();
		} );

		$this->app->singleton( 'speculation.rules', function ( $app ) {
			return new \VNSPO\Services\Optimization\Network\SpeculationRules();
		} );

		$this->app->singleton( 'schema.engine', function ( $app ) {
			return new \VNSPO\Services\SEO\SchemaEngine();
		} );

		$this->app->singleton( 'smart.maps', function ( $app ) {
			return new \VNSPO\Services\SEO\SmartMaps();
		} );

		$this->app->singleton( 'smart.schema', function ( $app ) {
			return new \VNSPO\Services\SEO\SmartSchema();
		} );

		$this->app->singleton( 'smart.accessibility', function ( $app ) {
			return new \VNSPO\Services\Optimization\Tweaks\AccessibilityFixer();
		} );

		$this->app->singleton( 'instant.touch', function ( $app ) {
			return new \VNSPO\Services\Optimization\Tweaks\InstantTouch();
		} );

		$this->app->singleton( 'edge.integration', function ( $app ) {
			$class = '\\VNSPO\\Services\\Edge\\EdgeIntegration';
			return \class_exists( $class ) ? new $class() : null;
		} );

		// â”€â”€ Collaborative Edge Cache v2.0 â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€
		// Layer 1: Global Asset Mirroring (server -> R2 -> server)
		// Server-side Edge cache service; no visitor WebRTC peer runtime

		$this->app->singleton( 'edge.cache', function ( $app ) {
			$class = '\VNSPO\Services\Edge\EdgeCacheService';
			return \class_exists( $class ) ? new $class() : null;
		} );

		// Backward-compat aliases
		$this->app->singleton( 'collaborative.edge', function ( $app ) {
			return $app->make( 'edge.cache' );
		} );

		$this->app->singleton( 'community.network', function ( $app ) {
			return $app->make( 'edge.cache' );
		} );

		// R2 Storage v2.0 - AWS SigV4 + worker proxy mode
		$this->app->singleton( 'r2.storage', function ( $app ) {
			$class = '\VNSPO\Services\Edge\R2Storage';
			return \class_exists( $class ) ? new $class() : null;
		} );

		// Deferred R2 upload verification cron (15s after fire-and-forget)
		\add_action( 'vnspo_r2_verify_upload', function ( $hash ) {
			$app = $this->app;
			try {
				$r2 = $app->make( 'r2.storage' );
				if ( $r2 instanceof \VNSPO\Services\Edge\R2Storage ) {
					$r2->verify_upload( $hash );
				}
			} catch ( \Throwable $e ) {
				\error_log( '[VNSPO] vnspo_r2_verify_upload: ' . $e->getMessage() );
			}
		} );

		// Smart Asset Optimizer - Elementor/WooCommerce/CF7 assets -> R2
		$this->app->singleton( 'smart.asset.optimizer', function ( $app ) {
			$class = '\VNSPO\Services\Edge\SmartAssetOptimizer';
			$edge = $app->make( 'edge.cache' );
			return ( \class_exists( $class ) && $edge ) ? new $class( $edge ) : null;
		} );

		// â”€â”€ Routing + Bandwidth â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€

		$this->app->singleton( 'routing.engine', function ( $app ) {
			$class = '\VNSPO\Services\Edge\Routing\RoutingEngine';
			if ( ! \class_exists( $class ) ) {
				return null;
			}
			$edge_cache      = $app->make( 'edge.cache' );
			$adaptive_engine = $app->make( 'adaptive.engine' );
			return new $class( $edge_cache, $adaptive_engine );
		} );

		// â”€â”€ AI + Image â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€

		$this->app->singleton( 'adaptive.engine', function ( $app ) {
			if ( class_exists( \VNSPO\Services\AI\AdaptiveEngine::class ) ) {
				return new \VNSPO\Services\AI\AdaptiveEngine();
			}
			return null;
		} );

		$this->app->singleton( 'cwv.adaptive.engine', function ( $app ) {
			if ( class_exists( \VNSPO\Services\Optimization\AdaptiveEngine::class ) ) {
				return new \VNSPO\Services\Optimization\AdaptiveEngine();
			}
			return null;
		} );

		$this->app->singleton( 'image.gateway', function ( $app ) {
			return new ImageGateway();
		} );

		$this->app->singleton( 'advanced.performance', function ( $app ) {
			return new \VNSPO\Services\Edge\AdvancedPerformance();
		} );

		$this->app->singleton( 'smart.indexer', function ( $app ) {
			return new \VNSPO\Services\Database\SmartIndexer();
		} );

		$this->app->singleton( 'query.optimizer', function ( $app ) {
			return new \VNSPO\Services\Database\QueryOptimizer();
		} );

		$this->app->singleton( 'seo.404.monitor', function ( $app ) {
			return new \VNSPO\Services\SEO\Seo404Monitor();
		} );

		// â”€â”€ WP Rocket parity: Cache stack â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€

		$this->app->singleton( 'htaccess.manager', function ( $app ) {
			return new \VNSPO\Services\Optimization\System\HtaccessManager();
		} );

		$this->app->singleton( 'db.cleanup', function ( $app ) {
			return new \VNSPO\Services\Database\DatabaseCleanup();
		} );

		$this->app->singleton( 'db.cleanup.process', function ( $app ) {
			return new \VNSPO\Services\Database\DatabaseCleanupProcess();
		} );

		$this->app->singleton( 'preload.queue', function ( $app ) {
			return \VNSPO\Services\Optimization\Preload\PreloadQueue::getInstance();
		} );

		$this->app->singleton( 'cache.cleaner', function ( $app ) {
			return new \VNSPO\Services\Optimization\Cache\CacheCleaner();
		} );

		$this->app->singleton( 'config.generator', function ( $app ) {
			return new \VNSPO\Services\Optimization\Cache\ConfigGenerator();
		} );

		$this->app->singleton( 'varnish.purger', function ( $app ) {
			return new \VNSPO\Services\Optimization\Cache\VarnishPurger();
		} );

		$this->app->singleton( 'compatibility.manager', function ( $app ) {
			$compat = new \VNSPO\Services\System\CompatibilityManager();
			$compat->boot();
			return $compat;
		} );

		$this->app->singleton( 'cdn.rewriter', function ( $app ) {
			return new \VNSPO\Services\Optimization\CDN\CDNRewriter();
		} );

		$this->app->singleton( 'mobile.cache.manager', function ( $app ) {
			return \VNSPO\Services\Optimization\Cache\MobileCacheManager::getInstance();
		} );

		$this->app->singleton( 'cloudflare.advanced', function ( $app ) {
			$class = '\VNSPO\Services\Cloud\CloudflareAdvanced';
			return \class_exists( $class ) ? new $class() : null;
		} );

		$this->app->singleton( 'heartbeat.control', function ( $app ) {
			return new \VNSPO\Services\System\HeartbeatControl();
		} );

		$this->app->singleton( 'security.headers', function ( $app ) {
			return new \VNSPO\Services\System\Security\SecurityHeaders();
		} );

		$this->app->singleton( 'rest.api_shield', function ( $app ) {
			return new \VNSPO\Services\Security\RestApiShield();
		} );

		$this->app->singleton( 'delayjs.exclusions', function ( $app ) {
			return new \VNSPO\Services\Optimization\Assets\DelayJSExclusions();
		} );
	}

	// =========================================================================
	// BOOT
	// =========================================================================

	public function boot() {

		// 1. Compatibility check first (cheap, must run early)
		$compat = $this->app->make( 'compatibility.manager' );
		$compat->check_page_builders();

		// 2. Bail if optimizations globally disabled
		if ( defined( 'VNSPO_DISABLE_OPTIMIZATIONS' ) && VNSPO_DISABLE_OPTIMIZATIONS ) {
			return;
		}

		$options    = \get_option( 'vnspo_options', array() );
		$is_opt_on  = static function ( $key ) use ( $options ) {
			return ! empty( $options[ $key ] );
		};

		// Frontend always-on (cheap)
		if ( $is_opt_on( 'preconnect' ) ) {
			$this->app->make( 'preconnect.hints' );
			$this->app->make( 'dns.prefetch' );
		}

		if ( $is_opt_on( 'smart_images' ) ) {
			$this->app->make( 'smart.images' );
			$this->app->make( 'image.gateway' );
		}

		if ( $is_opt_on( 'local_gravatar' ) ) {
			$this->app->make( 'LocalGravatar' );
		}

		if ( $is_opt_on( 'instant_touch' ) ) {
			$this->app->make( 'instant.touch' );
		}

		if ( $is_opt_on( 'smart_cleanup_head' ) ) {
			$this->app->make( 'smart.facade' );
		}

		// Database optimizer (active in admin and during WP-Cron)
		if ( \is_admin() || ( \function_exists( 'wp_doing_cron' ) && \wp_doing_cron() ) || ( \defined( 'DOING_CRON' ) && DOING_CRON ) ) {
			$this->app->make( 'db.optimizer' );
		}

		// Admin-only services
		if ( \is_admin() ) {
			$this->app->make( 'advanced.performance' );
			$this->app->make( 'avatar.alt.text' );
			$this->app->make( 'image.caption.autofill' );
			$this->app->make( 'schema.engine' );
			$this->app->make( 'schema.stacker' )->init();
			$this->app->make( 'redirect.logger' );
		}

		// SEO / Schema (always; hooks self-gate)
		$this->app->make( 'smart.maps' );
		$this->app->make( 'smart.schema' );
		if ( $is_opt_on( 'fix_empty_links' ) || $is_opt_on( 'fix_touch_targets' ) ) {
			$this->app->make( 'smart.accessibility' );
		}
		$this->app->make( 'separate.mobile.cache' );
		$this->app->make( 'regex.cache.exclusions' );
		$this->app->make( 'CachePreloader' );
		if ( defined( 'VNSPO_ALLOW_CUSTOM_CLOUDFLARE' ) && VNSPO_ALLOW_CUSTOM_CLOUDFLARE ) {
			$this->app->make( 'CloudflareCleaner' );
		}
		$this->app->make( 'GenericCdn' );
		$this->app->make( 'ObjectCache' );

		// AI features (PRO - self-gate inside constructors)
		$this->app->make( 'adaptive.engine' );

		// CWV Adaptive Engine (Optimization namespace)
		if ( $is_opt_on( 'adaptive_engine_enabled' ) ) {
			$cwv = $this->app->make( 'cwv.adaptive.engine' );
			if ( $cwv && method_exists( $cwv, 'boot' ) ) {
				$cwv->boot();
			}
		}

		// Legacy R2 mirroring is intentionally not booted in the WordPress.org build.
		// Public sharing runs through PublicAssetSharing after per-file selection and consent.

		// One-time v2.0 options migration
		if ( ! \get_option( 'vnspo_options_migrated_v2' ) ) {
			\VNSPO\Services\Core\OptionsMigration::run();
		}

		// Htaccess Manager
		$this->app->make( 'htaccess.manager' );

		// Register cleanup cron and async callbacks outside admin too.
		$this->app->make( 'db.cleanup.process' );
		if ( \is_admin() ) {
			$this->app->make( 'db.cleanup' );
		}

		// Preload Queue
		if ( $is_opt_on( 'preloader_enabled' ) ) {
			$this->app->make( 'preload.queue' );
		}

		// Cache Cleaner
		$cache_cleaner = $this->app->make( 'cache.cleaner' );
		$cache_cleaner->registerHooks();

		// Config Generator
		$config_gen = $this->app->make( 'config.generator' );
		$config_gen->registerHooks();

		// Varnish Purger
		$varnish = $this->app->make( 'varnish.purger' );
		$varnish->registerHooks();

		// Compatibility Manager (full boot)
		$this->app->make( 'compatibility.manager' );

		// CDN Rewriter
		if ( $is_opt_on( 'cdn_enabled' ) ) {
			$this->app->make( 'cdn.rewriter' );
		}

		// Mobile Cache Manager
		$this->app->make( 'mobile.cache.manager' );

		// Cloudflare Advanced
		$cf_options = \get_option( 'vnspo_cloudflare', array() );
		if ( ! empty( $cf_options['zone_id'] ) ) {
			$cf_adv = $this->app->make( 'cloudflare.advanced' );
			if ( $cf_adv && \method_exists( $cf_adv, 'registerHooks' ) ) {
				$cf_adv->registerHooks();
			}
		}

		// Heartbeat Control
		$this->app->make( 'heartbeat.control' );

		// Preload Queue v2
		if ( $is_opt_on( 'preload_queue_enabled' ) ) {
			$this->app->make( 'preload.queue.v2' );
		}

		// WebP Optimizer
		if ( $is_opt_on( 'webp_auto_convert' ) || $is_opt_on( 'webp_converter' ) ) {
			$this->app->make( 'webp.optimizer' );
		}

		// Security Headers
		$this->app->make( 'security.headers' );

		// Delay JS Exclusions
		$this->app->make( 'delayjs.exclusions' );

		// REST API Shield & Resource Protection
		$this->app->make( 'rest.api_shield' );
	}
}
