<?php

namespace VNSPO\Services\Media;

defined('ABSPATH') || exit;

/**
 * LQIPPlaceholderContent Trait
 *
 * Handles injection of LQIP into post content and attribute dimensions.
 *
 * @since 1.2.0
 */
trait LQIPPlaceholderContent
{
	/**
	 * Inject LQIP into post content HTML.
	 *
	 * @param string $content Post content.
	 * @return string
	 */
	public function injectLQIPIntoContent($content)
	{
		if (empty($content)) {
			return $content;
		}

		$options = \get_option('vnspo_options', array());

		if (empty($options['lqip_placeholder'])) {
			return $content;
		}

		// Use WP_HTML_Tag_Processor if available (WP 6.2+)
		if (class_exists('\WP_HTML_Tag_Processor')) {
			return $this->processContentModern($content, $options);
		}

		// Fallback to regex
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

		while ($tags->next_tag('IMG')) {
			$src = $tags->get_attribute('src');
			if (!empty($src) && !$this->isPlaceholderSrc($src)) {
				// Get attachment ID from image
				$attr = array(
					'src' => $src,
					'width' => $tags->get_attribute('width'),
					'height' => $tags->get_attribute('height'),
					'srcset' => $tags->get_attribute('srcset'),
				);

				// Inject LQIP
				if ($this->shouldAddLQIP($attr, $options)) {
					$attachment_id = \attachment_url_to_postid($src);
					if ($attachment_id) {
						$size = 'full';
						$width = $this->getImageDimensions($attachment_id, $size, $attr)['width'];
						$height = $this->getImageDimensions($attachment_id, $size, $attr)['height'];

						$lqip = $this->getLQIP($attachment_id, $width, $height, $options);
						if ($lqip) {
							$attr['data-lqip'] = $lqip;
							$tags->set_attribute('data-lqip', $lqip);
						}
					}
				}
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
		return preg_replace_callback(
			'/<img\s+([^>]*?)>/i',
			function ($matches) use ($options) {
				$tag = $matches[0];

				// Extract src
				$src = '';
				if (preg_match('/\ssrc=["\']?([^\s"\']*)["\']?/i', $tag, $m)) {
					$src = $m[1];
				}

				if (empty($src) || $this->isPlaceholderSrc($src)) {
					return $tag;
				}

				$attr = array('src' => $src);
				if (preg_match('/\swidth=["\']?(\d+)["\']?/i', $tag, $m)) {
					$attr['width'] = $m[1];
				}
				if (preg_match('/\sheight=["\']?(\d+)["\']?/i', $tag, $m)) {
					$attr['height'] = $m[1];
				}

				if ($this->shouldAddLQIP($attr, $options)) {
					$attachment_id = \attachment_url_to_postid($src);
					if ($attachment_id) {
						$size = 'full';
						$width = $this->getImageDimensions($attachment_id, $size, $attr)['width'];
						$height = $this->getImageDimensions($attachment_id, $size, $attr)['height'];

						$lqip = $this->getLQIP($attachment_id, $width, $height, $options);
						if ($lqip && !preg_match('/data-lqip=/i', $tag)) {
							// Insert data-lqip into tag
							$tag = preg_replace('/\s*>$/', ' data-lqip="' . esc_attr($lqip) . '">', $tag);
						}
					}
				}

				return $tag;
			},
			$content
		);
	}

	/**
	 * Get image dimensions from attachment.
	 *
	 * @param int|object $attachment Attachment ID or object.
	 * @param string     $size Image size.
	 * @param array      $attr Image attributes.
	 * @return array Width and height.
	 */
	private function getImageDimensions($attachment, $size, $attr)
	{
		$width = 0;
		$height = 0;

		// Try to get from metadata
		if (is_numeric($attachment)) {
			$metadata = \wp_get_attachment_metadata($attachment);
			if (!empty($metadata['width'])) {
				$width = (int) $metadata['width'];
			}
			if (!empty($metadata['height'])) {
				$height = (int) $metadata['height'];
			}
		} elseif (is_object($attachment)) {
			$metadata = \wp_get_attachment_metadata($attachment->ID);
			if (!empty($metadata['width'])) {
				$width = (int) $metadata['width'];
			}
			if (!empty($metadata['height'])) {
				$height = (int) $metadata['height'];
			}
		}

		// Fallback to attributes
		if (empty($width) && !empty($attr['width'])) {
			$width = (int) $attr['width'];
		}
		if (empty($height) && !empty($attr['height'])) {
			$height = (int) $attr['height'];
		}

		return array('width' => $width, 'height' => $height);
	}

	/**
	 * Get LQIP data for an image.
	 *
	 * @param int    $attachment_id Attachment ID.
	 * @param int    $width Image width.
	 * @param int    $height Image height.
	 * @param array  $options Plugin options.
	 * @return string Data URI or transient key.
	 */
	private function getLQIP($attachment_id, $width, $height, $options)
	{
		if (empty($width) || empty($height)) {
			return '';
		}

		// Limit caching to smaller images
		if ($width > self::MAX_DIMENSION || $height > self::MAX_DIMENSION) {
			return $this->generateSVGPlaceholder($width, $height, $this->getPlaceholderColor($options));
		}

		$cache_key = 'vnspo_lqip_' . $attachment_id . '_' . $width . '_' . $height;
		$cached = \get_transient($cache_key);

		if ($cached) {
			return $cached;
		}

		$lqip = $this->generateSVGPlaceholder($width, $height, $this->getPlaceholderColor($options));

		\set_transient($cache_key, $lqip, self::CACHE_TTL);

		return $lqip;
	}

	/**
	 * Generate SVG-based placeholder.
	 *
	 * @param int    $width Image width.
	 * @param int    $height Image height.
	 * @param string $color Hex color code.
	 * @return string Data URI.
	 */
	private function generateSVGPlaceholder($width, $height, $color)
	{
		$svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ' . (int) $width . ' ' . (int) $height . '">';
		$svg .= '<rect width="' . (int) $width . '" height="' . (int) $height . '" fill="' . esc_attr($color) . '"/>';
		$svg .= '</svg>';

		return 'data:image/svg+xml;base64,' . base64_encode($svg);
	}
}
