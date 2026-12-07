<?php

namespace VNSPO\Services\Optimization\Assets;

defined('ABSPATH') || exit;

/**
 * EnhancedLazyLoad — Modern Native Lazy Loading Engine.
 *
 * Features:
 * - 100% Native Browser Lazy Loading for images & iframes (loading="lazy", decoding="async")
 * - Above-the-fold exclusion (VPI - Viewport Images Priority)
 * - LCP Candidate protection (fetchpriority="high", loading="eager")
 * - Zero JS payload for standard images (Preserves Preload Scanner, 0 CLS, optimal INP)
 * - Optional lightweight IntersectionObserver only for CSS background-images (.lazy-bg)
 *
 * @since Tier 1 Upgrade
 */
class EnhancedLazyLoad
{
	use EnhancedLazyLoadScript;
	use EnhancedLazyLoadFilter;
	use EnhancedLazyLoadContent;

	/**
	 * Constructor.
	 */
	public function __construct()
	{
		$options = \get_option('vnspo_options', array());

		if (empty($options['lazy_load_v2'])) {
			return;
		}

		$this->registerHooks();
	}

	/**
	 * Register WordPress hooks.
	 */
	private function registerHooks()
	{
		// Frontend only — strict check
		if ( \is_admin() ) {
			return;
		}

		\add_action('wp_enqueue_scripts', array($this, 'enqueueAssets'));
		\add_filter('wp_get_attachment_image_attributes', array($this, 'filterImageAttributes'), 20, 3);
		\add_filter('the_content', array($this, 'processContent'), 20);
		\add_filter('post_thumbnail_html', array($this, 'processThumbnailHtml'), 20);

		// Output buffer to catch Elementor/page-builder images not passing through the_content
		\add_action('template_redirect', array($this, 'startOutputBuffer'), 5);
	}

	/**
	 * Enqueue lazy load assets.
	 */
	public function enqueueAssets()
	{
		$options = \get_option('vnspo_options', array());

		// In Modern Native Mode: images and iframes use browser-native loading="lazy",
		// so no client-side JS observer is required for standard images.
		// Only enqueue the lightweight script if CSS background-image lazy loading is specifically enabled.
		if (empty($options['lazy_backgrounds'])) {
			return;
		}

		$inline_script = $this->buildInlineScript($options);

		// Inline the script safely using WordPress core helper.
		wp_print_inline_script_tag($inline_script, array('id' => 'vnspo-lazyload-init'));
	}
}
