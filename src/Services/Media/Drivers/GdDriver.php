<?php

namespace VNSPO\Services\Media\Drivers;

defined('ABSPATH') || exit;

/**
 * GdDriver — Image conversion driver using the PHP GD extension.
 *
 * Provides broad shared-hosting compatibility, transparency preservation,
 * EXIF orientation auto-correction, and animated GIF protection.
 *
 * @package VNSPO\Services\Media\Drivers
 * @since 1.2.1
 */
class GdDriver implements WebPDriverInterface
{
	/**
	 * {@inheritdoc}
	 */
	public function isAvailable()
	{
		return extension_loaded('gd') && function_exists('imagewebp');
	}

	/**
	 * {@inheritdoc}
	 */
	public function getName()
	{
		return 'gd';
	}

	/**
	 * {@inheritdoc}
	 */
	public function convert($source, $destination, $quality = 82, $is_avif = false)
	{
		if (!$this->isAvailable()) {
			return new \WP_Error('gd_unavailable', 'GD extension with WebP support is not available');
		}

		if ($is_avif && !function_exists('imageavif')) {
			return new \WP_Error('avif_unsupported_in_gd', 'GD extension does not support AVIF format conversion (requires PHP 8.1+ with libavif)');
		}

		if (!file_exists($source) || !is_readable($source)) {
			return new \WP_Error('file_not_found', 'Source file does not exist or is not readable: ' . $source);
		}

		$image_info = @getimagesize($source);
		if (!$image_info) {
			return new \WP_Error('corrupted_image', 'Unable to parse image header; file may be corrupted');
		}

		$width     = (int) $image_info[0];
		$height    = (int) $image_info[1];
		$mime_type = $image_info['mime'] ?? '';

		// Memory limit guard
		if ($this->isExceedingMemoryLimit($width, $height)) {
			return new \WP_Error('oom_guard', 'Image dimensions too large for PHP memory limit');
		}

		// Detect animated GIF: GD cannot produce animated WebP
		if ($mime_type === 'image/gif' && $this->isAnimatedGif($source)) {
			return new \WP_Error(
				'animated_gif_unsupported',
				'GD cannot encode animated WebP; original animated GIF must be preserved'
			);
		}

		// Create source image resource
		$image = $this->createImageFromSource($source, $mime_type);
		if (!$image) {
			return new \WP_Error('gd_create_failed', 'Failed to create GD image resource from source file');
		}

		// Handle EXIF orientation for JPEG images
		if ($mime_type === 'image/jpeg' && function_exists('exif_read_data')) {
			$image = $this->fixOrientation($source, $image);
			$width = imagesx($image);
			$height = imagesy($image);
		}

		// Create truecolor canvas with transparency support
		$output = imagecreatetruecolor($width, $height);
		if (!$output) {
			imagedestroy($image);
			return new \WP_Error('gd_canvas_failed', 'Failed to create truecolor output canvas');
		}

		// Preserve alpha channel and transparency for PNG, GIF, and WebP
		if (in_array($mime_type, array('image/png', 'image/gif', 'image/webp'), true)) {
			imagealphablending($output, false);
			imagesavealpha($output, true);
			$transparent = imagecolorallocatealpha($output, 0, 0, 0, 127);
			imagefilledrectangle($output, 0, 0, $width, $height, $transparent);

			$trans_index = imagecolortransparent($image);
			if ($trans_index >= 0) {
				$total_colors = imagecolorstotal($image);
				if ($trans_index < $total_colors) {
					$trans_color = imagecolorsforindex($image, $trans_index);
					$allocated_trans = imagecolorallocatealpha($output, $trans_color['red'], $trans_color['green'], $trans_color['blue'], 127);
					imagefill($output, 0, 0, $allocated_trans);
					imagecolortransparent($output, $allocated_trans);
				}
			}
		}

		// Copy pixels
		imagecopy($output, $image, 0, 0, 0, 0, $width, $height);

		// Clamp quality (0-100)
		$quality = max(0, min(100, (int) $quality));

		// Write AVIF or WebP
		if ($is_avif && function_exists('imageavif')) {
			$success = imageavif($output, $destination, $quality);
		} else {
			$success = imagewebp($output, $destination, $quality);
		}

		imagedestroy($image);
		imagedestroy($output);

		if (!$success || !file_exists($destination)) {
			return new \WP_Error('gd_write_failed', 'GD failed to write WebP output file');
		}

		return true;
	}

	/**
	 * Create image resource based on mime type.
	 *
	 * @param string $source
	 * @param string $mime
	 * @return resource|\GdImage|false
	 */
	private function createImageFromSource($source, $mime)
	{
		switch ($mime) {
			case 'image/jpeg':
				return @imagecreatefromjpeg($source);
			case 'image/png':
				$img = @imagecreatefrompng($source);
				if ($img) {
					imagealphablending($img, false);
					imagesavealpha($img, true);
				}
				return $img;
			case 'image/gif':
				return @imagecreatefromgif($source);
			case 'image/webp':
				if (function_exists('imagecreatefromwebp')) {
					return @imagecreatefromwebp($source);
				}
				return false;
			default:
				return false;
		}
	}

	/**
	 * Detect if a GIF image is animated by scanning for multiple graphics control extension blocks.
	 *
	 * @param string $filename
	 * @return bool
	 */
	private function isAnimatedGif($filename)
	{
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Streaming binary GIF chunks to avoid loading large files in memory.
		$handle = @fopen($filename, 'rb');
		if (!$handle) {
			return false;
		}

		$count = 0;
		while (!feof($handle) && $count < 2) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread
			$chunk = fread($handle, 1024 * 100); // 100KB chunks
			$count += preg_match_all('#\x00\x21\xF9\x04.{4}\x00(\x2C|\x21)#s', $chunk, $matches);
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		fclose($handle);

		return $count > 1;
	}

	/**
	 * Auto-orient JPEG image based on EXIF tag.
	 *
	 * @param string $source
	 * @param resource|\GdImage $image
	 * @return resource|\GdImage
	 */
	private function fixOrientation($source, $image)
	{
		$exif = @exif_read_data($source);
		if (empty($exif['Orientation'])) {
			return $image;
		}

		$orientation = (int) $exif['Orientation'];
		$angle = 0;

		switch ($orientation) {
			case 3:
				$angle = 180;
				break;
			case 6:
				$angle = -90;
				break;
			case 8:
				$angle = 90;
				break;
		}

		if ($angle !== 0 && function_exists('imagerotate')) {
			$rotated = imagerotate($image, $angle, 0);
			if ($rotated) {
				imagedestroy($image);
				return $rotated;
			}
		}

		return $image;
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

		$limit_bytes   = $this->parseBytes($memory_limit);
		$current_usage = memory_get_usage(true);

		// Estimate: width * height * 4 bytes (RGBA) * 2 canvases (input + output) * 1.5 safety overhead
		$estimated_bytes = ($width * $height * 4 * 2 * 1.5);

		return ($current_usage + $estimated_bytes) > ($limit_bytes * 0.9);
	}

	/**
	 * Parse PHP size string to bytes.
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
