<?php

namespace VNSPO\Services\Media;

if (! defined('ABSPATH')) {
	exit;
}

class LazyloadCSSBackgrounds
{

	public function __construct()
	{
		$options = \get_option('vnspo_options', array());

		// This is a "Medium" difficulty feature, usually enabled with general Lazy Load
		// or a specific checkbox. Let's assume it hooks into smart_images for now,
		// or we can add a specific toggle later.
		if (empty($options['smart_images'])) {
			return;
		}

		\add_action('template_redirect', array($this, 'startBuffering'), 2); // Priority 2 to run after others
		\add_action('wp_head', array($this, 'addStyles'));
	}

	private $bg_count = 0;

	public function startBuffering()
	{
		if (\is_admin() || \is_feed()) {
			return;
		}
		$this->bg_count = 0;
		\ob_start(array($this, 'lazyloadBackgrounds'));
	}

	public function lazyloadBackgrounds($html)
	{
		// 1. Flatsome Theme Specific Optimization (LCP Fix)
		// Flatsome uses <style> blocks with .bg.bg-loaded selectors, requiring JS to show the image.
		// We will rewrite the FIRST banner to show immediately via CSS.
		$html = $this->optimizeFlatsomeLCP($html);

		// 2. Standard Background Lazy Load
		// Regex to find style="...background-image: url(...)..."
		// Simplified Logic: Look for inline styles with background-image.

		$html = preg_replace_callback(
			'/(<[^>]+style=["\'][^"\']*background-image:\s*url\(([^)]+)\)[^"\']*["\'][^>]*>)/i',
			array($this, 'replaceCallback'),
			$html
		);

		return $html;
	}

	private function optimizeFlatsomeLCP($html)
	{
		// Find ALL occurrences of Flatsome's banner/section CSS pattern
		// Pattern: #banner-123 .bg.bg-loaded OR #section_123 .section-bg.bg-loaded { background-image: url(...) }
		if (preg_match_all('/([#\.][\w\-_]+\s+\.(?:bg|section-bg))\.bg-loaded(\s*\{\s*background-image\s*:\s*url\(\s*[\'"]?([^\)\'"]+)[\'"]?\s*\)\s*;?\s*\})/s', $html, $matches, PREG_SET_ORDER)) {

			$preload_injected = false;

			foreach ($matches as $match) {
				$full_match = $match[0];       // The whole CSS rule
				$selector_base = $match[1];    // #banner-123 .bg
				$rule_body = $match[2];        // { background-image: ... }
				$image_url_original = $match[3]; // The URL

				// 1. Rewrite CSS for ALL banners to remove .bg-loaded dependency
				// This ensures the Hero (whichever it is) shows immediately.
				$new_rule_body = str_replace('}', 'opacity: 1 !important; }', $rule_body);
				$new_css_rule = $selector_base . $new_rule_body;

				// 2. Preload ONLY the first Valid Image
				if (!$preload_injected && strpos($image_url_original, 'missing.jpg') === false) {

					// Optimize URL for Mobile/Performance (w=1200 -> w=1000, q=80 -> q=75)
					$image_url_optimized = str_replace(['&w=1200', '&q=80'], ['&w=1000', '&q=75'], $image_url_original);

					// FIX: Update the CSS rule to use the optimized image URL too!
					// This prevents double download (preload 1000px vs CSS 1200px)
					$new_rule_body = str_replace($image_url_original, $image_url_optimized, $new_rule_body);
					$new_css_rule = $selector_base . $new_rule_body;

					// Re-apply replacement with optimized CSS
					$html = str_replace($full_match, $new_css_rule, $html);

					$preload_tag = '<link rel="preload" href="' . $image_url_optimized . '" as="image" fetchpriority="high">';

					// 3. Inject Critical CSS for Slider Stability
					// Critical CSS: ONLY Navigation Z-Index Fix (Slider CSS removed to prevent conflicts)
					$critical_css = '<style id="vnspo-critical-lcp">
					/* FIX: Force Navigation/Header to appear above slider */
					.header-wrapper, .header-main, .nav-wrapper, .stuck, .sticky-wrapper, 
					nav.primary-menu, .nav-dropdown, .nav-dropdown-default { z-index: 9999 !important; }
				</style>';

					$injection = $preload_tag . "\n" . $critical_css;

					if (strpos($html, '<head>') !== false) {
						$html = str_replace('<head>', "<head>\n" . $injection, $html);
					} else {
						$html = $injection . "\n" . $html;
					}
					$preload_injected = true;
				} else {
					// For subsequent banners, just apply the opacity fix with original image
					// But we still need to apply the replacement!
					$html = str_replace($full_match, $new_css_rule, $html);
				}
			}
		}

		return $html;
	}

	public function replaceCallback($matches)
	{
		$tag = $matches[1];
		$url = trim($matches[2], '\'"');

		// 1. Skip if already lazy loaded
		if (strpos($tag, 'vnspo-bg-lazy') !== false) {
			return $tag;
		}

		// 2. Smart LCP Protection: Skip the first 2 background images (likely Hero/Banner)
		$this->bg_count++;
		if ($this->bg_count <= 2) {
			return $tag;
		}

		// 3. Skip specific classes that usually denote Hero sections (Double Safety)
		if (preg_match('/class=["\'][^"\']*(banner-bg|slider-bg|section-bg|hero-bg)[^"\']*["\']/i', $tag)) {
			return $tag;
		}

		// 4. Skip Google Maps / External Google URLs (Fix "Missing Map Images")
		if (strpos($url, 'google') !== false || strpos($url, 'maps.') !== false || strpos($url, 'gstatic') !== false) {
			return $tag;
		}

		// 5. Skip Map Containers (Broad match for common map plugins/themes, including Flatsome's .map-inner)
		if (preg_match('/class=["\'][^"\']*(google-map|map-canvas|acf-map|wp-block-map|map-inner|map-container|maps|geo-mashup-map)[^"\']*["\']/i', $tag)) {
			return $tag;
		}

		$new_tag = preg_replace('/style=["\'](.*?)background-image:\s*url\([^)]+\)(.*?)["\']/i', 'style="$1$2" data-bg="' . $url . '"', $tag);

		// Insert class
		$new_tag = preg_replace('/class=["\']([^"\']*)["\']/', 'class="$1 vnspo-bg-lazy"', $new_tag);
		if (strpos($new_tag, 'class=') === false) {
			$new_tag = str_replace('<div', '<div class="vnspo-bg-lazy"', $new_tag); // Simple hack for div; better to use regex to insert class attr if missing
			// Fallback: If no class, add it.
			$new_tag = preg_replace('/^<(\w+)\s/', '<$1 class="vnspo-bg-lazy" ', $new_tag);
		}

		return $new_tag;
	}

	public function addStyles()
	{
		echo '<style>.vnspo-bg-lazy { background-image: none !important; } .vnspo-bg-lazy.loaded { transition: background 0.3s; }</style>';
		echo '<script>
        document.addEventListener("DOMContentLoaded", function() {
            var bgs = document.querySelectorAll(".vnspo-bg-lazy");
            if ("IntersectionObserver" in window) {
                var observer = new IntersectionObserver(function(entries) {
                    entries.forEach(function(entry) {
                        if (entry.isIntersecting) {
                            var el = entry.target;
                            el.style.backgroundImage = "url(" + el.getAttribute("data-bg") + ")";
                            el.classList.add("loaded");
                            el.classList.remove("vnspo-bg-lazy");
                            observer.unobserve(el);
                        }
                    });
                });
                bgs.forEach(function(bg) { observer.observe(bg); });
            } else {
                // Fallback
                bgs.forEach(function(bg) { 
                    bg.style.backgroundImage = "url(" + bg.getAttribute("data-bg") + ")";
                    bg.classList.remove("vnspo-bg-lazy"); 
                });
            }
        });
        </script>';
	}
}
