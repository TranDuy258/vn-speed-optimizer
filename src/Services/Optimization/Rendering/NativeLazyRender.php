<?php

namespace VNSPO\Services\Optimization\Rendering;

defined('ABSPATH') || exit;

class NativeLazyRender
{


	// Default selectors common in WordPress themes
	private $defaults = array(
		'#comments',
		'#footer',
		'.footer-widgets',
		'.sidebar',
		'#secondary',
		'.related-posts',
	);

	public function __construct()
	{
		$options = \get_option('vnspo_options', array());

		// Only hook if enabled
		if (empty($options['enable_lazy_render'])) {
			return;
		}

		// Use wp_head to inject CSS (Safe & Native)
		\add_action('wp_head', array($this, 'inject_css'), 999);
	}

	public function inject_css()
	{
		if (\is_admin() || \is_feed()) {
			return;
		}

		// VNSPO: Exclude Contact Page to prevent Google Maps from breaking
		// Google Maps cannot calculate dimensions inside content-visibility: auto
		if (\is_page('lien-he') || \is_page('contact') || \is_page('lien-he-2')) {
			return;
		}

		// VNSPO: Check for Map blocks/shortcodes
		global $post;
		if ($post && (\has_shortcode($post->post_content, 'map') || \has_shortcode($post->post_content, 'google_map'))) {
			return;
		}

		$options = \get_option('vnspo_options', array());

		// Merge defaults with user inputs
		$selectors = $this->defaults;
		if (! empty($options['lazy_render_selectors'])) {
			$user      = array_map('trim', explode("\n", $options['lazy_render_selectors']));
			$selectors = array_merge($selectors, $user);
		}

		$selectors = array_unique(array_filter($selectors));
		if (empty($selectors)) {
			return;
		}

		// "content-visibility: auto" tells browser to skip rendering off-screen content
		// "contain-intrinsic-size" gives it a placeholder height to prevent scroll-bar jumping
		$rules = array();
		foreach ($selectors as $selector) {
			// Sanitize selector to prevent CSS injection
			$selector = \wp_strip_all_tags($selector);
			$rules[] = $selector . ' { content-visibility: auto; contain-intrinsic-size: 1px 1000px; }';
		}

		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo '<style id="vnspo-native-lazy-render">' . implode(' ', $rules) . '</style>';
	}
}
