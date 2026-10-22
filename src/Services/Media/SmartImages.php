<?php

namespace VNSPO\Services\Media;

if (! defined('ABSPATH')) {
	exit;
}

/**
 * Class SmartImages
 *
 * "Smart Media" - Optimization for Images via CDN/Cloudflare.
 * Rewrites image URLs to use a global CDN or Cloudflare Worker for compression and WebP/AVIF delivery.
 * Uses WP_HTML_Tag_Processor (WP 6.2+) for 100% safe parsing.
 *
 * @package VNSPO\Services\Media
 * @since 1.2.0
 */
class SmartImages
{

	private $cdn_url = 'https://images.weserv.nl/?url='; // Free Global Image CDN (Cloudflare-backed)

	public function __construct()
	{
		$options = get_option('vnspo_options', array());

		// Check Agreement first (Strict Compliance)
		if (empty($options['smart_images_agreement'])) {
			return;
		}

		// Only run if enabled
		if (empty($options['smart_images'])) {
			return;
		}

		// Allow custom CDN URL
		if (! empty($options['smart_images_url'])) {
			$this->cdn_url = $options['smart_images_url'];
		}

		// Hook into content
		add_filter('the_content', array($this, 'process_images'), 999);

		// Real-Time Image Tracker (Frontend)
		add_action('wp_enqueue_scripts', array($this, 'enqueue_tracker'));
	}

	/**
	 * Enqueue Real-Time Tracker
	 */
	public function enqueue_tracker()
	{
		if (is_admin()) {
			return;
		}

		if (current_user_can('manage_options')) {
			\wp_enqueue_script(
				'vnspo-image-tracker',
				VNSPO_PLUGIN_URL . 'assets/js/admin-tracker.js',
				array('jquery'),
				VNSPO_VERSION,
				true
			);

			\wp_localize_script(
				'vnspo-image-tracker',
				'vnspo_tracker',
				array(
					'ajaxurl' => \admin_url('admin-ajax.php'),
					'nonce'   => \wp_create_nonce('vnspo_tracker'),
				)
			);
		}
	}

	/**
	 * Process Content Images using WP_HTML_Tag_Processor
	 */
	public function process_images($content)
	{
		// Require WP 6.2+
		if (! class_exists('WP_HTML_Tag_Processor')) {
			return $content;
		}

		$tags   = new \WP_HTML_Tag_Processor($content);
		$count  = 0;
		$domain = \wp_parse_url(home_url(), PHP_URL_HOST);

		// Detect LCP Context (Simplistic check for single post main loop)
		$is_lcp_context = is_singular() && in_the_loop() && is_main_query();

		// Loop through all tags (we care about IMG and IFRAME)
		while ($tags->next_tag(array('tag_name' => array('IMG', 'IFRAME')))) {
			$tag_name = $tags->get_tag();

			// ---------------------------------------------------------
			// IFRAME Optimization
			// ---------------------------------------------------------
			// ---------------------------------------------------------
			// IFRAME Optimization
			// ---------------------------------------------------------
			if ($tag_name === 'IFRAME') {
				// Skip Lazy Load for Google Maps (Fix "Map error" / "Map not showing")
				// Google Maps embeds often fail if lazy loaded or if attributes are messed with
				$src = $tags->get_attribute('src');
				if ($src && (strpos($src, 'google.com') !== false || strpos($src, 'maps.google') !== false)) {
					// Do NOT add loading="lazy". In fact, remove it if present to be safe.
					$tags->remove_attribute('loading');
					continue;
				}

				if (! $tags->get_attribute('loading')) {
					$tags->set_attribute('loading', 'lazy');
				}
				continue;
			}

			// ---------------------------------------------------------
			// IMG Optimization
			// ---------------------------------------------------------
			if ($tag_name === 'IMG') {
				++$count;
				$src = $tags->get_attribute('src');

				if (! $src) {
					continue;
				}

				// 1. Identify if Internal Image
				// If src starts with slash (relative) or contains our domain
				$is_internal = (strpos($src, '/') === 0) || (strpos($src, $domain) !== false);

				// 2. CDN Rewrite (Only internal images)
				if ($is_internal) {
					// Resolve relative URL
					if (strpos($src, '/') === 0) {
						$full_src = home_url($src);
					} else {
						$full_src = $src;
					}

					$new_src = $this->get_cdn_url($full_src);
					$tags->set_attribute('src', $new_src);

					// Handle srcset if present (Complex, skipping for now to keep it safe, or just clear it)
					// Clearing srcset is safer if we don't rewrite it, otherwise browser might pick original
					// For Weserv/Edge, we want strict control.
					if ($tags->get_attribute('srcset')) {
						// TODO: Implement advanced srcset rewriting.
						// For now, removing it ensures the optimized 'src' is used.
						// This might degrade responsive sizing but prioritizes format/compression optimization.
						$tags->remove_attribute('srcset');
					}
				}

				// 3. LCP vs Lazy Load
				$is_lcp_image = ($is_lcp_context && $count === 1);

				if ($is_lcp_image) {
					// LCP: High Priority, Eager Load, Sync Decoding
					$tags->set_attribute('fetchpriority', 'high');
					$tags->set_attribute('loading', 'eager');
					$tags->remove_attribute('decoding'); // Default is sync/auto
				} else {
					// Others: Lazy Load, Async Decoding
					if (! $tags->get_attribute('loading')) {
						$tags->set_attribute('loading', 'lazy');
					}
					if (! $tags->get_attribute('decoding')) {
						$tags->set_attribute('decoding', 'async');
					}
				}

				// 4. CLS: Add Missing Dimensions
				if (! $tags->get_attribute('width') || ! $tags->get_attribute('height')) {
					// Try to get ID from class "wp-image-123"
					$class = $tags->get_attribute('class');
					if ($class && preg_match('/wp-image-(\d+)/', $class, $matches)) {
						$attachment_id = intval($matches[1]);
						$meta          = wp_get_attachment_metadata($attachment_id);
						if (! empty($meta['width']) && ! empty($meta['height'])) {
							if (! $tags->get_attribute('width')) {
								$tags->set_attribute('width', $meta['width']);
							}
							if (! $tags->get_attribute('height')) {
								$tags->set_attribute('height', $meta['height']);
							}
						}
					}
				}
			}
		}

		// 5. CSS Background Images (Regex Fallback)
		// WP_HTML_Tag_Processor cannot parse <style> blocks or inline CSS properties comfortably.
		// We use a safe Regex to catch url('...') referencing local images.
		$content = preg_replace_callback(
			'/url\(\s*[\'"]?((?:https?:)?\/\/[^\'"\)]+\.(?:jpg|jpeg|png|gif|webp))[\'"]?\s*\)/i',
			function ($matches) use ($domain) {
				$url = $matches[1];

				// 5.1. Check Internal
				$is_internal = (strpos($url, '/') === 0) || (strpos($url, $domain) !== false);
				if (! $is_internal) {
					return $matches[0];
				}

				// 5.2. Resolve URL
				if (strpos($url, '/') === 0) {
					$full_url = home_url($url);
				} else {
					$full_url = $url;
				}

				// 5.3. Rewrite
				$new_url = $this->get_cdn_url($full_url);
				return "url('" . $new_url . "')";
			},
			$tags->get_updated_html()
		);

		return $content;
	}

	/**
	 * Helper: Generate CDN URL
	 */
	private function get_cdn_url($url)
	{
		// Remove Protocol for Weserv (needs pure host+path)
		// e.g. https://site.com/img.jpg -> site.com/img.jpg

		// Mode 1: Weserv (Default)
		if (strpos($this->cdn_url, 'weserv.nl') !== false) {
			$bare_url = preg_replace('/^https?:\/\//', '', $url);
			return $this->cdn_url . urlencode($bare_url) . '&output=webp&w=1200&q=80'; // Auto optimize
		}

		// Mode 2: Custom CDN/Cloudflare Worker (Prefix Mode)
		// e.g. https://edge.vn-nexus.com/image/https://site.com/img.jpg
		return $this->cdn_url . $url;
	}
	/**
	 * Static helper for other services (AssetOptimizer)
	 */
	public static function get_cdn_url_static($url, $options = array())
	{
		$instance = new self();
		// Manually hydrate config if passed
		if (! empty($options['smart_images_url'])) {
			$instance->cdn_url = $options['smart_images_url'];
		}
		return $instance->get_cdn_url($url);
	}
}
