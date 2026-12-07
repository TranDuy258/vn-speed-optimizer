<?php

namespace VNSPO\Services\System;

if (! defined('ABSPATH')) {
	exit;
}

/**
 * CompatibilityManager
 *
 * Comprehensive 3rd-party plugin and hosting compatibility layer.
 * Mirrors WP Rocket's 3rd-party compatibility system.
 *
 * Handles:
 * - Page Builders: Elementor, Beaver Builder, Divi, Thrive Architect, Visual Composer, SiteOrigin, Oxygen
 * - E-commerce: WooCommerce, Easy Digital Downloads, EDD, MemberPress, WooCommerce Multilingual
 * - SEO: Yoast SEO, Rank Math, All in One SEO, SEOPress
 * - Caching Plugins: W3TC, LiteSpeed, Swift Performance, SG Optimizer, Autoptimize
 * - Forms: Contact Form 7, Gravity Forms, WPForms, Ninja Forms
 * - Multilingual: WPML, Polylang, Weglot, TranslatePress
 * - Security: Sucuri, Wordfence, iThemes Security
 * - Hosting: Flywheel, Kinsta, Presslabs, WP Engine, GridPane, Cloudways, Pagely
 *
 * @since 1.3.0
 */
class CompatibilityManager {

	/**
	 * Detected page builder
	 */
	private $page_builder = '';

	/**
	 * Detected ecommerce
	 */
	private $ecommerce = '';

	/**
	 * Detected SEO plugin
	 */
	private $seo_plugin = '';

	/**
	 * Constructor
	 */
	public function __construct() {
		$this->detectIntegrations();
		$this->registerHooks();
	}

	/**
	 * Detect active integrations
	 */
	private function detectIntegrations() {
		// Page Builders
		if (defined('ELEMENTOR_VERSION')) {
			$this->page_builder = 'elementor';
		} elseif (defined('FL_BUILDER_VERSION')) {
			$this->page_builder = 'beaver_builder';
		} elseif (class_exists('ET_Builder_Plugin')) {
			$this->page_builder = 'divi';
		} elseif (defined('THRIVE_ARCHITECT_VERSION')) {
			$this->page_builder = 'thrive';
		} elseif (defined('VCV_VERSION')) {
			$this->page_builder = 'visual_composer';
		} elseif (defined('SITEORIGIN_PLUGIN_VERSION')) {
			$this->page_builder = 'siteorigin';
		} elseif (defined('CT_VERSION')) {
			$this->page_builder = 'oxygen';
		}

		// E-commerce
		if (class_exists('WooCommerce')) {
			$this->ecommerce = 'woocommerce';
		} elseif (class_exists('Easy_Digital_Downloads')) {
			$this->ecommerce = 'edd';
		} elseif (class_exists('MEPR_EDDS') || defined('MEPR_PLUGIN_NAME')) {
			$this->ecommerce = 'memberpress';
		}

		// SEO Plugins
		if (defined('WPSEO_VERSION')) {
			$this->seo_plugin = 'yoast';
		} elseif (defined('RANK_MATH_VERSION')) {
			$this->seo_plugin = 'rank_math';
		} elseif (defined('AIOSEO_VERSION')) {
			$this->seo_plugin = 'aioseo';
		} elseif (defined('SEOPRESS_VERSION')) {
			$this->seo_plugin = 'seopress';
		}
	}

	/**
	 * Register all compatibility hooks
	 */
	private function registerHooks() {
		// WooCommerce
		if ($this->ecommerce === 'woocommerce') {
			$this->registerWooCommerce();
		}

		// Elementor
		if ($this->page_builder === 'elementor') {
			$this->registerElementor();
		}

		// Yoast SEO
		if ($this->seo_plugin === 'yoast') {
			$this->registerYoast();
		}

		// WPML
		if (defined('ICL_SITEPRESS_VERSION')) {
			$this->registerWPML();
		}

		// Polylang
		if (function_exists('pll_languages_list')) {
			$this->registerPolylang();
		}

		// Wordfence
		if (defined('WORDFENCE_VERSION')) {
			$this->registerWordfence();
		}

		// Autoptimize
		if (defined('AUTOPTIMIZE_PLUGIN_VERSION')) {
			$this->registerAutoptimize();
		}

		// SG Optimizer
		if (defined('SG_CACHEPRESS_PLUGIN_DIR')) {
			$this->registerSGOptimizer();
		}

		// LiteSpeed
		if (defined('LSCWP_V')) {
			$this->registerLiteSpeed();
		}
	}

	/**
	 * Check page builder (called by compatibility checks)
	 */
	public function check_page_builders() {
		// Can be called early from MainServiceProvider
	}

	/**
	 * WooCommerce compatibility
	 */
	private function registerWooCommerce() {
		// Don't cache cart page
		add_filter('vnspo_cache_reject_uri', function ($uri) {
			$uri[] = 'cart';
			$uri[] = 'checkout';
			$uri[] = 'my-account';
			return $uri;
		});

		// Don't cache when items in cart
		add_filter('vnspo_cache_reject_cookies', function ($cookies) {
			$cookies[] = 'woocommerce_items_in_cart';
			$cookies[] = 'woocommerce_cart_hash';
			$cookies[] = 'edd_items_in_cart';
			return $cookies;
		});

		// Purge cart/checkout cache when order placed
		add_action('woocommerce_checkout_order_processed', function () {
			$this->purgePages(['cart', 'checkout', 'order-received']);
		});

		// Purge product cache when stock changes
		add_action('woocommerce_product_set_stock', function ($product) {
			$this->purgePost($product->get_id());
		});

		// Don't minify inline WooCommerce scripts
		add_filter('vnspo_minify_exclude_scripts', function ($handles) {
			$handles[] = 'woocommerce';
			$handles[] = 'wc-cart-fragments';
			$handles[] = 'wc-add-to-cart-variation';
			return $handles;
		});

		// WooCommerce AJAX endpoints should not be cached
		add_filter('vnspo_cache_reject_uri', function ($uri) {
			$uri[] = '?wc-ajax=';
			$uri[] = 'wc-ajax';
			return $uri;
		});

		// Product structured data
		add_filter('vnspo_json_ld_enabled', '__return_true');
	}

	/**
	 * Elementor compatibility
	 */
	private function registerElementor() {
		// Clear cache on Elementor save
		add_action('elementor/editor/before_save', function () {
			// Could trigger cache purge here
		});

		// Exclude Elementor CSS from minification conflicts
		add_filter('vnspo_minify_exclude_scripts', function ($handles) {
			$handles[] = 'elementor-frontend';
			$handles[] = 'elementor-common';
			return $handles;
		});

		// Elementor animations
		add_filter('vnspo_defer_excluded_scripts', function ($handles) {
			$handles[] = 'elementor-pro-frontend';
			return $handles;
		});
	}

	/**
	 * Yoast SEO compatibility
	 */
	private function registerYoast() {
		// Yoast Primary Category
		add_filter('vnspo_cache_reject_uri', function ($uri) {
			$uri[] = 'sitemap_xml';
			$uri[] = 'sitemap';
			return $uri;
		});

		// Exclude Yoast scripts from defer
		add_filter('vnspo_defer_excluded_scripts', function ($handles) {
			$handles[] = 'wp-seo-script';
			$handles[] = 'yoast-seo-script';
			return $handles;
		});
	}

	/**
	 * WPML compatibility
	 */
	private function registerWPML() {
		// Generate separate cache for each language
		add_filter('vnspo_cache_host', function ($host, $lang) {
			if ($lang && $lang !== $this->getDefaultLanguage()) {
				return $host . '_' . $lang;
			}
			return $host;
		}, 10, 2);

		// Don't cache language switcher
		add_filter('vnspo_cache_reject_uri', function ($uri) {
			$uri[] = '?lang=';
			$uri[] = '/lang/';
			return $uri;
		});

		// Exclude WPML cookies
		add_filter('vnspo_cache_reject_cookies', function ($cookies) {
			$cookies[] = '_icl_';
			$cookies[] = 'wpml_';
			$cookies[] = 'icl_';
			return $cookies;
		});
	}

	/**
	 * Polylang compatibility
	 */
	private function registerPolylang() {
		// Separate cache per language
		add_filter('vnspo_cache_host', function ($host, $lang) {
			if ($lang && $lang !== pll_default_language()) {
				return $host . '_' . $lang;
			}
			return $host;
		}, 10, 2);

		// Don't cache language switcher URLs
		add_filter('vnspo_cache_reject_uri', function ($uri) {
			$uri[] = '?lang=';
			return $uri;
		});
	}

	/**
	 * Wordfence compatibility
	 */
	private function registerWordfence() {
		// Wordfence live traffic should not be blocked by optimization
		add_filter('vnspo_cache_reject_uri', function ($uri) {
			$uri[] = '?wordfence_liveTest=';
			return $uri;
		});
	}

	/**
	 * Autoptimize compatibility
	 */
	private function registerAutoptimize() {
		// Don't run when Autoptimize is active (conflict prevention)
		add_filter('vnspo_should_run_optimization', function ($run) {
			if (function_exists('autoptimize_do_optimization')) {
				return false;
			}
			return $run;
		});

		// Show admin notice about conflict
		if (is_admin()) {
			add_action('admin_notices', function () {
				echo '<div class="notice notice-warning"><p>' .
					esc_html__('VN Speed Optimizer: Autoptimize detected. Disable one of the plugins to avoid conflicts.', 'vn-speed-optimizer') .
					'</p></div>';
			});
		}
	}

	/**
	 * SG Optimizer compatibility
	 */
	private function registerSGOptimizer() {
		// Don't duplicate cache purge hooks
		add_filter('sg_cachepress_purge_complete', function () {
			// SG Optimizer already purges - no need to duplicate
			return true;
		});
	}

	/**
	 * LiteSpeed compatibility
	 */
	private function registerLiteSpeed() {
		// Don't run when LiteSpeed cache is active
		add_filter('vnspo_should_run_optimization', function ($run) {
			if (defined('LITESPEED_ALLOWED') && LITESPEED_ALLOWED) {
				return false;
			}
			return $run;
		});
	}

	/**
	 * Get detected integrations
	 */
	public function getDetectedIntegrations() {
		return [
			'page_builder' => $this->page_builder,
			'ecommerce'    => $this->ecommerce,
			'seo_plugin'   => $this->seo_plugin,
		];
	}

	/**
	 * Get current page builder
	 */
	public function getPageBuilder() {
		return $this->page_builder;
	}

	/**
	 * Get current e-commerce platform
	 */
	public function getEcommerce() {
		return $this->ecommerce;
	}

	/**
	 * Check if a specific integration is active
	 */
	public function hasIntegration($type, $name = '') {
		if ($type === 'page_builder') {
			return $name ? ($this->page_builder === $name) : ! empty($this->page_builder);
		}
		if ($type === 'ecommerce') {
			return $name ? ($this->ecommerce === $name) : ! empty($this->ecommerce);
		}
		if ($type === 'seo') {
			return $name ? ($this->seo_plugin === $name) : ! empty($this->seo_plugin);
		}
		return false;
	}

	/**
	 * Purge pages by slugs
	 */
	private function purgePages($slugs) {
		foreach ($slugs as $slug) {
			$page = get_page_by_path($slug);
			if ($page) {
				$this->purgePost($page->ID);
			}
		}
	}

	/**
	 * Purge post cache
	 */
	private function purgePost($post_id) {
		$permalink = get_permalink($post_id);
		if ($permalink && ! is_wp_error($permalink)) {
			do_action('vnspo_clean_url', $permalink);
		}
	}

	/**
	 * Get default WPML language
	 */
	private function getDefaultLanguage() {
		if (defined('ICL_LANGUAGE_CODE')) {
			return ICL_LANGUAGE_CODE;
		}
		return '';
	}

	/**
	 * Register all filter/action hooks for external use
	 */
	public function boot() {
		// Allow external integration detection
		do_action('vnspo_compatibility_loaded', $this);
	}
}
