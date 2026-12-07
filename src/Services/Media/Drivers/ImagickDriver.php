<?php

namespace VNSPO\Services\Media\Drivers;

defined('ABSPATH') || exit;

/**
 * ImagickDriver — Image conversion driver using the PHP Imagick extension.
 *
 * Provides high-fidelity WebP/AVIF generation, alpha transparency preservation,
 * EXIF-based auto-orientation, animated GIF conversion, and memory limits guard.
 *
 * @package VNSPO\Services\Media\Drivers
 * @since 1.2.1
 */
class ImagickDriver implements WebPDriverInterface
{
	/**
	 * {@inheritdoc}
	 */
	public function isAvailable()
	{
		return extension_loaded('imagick') && class_exists('\Imagick');
	}

	/**
	 * {@inheritdoc}
	 */
	public function getName()
	{
		return 'imagick';
	}

	/**
	 * {@inheritdoc}
	 */
	public function convert($source, $destination, $quality = 82, $is_avif = false)
	{
		if (!$this->isAvailable()) {
			return new \WP_Error('imagick_unavailable', 'Imagick PHP extension is not available');
		}

		if (!file_exists($source) || !is_readable($source)) {
			return new \WP_Error('file_not_found', 'Source file does not exist or is not readable: ' . $source);
		}

		// Memory limit guard before loading into Imagick
		$image_info = @getimagesize($source);
		if (!$image_info) {
			return new \WP_Error('corrupted_image', 'Unable to parse image dimensions; file may be corrupted');
		}

		$width  = (int) $image_info[0];
		$height = (int) $image_info[1];
		if ($this->isExceedingMemoryLimit($width, $height)) {
			return new \WP_Error('oom_guard', 'Image dimensions too large for PHP memory limit');
		}

		try {
			$image = new \Imagick($source);

			// 1. Auto-orient based on EXIF tag before stripping
			$this->autoOrient($image);

			// 2. Strip unnecessary metadata (GPS, camera profiles)
			$image->stripImage();

			// 3. Handle animated GIF or multi-frame images
			$is_multi_frame = $image->getNumberImages() > 1;

			if ($is_avif) {
				$format = 'avif';
			} else {
				$format = 'webp';
			}

			if ($is_multi_frame) {
				$image = $image->coalesceImages();
				foreach ($image as $frame) {
					$frame->setImageFormat($format);
					$frame->setImageCompressionQuality($quality);
				}
				$success = $image->writeImages($destination, true);
			} else {
				$image->setImageFormat($format);
				$image->setImageCompressionQuality($quality);
				$success = $image->writeImage($destination);
			}

			$image->clear();
			$image->destroy();

			if (!$success || !file_exists($destination)) {
				return new \WP_Error('imagick_write_failed', 'Imagick failed to write WebP output file');
			}

			return true;
		} catch (\Exception $e) {
			return new \WP_Error('imagick_exception', 'Imagick conversion error: ' . $e->getMessage());
		}
	}

	/**
	 * Auto-orient image according to its EXIF orientation tag.
	 *
	 * @param \Imagick $image
	 */
	private function autoOrient(\Imagick $image)
	{
		$orientation = $image->getImageOrientation();

		switch ($orientation) {
			case \Imagick::ORIENTATION_BOTTOMRIGHT:
				$image->rotateImage(new \ImagickPixel('none'), 180);
				break;
			case \Imagick::ORIENTATION_RIGHTTOP:
				$image->rotateImage(new \ImagickPixel('none'), 90);
				break;
			case \Imagick::ORIENTATION_LEFTBOTTOM:
				$image->rotateImage(new \ImagickPixel('none'), -90);
				break;
			case \Imagick::ORIENTATION_TOPRIGHT:
				$image->flopImage();
				break;
			case \Imagick::ORIENTATION_BOTTOMLEFT:
				$image->flopImage();
				$image->rotateImage(new \ImagickPixel('none'), 180);
				break;
			case \Imagick::ORIENTATION_LEFTTOP:
				$image->flopImage();
				$image->rotateImage(new \ImagickPixel('none'), -90);
				break;
			case \Imagick::ORIENTATION_RIGHTBOTTOM:
				$image->flopImage();
				$image->rotateImage(new \ImagickPixel('none'), 90);
				break;
		}

		$image->setImageOrientation(\Imagick::ORIENTATION_TOPLEFT);
	}

	/**
	 * Check if estimated uncompressed bitmap allocation exceeds available memory.
	 *
	 * @param int $width
	 * @param int $height
	 * @return bool
	 */
	private function isExceedingMemoryLimit($width, $height)
	{
		$memory_limit = ini_get('memory_limit');
		if (!$memory_limit || $memory_limit === '-1') {
			return false;
		}

		// Convert memory_limit to bytes
		$limit_bytes = $this->parseBytes($memory_limit);
		$current_usage = memory_get_usage(true);

		// Estimate bitmap: width * height * 4 bytes (RGBA) * safety multiplier (2.0)
		$estimated_bytes = ($width * $height * 4 * 2.0);

		return ($current_usage + $estimated_bytes) > ($limit_bytes * 0.9);
	}

	/**
	 * Parse PHP size string (e.g. '256M', '1G') to bytes.
	 *
	 * @param string $val
	 * @return int
	 */
	private function parseBytes($val)
	{
		$val  = trim($val);
		$last = strtolower($val[strlen($val) - 1]);
		$num  = (int) $val;

		switch ($last) {
			case 'g':
				$num *= 1024 * 1024 * 1024;
				break;
			case 'm':
				$num *= 1024 * 1024;
				break;
			case 'k':
				$num *= 1024;
				break;
		}

		return $num;
	}
}
