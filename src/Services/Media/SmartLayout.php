<?php

namespace VNSPO\Services\Media;

if (! defined('ABSPATH')) {
	exit;
}

/**
 * Class SmartLayout
 *
 * "NASA Tech" - Automated Layout & CLS Optimization.
 * Automatically injects width/height and contain-intrinsic-size to prevent layout shifts.
 */
class SmartLayout
{


	public function __construct()
	{
		add_action('init', array($this, 'init_hooks'));
	}

	public function init_hooks()
	{
		$options = get_option('vnspo_options', array());
		if (empty($options['smart_layout'])) {
			return;
		}

		// 1. Add contain-intrinsic-size
		add_filter('wp_get_attachment_image_attributes', array($this, 'add_intrinsic_size'), 10, 3);

		// 2. Process content to fix missing dimensions
		\add_filter('the_content', array($this, 'fix_content_images'), 99);

		// 3. Font Display Swap
		\add_action('wp_head', array($this, 'force_font_swap'), 1);

		// 4. Smart Access (Accessibility)
		\add_action('wp_enqueue_scripts', array($this, 'enqueue_smart_access'));

		// 5. Smart Fonts (CLS Fallback)
		\add_action('wp_head', array($this, 'inject_font_fallback'), 5);
	}

	public function enqueue_smart_access()
	{
		\wp_enqueue_script(
			'vnspo-smart-access',
			VNSPO_URL . 'assets/js/vnspo-access.js',
			array(),
			VNSPO_VERSION,
			true // Footer
		);
	}

	public function add_intrinsic_size($attr, $attachment, $size)
	{
		// Native WP hook handling
		$meta = wp_get_attachment_metadata($attachment->ID);
		if (! empty($meta['width']) && ! empty($meta['height'])) {
			$style_rule    = "contain-intrinsic-size: {$meta['width']}px {$meta['height']}px; content-visibility: auto;";
			$attr['style'] = isset($attr['style']) ? $attr['style'] . ' ' . $style_rule : $style_rule;
		}
		return $attr;
	}

	public function force_font_swap()
	{
		echo '<style>@font-face{font-display:swap !important;}</style>';
	}

	/**
	 * Smart LCP: Optimize the first image in content
	 */
	private $lcp_found = false;

	/**
	 * Smart Fonts: Fallback & CLS Reduction
	 */
	public function inject_font_fallback()
	{
		$options = get_option('vnspo_options', array());

		// Only run if enabled
		if (empty($options['smart_fonts'])) {
			return;
		}

		$primary_font    = ! empty($options['smart_fonts_name']) ? $options['smart_fonts_name'] : 'Lato';
		$fallback_system = 'sans-serif'; // Default to Arial-like

		// Presets for Google Fonts (Common in Flatsome)
		$presets = array(
			'Lato'      => array(
				'src'      => 'local("Arial")',
				's_adjust' => '100%',
				'ascent'   => '98%', // Tuned for Lato
				'descent'  => '20%',
				'gap'      => '0%',
			),
			'Roboto'    => array(
				'src'      => 'local("Arial")',
				's_adjust' => '100%',
				'ascent'   => '92.8%',
				'descent'  => '24.4%',
				'gap'      => '0%',
			),
			'Poppins'   => array(
				'src'      => 'local("Arial")',
				's_adjust' => '100%',
				'ascent'   => '105%',
				'descent'  => '35%',
				'gap'      => '10%',
			),
			'Open Sans' => array(
				'src'      => 'local("Arial")',
				's_adjust' => '100%',
				'ascent'   => '106.9%',
				'descent'  => '29.3%',
				'gap'      => '0%',
			),
		);

		// Use preset or default to "Generic Sans" mapping
		$metric = isset($presets[$primary_font]) ? $presets[$primary_font] : $presets['Lato'];

		$css = "
        /* Smart Font Fallback for {$primary_font} */
        @font-face {
            font-family: '{$primary_font}-fallback';
            src: {$metric['src']};
            size-adjust: {$metric['s_adjust']};
            ascent-override: {$metric['ascent']};
            descent-override: {$metric['descent']};
            line-gap-override: {$metric['gap']};
        }
        
        /* Force Fallback Stack */
        body, h1, h2, h3, h4, h5, h6, p, a, li, span, div {
            font-family: '{$primary_font}', '{$primary_font}-fallback', {$fallback_system};
        }
        ";

		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Safe CSS output, already minified
		echo '<style id="vnspo-smart-fonts">' . $this->minifyCSS($css) . '</style>';
	}

	private function minifyCSS($css)
	{
		$css = preg_replace('/\s+/', ' ', $css);
		return str_replace(array(' {', '{ ', ' }', '; ', ': '), array('{', '{', '}', ';', ':'), trim($css));
	}

	public function fix_content_images($content)
	{
		if (! is_string($content)) {
			return $content;
		}

		// Callback to process each <img> tag
		return preg_replace_callback(
			'/<img([^>]+)>/i',
			function ($matches) {
				$raw_attrs = $matches[1];
				$full_tag  = $matches[0];
				$is_lcp    = false;

				// Detect First Image (LCP Candidate)
				if (! $this->lcp_found) {
					$this->lcp_found = true;
					$is_lcp          = true;
				}

				// 1. LCP Optimization (Priority)
				if ($is_lcp) {
					// Remove lazy loading
					$full_tag = str_replace('loading="lazy"', '', $full_tag);
					$full_tag = str_replace('decoding="async"', '', $full_tag); // Optional: synchronous decoding for LCP is sometimes faster, but async is generally safer. keeping standard.

					// Inject Priority Attributes
					$lcp_attrs = ' fetchpriority="high" loading="eager" data-no-lazy="1" data-skip-lazy="1"';

					if (stripos($raw_attrs, 'class=') !== false) {
						// Add skip-lazy class if needed by some themes
						$full_tag = preg_replace('/class=["\'](.*?)["\']/', 'class="$1 skip-lazy no-lazy"', $full_tag);
					}

					$full_tag = str_replace('<img', '<img' . $lcp_attrs, $full_tag);
				}

				// 2. NASA Layout Fix (Dimensions)
				// If width/height already exist, just ensure containment is present
				if (preg_match('/width=["\']\d+["\']/', $raw_attrs) && preg_match('/height=["\']\d+["\']/', $raw_attrs)) {
					if (preg_match('/width=["\'](\d+)["\']/', $raw_attrs, $w) && preg_match('/height=["\'](\d+)["\']/', $raw_attrs, $h)) {
						if (strpos($raw_attrs, 'contain-intrinsic-size') === false) {
							$style = "contain-intrinsic-size: {$w[1]}px {$h[1]}px; content-visibility: auto;";
							if (stripos($full_tag, 'style=') !== false) {
								$full_tag = preg_replace('/style=["\'](.*?)["\']/', 'style="$1 ' . $style . '"', $full_tag);
							} else {
								$full_tag = str_replace('<img', '<img style="' . $style . '"', $full_tag);
							}
						}
					}
					return $full_tag;
				}

				// 3. Dimensions MISSING: Attempt to find ID and Inject via WP Meta
				if (preg_match('/wp-image-(\d+)/', $raw_attrs, $id_match)) {
					$attachment_id = (int) $id_match[1];
					$meta          = \wp_get_attachment_metadata($attachment_id);

					if (! empty($meta['width']) && ! empty($meta['height'])) {
						$w = $meta['width'];
						$h = $meta['height'];

						// Inject attributes
						$to_inject = ' width="' . $w . '" height="' . $h . '"';
						$style     = "contain-intrinsic-size: {$w}px {$h}px; content-visibility: auto; aspect-ratio: {$w}/{$h};";

						if (stripos($full_tag, 'style=') !== false) {
							$full_tag = preg_replace('/style=["\'](.*?)["\']/', 'style="$1 ' . $style . '"', $full_tag);
							$full_tag = str_replace('<img', '<img' . $to_inject, $full_tag);
						} else {
							$full_tag = str_replace('<img', '<img' . $to_inject . ' style="' . $style . '"', $full_tag);
						}
						return $full_tag;
					}
				}

				return $full_tag;
			},
			$content
		);
	}
}
