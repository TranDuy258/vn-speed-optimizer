<?php

namespace VNSPO\Providers;

defined('ABSPATH') || exit;

use VNSPO\Services\AdminPage;
use VNSPO\Core\ServiceProvider;
use VNSPO\Services\Optimization\Assets\AssetManager;
use VNSPO\Services\Database\DatabaseOptimizer;
use VNSPO\Services\Media\ImageGateway;

class MainServiceProvider extends ServiceProvider
{



	public function register()
	{
		$this->app->singleton(
			'asset.manager',
			function () {
				return new AssetManager();
			}
		);

		$this->app->singleton(
			'db.optimizer',
			function () {
				return new DatabaseOptimizer();
			}
		);

		$this->app->singleton(
			'auto.seo',
			function () {
				return new \VNSPO\Services\SEO\AutoSeo();
			}
		);

		$this->app->singleton(
			'instant.indexing',
			function () {
				return new \VNSPO\Services\SEO\InstantIndexing();
			}
		);

		$this->app->singleton(
			'auto.fix.404',
			function () {
				return new \VNSPO\Services\SEO\AutoFix404();
			}
		);

		$this->app->singleton(
			'smart.font.loader',
			function ($app) {
				return new \VNSPO\Services\Optimization\Assets\SmartFontLoader();
			}
		);

		$this->app->singleton(
			'pagespeed.monitor',
			function ($app) {
				return new \VNSPO\Services\PageSpeedMonitor();
			}
		);

		$this->app->singleton(
			'security.enhancer',
			function ($app) {
				return new \VNSPO\Services\Security\SecurityEnhancer();
			}
		);

		$this->app->singleton(
			'smart.asset.manager',
			function ($app) {
				return new \VNSPO\Services\Optimization\Assets\SmartAssetManager();
			}
		);

		$this->app->singleton(
			'mobile.optimizer',
			function ($app) {
				return new \VNSPO\Services\Media\MobileOptimizer();
			}
		);

		$this->app->singleton(
			'image.dimensions.fixer',
			function ($app) {
				return new \VNSPO\Services\Media\ImageDimensionsFixer();
			}
		);

		$this->app->singleton(
			'scheduled.actions',
			function ($app) {
				return new \VNSPO\Services\Database\ScheduledActions();
			}
		);

		$this->app->singleton(
			'font.display.swap',
			function ($app) {
				return new \VNSPO\Services\Optimization\Assets\FontDisplaySwap();
			}
		);

		// Phase 4 Quick Wins (6 services)
		$this->app->singleton(
			'lazyload.smilies',
			function ($app) {
				return new \VNSPO\Services\Media\LazyloadSmilies();
			}
		);

		$this->app->singleton(
			'avatar.alt.text',
			function ($app) {
				return new \VNSPO\Services\Media\AvatarAltText();
			}
		);

		$this->app->singleton(
			'nojs.fallback',
			function ($app) {
				return new \VNSPO\Services\Optimization\Rendering\NoJSFallback();
			}
		);

		$this->app->singleton(
			'image.caption.autofill',
			function ($app) {
				return new \VNSPO\Services\Media\ImageCaptionAutofill();
			}
		);

		$this->app->singleton(
			'disable.core.lazyload',
			function ($app) {
				return new \VNSPO\Services\Media\DisableCoreLazyload();
			}
		);

		$this->app->singleton(
			'lazyload.css.backgrounds',
			function ($app) {
				return new \VNSPO\Services\Media\LazyloadCSSBackgrounds();
			}
		);

		// Moat Features (8 services)
		$this->app->singleton(
			'disable.emoji.dns',
			function ($app) {
				return new \VNSPO\Services\Optimization\Tweaks\DisableEmojiDNS();
			}
		);

		$this->app->singleton(
			'query.string.removal',
			function ($app) {
				return new \VNSPO\Services\Optimization\Tweaks\QueryStringRemoval();
			}
		);

		$this->app->singleton(
			'accessibility.fixer',
			function ($app) {
				return new \VNSPO\Services\Optimization\Tweaks\AccessibilityFixer();
			}
		);

		$this->app->singleton(
			'dns.prefetch',
			function ($app) {
				return new \VNSPO\Services\Optimization\Network\DNSPrefetch();
			}
		);

		$this->app->singleton(
			'preconnect.hints',
			function ($app) {
				return new \VNSPO\Services\Optimization\Network\PreconnectHints();
			}
		);

		$this->app->singleton(
			'font.display',
			function ($app) {
				return new \VNSPO\Services\Optimization\Assets\FontDisplaySwap();
			}
		);

		// PRO Services
		if ($this->getOption('auto_optimization')) {
			$this->app->singleton(
				'lcp.detector',
				function ($app) {
					$detector = new \VNSPO\Services\PRO\LCPDetector();
					$detector->boot();
					return $detector;
				}
			);

			$this->app->singleton(
				'resource.scanner',
				function ($app) {
					return new \VNSPO\Services\PRO\ResourceScanner();
				}
			);

			$this->app->singleton(
				'critical.css',
				function ($app) {
					$generator = new \VNSPO\Services\PRO\CriticalCSSGenerator();
					// Inline critical CSS if available
					\add_action('wp_head', array($generator, 'inline_critical_css'), 1);
					return $generator;
				}
			);

			// AJAX Handlers moved outside conditional block

			// Background Optimizer
			$bg_optimizer = new \VNSPO\Services\PRO\BackgroundOptimizer();
			$bg_optimizer->boot();

			// Auto Critical CSS
			$auto_css = new \VNSPO\Services\PRO\AutoCriticalCSS();
			$auto_css->boot();

			// Page Optimization Meta Box
			$page_meta = new \VNSPO\Services\PRO\PageOptimizationMeta();
			$page_meta->boot();
		}

		// AJAX Handlers (License activation must work regardless of PRO status)
		// Fix VNSPO-SEC-01: Use DI instead of internal instantiation
		$ajax_handlers = new \VNSPO\Services\PRO\AjaxHandlers(
			$this->app->make('db.optimizer'),
			$this->app->make('image.optimizer')
		);
		$ajax_handlers->boot();

		$this->app->singleton(
			'redirect.logger',
			function ($app) {
				return new \VNSPO\Services\SEO\RedirectLogger();
			}
		);

		$this->app->singleton(
			'auto.meta.title',
			function ($app) {
				return new \VNSPO\Services\SEO\AutoMetaTitle();
			}
		);

		$this->app->singleton(
			'regex.cache.exclusions',
			function ($app) {
				return new \VNSPO\Services\RegexCacheExclusions();
			}
		);

		$this->app->singleton(
			'separate.mobile.cache',
			function ($app) {
				return new \VNSPO\Services\SeparateMobileCache();
			}
		);

		// Competitor Features (Activated)
		$this->app->singleton(
			'smart.facade',
			function ($app) {
				return new \VNSPO\Services\SmartFacade();
			}
		);

		$this->app->singleton(
			'smart.images',
			function ($app) {
				return new \VNSPO\Services\Media\SmartImages();
			}
		);
		$this->app->singleton(
			'ObjectCache',
			function ($app) {
				return new \VNSPO\Services\Database\ObjectCache();
			}
		);

		$this->app->singleton(
			'CloudflareCleaner',
			function ($app) {
				return new \VNSPO\Services\Integrations\CloudflareCleaner();
			}
		);

		$this->app->singleton(
			'GenericCdn',
			function ($app) {
				return new \VNSPO\Services\Integrations\GenericCdn();
			}
		);

		$this->app->singleton(
			'CachePreloader',
			function ($app) {
				return new \VNSPO\Services\Optimization\Network\CachePreloader();
			}
		);

		// Tier 2 Features
		$this->app->singleton(
			'WebPConverter',
			function ($app) {
				return new \VNSPO\Services\Media\WebPConverter();
			}
		);

		$this->app->singleton(
			'BloatControl',
			function ($app) {
				return new \VNSPO\Services\Optimization\Tweaks\BloatControl();
			}
		);

		// Phase 9 FlyingPress
		$this->app->singleton(
			'LazyRender',
			function ($app) {
				return new \VNSPO\Services\Media\LazyRender();
			}
		);

		$this->app->singleton(
			'LocalGravatar',
			function ($app) {
				return new \VNSPO\Services\LocalGravatar();
			}
		);

		// Phase 6 High-Performance (Applied Skills)
		$this->app->singleton(
			'smart.embeds',
			function ($app) {
				return new \VNSPO\Services\Media\SmartEmbeds();
			}
		);

		$this->app->singleton(
			'speculation.rules',
			function ($app) {
				return new \VNSPO\Services\Optimization\Network\SpeculationRules();
			}
		);

		// Phase 11 App Performance
		// Duplicate 'db.optimizer' removed (Line 398)

		$this->app->singleton(
			'asset.preloader',
			function ($app) {
				return new \VNSPO\Services\Optimization\Assets\AssetPreloader();
			}
		);

		// Phase 12 Advanced SEO
		$this->app->singleton(
			'schema.engine',
			function ($app) {
				return new \VNSPO\Services\SEO\SchemaRulesEngine();
			}
		);

		// Phase 15 Performance Tier 3
		$this->app->singleton(
			'native.lazy_render',
			function ($app) {
				return new \VNSPO\Services\Optimization\Rendering\NativeLazyRender();
			}
		);

		$this->app->singleton(
			'asset.localizer',
			function ($app) {
				return new \VNSPO\Services\Optimization\Assets\AssetLocalizer();
			}
		);

		$this->app->singleton(
			'interaction.delay',
			function ($app) {
				return new \VNSPO\Services\Optimization\Assets\InteractionDelay();
			}
		);

		// Phase 16: Activation of Sleeping Giants
		$this->app->singleton(
			'smart.maps',
			function ($app) {
				return new \VNSPO\Services\SEO\SmartMaps();
			}
		);

		$this->app->singleton(
			'social.boost',
			function ($app) {
				return new \VNSPO\Services\SEO\SocialBoost();
			}
		);

		$this->app->singleton(
			'smart.schema',
			function ($app) {
				return new \VNSPO\Services\SEO\SmartSchema();
			}
		);

		$this->app->singleton(
			'smart.accessibility',
			function ($app) {
				return new \VNSPO\Services\SmartAccessibility();
			}
		);

		$this->app->singleton(
			'instant.touch',
			function ($app) {
				return new \VNSPO\Services\InstantTouch();
			}
		);

		// Phase 20 Whitepaper Realization (Edge Uplink)
		$this->app->singleton(
			'edge.integration',
			function ($app) {
				return new \VNSPO\Services\Edge\EdgeIntegration();
			}
		);

		$this->app->singleton(
			'image.gateway',
			function ($app) {
				return new ImageGateway();
			}
		);

		$this->app->singleton(
			'image.cdn.race',
			function ($app) {
				return new \VNSPO\Services\Media\ImageCDNRace();
			}
		);

		// Missing Services Registration (Fix Fatal Error)
		$this->app->singleton(
			'smart.indexer',
			function ($app) {
				return new \VNSPO\Services\Database\SmartIndexer();
			}
		);

		$this->app->singleton(
			'query.optimizer',
			function ($app) {
				return new \VNSPO\Services\Database\QueryOptimizer();
			}
		);

		$this->app->singleton(
			'seo.404.monitor',
			function ($app) {
				return new \VNSPO\Services\SEO\FourOhFourMonitor();
			}
		);

		$this->app->singleton(
			'seo.image.auto',
			function ($app) {
				return new \VNSPO\Services\SEO\ImageSeo();
			}
		);

		// Compatibility Manager (Binding)
		$this->app->singleton(
			'CompatibilityManager',
			function ($app) {
				return new \VNSPO\Services\CompatibilityManager();
			}
		);
	}

	public function boot()
	{
		// 1. Run Compatibility Check FIRST
		$compat = $this->app->make('CompatibilityManager');
		$compat->check_page_builders();

		// 2. Stop here if optimizations are disabled
		if (defined('VNSPO_DISABLE_OPTIMIZATIONS') && VNSPO_DISABLE_OPTIMIZATIONS) {
			return;
		}

		$this->app->make('asset.manager');
		$this->app->make('auto.seo');
		$this->app->make('instant.indexing');
		// DISABLED: Missing table wpmc_vnspo_404_logs - pending migration
		// $this->app->make('auto.fix.404');
		$this->app->make('smart.font.loader');

		$this->app->make('pagespeed.monitor');
		$this->app->make('security.enhancer');
		$this->app->make('smart.asset.manager');
		$this->app->make('mobile.optimizer');
		$this->app->make('image.dimensions.fixer');
		$this->app->make('scheduled.actions');
		$this->app->make('font.display.swap');

		// Boot Phase 4 services
		$this->app->make('lazyload.smilies');
		$this->app->make('avatar.alt.text');
		$this->app->make('nojs.fallback');
		$this->app->make('image.caption.autofill');
		$this->app->make('disable.core.lazyload');
		$this->app->make('lazyload.css.backgrounds');

		// Boot Moat features
		$this->app->make('disable.emoji.dns');
		$this->app->make('accessibility.fixer');
		$this->app->make('query.string.removal');
		$this->app->make('dns.prefetch');
		$this->app->make('preconnect.hints');
		$this->app->make('redirect.logger');
		$this->app->make('auto.meta.title');
		$this->app->make('regex.cache.exclusions');

		$this->app->make('separate.mobile.cache');

		// Boot Competitor Features
		$this->app->make('smart.facade');
		$this->app->make('smart.images');

		// Boot Integration Services
		$this->app->make('ObjectCache');
		$this->app->make('CloudflareCleaner');
		$this->app->make('GenericCdn');
		$this->app->make('CachePreloader');
		$this->app->make('image.gateway');

		// Boot Tier 2
		$this->app->make('WebPConverter');
		$this->app->make('BloatControl');

		$this->app->make('smart.indexer');
		$this->app->make('query.optimizer');

		// Boot Phase 10
		$this->app->make('seo.404.monitor');
		$this->app->make('seo.image.auto');

		// Boot Phase 11
		$this->app->make('db.optimizer');
		$this->app->make('asset.preloader');

		// Boot Phase 12
		$this->app->make('schema.engine');

		// Boot Phase 15
		$this->app->make('native.lazy_render');
		$this->app->make('asset.localizer');
		$this->app->make('interaction.delay');

		// Boot Phase 16 (Sleeping Giants)
		$this->app->make('smart.maps');
		$this->app->make('social.boost');
		$this->app->make('smart.schema');
		$this->app->make('smart.accessibility');
		$this->app->make('instant.touch');
		// Note: Requires table creation (plugin reactivation)
		$this->app->make('auto.fix.404');

		// Boot Phase 20
		$this->app->make('image.gateway'); // Auto-rewrites if enabled
		$this->app->make('image.cdn.race'); // CDN Performance Testing
	}
}
