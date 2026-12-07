<?php

namespace VNSPO\Services\Media;

defined('ABSPATH') || exit;

/**
 * ImageDimensionsFixer v2 — Auto-add missing image dimensions + LQIP CLS fix.
 *
 * Enhanced from the original v1 with:
 * - LQIP placeholder injection when dimensions are available
 * - VPI (Viewport Images Priority): first 3 images get eager loading
 * - Background-image dimension support
 * - Better external URL handling
 * - CDN-aware path resolution
 *
 * Mirrors: WP Rocket media subsystem + SpeedyCache image handling + LiteSpeed media.cls.php
 *
 * @since Tier 1 Upgrade
 */
class ImageDimensionsFixer
{

	/**
	 * VPI limit — number of above-the-fold images to exclude from lazy load.
	 *
	 * @var int
	 */
	const VPI_LIMIT = 3;

	/**
	 * Cache TTL for dimension lookups (reduce repeated getimagesize calls).
	 *
	 * @var int
	 */
	const DIM_CACHE_TTL = DAY_IN_SECONDS;

	/**
	 * Constructor.
	 */
	public function __construct()
	{
		$options = \get_option('vnspo_options', array());

		if (empty($options['fix_img_dimensions']) && empty($options['lqip_placeholder'])) {
			return;
		}

		$this->registerHooks();
	}

	/**
	 * Register WordPress hooks.
	 */
	private function registerHooks()
	{
		if (\is_admin() && ! \wp_doing_ajax()) {
			return;
		}

		// Process HTML output
		\add_action('template_redirect', array($this, 'startBuffer'), 2);

		// Filter wp_get_attachment_image_attributes for featured images
		\add_filter('wp_get_attachment_image_attributes', array($this, 'filterAttachmentAttributes'), 20, 3);
	}

	/**
	 * Start output buffering.
	 */
	public function startBuffer()
	{
		// Skip for feeds, AJAX, cron
		if (\is_feed() || \wp_doing_ajax() || \wp_doing_cron()) {
			return;
		}

		if (\ob_get_level()) {
			\ob_start(array($this, 'processHtml'));
		}
	}

	/**
	 * Process HTML to add missing dimensions and LQIP placeholders.
	 *
	 * @param string $html Page HTML.
	 * @return string
	 */
	public function processHtml($html)
	{
		if (empty($html) || strlen($html) > 10 * 1024 * 1024) { // Skip pages > 10MB
			return $html;
		}

		$options = \get_option('vnspo_options', array());

		// ── LCP Image: Preload + mark above-the-fold ─────────────────
		if (! empty($options['lcp_preload_url'])) {
			$html = $this->markLcpImage($html, $options);
		}

		// ── VPI: Mark first N images as above-the-fold ─────────────────
		if (! empty($options['lazy_vpi'])) {
			$html = $this->markAboveTheFoldImages($html, $options);
		}

		// ── Add missing width/height to images ────────────────────────
		if (! empty($options['fix_img_dimensions'])) {
			$html = $this->addMissingDimensions($html, $options);
		}

		// ── Add LQIP placeholders ─────────────────────────────────────
		if (! empty($options['lqip_placeholder'])) {
			$html = $this->addLqipPlaceholders($html, $options);
		}

		return $html;
	}

	/**
	 * Filter attachment image attributes for featured images and post thumbnails.
	 *
	 * @param array $attr       Image attributes.
	 * @param object $attachment Attachment object.
	 * @param string $size      Size name.
	 * @return array
	 */
	public function filterAttachmentAttributes($attr, $attachment, $size)
	{
		if (\is_admin() && ! \wp_doing_ajax()) {
			return $attr;
		}

		$options = \get_option('vnspo_options', array());

		// VPI: Above-the-fold non-logo images get eager loading + high priority on the first real hero image
		if (! empty($options['lazy_vpi'])) {
			$src = isset($attr['src']) ? (string) $attr['src'] : '';
			$cls = isset($attr['class']) ? (string) $attr['class'] : '';
			$w   = isset($attr['width']) ? (int) $attr['width'] : 0;
			$h   = isset($attr['height']) ? (int) $attr['height'] : 0;
			$is_decorative = (bool) preg_match('/\b(logo|custom-logo|icon|avatar|emoji)\b/i', $cls . ' ' . $src)
				|| ($w > 0 && $w < 150)
				|| ($h > 0 && $h < 100);

			if (! $is_decorative) {
				static $vpi_counter = 0;
				++$vpi_counter;

				if ($vpi_counter <= self::VPI_LIMIT) {
					$attr['loading'] = 'eager';
					if ($vpi_counter === 1) {
						$attr['fetchpriority'] = 'high';
					}
					return $attr;
				}
			}
		}

		// Add missing dimensions
		if (! empty($options['fix_img_dimensions'])) {
			$attr = $this->ensureDimensions($attr, $attachment, $size);
		}

		// LQIP: Add placeholder
		if (! empty($options['lqip_placeholder'])) {
			$attr = $this->addLqipToAttributes($attr, $attachment, $options);
		}

		return $attr;
	}

	/**
	 * Mark the LCP (Largest Contentful Paint) image for priority loading.
	 *
	 * @param string $html    Page HTML.
	 * @param array  $options Plugin options.
	 * @return string
	 */
	private function markLcpImage($html, $options)
	{
		$lcp_url = isset($options['lcp_preload_url']) ? $this->normalizePreloadUrl($options['lcp_preload_url']) : '';
		if (! $lcp_url) {
			return $html;
		}

		if (class_exists('\WP_HTML_Tag_Processor')) {
			$tags = new \WP_HTML_Tag_Processor($html);

			while ($tags->next_tag(array('tag_name' => 'img'))) {
				$src = $tags->get_attribute('src');
				$srcset = $tags->get_attribute('srcset');
				$src = is_string($src) ? $src : '';
				$srcset = is_string($srcset) ? $srcset : '';

				if (strpos($src, $lcp_url) !== false || strpos($srcset, $lcp_url) !== false) {
					$tags->remove_attribute('loading');
					if ($tags->get_attribute('fetchpriority') === null) {
						$tags->set_attribute('fetchpriority', 'high');
					}
					if ($tags->get_attribute('decoding') === null) {
						$tags->set_attribute('decoding', 'sync');
					}
					$tags->set_attribute('data-vnspo-lcp', '1');
					break;
				}
			}

			$html = $tags->get_updated_html();

			if (strpos($html, 'data-vnspo-lcp') !== false) {
				$preload_tag = sprintf(
					'<link rel="preload" href="%s" as="image" fetchpriority="high" />',
					esc_url($lcp_url)
				);
				if (strpos($html, '</head>') !== false) {
					$html = str_replace('</head>', $preload_tag . '</head>', $html);
				}
			}
		} else {
			$html = preg_replace_callback(
				'/<img\s+([^>]*?)>/i',
				function ($matches) use ($lcp_url) {
					$tag = $matches[0];
					if (strpos($tag, $lcp_url) !== false) {
						$tag = preg_replace('/\s+loading=["\']lazy["\']/i', '', $tag);
						if (strpos($tag, 'fetchpriority') === false) {
							$tag = str_replace('<img ', '<img fetchpriority="high" ', $tag);
						}
						$tag = str_replace('<img ', '<img data-vnspo-lcp="1" ', $tag);
					}
					return $tag;
				},
				$html
			);
		}

		return $html;
	}

	/**
	 * Mark the first N images as above-the-fold (VPI).
	 *
	 * @param string $html    Page HTML.
	 * @param array  $options Plugin options.
	 * @return string
	 */
	private function markAboveTheFoldImages($html, $options)
	{
		$is_logo_or_small = static function ($src, $class_attr, $id_attr, $width, $height) {
			if (preg_match('/\b(logo|custom-logo|site-logo|icon|avatar|emoji)\b/i', $class_attr . ' ' . $id_attr . ' ' . $src)) {
				return true;
			}
			if (($width > 0 && $width < 150) || ($height > 0 && $height < 100)) {
				return true;
			}
			return false;
		};

		if (class_exists('\WP_HTML_Tag_Processor')) {
			$tags = new \WP_HTML_Tag_Processor($html);
			$count = 0;

			while ($tags->next_tag(array('tag_name' => 'img'))) {
				if ($tags->get_attribute('data-vnspo-atf') !== null) {
					continue;
				}
				$src = (string) $tags->get_attribute('src');
				if (! $src) {
					continue;
				}
				if ($this->isExcludedSrc($src, $options) || $this->isPlaceholderSrc($src)) {
					continue;
				}
				$class_attr = (string) $tags->get_attribute('class');
				$id_attr    = (string) $tags->get_attribute('id');
				$w          = (int) $tags->get_attribute('width');
				$h          = (int) $tags->get_attribute('height');
				if ($is_logo_or_small($src, $class_attr, $id_attr, $w, $h)) {
					continue;
				}

				++$count;
				if ($count <= self::VPI_LIMIT) {
					$tags->set_attribute('data-vnspo-atf', (string) $count);
					$tags->set_attribute('loading', 'eager');
					if ($count === 1) {
						$tags->set_attribute('fetchpriority', 'high');
					}
				}
			}

			return $tags->get_updated_html();
		}

		$count = 0;
		$html = preg_replace_callback(
			'/<img\s+([^>]*?)>/i',
			function ($matches) use ($options, &$count, $is_logo_or_small) {
				$tag = $matches[0];
				if (strpos($tag, 'data-vnspo-atf') !== false) {
					return $tag;
				}
				if (! preg_match('/src=["\']([^"\']+)["\']/', $tag, $src_m)) {
					return $tag;
				}
				if ($this->isExcludedSrc($src_m[1], $options) || $this->isPlaceholderSrc($src_m[1])) {
					return $tag;
				}
				$class_attr = preg_match('/class=["\']([^"\']*)["\']/i', $tag, $cm) ? $cm[1] : '';
				$id_attr    = preg_match('/id=["\']([^"\']*)["\']/i', $tag, $im) ? $im[1] : '';
				$w          = (int) $this->extractDimension($tag, 'width');
				$h          = (int) $this->extractDimension($tag, 'height');
				if ($is_logo_or_small($src_m[1], $class_attr, $id_attr, $w, $h)) {
					return $tag;
				}

				++$count;
				if ($count <= self::VPI_LIMIT) {
					$tag = preg_replace('/\s+loading=["\']lazy["\']/i', '', $tag);
					$extra = $count === 1 ? ' fetchpriority="high"' : '';
					$tag = preg_replace('/<img\s+/i', '<img loading="eager"' . $extra . ' data-vnspo-atf="' . $count . '" ', $tag);
				}
				return $tag;
			},
			$html
		);

		return $html;
	}

	/**
	 * Add missing width and height attributes to images.
	 *
	 * @param string $html    Page HTML.
	 * @param array  $options Plugin options.
	 * @return string
	 */
	private function addMissingDimensions($html, $options)
	{
		$html = preg_replace_callback(
			'/<img\s+([^>]*?)>/i',
			array($this, 'addDimensionsCallback'),
			$html
		);

		return $html;
	}

	/**
	 * Callback for preg_replace_callback to add dimensions to an image.
	 *
	 * @param array $matches Regex matches.
	 * @return string
	 */
	private function addDimensionsCallback($matches)
	{
		$img_tag = $matches[0];
		$attrs   = $matches[1];

		if (
			preg_match('/\s+width\s*=\s*["\']?[\d]+/i', $attrs)
			&& preg_match('/\s+height\s*=\s*["\']?[\d]+/i', $attrs)
		) {
			return $img_tag;
		}

		if (! preg_match('/src\s*=\s*["\']([^"\']+)["\']/', $attrs, $src_m)) {
			return $img_tag;
		}

		$src = $src_m[1];
		$dimensions = $this->getImageDimensions($src);
		if (! $dimensions) {
			return $img_tag;
		}

		list($width, $height) = $dimensions;
		$new_attrs = $attrs;

		if (! preg_match('/\s+width\s*=/i', $attrs)) {
			$new_attrs .= sprintf(' width="%d"', $width);
		}
		if (! preg_match('/\s+height\s*=/i', $attrs)) {
			$new_attrs .= sprintf(' height="%d"', $height);
		}

		return '<img ' . trim($new_attrs) . '>';
	}

	/**
	 * Add LQIP (Low Quality Image Placeholder) to images.
	 *
	 * @param string $html    Page HTML.
	 * @param array  $options Plugin options.
	 * @return string
	 */
	private function addLqipPlaceholders($html, $options)
	{
		$placeholder_color = isset($options['lqip_color']) ? $options['lqip_color'] : '#f0f0f0';
		$bg_style = 'background-color:' . $placeholder_color . ';';

		$html = preg_replace_callback(
			'/<img\s+([^>]*?)>/i',
			function ($matches) use ($bg_style) {
				$tag = $matches[0];

				// Recover real src if a previous LQIP pass swapped src -> data-src without JS lazy-swap
				if (strpos($tag, 'data-lqip') !== false) {
					if (preg_match('/\bdata-src=["\']([^"\']+)["\']/i', $tag, $ds_m) && ! $this->isPlaceholderSrc($ds_m[1])) {
						$tag = preg_replace('/(?<!data-)src=["\'][^"\']*["\']/i', 'src="' . esc_attr($ds_m[1]) . '"', $tag, 1);
						$tag = preg_replace('/\s+data-src=["\'][^"\']*["\']/i', '', $tag);
					}
					$tag = preg_replace('/\s+data-lqip=["\'][^"\']*["\']/i', '', $tag);
					return $tag;
				}

				if (strpos($tag, 'data-vnspo-atf') !== false || strpos($tag, 'data-vnspo-lcp') !== false) {
					return $tag;
				}

				$width  = $this->extractDimension($tag, 'width');
				$height = $this->extractDimension($tag, 'height');
				if (! $width || ! $height) {
					return $tag;
				}

				// Keep native src intact (no SVG data-URI swap) so browser native lazy load & preload scanner stay unblocked
				if (strpos($tag, 'style=') !== false) {
					if (strpos($tag, 'background-color:') === false) {
						$tag = preg_replace('/style=["\']([^"\']*)["\']/', 'style="$1;' . $bg_style . '"', $tag, 1);
					}
				} else {
					$tag = str_replace('<img ', '<img style="' . $bg_style . '" ', $tag);
				}

				return $tag;
			},
			$html
		);

		return $html;
	}

	/**
	 * Add LQIP background color hint without breaking native src/srcset.
	 *
	 * @param array  $attr       Attributes.
	 * @param object $attachment Attachment.
	 * @param array  $options    Plugin options.
	 * @return array
	 */
	private function addLqipToAttributes($attr, $attachment, $options)
	{
		if (! empty($attr['data-vnspo-atf']) || ! empty($attr['data-vnspo-lcp'])) {
			return $attr;
		}

		if ( isset( $attr['loading'] ) && $attr['loading'] === 'eager' ) {
			return $attr;
		}
		if ( isset( $attr['fetchpriority'] ) && $attr['fetchpriority'] === 'high' ) {
			return $attr;
		}

		$placeholder_color = isset($options['lqip_color']) ? $options['lqip_color'] : '#f0f0f0';
		if (! empty($attr['width']) && ! empty($attr['height'])) {
			$style = isset($attr['style']) ? (string) $attr['style'] : '';
			if (strpos($style, 'background-color:') === false) {
				$attr['style'] = ltrim($style . ';background-color:' . $placeholder_color . ';', ';');
			}
		}

		return $attr;
	}

	/**
	 * Ensure dimensions are present in attributes.
	 *
	 * @param array  $attr       Attributes.
	 * @param object $attachment Attachment.
	 * @param string $size       Size name.
	 * @return array
	 */
	private function ensureDimensions($attr, $attachment, $size)
	{
		if (! empty($attr['width']) && ! empty($attr['height'])) {
			return $attr;
		}

		if (! empty($attachment) && is_object($attachment)) {
			$meta = \wp_get_attachment_metadata($attachment->ID);
			if (! empty($meta['sizes'][$size])) {
				$s = $meta['sizes'][$size];
				if (empty($attr['width']) && ! empty($s['width'])) {
					$attr['width'] = $s['width'];
				}
				if (empty($attr['height']) && ! empty($s['height'])) {
					$attr['height'] = $s['height'];
				}
			}
		}

		return $attr;
	}

	/**
	 * Get image dimensions from local file.
	 *
	 * @param string $src Image URL.
	 * @return array|false
	 */
	private function getImageDimensions($src)
	{
		$cache_key = 'img_dim_' . md5($src);
		$cached = \get_transient($cache_key);
		if ($cached !== false) {
			return $cached === 'null' ? false : $cached;
		}

		$file_path = $this->srcToFilePath($src);
		if (! $file_path || ! file_exists($file_path) || ! is_readable($file_path)) {
			\set_transient($cache_key, 'null', 300);
			return false;
		}

		$size = @getimagesize($file_path);
		if (! $size || ! isset($size[0]) || ! isset($size[1])) {
			\set_transient($cache_key, 'null', 300);
			return false;
		}

		$result = array($size[0], $size[1]);
		\set_transient($cache_key, $result, self::DIM_CACHE_TTL);

		return $result;
	}

	/**
	 * Convert a src URL to a local file path.
	 *
	 * @param string $src Image URL.
	 * @return string|false
	 */
	private function srcToFilePath($src)
	{
		$site_url = \site_url();
		$home_url = \home_url('/');

		if (strpos($src, '//') === 0) {
			$src = (is_ssl() ? 'https:' : 'http:') . $src;
		}
		if (strpos($src, 'http') !== 0) {
			$src = $home_url . ltrim($src, '/');
		}
		if (strpos($src, $site_url) !== 0) {
			return false;
		}

		$path = str_replace($site_url, untrailingslashit(ABSPATH), $src);
		$path = preg_replace('/\?.*$/', '', $path);
		$path = urldecode($path);

		return $path;
	}

	/**
	 * Check if source URL is excluded from processing.
	 *
	 * @param string $src     Source URL.
	 * @param array  $options Plugin options.
	 * @return bool
	 */
	private function isExcludedSrc($src, $options)
	{
		if (empty($src) || $this->isPlaceholderSrc($src)) {
			return true;
		}

		$excludes = isset($options['lazy_excludes']) ? $options['lazy_excludes'] : '';
		if (empty($excludes)) {
			$excludes = "avatar\ngravatar\nwp-content/uploads\ndata:image\nadservice\ndoubleclick";
		}

		$lines = array_filter(array_map('trim', explode("\n", $excludes)));
		foreach ($lines as $pattern) {
			if (stripos($src, $pattern) !== false) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Extract dimension from img tag.
	 *
	 * @param string $tag    Image tag HTML.
	 * @param string $target 'width' or 'height'.
	 * @return int|false
	 */
	private function extractDimension($tag, $target)
	{
		if (preg_match('/\s' . $target . '\s*=\s*["\']?(\d+)["\']?/i', $tag, $m)) {
			return (int) $m[1];
		}
		return false;
	}

	/**
	 * Repair data URI placeholders if another sanitizer stripped the data: scheme.
	 *
	 * @param string $html HTML content.
	 * @return string
	 */
	private function normalizePlaceholderDataUris($html)
	{
		if ( empty( $html ) || ! is_string( $html ) ) {
			return $html;
		}
		return preg_replace(
			'/(\\s(?:src|data-src)=["\'])image\\/svg\\+xml;base64,/i',
			'$1data:image/svg+xml;base64,',
			$html
		);
	}

	/**
	 * Placeholder URL safe for WordPress image attribute escaping.
	 *
	 * @return string
	 */
	private function getAttributePlaceholder()
	{
		$plugin_url = defined('VNSPO_PLUGIN_URL') ? VNSPO_PLUGIN_URL : (defined('VNSPEED_PLUGIN_URL') ? VNSPEED_PLUGIN_URL : '');
		return '' !== $plugin_url
			? $plugin_url . 'assets/img/placeholder.svg'
			: '';
	}

	/**
	 * Check whether a source is an SVG placeholder, including malformed data URIs.
	 *
	 * @param string $src Image source.
	 * @return bool
	 */
	private function isPlaceholderSrc($src)
	{
		return is_string($src)
			&& (
				strpos($src, 'data:image/svg+xml') === 0
				|| strpos($src, 'image/svg+xml;base64,') === 0
				|| strpos($src, '/assets/img/placeholder.svg') !== false
			);
	}

	/**
	 * Normalize and validate an image preload URL.
	 *
	 * @param string $url Image URL.
	 * @return string
	 */
	private function normalizePreloadUrl($url)
	{
		$url = trim((string) $url);
		if ($url === '') {
			return '';
		}

		if (strpos($url, '//') === 0) {
			$url = is_ssl() ? 'https:' . $url : 'http:' . $url;
		} elseif (strpos($url, '/') === 0) {
			$url = home_url($url);
		}

		$parts = wp_parse_url($url);
		if (empty($parts['scheme']) || empty($parts['host']) || ! in_array(strtolower($parts['scheme']), array('http', 'https'), true)) {
			return '';
		}

		$host = strtolower($parts['host']);
		if ($host === 'localhost' || $host === '0.0.0.0' || $host === '0.0.0.1' || ctype_digit($host)) {
			return '';
		}

		if (filter_var($host, FILTER_VALIDATE_IP) && ! filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
			return '';
		}

		return esc_url_raw($url);
	}
}
