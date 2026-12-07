<?php

namespace VNSPO\Services\Media\Drivers;

defined('ABSPATH') || exit;

/**
 * NoOpDriver — Safe fallback driver when no image conversion capabilities are available.
 *
 * Guarantees zero fatal errors, gracefully returning a WP_Error and keeping original assets intact.
 *
 * @package VNSPO\Services\Media\Drivers
 * @since 1.2.1
 */
class NoOpDriver implements WebPDriverInterface
{
	/**
	 * {@inheritdoc}
	 */
	public function isAvailable()
	{
		return true;
	}

	/**
	 * {@inheritdoc}
	 */
	public function getName()
	{
		return 'none';
	}

	/**
	 * {@inheritdoc}
	 */
	public function convert($source, $destination, $quality = 82, $is_avif = false)
	{
		return new \WP_Error(
			'no_converter',
			'No image conversion method is available in the current server environment (Imagick, GD, or cwebp)'
		);
	}
}
