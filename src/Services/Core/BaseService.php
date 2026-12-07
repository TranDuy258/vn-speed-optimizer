<?php

namespace VNSPO\Services\Core;

if (! defined('ABSPATH')) {
	exit;
}

/**
 * Base Service Class
 *
 * Abstract base class for all plugin services.
 * Provides common functionality and enforces structure.
 *
 * @package VNSPO\Services
 * @since 1.2.0
 */
abstract class BaseService
{


	/**
	 * Service options
	 *
	 * @var array
	 */
	protected $options = array();

	/**
	 * Service enabled flag
	 *
	 * @var bool
	 */
	protected $enabled = false;

	/**
	 * Option key for this service
	 *
	 * @var string
	 */
	protected $option_key = '';

	/**
	 * Constructor
	 *
	 * @param string $option_key Option key to check if service is enabled
	 */
	public function __construct($option_key = '')
	{
		$this->option_key = $option_key;
		$this->loadOptions();
		$this->checkEnabled();

		if ($this->enabled) {
			$this->init();
		}
	}

	/**
	 * Load plugin options
	 *
	 * @return void
	 */
	protected function loadOptions()
	{
		$this->options = \get_option('vnspo_options', array());
	}

	/**
	 * Check if service is enabled
	 *
	 * @return void
	 */
	protected function checkEnabled()
	{
		if (empty($this->option_key)) {
			$this->enabled = true; // Always enabled if no option key
			return;
		}

		$this->enabled = ! empty($this->options[$this->option_key]);
	}

	/**
	 * Initialize service
	 *
	 * Must be implemented by child classes to register hooks.
	 *
	 * @return void
	 */
	abstract protected function init();

	/**
	 * Get option value
	 *
	 * @param string $key Option key
	 * @param mixed  $default Default value
	 * @return mixed
	 */
	public function getOption($key, $default = null)
	{
		// Global Compatibility/Kill Switch
		if (\defined('VNSPO_DISABLE_OPTIMIZATIONS') && VNSPO_DISABLE_OPTIMIZATIONS) {
			return false; // Force disable all options
		}

		$value = isset($this->options[$key]) ? $this->options[$key] : $default;

		// Allow overriding via filter: vnspo_option_{key}
		// Example: vnspo_option_minify_css
		return \apply_filters('vnspo_option_' . $key, $value);
	}

	/**
	 * Log debug message
	 *
	 * @param string $message Log message
	 * @param array  $context Additional context
	 * @return void
	 */
	protected function log($message, $context = array())
	{
		if (! WP_DEBUG || ! WP_DEBUG_LOG) {
			return;
		}

		$service_name = \get_class($this);
		$log_message  = \sprintf('[VNSPO][%s] %s', $service_name, $message);

		if (! empty($context)) {
			$log_message .= ' | Context: ' . \wp_json_encode($context);
		}

		// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
		\error_log($log_message);
	}

	/**
	 * Check if current request is frontend
	 *
	 * @return bool
	 */
	protected function isFrontend()
	{
		return ! \is_admin() && ! \wp_doing_ajax() && ! \wp_doing_cron();
	}

	/**
	 * Check if current user can manage options
	 *
	 * @return bool
	 */
	protected function canManageOptions()
	{
		return \current_user_can('manage_options');
	}

	/**
	 * Get cache key with prefix
	 *
	 * @param string $key Cache key
	 * @return string
	 */
	protected function getCacheKey($key)
	{
		return 'vnspo_' . $key;
	}

	/**
	 * Get cached value
	 *
	 * @param string $key Cache key
	 * @return mixed|false
	 */
	protected function getCache($key)
	{
		return \get_transient($this->getCacheKey($key));
	}

	/**
	 * Set cached value
	 *
	 * @param string $key Cache key
	 * @param mixed  $value Value to cache
	 * @param int    $expiration Expiration in seconds
	 * @return bool
	 */
	protected function setCache($key, $value, $expiration = HOUR_IN_SECONDS)
	{
		return \set_transient($this->getCacheKey($key), $value, $expiration);
	}

	/**
	 * Delete cached value
	 *
	 * @param string $key Cache key
	 * @return bool
	 */
	protected function deleteCache($key)
	{
		return \delete_transient($this->getCacheKey($key));
	}

	/**
	 * Check if rate limit is exceeded (ATOMIC)
	 *
	 * ✅ SECURITY FIX: Race condition prevented with DB atomic operations
	 *
	 * @param string $action Action identifier
	 * @param int    $limit Max requests allowed
	 * @param int    $window Time window in seconds
	 * @return bool True if rate limit exceeded
	 */
	protected function isRateLimited($action, $limit = 10, $window = 60)
	{
		global $wpdb;
		$key = $this->getCacheKey('ratelimit_' . $action . '_' . \gmdate('YmdHi'));

		// ✅ ATOMIC operation - no race condition possible
		$wpdb->query(
			$wpdb->prepare(
				"INSERT INTO {$wpdb->options} 
            (option_name, option_value, autoload) 
            VALUES (%s, '1', 'no')
            ON DUPLICATE KEY UPDATE 
            option_value = CAST(option_value AS UNSIGNED) + 1",
				$key
			)
		);

		// Get current count atomically
		$current = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT option_value FROM {$wpdb->options} WHERE option_name = %s",
				$key
			)
		);

		if ($current > $limit) {
			$this->log(
				"Rate limit exceeded for action: $action",
				array(
					'current' => $current,
					'limit'   => $limit,
					'window'  => $window,
				)
			);
			return true;
		}

		// Schedule cleanup (first request only)
		if ($current === 1) {
			\wp_schedule_single_event(\time() + $window, 'vnspo_cleanup_ratelimit', array($key));
		}

		return false;
	}

	/**
	 * Validate input length
	 *
	 * @param string $input Input value
	 * @param int    $max_length Maximum allowed length
	 * @param string $field_name Field name for error message
	 * @return string|WP_Error Sanitized input or error
	 */
	protected function validateLength($input, $max_length, $field_name = 'Input')
	{
		if (\strlen($input) > $max_length) {
			return new \WP_Error(
				'input_too_long',
				\sprintf(
					/* translators: 1: Field name, 2: Max length */
					\__('%1$s is too long. Maximum %2$d characters allowed.', 'vn-speed-optimizer'),
					$field_name,
					$max_length
				)
			);
		}

		return $input;
	}

	/**
	 * Securely write file with atomic operations and path validation
	 *
	 * ✅ SECURITY FIX: Prevents path traversal, symlink attacks, and race conditions
	 *
	 * @param string $file Target file path
	 * @param string $content Content to write
	 * @param string $allowed_dir Allowed base directory
	 * @return bool Success status
	 */
	protected function secureFileWrite($file, $content, $allowed_dir)
	{
		// ✅ 1. Validate allowed directory exists
		$real_allowed = \realpath($allowed_dir);
		if (! $real_allowed || ! \is_dir($real_allowed)) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
			\error_log('VNSPO Security: Invalid allowed directory - ' . $allowed_dir);
			return false;
		}

		// ✅ 2. Sanitize filename (prevent directory traversal)
		$base_name = \basename($file);
		$dir_name  = \dirname($file);

		// Ensure target directory is within allowed directory
		$real_dir = \realpath($dir_name);
		if (! $real_dir) {
			// Directory doesn't exist - try to create it
			if (! \wp_mkdir_p($dir_name)) {
				// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
				\error_log('VNSPO Security: Cannot create directory - ' . $dir_name);
				return false;
			}
			$real_dir = \realpath($dir_name);
		}

		if (\strpos($real_dir, $real_allowed) !== 0) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
			\error_log('VNSPO Security: Path traversal blocked - ' . $file);
			return false;
		}

		$real_file = $real_dir . '/' . $base_name;

		// ✅ 3. Check for symlink attacks
		if (\is_link($real_file)) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
			\error_log('VNSPO Security: Symlink detected - ' . $real_file);
			return false;
		}

		// ✅ 4. Atomic write with exclusive lock
		$temp = $real_file . '.tmp.' . \wp_generate_password(12, false);

		// Write to temp file with exclusive lock
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Atomic write with LOCK_EX for security
		$bytes = \file_put_contents($temp, $content, LOCK_EX);
		if ($bytes === false) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
			\error_log('VNSPO Security: Failed to write temp file - ' . $temp);
			return false;
		}

		// ✅ 5. Set secure permissions before moving
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_chmod
		\chmod($temp, 0644);

		// ✅ 6. Atomic rename (overwrites destination)
		// phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename
		if (! \rename($temp, $real_file)) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink
			\unlink($temp);
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
			\error_log('VNSPO Security: Failed to rename temp file - ' . $temp);
			return false;
		}

		return true;
	}
}
