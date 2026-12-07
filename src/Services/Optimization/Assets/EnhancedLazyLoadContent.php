<?php

namespace VNSPO\Services\Optimization\Assets;

defined('ABSPATH') || exit;

/**
 * EnhancedLazyLoadContent Trait
 *
 * Handles content processing and HTML tag manipulation for Modern Native Lazy Loading.
 * Preserves original src/srcset so browser Preload Scanner operates at full performance.
 *
 * @since 1.2.0
 */
trait EnhancedLazyLoadContent
{
	/**
	 * Process the_content to add native lazy load attributes to images and iframes.
	 *
	 * @param string $content Post content HTML.
	 * @return string
	 */
	public function processContent($content)
	{
		if (empty($content)) {
			return $content;
		}

		$options = \get_option('vnspo_options', array());

		if (empty($options['lazy_images'])) {
			return $content;
		}

		// Use WP_HTML_Tag_Processor if available (WP 6.2+)
		if (class_exists('\WP_HTML_Tag_Processor')) {
			return $this->processContentModern($content, $options);
		}

		// Fallback to regex for older WP versions
		return $this->processContentLegacy($content, $options);
	}

	/**
	 * Process content using WP_HTML_Tag_Processor (WP 6.2+).
	 *
	 * @param string $content Post content.
	 * @param array  $options Plugin options.
	 * @return string
	 */
	private function processContentModern($content, $options)
	{
		$tags = new \WP_HTML_Tag_Processor($content);
		$img_count = 0;

		while ($tags->next_tag()) {
			$tag_name = $tags->get_tag();

			if ($tag_name === 'IMG') {
				$src = $tags->get_attribute('src');
				if (empty($src) || $this->isExcludedSrc($src, $options) || $this->isPlaceholderSrc($src)) {
					continue;
				}

				// Skip images explicitly excluded from lazy loading or flagged as LCP
				if ($tags->get_attribute('data-vnspo-no-lazy') || $tags->get_attribute('data-vnspo-lcp')) {
					continue;
				}

				$loading = $tags->get_attribute('loading');
				$fetchpriority = $tags->get_attribute('fetchpriority');

				// Skip if already explicitly set to eager
				if ($loading === 'eager' || $fetchpriority === 'high') {
					continue;
				}

				// Check VPI limit (Viewport Images Priority: first 1-3 images load eagerly)
				++$img_count;
				if (! empty($options['lazy_vpi']) && $img_count <= 3) {
					$tags->set_attribute('loading', 'eager');
					$tags->set_attribute('decoding', 'async');
					if ($img_count === 1 && $fetchpriority === null) {
						$tags->set_attribute('fetchpriority', 'high');
					}
					continue;
				}

				// Native Lazy Loading Standard:
				// Keep src and srcset intact!
				$tags->set_attribute('loading', 'lazy');
				if ($tags->get_attribute('decoding') === null) {
					$tags->set_attribute('decoding', 'async');
				}
				$tags->set_attribute('data-vnspo-lazy-processed', '1');
			}

			if ($tag_name === 'IFRAME' && ! empty($options['lazy_iframes'])) {
				$src = $tags->get_attribute('src');
				if (empty($src) || $this->isExcludedSrc($src, $options)) {
					continue;
				}

				// Native lazy load for iframes
				$tags->set_attribute('loading', 'lazy');
				$tags->set_attribute('data-vnspo-lazy-processed', '1');
			}
		}

		return $tags->get_updated_html();
	}

	/**
	 * Process content using regex fallback (WP < 6.2).
	 *
	 * @param string $content Post content.
	 * @param array  $options Plugin options.
	 * @return string
	 */
	private function processContentLegacy($content, $options)
	{
		$img_count = 0;

		// Process images
		$content = preg_replace_callback(
			'/<img\s+([^>]*?)>/i',
			function ($matches) use ($options, &$img_count) {
				$tag = $matches[0];
				$attrs = $matches[1];

				if (strpos($attrs, 'data-vnspo-no-lazy') !== false || strpos($attrs, 'data-vnspo-lcp') !== false) {
					return $tag;
				}

				// Extract src
				if (! preg_match('/\ssrc=["\']?([^\s"\']*)["\']?/i', $tag, $m)) {
					return $tag;
				}
				$src = $m[1];

				if (empty($src) || $this->isExcludedSrc($src, $options) || $this->isPlaceholderSrc($src)) {
					return $tag;
				}

				if (preg_match('/\bloading=["\']eager["\']/i', $attrs) || preg_match('/\bfetchpriority=["\']high["\']/i', $attrs)) {
					return $tag;
				}

				++$img_count;
				if (! empty($options['lazy_vpi']) && $img_count <= 3) {
					$extra = ($img_count === 1 && stripos($attrs, 'fetchpriority') === false) ? ' fetchpriority="high"' : '';
					$tag = preg_replace('/\s+loading=["\']lazy["\']/i', '', $tag);
					$tag = preg_replace('/<img\s+/i', '<img loading="eager"' . $extra . ' decoding="async" ', $tag);
					return $tag;
				}

				// Native lazy load: add loading="lazy" and decoding="async" without changing src
				if (stripos($attrs, 'loading=') === false) {
					$tag = preg_replace('/<img\s+/i', '<img loading="lazy" ', $tag);
				}
				if (stripos($attrs, 'decoding=') === false) {
					$tag = preg_replace('/<img\s+/i', '<img decoding="async" ', $tag);
				}

				return $tag;
			},
			$content
		);

		// Process iframes
		if (! empty($options['lazy_iframes'])) {
			$content = preg_replace_callback(
				'/<iframe\s+([^>]*?)>/i',
				function ($matches) use ($options) {
					$tag = $matches[0];
					$attrs = $matches[1];

					if (stripos($attrs, 'loading=') === false) {
						$tag = preg_replace('/<iframe\s+/i', '<iframe loading="lazy" ', $tag);
					}

					return $tag;
				},
				$content
			);
		}

		return $content;
	}

	/**
	 * Process post thumbnail HTML.
	 *
	 * @param string $html Post thumbnail HTML.
	 * @return string
	 */
	public function processThumbnailHtml($html)
	{
		$options = \get_option('vnspo_options', array());

		if (empty($options['lazy_images'])) {
			return $html;
		}

		// Featured thumbnails are above-the-fold candidates
		// Strip any loading="lazy" that WP core might have attached
		$html = preg_replace('/\s+loading=["\']lazy["\']/i', '', $html);

		if (stripos($html, 'loading=') === false) {
			$html = preg_replace('/(\s?src=["\'][^"\']+["\'])/', '$1 loading="eager"', $html, 1);
		}
		if (stripos($html, 'fetchpriority=') === false) {
			$html = preg_replace('/(\s?src=["\'][^"\']+["\'])/', '$1 fetchpriority="high"', $html, 1);
		}
		if (stripos($html, 'decoding=') === false) {
			$html = preg_replace('/(\s?src=["\'][^"\']+["\'])/', '$1 decoding="async"', $html, 1);
		}

		return $html;
	}

	/**
	 * Check if a source URL is from an excluded domain.
	 *
	 * @param string $src Image source URL.
	 * @param array  $options Plugin options.
	 * @return bool
	 */
	private function isExcludedSrc($src, $options)
	{
		if (empty($src)) {
			return true;
		}

		$excluded_domains = isset($options['lazy_excluded_domains']) ? $options['lazy_excluded_domains'] : '';
		if (empty($excluded_domains)) {
			return false;
		}

		$domains = array_filter(array_map('trim', explode(',', $excluded_domains)));
		foreach ($domains as $domain) {
			if (!empty($domain) && strpos($src, $domain) !== false) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Check if a source URL is a placeholder.
	 *
	 * @param string $src Image source URL.
	 * @return bool
	 */
	private function isPlaceholderSrc($src)
	{
		if (empty($src)) {
			return true;
		}

		// Check for data URIs, SVG placeholders, or known placeholder paths
		return strpos($src, 'data:image/') === 0 ||
		       strpos($src, 'placeholder.svg') !== false ||
		       strpos($src, '/img/placeholder') !== false;
	}
}
