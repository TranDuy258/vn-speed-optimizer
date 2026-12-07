<?php

namespace VNSPO\Services\Optimization\Cache;

if (! defined('ABSPATH')) {
	exit;
}

/** Select one origin page-cache owner when another cache plugin is active. */
final class PageCacheCompatibility
{
	public static function activeExternalOwner(): string
	{
		$active_plugins = get_option('active_plugins', array());
		$active_plugins = is_array($active_plugins) ? $active_plugins : array();
		$network_active_plugins = function_exists('get_site_option')
			? get_site_option('active_sitewide_plugins', array())
			: array();
		$network_active_plugins = is_array($network_active_plugins) ? $network_active_plugins : array();
		$is_active = static function (string $plugin_file) use ($active_plugins, $network_active_plugins): bool {
			return in_array($plugin_file, $active_plugins, true)
				|| array_key_exists($plugin_file, $network_active_plugins);
		};

		if ($is_active('wp-rocket/wp-rocket.php')) {
			$settings = get_option('wp_rocket_settings', array());
			if (! is_array($settings) || ! array_key_exists('cache', $settings) || self::isEnabled($settings['cache'])) {
				return 'WP Rocket';
			}
		}

		if (self::isLiteSpeed() && $is_active('litespeed-cache/litespeed-cache.php')) {
			$settings = get_option('litespeed.conf', array());
			if (! is_array($settings) || ! array_key_exists('cache', $settings) || self::isEnabled($settings['cache'])) {
				return 'LiteSpeed Cache';
			}
		}

		foreach (array(
			'w3-total-cache/w3-total-cache.php' => 'W3 Total Cache',
			'wp-super-cache/wp-cache.php' => 'WP Super Cache',
		) as $plugin_file => $name) {
			if ($is_active($plugin_file)) {
				return $name;
			}
		}

		return '';
	}

	private static function isEnabled($value): bool
	{
		return ! in_array($value, array(false, 0, '0', 'off', 'disabled', ''), true);
	}

	private static function isLiteSpeed(): bool
	{
		if (defined('LITESPEED_ON') && LITESPEED_ON) {
			return true;
		}
		if (! empty($_SERVER['LITESPEED_ON'])) {
			return true;
		}

		$raw_server_software = isset($_SERVER['SERVER_SOFTWARE']) ? (string) $_SERVER['SERVER_SOFTWARE'] : '';
		if (function_exists('wp_unslash')) {
			$raw_server_software = (string) \wp_unslash($raw_server_software);
		}
		$server_software = function_exists('sanitize_text_field')
			? \sanitize_text_field($raw_server_software)
			: $raw_server_software;
		return false !== stripos($server_software, 'litespeed');
	}
}
