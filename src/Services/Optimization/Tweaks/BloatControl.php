<?php

namespace VNSPO\Services\Optimization\Tweaks;

if (! defined('ABSPATH')) {
	exit;
}

/**
 * Class BloatControl
 *
 * Disables unnecessary WordPress features "Bloat" to save resources.
 * - Emojis (JS/CSS)
 * - Embeds (oEmbed JS)
 * - Dashicons (Frontend)
 * - Heartbeat (Frequency Control)
 *
 * @package VNSPO\Services
 * @since 1.3.0
 */
class BloatControl
{



	public function __construct()
	{
		$options = \get_option('vnspo_options', array());

		// 1. Disable Emojis
		if (! empty($options['disable_emojis'])) {
			\add_action('init', array($this, 'disable_emojis'));
		}

		// 2. Disable Embeds
		if (! empty($options['disable_embeds'])) {
			\add_action('init', array($this, 'disable_embeds'));
		}

		// 3. Disable Dashicons on Frontend
		if (! empty($options['disable_dashicons'])) {
			\add_action('wp_enqueue_scripts', array($this, 'disable_dashicons'), 100);
		}

		// 4. Heartbeat Control
		$heartbeat_freq = isset($options['heartbeat_limit']) ? (int) $options['heartbeat_limit'] : 0;
		if ($heartbeat_freq > 0) {
			\add_filter(
				'heartbeat_settings',
				function ($settings) use ($heartbeat_freq) {
					// If 0, no change. If 60, strict. If 999 (custom code for disable), we handle differently.
					$settings['interval'] = $heartbeat_freq;
					return $settings;
				}
			);
		}

		// 5. Disable XML-RPC
		if (! empty($options['disable_xmlrpc'])) {
			\add_filter('xmlrpc_enabled', '__return_false');
			\add_filter(
				'xmlrpc_methods',
				function ($methods) {
					unset($methods['pingback.ping']);
					return $methods;
				}
			);
		}

		// 6. Disable jQuery Migrate
		if (! empty($options['disable_jquery_migrate'])) {
			\add_action('wp_default_scripts', array($this, 'disable_jquery_migrate'));
		}

		// 7. Disable RSS Feeds
		if (! empty($options['disable_rss_feeds'])) {
			\add_action('init', array($this, 'disable_rss_feeds'));
		}

		// 8. Disable Block Library CSS
		if (! empty($options['disable_block_css'])) {
			\add_action('wp_enqueue_scripts', array($this, 'disable_block_css'), 100);
		}

		// 9. Smart Head Cleanup (Merged from SmartCleanup)
		if (! empty($options['smart_cleanup_head'])) {
			\add_action('init', array($this, 'cleanup_head_tags'));
		}

		// 10. WooCommerce Optimization (Merged from SmartCleanup)
		if (! empty($options['woo_optimize']) && class_exists('WooCommerce')) {
			\add_action('wp_enqueue_scripts', array($this, 'disable_woocommerce_scripts'), 99);
			\add_action('wp_enqueue_scripts', array($this, 'disable_cart_fragmentation'), 99);
		}
	}

	/**
	 * Disable Emojis
	 */
	public function disable_emojis()
	{
		\remove_action('wp_head', 'print_emoji_detection_script', 7);
		\remove_action('admin_print_scripts', 'print_emoji_detection_script');
		\remove_action('wp_print_styles', 'print_emoji_styles');
		\remove_action('admin_print_styles', 'print_emoji_styles');
		\remove_filter('the_content_feed', 'wp_staticize_emoji');
		\remove_filter('comment_text_rss', 'wp_staticize_emoji');
		\remove_filter('wp_mail', 'wp_staticize_emoji_for_email');
		\add_filter(
			'tiny_mce_plugins',
			function ($plugins) {
				if (\is_array($plugins)) {
					return \array_diff($plugins, array('wpemoji'));
				}
				return array();
			}
		);
		\add_filter(
			'wp_resource_hints',
			function ($urls, $relation_type) {
				if ('dns-prefetch' == $relation_type) {
					// phpcs:ignore PluginCheck.CodeAnalysis.Offloading.OffloadedContent -- URL pattern used for localizing/preconnect/blocking, not offloading.
					$emoji_svg_url = 'https://s.w.org/images/core/emoji/';
					$urls          = \array_diff($urls, array($emoji_svg_url));
				}
				return $urls;
			},
			10,
			2
		);
	}

	/**
	 * Disable Embeds
	 */
	public function disable_embeds()
	{
		// Remove the REST API endpoint.
		\remove_action('rest_api_init', 'wp_oembed_register_route');
		// Turn off oEmbed auto discovery.
		\add_filter('embed_oembed_discover', '__return_false');
		// Don't filter oEmbed results.
		\remove_filter('oembed_dataparse', 'wp_filter_oembed_result', 10);
		// Remove oEmbed discovery links.
		\remove_action('wp_head', 'wp_oembed_add_discovery_links');
		// Remove oEmbed-specific JavaScript from the front-end and back-end.
		\remove_action('wp_head', 'wp_oembed_add_host_js');
	}

	/**
	 * Disable Dashicons
	 */
	public function disable_dashicons()
	{
		if (! \is_user_logged_in()) {
			\wp_dequeue_style('dashicons');
		}
	}

	/**
	 * Disable jQuery Migrate
	 */
	public function disable_jquery_migrate($scripts)
	{
		if (! \is_admin() && isset($scripts->registered['jquery'])) {
			$script = $scripts->registered['jquery'];
			if ($script->deps) {
				$script->deps = \array_diff($script->deps, array('jquery-migrate'));
			}
		}
	}

	/**
	 * Disable RSS Feeds
	 */
	public function disable_rss_feeds()
	{
		\add_action('do_feed', array($this, 'disable_feed_redirect'), 1);
		\add_action('do_feed_rdf', array($this, 'disable_feed_redirect'), 1);
		\add_action('do_feed_rss', array($this, 'disable_feed_redirect'), 1);
		\add_action('do_feed_rss2', array($this, 'disable_feed_redirect'), 1);
		\add_action('do_feed_atom', array($this, 'disable_feed_redirect'), 1);
		\add_action('do_feed_rss2_comments', array($this, 'disable_feed_redirect'), 1);
		\add_action('do_feed_atom_comments', array($this, 'disable_feed_redirect'), 1);

		\remove_action('wp_head', 'feed_links_extra', 3);
		\remove_action('wp_head', 'feed_links', 2);
	}

	public function disable_feed_redirect()
	{
		// phpcs:ignore WordPress.WP.I18n.TextDomainMismatch
		\wp_die(\esc_html__('RSS Feeds are disabled on this site.', 'vn-speed-optimizer'), '', array('response' => 410));
	}

	/**
	 * Disable Block Library CSS
	 */
	public function disable_block_css()
	{
		\wp_dequeue_style('wp-block-library');
		\wp_dequeue_style('wp-block-library-theme');
		\wp_dequeue_style('wc-blocks-style'); // WooCommerce blocks
	}

	/**
	 * Cleanup Head Tags (RSD, WLW, Shortlink, Generator)
	 */
	public function cleanup_head_tags()
	{
		\remove_action('wp_head', 'wp_shortlink_wp_head', 10);
		\remove_action('wp_head', 'rsd_link');
		\remove_action('wp_head', 'wlwmanifest_link');
		\remove_action('wp_head', 'wp_generator');
		\remove_action('wp_head', 'feed_links_extra', 3);
	}

	/**
	 * Disable WooCommerce Scripts on non-Woo pages
	 */
	public function disable_woocommerce_scripts()
	{
		if (function_exists('is_woocommerce')) {
			if (is_woocommerce() || is_cart() || is_checkout() || is_account_page()) {
				return;
			}
		}

		$styles = array(
			'woocommerce-general',
			'woocommerce-layout',
			'woocommerce-smallscreen',
			'woocommerce_frontend_styles',
			'woocommerce_fancybox_styles',
			'woocommerce_chosen_styles',
			'woocommerce_prettyPhoto_css',
			'wc-blocks-style',
		);
		foreach ($styles as $style) {
			\wp_dequeue_style($style);
			\wp_deregister_style($style);
		}

		$scripts = array(
			'wc-add-to-cart',
			'woocommerce',
			'wc-add-to-cart-variation',
		);
		foreach ($scripts as $script) {
			\wp_dequeue_script($script);
			\wp_deregister_script($script);
		}
	}

	/**
	 * Disable Cart Fragmentation (AJAX Cart)
	 */
	public function disable_cart_fragmentation()
	{
		if (function_exists('is_woocommerce')) {
			\wp_dequeue_script('wc-cart-fragments');
		}
	}
}
