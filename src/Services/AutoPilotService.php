<?php

namespace VNSPO\Services;

if (! defined('ABSPATH')) {
	exit;
}

class AutoPilotService
{


	private $env = array();

	public function __construct()
	{
		$this->detectEnvironment();
	}

	/**
	 * Detect current environment
	 */
	private function detectEnvironment()
	{
		$this->env = array(
			'has_wp_rocket'       => is_plugin_active('wp-rocket/wp-rocket.php'),
			'has_autoptimize'     => is_plugin_active('autoptimize/autoptimize.php'),
			'has_litespeed'       => is_plugin_active('litespeed-cache/litespeed-cache.php'),
			'has_w3tc'            => is_plugin_active('w3-total-cache/w3-total-cache.php'),
			'has_perfmatters'     => is_plugin_active('perfmatters/perfmatters.php'),
			'is_litespeed_server' => false, // Default
		);

		// Server Detection
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized below
		$server_software = isset($_SERVER['SERVER_SOFTWARE']) ? sanitize_text_field(wp_unslash($_SERVER['SERVER_SOFTWARE'])) : '';
		if (strpos($server_software, 'LiteSpeed') !== false) {
			$this->env['is_litespeed_server'] = true;
		}
	}

	/**
	 * Get override value for a specific option key
	 *
	 * @param string $key Option key
	 * @param mixed  $current_value User configured value
	 * @return mixed Overridden value or original value
	 */
	public function getOverride($key, $current_value)
	{
		// 1. Conflict: Multiple Page Caches
		if ('enable_page_cache' === $key) {
			if ($this->env['has_wp_rocket'] || $this->env['has_litespeed'] || $this->env['has_w3tc']) {
				return false; // Force Disable
			}
		}

		// 2. Conflict: Multiple Asset Minification
		if ('enable_asset_minify' === $key) {
			if ($this->env['has_wp_rocket'] || $this->env['has_autoptimize'] || $this->env['has_perfmatters']) {
				return false; // Force Disable
			}
		}

		// 3. Conflict: Multiple Lazy Load
		if ('enable_lazy_load' === $key) {
			if ($this->env['has_wp_rocket'] || $this->env['has_litespeed']) {
				return false; // Force Disable
			}
		}

		// 4. Logic Conflict: Defer vs Async (Self-Correction)
		// We handle this by priority. If Defer is enabled, we force Async off if checked.
		// Note: This requires context of other settings, which is tricky in single key lookup.
		// Detailed logic usually happens in full config parsing.

		return $current_value;
	}

	/**
	 * Get list of active overrides for UI display
	 *
	 * @return array ['key' => 'Reason']
	 */
	public function getActiveOverrides()
	{
		$overrides = array();

		if ($this->env['has_wp_rocket']) {
			$overrides['enable_page_cache']   = 'Managed by WP Rocket';
			$overrides['enable_asset_minify'] = 'Managed by WP Rocket';
			$overrides['enable_lazy_load']    = 'Managed by WP Rocket';
		} elseif ($this->env['has_litespeed']) {
			$overrides['enable_page_cache'] = 'Managed by LiteSpeed Cache';
			$overrides['enable_lazy_load']  = 'Managed by LiteSpeed Cache';
		} elseif ($this->env['has_autoptimize']) {
			$overrides['enable_asset_minify'] = 'Managed by Autoptimize';
		}

		return $overrides;
	}

	/**
	 * Check if Autopilot is engaged
	 */
	public function isEngaged()
	{
		return ! empty($this->getActiveOverrides());
	}

	/**
	 * Get Hosting Tier (Smart Profiling)
	 *
	 * @return array { tier: 'basic'|'pro'|'ultra', label: string, color: string }
	 */
	public function getHostingTier()
	{
		if (! class_exists('\\VNSPO\\Services\\System\\ServerProfiler')) {
			require_once __DIR__ . '/System/ServerProfiler.php';
		}

		$profiler = new \VNSPO\Services\System\ServerProfiler();
		$profile  = $profiler->get_profile();
		$tier     = $profile['tier'];

		$meta = array(
			'basic' => array(
				'label' => 'Standard Hosting',
				'color' => '#64748b',
			),
			'pro'   => array(
				'label' => 'High Performance',
				'color' => '#0ea5e9',
			),
			'ultra' => array(
				'label' => '🚀 Ultra / Dedicated',
				'color' => '#8b5cf6',
			),
		);

		return array_merge($profile, $meta[$tier] ?? $meta['basic']);
	}

	/**
	 * Check if Turbo Mode should be active
	 */
	public function isTurboMode()
	{
		$tier = $this->getHostingTier();
		return $tier['tier'] === 'ultra';
	}
}
