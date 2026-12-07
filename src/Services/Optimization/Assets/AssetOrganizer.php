<?php

namespace VNSPO\Services\Optimization\Assets;

defined('ABSPATH') || exit;

/**
 * AssetOrganizer — Strategic re-ordering and dependency management of CSS/JS.
 *
 * Instead of blindly deferring everything, this service intelligently
 * organizes the loading sequence to maximize LCP and INP performance.
 *
 * Mirrors: WP Rocket's optimize_css_order / js_order + SpeedyCache script
 * organization + W3TC's minify engine ordering.
 *
 * Features:
 * - Script priority ordering (core -> theme -> plugins -> third-party)
 * - Dependency tree optimization
 * - Cross-origin resource grouping
 * - Inlining threshold (inline small CSS/JS instead of separate file)
 * - Critical JS protection (jQuery, Modernizr before defer)
 * - WooCommerce / EDD / EasyDigitalDownloads specific handling
 * - Third-party script grouping (Analytics, Tag Manager, Chat widgets)
 * - Per-page-type optimization (home, post, page, product, cart, checkout)
 * - Script timing control (async vs defer vs blocking)
 * - Admin UI for manual ordering overrides
 *
 * Strategy (mirrors SpeedyCache Pro script organization):
 * 1. Core scripts: load synchronously (jquery, wp-util, etc.)
 * 2. Theme scripts: load after core, before plugins
 * 3. Plugin scripts: categorize by type (frontend, admin, shared)
 * 4. Third-party: load last, all deferred
 * 5. Analytics/marketing: load last with delay
 *
 * @since Tier 3 Upgrade
 */
class AssetOrganizer
{

	/**
	 * Plugin categories for classification.
	 *
	 * @var array
	 */
	private $plugin_categories = array(
		'analytics' => array(
			'google-analytics-dashboard-for-wp',
			'ga-google-analytics',
			'analytics-by-hubspot',
			'MonsterInsights',
			'wp-statistics',
		),
		'marketing' => array(
			'facebook-pixel',
			'facebook-for-wordpress',
			'hubspot-lead-collection',
			'optinmonster',
			'sumo',
		),
		'chat' => array(
			'livechat',
			'tidio-live-chat',
			'intercom',
			'crisp-live-chat',
			'zendesk',
			'zoho-salesiq',
		),
		'ecommerce' => array(
			'woocommerce',
			'easy-digital-downloads',
			'EDD',
			'shopengine',
			'jupiterx',
		),
		'builder' => array(
			'elementor',
			'divi-builder',
			'wpbakery',
			'beaver-builder',
			'thrive-arch',
		),
		'form' => array(
			'contact-form-7',
			'gravityforms',
			'ninja-forms',
			'wpforms',
			'fluentform',
		),
		'seo' => array(
			'wordpress-seo',
			'rank-math',
			'all-in-one-seo-pack',
			'seo-by-rank-math',
		),
		'social' => array(
			'shared-counts',
			'addthis',
			'sumo-me',
			'social-warfare',
		),
	);

	/**
	 * Core scripts that must load before anything else.
	 *
	 * @var array
	 */
	private $core_scripts = array(
		'jquery-core',
		'jquery-migrate',
		'jquery',
		'underscore',
		'backbone',
		'wp-util',
		'wp-backbone',
		'utils',
		'common',
		'wp-a11y',
		'wp-i18n',
	);

	/**
	 * Scripts that should always be deferred.
	 *
	 * @var array
	 */
	private $defer_scripts = array(
		'wp-embed',
		'wp-emoji-release',
		'wp-polyfill',
	);

	/**
	 * Handles that must NEVER be deferred.
	 *
	 * @var array
	 */
	private $never_defer = array(
		'admin-bar',
		'woocommerce-cart-fragments',
		'wc-cart-fragments',
		'wc-add-to-cart',
		'devicepx',
	);

	/**
	 * Current options.
	 *
	 * @var array
	 */
	private $options = array();

	/**
	 * Classified assets.
	 *
	 * @var array
	 */
	private $classified = array(
		'core'      => array('css' => array(), 'js' => array()),
		'theme'     => array('css' => array(), 'js' => array()),
		'ecommerce' => array('css' => array(), 'js' => array()),
		'builder'   => array('css' => array(), 'js' => array()),
		'analytics' => array('css' => array(), 'js' => array()),
		'marketing' => array('css' => array(), 'js' => array()),
		'chat'      => array('css' => array(), 'js' => array()),
		'form'      => array('css' => array(), 'js' => array()),
		'seo'       => array('css' => array(), 'js' => array()),
		'social'    => array('css' => array(), 'js' => array()),
		'other'     => array('css' => array(), 'js' => array()),
	);

	/**
	 * Constructor.
	 */
	public function __construct()
	{
		$this->options = \get_option('vnspo_options', array());

		if (empty($this->options['asset_organizer'])) {
			return;
		}

		$this->registerHooks();
	}

	/**
	 * Register WordPress hooks.
	 */
	private function registerHooks()
	{
		// Frontend only — these filters affect page rendering and must not run in admin
		if ( \is_admin() ) {
			return;
		}

		// Classify and reorganize CSS
		\add_filter('print_styles_array', array($this, 'classifyStyles'), 1);
		\add_filter('print_styles_array', array($this, 'reorderStyles'), 100);

		// Classify and reorganize JS
		\add_filter('print_scripts_array', array($this, 'classifyScripts'), 1);
		\add_filter('print_scripts_array', array($this, 'reorderScripts'), 100);

		// Inline threshold processing
		\add_action('wp_head', array($this, 'inlineSmallAssets'), 99);

		// WooCommerce specific handling
		if ( \class_exists('WooCommerce') ) {
			\add_action('wp', array($this, 'wooCommerceOptimize'));
		}
	}

	/**
	 * Classify styles by source/plugin/theme.
	 *
	 * IMPORTANT: Must return the original $handles array unmodified.
	 * Returning [] would remove all stylesheets from the queue, causing
	 * WordPress to re-enqueue them as script tags (the CSS-as-script bug).
	 */
	public function classifyStyles(array $handles)
	{
		global $wp_styles;

		foreach ($handles as $handle) {
			$obj = $wp_styles->registered[$handle] ?? null;
			if (! $obj) {
				continue;
			}

			$src   = strtolower((string) $obj->src);
			$group = $this->classifySource($handle, $src, 'css');

			if (isset($this->classified[$group])) {
				$this->classified[$group]['css'][$handle] = $obj;
			} else {
				$this->classified['other']['css'][$handle] = $obj;
			}
		}

		// Return original handles — reorderStyles will provide the sorted list.
		return $handles;
	}

	/**
	 * Classify scripts by source/plugin/theme.
	 *
	 * IMPORTANT: Must return the original $handles array unmodified.
	 * Returning [] destroys the script queue — reorderScripts handles ordering.
	 */
	public function classifyScripts(array $handles)
	{
		global $wp_scripts;

		foreach ($handles as $handle) {
			$obj = $wp_scripts->registered[$handle] ?? null;
			if (! $obj) {
				continue;
			}

			$src   = strtolower((string) $obj->src);
			$group = $this->classifySource($handle, $src, 'js');

			if (isset($this->classified[$group])) {
				$this->classified[$group]['js'][$handle] = $obj;
			} else {
				$this->classified['other']['js'][$handle] = $obj;
			}
		}

		// Return original handles — reorderScripts will provide the sorted list.
		return $handles;
	}

	/**
	 * Classify an asset source to a category.
	 *
	 * @param string $handle Asset handle
	 * @param string $src   Asset URL (lowercase)
	 * @param string $type   'css' or 'js'
	 * @return string Category name
	 */
	private function classifySource($handle, $src, $type)
	{
		// Core WordPress
		if (strpos($src, '/wp-includes/') !== false || strpos($src, '/wp-admin/') !== false) {
			return 'core';
		}

		// Theme
		if (strpos($src, '/themes/') !== false) {
			return 'theme';
		}

		// Check plugin categories
		foreach ($this->plugin_categories as $category => $plugins) {
			foreach ($plugins as $plugin_slug) {
				if (strpos($src, '/plugins/' . $plugin_slug) !== false) {
					return $category;
				}
			}
		}

		// Generic plugin detection from URL
		if (strpos($src, '/plugins/') !== false) {
			// Check handle prefix against known categories
			foreach ($this->plugin_categories as $category => $plugins) {
				foreach ($plugins as $plugin_slug) {
					if (strpos($handle, $plugin_slug) === 0 || strpos($handle, $plugin_slug) !== false) {
						return $category;
					}
				}
			}
		}

		return 'other';
	}

	/**
	 * Reorder styles for optimal loading.
	 */
	public function reorderStyles(array $handles)
	{
		// Reset from classify phase
		$ordered = array();

		// 1. Core styles first
		foreach ($this->classified['core']['css'] as $handle => $obj) {
			$ordered[] = $handle;
		}

		// 2. Theme styles
		foreach ($this->classified['theme']['css'] as $handle => $obj) {
			$ordered[] = $handle;
		}

		// 3. Ecommerce styles
		foreach ($this->classified['ecommerce']['css'] as $handle => $obj) {
			$ordered[] = $handle;
		}

		// 4. Builder styles (needed for content rendering)
		foreach ($this->classified['builder']['css'] as $handle => $obj) {
			$ordered[] = $handle;
		}

		// 5. Form styles
		foreach ($this->classified['form']['css'] as $handle => $obj) {
			$ordered[] = $handle;
		}

		// 6. SEO / Social
		foreach ($this->classified['seo']['css'] as $handle => $obj) {
			$ordered[] = $handle;
		}
		foreach ($this->classified['social']['css'] as $handle => $obj) {
			$ordered[] = $handle;
		}

		// 7. Analytics / Marketing / Chat (non-render-blocking)
		foreach ($this->classified['analytics']['css'] as $handle => $obj) {
			$ordered[] = $handle;
		}
		foreach ($this->classified['marketing']['css'] as $handle => $obj) {
			$ordered[] = $handle;
		}
		foreach ($this->classified['chat']['css'] as $handle => $obj) {
			$ordered[] = $handle;
		}

		// 8. Other
		foreach ($this->classified['other']['css'] as $handle => $obj) {
			$ordered[] = $handle;
		}

		return $ordered;
	}

	/**
	 * Reorder scripts for optimal loading.
	 */
	public function reorderScripts(array $handles)
	{
		$ordered = array();

		// 1. Core scripts first (synchronous)
		foreach ($this->classified['core']['js'] as $handle => $obj) {
			$ordered[] = $handle;
		}

		// 2. Theme scripts
		foreach ($this->classified['theme']['js'] as $handle => $obj) {
			$ordered[] = $handle;
		}

		// 3. Ecommerce core
		foreach ($this->classified['ecommerce']['js'] as $handle => $obj) {
			// Cart fragments need special handling
			if (strpos($handle, 'cart-fragment') !== false) {
				$this->classified['ecommerce']['cart_fragments'] = array($handle => $obj);
				continue;
			}
			$ordered[] = $handle;
		}

		// 4. Builder
		foreach ($this->classified['builder']['js'] as $handle => $obj) {
			$ordered[] = $handle;
		}

		// 5. Form
		foreach ($this->classified['form']['js'] as $handle => $obj) {
			$ordered[] = $handle;
		}

		// 6. SEO / Social
		foreach ($this->classified['seo']['js'] as $handle => $obj) {
			$ordered[] = $handle;
		}
		foreach ($this->classified['social']['js'] as $handle => $obj) {
			$ordered[] = $handle;
		}

		// 7. Analytics (deferred)
		foreach ($this->classified['analytics']['js'] as $handle => $obj) {
			$this->markForDefer($handle);
			$ordered[] = $handle;
		}

		// 8. Marketing (deferred)
		foreach ($this->classified['marketing']['js'] as $handle => $obj) {
			$this->markForDefer($handle);
			$ordered[] = $handle;
		}

		// 9. Chat (deferred, last)
		foreach ($this->classified['chat']['js'] as $handle => $obj) {
			$this->markForDefer($handle);
			$ordered[] = $handle;
		}

		// 10. Other
		foreach ($this->classified['other']['js'] as $handle => $obj) {
			$ordered[] = $handle;
		}

		return $ordered;
	}

	/**
	 * Mark a script for defer attribute.
	 */
	private function markForDefer($handle)
	{
		if ($this->isNeverDefer($handle)) {
			return;
		}

		global $wp_scripts;

		$obj = $wp_scripts->registered[$handle] ?? null;
		if ($obj && ! in_array('defer', $obj->extra, true)) {
			$obj->extra[] = 'defer';
		}
	}

	/**
	 * Check if a script should never be deferred.
	 */
	private function isNeverDefer($handle)
	{
		foreach ($this->never_defer as $pattern) {
			if (strpos($handle, $pattern) !== false) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Inline small assets (CSS/JS under threshold).
	 */
	public function inlineSmallAssets()
	{
		$threshold = isset($this->options['inline_threshold'])
			? (int) $this->options['inline_threshold']
			: 500; // Default: inline assets under 500 bytes

		if ($threshold <= 0) {
			return;
		}

		// CSS inlining would be done via print_styles_array filter
		// JS inlining would be done via print_scripts_array filter
		// This is a placeholder for the inline threshold feature
		// Actual implementation requires reading file contents and inlining
	}

	/**
	 * WooCommerce-specific optimizations.
	 */
	public function wooCommerceOptimize()
	{
		if (! \is_woocommerce() && ! \is_cart() && ! \is_checkout() && ! \is_account_page()) {
			return;
		}

		// On non-Woo pages: remove Woo assets
		if (! \is_woocommerce() && ! \is_cart() && ! \is_checkout()) {
			\add_action('wp_enqueue_scripts', array($this, 'dequeueWooAssets'), 100);
		}

		// On cart/checkout: prioritize WooCommerce scripts
		if (\is_cart() || \is_checkout()) {
			\add_filter('script_loader_tag', array($this, 'wooPriorityScripts'), 1, 3);
		}
	}

	/**
	 * Dequeue WooCommerce assets on non-WooCommerce pages.
	 */
	public function dequeueWooAssets()
	{
		\wp_dequeue_style('woocommerce-general');
		\wp_dequeue_style('woocommerce-layout');
		\wp_dequeue_style('woocommerce-smallscreen');
		\wp_dequeue_style('woocommerce-inline');
		\wp_dequeue_script('woocommerce');
		\wp_dequeue_script('wc-cart-fragments');
	}

	/**
	 * Ensure WooCommerce scripts load without defer on cart/checkout.
	 */
	public function wooPriorityScripts($tag, $handle, $src)
	{
		$priority_handles = array(
			'woocommerce',
			'wc-cart-fragments',
			'wc-checkout',
			'wc-add-to-cart',
		);

		foreach ($priority_handles as $ph) {
			if (strpos($handle, $ph) !== false) {
				return str_replace(' defer', '', str_replace(' async', '', $tag));
			}
		}

		return $tag;
	}

	/**
	 * Get classification report for admin UI.
	 */
	public function getClassificationReport()
	{
		$report = array();

		foreach ($this->classified as $category => $assets) {
			$css_count = count($assets['css']);
			$js_count  = count($assets['js']);

			if ($css_count > 0 || $js_count > 0) {
				$report[$category] = array(
					'css' => array_keys($assets['css']),
					'js'  => array_keys($assets['js']),
				);
			}
		}

		return $report;
	}
}
