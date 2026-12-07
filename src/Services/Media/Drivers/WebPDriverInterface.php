<?php

namespace VNSPO\Services\Media\Drivers;

defined('ABSPATH') || exit;

/**
 * WebPDriverInterface — Contract for image conversion drivers.
 *
 * @package VNSPO\Services\Media\Drivers
 * @since 1.2.1
 */
interface WebPDriverInterface
{
	/**
	 * Check whether the driver is supported and available in the current environment.
	 *
	 * @return bool
	 */
	public function isAvailable();

	/**
	 * Get the canonical name of the driver.
	 *
	 * @return string 'imagick'|'gd'|'binary'|'none'
	 */
	public function getName();

	/**
	 * Convert an image file to WebP/AVIF format.
	 *
	 * @param string $source      Absolute path to source image.
	 * @param string $destination Absolute path to output WebP/AVIF file.
	 * @param int    $quality     Quality level (0-100).
	 * @param bool   $is_avif     Whether to convert to AVIF instead of WebP.
	 * @return bool|\WP_Error True on success, WP_Error on failure.
	 */
	public function convert($source, $destination, $quality = 82, $is_avif = false);
}
