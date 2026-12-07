<?php

namespace VNSPO\Services\Media;

defined('ABSPATH') || exit;

/**
 * LQIPPlaceholderHelpers Trait
 *
 * Provides utility methods for placeholder attribute handling and color extraction.
 *
 * @since 1.2.0
 */
trait LQIPPlaceholderHelpers
{
	/**
	 * Get placeholder URL safe for attribute escaping.
	 *
	 * @return string
	 */
	private function getAttributePlaceholder()
	{
		$plugin_url = defined('VNSPO_PLUGIN_URL') ? VNSPO_PLUGIN_URL : (defined('VNSPEED_PLUGIN_URL') ? VNSPEED_PLUGIN_URL : '');
		return '' !== $plugin_url
			? $plugin_url . 'assets/img/placeholder.svg'
			: 'data:image/svg+xml;base64,' . base64_encode('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 1 1"></svg>');
	}

	/**
	 * Get placeholder background color from options.
	 *
	 * @param array $options Plugin options.
	 * @return string Hex color code.
	 */
	private function getPlaceholderColor($options)
	{
		$color = isset($options['lqip_color']) ? $options['lqip_color'] : '#f0f0f0';
		// Validate hex color
		if (!preg_match('/^#[0-9a-fA-F]{6}$/', $color)) {
			$color = '#f0f0f0';
		}
		return $color;
	}

	/**
	 * Check if a URL is already a placeholder.
	 *
	 * @param string $src Image source URL.
	 * @return bool
	 */
	private function isPlaceholderSrc($src)
	{
		if (empty($src)) {
			return true;
		}

		return strpos($src, 'data:image/') === 0 ||
		       strpos($src, 'placeholder.svg') !== false ||
		       strpos($src, '/img/placeholder') !== false;
	}
}
