<?php

namespace VNSPO\Services\SEO;

use VNSPO\Services\Core\BaseService;
use VNSPO\Services\Core\LicenseManager;

if (! defined('ABSPATH')) {
	exit;
}

/**
 * Auto SEO Service
 *
 * Automatically optimizes Technical SEO elements:
 * - Image Alt Attributes (Fallback Alt from Post Title / Attachment Title)
 * - Auto External Links (nofollow/noopener) [Future]
 * - Auto 404 Fixer [Future]
 *
 * @package VNSPO\Services
 * @since 1.1.0
 */
class AutoSeo extends BaseService
{


	public function __construct()
	{
		parent::__construct('auto_seo');
	}

	protected function init()
	{
		// Only run if PRO is active
		if (! LicenseManager::is_pro()) {
			return;
		}

		// 1. Hook for standard WP Attachment Images (Thumbnails, Featured Images)
		add_filter('wp_get_attachment_image_attributes', array($this, 'auto_image_alt_attribute'), 20, 3);

		// 2. Hook for Content Images (inside the_content)
		add_filter('the_content', array($this, 'auto_image_alt_content'), 99);
	}

	/**
	 * Fix missing Alt for Attachment Images
	 */
	public function auto_image_alt_attribute($attr, $attachment, $size)
	{
		// If alt exists and is not empty, skip
		if (! empty($attr['alt'])) {
			return $attr;
		}

		$attr['alt'] = $this->generate_alt_text($attachment->post_title);
		return $attr;
	}

	/**
	 * Fix missing Alt for Content Images
	 */
	public function auto_image_alt_content($content)
	{
		if (empty($content)) {
			return $content;
		}

		// Don't run on non-singular pages to save performance
		if (! is_singular()) {
			return $content;
		}

		// Use DOMDocument for robust HTML parsing
		if (! class_exists('DOMDocument')) {
			return $content;
		}

		$dom = new \DOMDocument();

		// Suppress warnings for HTML5 tags
		libxml_use_internal_errors(true);

		// Load content (utf-8 hack)
		$dom->loadHTML(mb_convert_encoding($content, 'HTML-ENTITIES', 'UTF-8'), LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);

		$images   = $dom->getElementsByTagName('img');
		$modified = false;

		foreach ($images as $img) {
			$alt = $img->getAttribute('alt');

			if (empty($alt)) {
				// Generate Alt from Post Title
				// We don't have filename easily here without regex parsing src,
				// so for v1.1 we use Post Title as the safest fallback.
				global $post;
				$new_alt = $this->generate_alt_text($post ? $post->post_title : '');

				$img->setAttribute('alt', $new_alt);
				$modified = true;
			}
		}

		if ($modified) {
			return $dom->saveHTML();
		}

		return $content;
	}

	/**
	 * Fallback Alt Text from Post or Attachment Title
	 * Note: Uses title text as fallback when an image lacks an alt attribute.
	 */
	private function generate_alt_text($seed_text)
	{
		return trim(\wp_strip_all_tags($seed_text));
	}
}
