<?php

namespace VNSPO\Services\Database;

use VNSPO\Services\Core\BaseService;

if (! defined('ABSPATH')) {
	exit;
}

/**
 * Class ObjectCache
 *
 * Manages the installation and removal of the object-cache.php drop-in.
 * Handles Redis/Memcached integration.
 */
class ObjectCache extends BaseService
{


	public function __construct()
	{
		parent::__construct('object_cache');
	}

	protected function init()
	{
		// Hook into settings save
		add_action('update_option_vnspo_options', array($this, 'handle_toggle'), 10, 2);
	}

	/**
	 * Handle settings update
	 */
	public function handle_toggle($old_value, $value)
	{
		$enabled = ! empty($value['object_cache_enabled']);

		if ($enabled) {
			$this->enable();
		} else {
			$this->disable();
		}
	}

	/**
	 * Detect a working local Redis Unix socket or TCP endpoint.
	 *
	 * @return array{host:string,port:int}|null
	 */
	public static function detect_and_probe_redis(): ?array
	{
		if (! class_exists('Redis')) {
			return null;
		}

		$candidates = array();
		if (defined('WP_REDIS_PATH') && is_string(WP_REDIS_PATH) && '' !== WP_REDIS_PATH) {
			$candidates[] = array('host' => WP_REDIS_PATH, 'port' => 0);
		}
		if (defined('ABSPATH')) {
			$dir = untrailingslashit((string) ABSPATH);
			for ($i = 0; $i < 3; $i++) {
				$parent = dirname($dir);
				if (! $parent || $parent === $dir || '/' === $parent) {
					break;
				}
				foreach (array('/.redis/redis.sock', '/redis/redis.sock', '/.cagefs/tmp/redis.sock') as $rel) {
					$sock = $parent . $rel;
					if (@file_exists($sock)) {
						$candidates[] = array('host' => $sock, 'port' => 0);
					}
				}
				$dir = $parent;
			}
		}
		foreach (array('/tmp/redis.sock', '/var/run/redis/redis.sock', '/run/redis/redis.sock') as $sys_sock) {
			if (@file_exists($sys_sock)) {
				$candidates[] = array('host' => $sys_sock, 'port' => 0);
			}
		}

		$tcp_host = defined('WP_REDIS_HOST') ? (string) WP_REDIS_HOST : '127.0.0.1';
		$tcp_port = defined('WP_REDIS_PORT') ? (int) WP_REDIS_PORT : 6379;
		$candidates[] = array('host' => $tcp_host, 'port' => $tcp_port);

		foreach ($candidates as $cand) {
			try {
				$redis = new \Redis();
				$connected = 0 === (int) $cand['port']
					? @$redis->connect($cand['host'], 0, 1.0)
					: @$redis->connect($cand['host'], (int) $cand['port'], 1.0);
				if (! $connected) {
					continue;
				}
				if (defined('WP_REDIS_PASSWORD') && '' !== (string) WP_REDIS_PASSWORD) {
					@$redis->auth(WP_REDIS_PASSWORD);
				}
				$pong = @$redis->ping();
				if (true === $pong || '+PONG' === $pong || 'PONG' === $pong) {
					return $cand;
				}
			} catch (\Throwable $e) {
				continue;
			}
		}

		return null;
	}

	/**
	 * Enable Object Cache (Copy Drop-in)
	 */
	public function enable()
	{
		if (! class_exists('Redis')) {
			add_settings_error('vnspo_options', 'redis_missing', 'Redis extension not found. Object Cache cannot be enabled.', 'error');
			return false;
		}

		global $wp_filesystem;

		if (empty($wp_filesystem)) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
			\WP_Filesystem();
		}

		$base_path = defined('VNSPO_PATH') ? VNSPO_PATH : (defined('VNSPEED_PATH') ? VNSPEED_PATH : dirname(__DIR__, 3) . '/');
		$source    = trailingslashit($base_path) . 'src/Templates/object-cache.php';
		$dest      = WP_CONTENT_DIR . '/object-cache.php';

		if (file_exists($source)) {
			if ($wp_filesystem && method_exists($wp_filesystem, 'copy')) {
				if ($wp_filesystem->copy($source, $dest, true, defined('FS_CHMOD_FILE') ? FS_CHMOD_FILE : 0644)) {
					return true;
				}
			}
			// phpcs:ignore PluginCheck.CodeAnalysis.WriteFile.PluginDirectoryWrite -- WordPress requires object-cache.php drop-in directly in WP_CONTENT_DIR.
			return @copy($source, $dest);
		}
		return false;
	}

	/**
	 * Disable Object Cache (Delete Drop-in)
	 */
	public function disable()
	{
		global $wp_filesystem;

		if (empty($wp_filesystem)) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
			\WP_Filesystem();
		}

		$dest = WP_CONTENT_DIR . '/object-cache.php';
		if ($wp_filesystem->exists($dest)) {
			// Only delete if it matches our header? Or just delete?
			// Deleting is standard behavior for disabling object cache plugins.
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Dest path is safe
			$wp_filesystem->delete($dest);
		}
	}

	/**
	 * Check status
	 */
	public static function is_enabled()
	{
		return file_exists(WP_CONTENT_DIR . '/object-cache.php');
	}
}
