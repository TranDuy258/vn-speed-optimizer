<?php

namespace VNSPO\Services\SEO;

if (! defined('ABSPATH')) {
	exit;
}

/**
 * Class SmartAccessibility
 *
 * Automatically fixes common Lighthouse/PageSpeed Insights accessibility and SEO issues.
 */
class SmartAccessibility
{


	public function __construct()
	{
		add_action('init', array($this, 'init_features'));
	}

	public function init_features()
	{
		$options = get_option('vnspo_options', array());

		// 1. Fix Image Aspect Ratios & Missing Dimensions
		if (! empty($options['fix_img_dimensions'])) {
			add_action('wp_head', array($this, 'inject_image_ratio_css'));
			add_action('wp_footer', array($this, 'inject_image_ratio_js'));
		}

		// 2. Fix Touch Targets (Mobile Tap Targets)
		if (! empty($options['fix_touch_targets'])) {
			add_action('wp_head', array($this, 'inject_touch_target_css'));
		}

		// 3. Fix Empty Links / Missing Aria Labels
		if (! empty($options['fix_empty_links'])) {
			add_action('wp_footer', array($this, 'inject_aria_label_fixer'));
		}

		// 4. Auto Meta Description (Basic SEO)
		if (! empty($options['auto_meta_desc'])) {
			add_action('wp_head', array($this, 'add_auto_meta_description'), 1);
		}
	}

	/**
	 * Fix 1: Image Aspect Ratios
	 * Forces images to respect their natural aspect ratio to avoid distortion.
	 */
	public function inject_image_ratio_css()
	{
		echo '<style id="vnspo-img-fix">
            /* VNSPO: Fix Image Aspect Ratios */
            img { height: auto; max-width: 100%; }
            /* Specific fix for Flatsome Logo if present */
            .header-logo-dark, .header-logo img { height: auto !important; }
        </style>';
	}

	public function inject_image_ratio_js()
	{
?>
		<script>
			(function() {
				// VNSPO: Add width/height to images missing them to reduce CLS
				document.addEventListener('DOMContentLoaded', function() {
					// Exclude icons, Flatsome icon boxes, and small decorative images
					// Added .icon-box-img, .box-image, .attachment-original to exclusions
					var imgs = document.querySelectorAll('img:not([width]):not([height]):not(.img-dv):not(.icon):not(.star-icon):not(.attachment-original)');
					imgs.forEach(function(img) {
						// Double check parent classes for Flatsome Icon Boxes or specific interactive elements
						if (img.closest('.icon-box-img') || img.closest('.box-image') || img.closest('.nav-dropdown')) {
							return;
						}

						if (img.naturalWidth > 0) {
							img.setAttribute('width', img.naturalWidth);
							img.setAttribute('height', img.naturalHeight);
						} else {
							img.onload = function() {
								// Double check on load as well
								if (this.closest('.icon-box-img') || this.closest('.box-image')) return;

								this.setAttribute('width', this.naturalWidth);
								this.setAttribute('height', this.naturalHeight);
							}
						}
					});
				});
			})();
		</script>
	<?php
	}

	/**
	 * Fix 2: Touch Targets
	 * Increases padding/margin for small links to meet 48x48px guidelines roughly.
	 */
	public function inject_touch_target_css()
	{
		// VNSPO: Fix Touch Targets (Removed aggressive global styles to prevent menu breakage)
		/*
		echo '<style id="vnspo-touch-fix">
			@media (max-width: 768px) {
				.entry-content a, .entry-content button,
				.comment-content a, .widget a {
					min-height: 44px;
					min-width: 44px;
					display: inline-block; // Changed from inline-flex to be safer
					align-items: center;
				}
			}
		</style>';
		*/
	}

	public function inject_aria_label_fixer()
	{
	?>
		<script>
			(function() {
				document.addEventListener('DOMContentLoaded', function() {
					var links = document.querySelectorAll('a');
					links.forEach(function(link) {
						// Skip if it is a menu toggle or has aria-haspopup (like dropdowns) - fixes "Báo Giá" menu issue
						if (link.hasAttribute('aria-haspopup') || link.classList.contains('nav-top-link')) {
							return;
						}

						// Check if link has no text content
						if (!link.textContent.trim() && !link.getAttribute('aria-label') && !link.getAttribute('title')) {
							// Try to find an image alt
							var img = link.querySelector('img');
							if (img && img.alt) {
								link.setAttribute('aria-label', img.alt);
							} else {
								// Fallback to generic "Link to..." or href
								var href = link.getAttribute('href');
								if (href) {
									// Extract last part of URL
									var parts = href.replace(/\/$/, '').split('/');
									var last = parts[parts.length - 1];
									if (last) link.setAttribute('aria-label', 'Link to ' + last);
									else link.setAttribute('aria-label', 'Home');
								}
							}
						}
					});
				});
			})();
		</script>
<?php
	}

	/**
	 * Fix 4: Auto Meta Description
	 * Generates a meta description from post content if missing.
	 */
	public function add_auto_meta_description()
	{
		// Only on single posts/pages
		if (! is_singular()) {
			return;
		}

		// Check if description already exists (by other plugins like Yoast/RankMath)
		// This is a naive check, looking at the output buffer would be harder.
		// Instead, we hook early (priority 1) and hope we are first, or check standard hooks.
		// Actually, safer to check if known SEO plugins are active.
		if (defined('WPSEO_VERSION') || defined('RANK_MATH_VERSION')) {
			return;
		}

		global $post;
		if (empty($post->post_excerpt) && empty($post->post_content)) {
			return;
		}

		// Use excerpt if available, else trim content
		$desc = ! empty($post->post_excerpt) ? $post->post_excerpt : wp_trim_words($post->post_content, 30, '...');
		$desc = esc_attr(\wp_strip_all_tags(strip_shortcodes($desc)));

		if (! empty($desc)) {
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Already escaped with esc_attr() on line 184
			echo '<meta name="description" content="' . $desc . '" />' . "\n";
		}
	}
}
