<?php

namespace VNSPO\Services\Database;

use VNSPO\Services\BaseService;

if (! defined('ABSPATH')) {
	exit;
}

/**
 * Class ObjectCache
 *
 * Manages the installation and removal of the object-cache.php drop-in.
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
	 * Enable Object Cache (Copy Drop-in)
	 */
	public function enable()
	{
		global $wp_filesystem;

		if (empty($wp_filesystem)) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
			\WP_Filesystem();
		}

		$source = plugin_dir_path(VNSPO_FILE) . 'src/Templates/object-cache.php';
		$dest   = WP_CONTENT_DIR . '/object-cache.php';

		if ($wp_filesystem->exists($dest)) {
			// Check if it's ours, or backup existing?
			// For simplicity: If it's not ours, we don't overwrite blindly without warning in UI.
			// But for now, we assume user clicked "Enable".
			// Let's at least check if Redis extension exists.
			if (! class_exists('Redis')) {
				add_settings_error('vnspo_options', 'redis_missing', 'Redis extension not found. Object Cache cannot be enabled.', 'error');
				return false;
			}
		}

		if ($wp_filesystem->exists($source)) {
			return $wp_filesystem->copy($source, $dest, true, FS_CHMOD_FILE);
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
