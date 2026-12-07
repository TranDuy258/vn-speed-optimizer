<?php

namespace VNSPO\Services\Media;

defined('ABSPATH') || exit;

/**
 * LQIPPlaceholder — Low Quality Image Placeholders for CLS prevention.
 *
 * Generates lightweight SVG-based placeholder images for lazy-loaded images.
 * These are used instead of transparent GIFs to reserve layout space
 * and prevent Cumulative Layout Shift (CLS).
 *
 * Mirrors: LiteSpeed's LQIP (Low Quality Image Placeholder) feature via QUIC.cloud
 *
 * Features:
 * - Auto-sized SVG placeholders based on image dimensions
 * - Dominant color placeholders (fetched from image)
 * - Blurred low-resolution thumbnails (future: via API)
 * - Placeholder stored in transient for performance
 *
 * @since Tier 1 Upgrade
 */
class LQIPPlaceholder
{
	use LQIPPlaceholderHelpers;
	use LQIPPlaceholderContent;

	/**
	 * Cache TTL in seconds (1 week).
	 *
	 * @var int
	 */
	const CACHE_TTL = WEEK_IN_SECONDS;

	/**
	 * Maximum image dimension to cache placeholders for.
	 *
	 * @var int
	 */
	const MAX_DIMENSION = 1920;

	/**
	 * Constructor.
	 */
	public function __construct()
	{
		$options = \get_option('vnspo_options', array());

		if (empty($options['lqip_placeholder'])) {
			return;
		}

		$this->registerHooks();
	}

	/**
	 * Register WordPress hooks.
	 */
	private function registerHooks()
	{
		// Frontend only
		if (\is_admin()) {
			return;
		}

		\add_filter('wp_get_attachment_image_attributes', array($this, 'injectLQIPIntoAttributes'), 20, 3);
		\add_filter('the_content', array($this, 'injectLQIPIntoContent'), 20);
	}

	/**
	 * Inject LQIP into attachment image attributes.
	 *
	 * @param array  $attr Image attributes.
	 * @param object $attachment Attachment object.
	 * @param string $size Image size.
	 * @return array
	 */
	public function injectLQIPIntoAttributes($attr, $attachment, $size)
	{
		$options = \get_option('vnspo_options', array());

		if (empty($options['lqip_placeholder']) || empty($attr['src']) || $this->isPlaceholderSrc($attr['src'])) {
			return $attr;
		}

		if (!$this->shouldAddLQIP($attr, $options)) {
			return $attr;
		}

		$width = $this->getImageDimensions($attachment, $size, $attr)['width'];
		$height = $this->getImageDimensions($attachment, $size, $attr)['height'];

		if (empty($width) || empty($height)) {
			return $attr;
		}

		$lqip = $this->getLQIP($attachment->ID, $width, $height, $options);

		if (!empty($lqip)) {
			$attr['data-lqip'] = $lqip;
		}

		return $attr;
	}

	/**
	 * Determine if LQIP should be added.
	 *
	 * @param array $attr Image attributes.
	 * @param array $options Plugin options.
	 * @return bool
	 */
	private function shouldAddLQIP($attr, $options)
	{
		if (empty($attr['src'])) {
			return false;
		}

		// Skip if LQIP type is disabled
		$lqip_type = isset($options['lqip_type']) ? $options['lqip_type'] : 'color';
		if ($lqip_type === 'none') {
			return false;
		}

		// Skip if already has data-lqip
		if (!empty($attr['data-lqip'])) {
			return false;
		}

		return true;
	}
}
