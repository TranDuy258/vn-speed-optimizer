<?php

namespace VNSPO\Services\Core;

if (! defined('ABSPATH')) {
	exit;
}

/**
 * ConfigService
 *
 * Provides type-safe access to plugin options with default fallback.
 * Uses OptionsRegistry as the single source of defaults.
 *
 * Naming convention: Services call `isEnabled('enable_xxx')` but the
 * actual DB key is the plain key (e.g., 'page_cache'). This class
 * handles the mapping transparently.
 *
 * @package VNSPO\Services
 * @since 1.0.0
 */
class ConfigService
{
	/**
	 * Mapping of ConfigService-style keys (with enable_ prefix)
	 * to the canonical plain keys used in OptionsRegistry.
	 *
	 * @var array
	 */
	private $enable_map = array(
		'enable_page_cache'        => 'page_cache',
		'enable_browser_cache'     => 'browser_cache',
		'enable_asset_minify'      => 'asset_minify',
		'enable_defer_js'          => 'defer_js',
		'enable_smart_images'      => 'smart_images',
		'enable_community_cdn'     => 'community_acceleration',
		'enable_lazy_load'         => 'lazy_load',
		'enable_lazy_render'       => 'lazy_render',
		'enable_interaction_delay' => 'interaction_delay',
		'enable_local_analytics'  => 'local_analytics',
		'enable_auto_resize'       => 'auto_resize',
		'enable_mobile_optimization' => 'mobile_optimization',
		'social_boost'            => 'social_boost',
		'smart_schema'            => 'smart_schema',
	);

	/**
	 * @var \VNSPO\Services\Core\AutoPilotService|null
	 */
	private $autopilot;

	/**
	 * @var array Raw plugin options from DB
	 */
	public $options = array();

	/**
	 * @var array Default values from OptionsRegistry
	 */
	private $defaults = array();

	public function __construct($autopilot = null)
	{
		$this->autopilot = $autopilot;
		$this->options   = \get_option('vnspo_options', array());

		// Build defaults map from OptionsRegistry
		foreach (OptionsRegistry::all() as $key => $meta) {
			$this->defaults[$key] = $meta['default'];
		}
	}

	/**
	 * Resolve a ConfigService-style key to the canonical registry key.
	 *
	 * @param string $key e.g. 'enable_page_cache' or 'page_cache'
	 * @return string canonical key e.g. 'page_cache'
	 */
	private function resolve($key)
	{
		// If the key exists as-is in registry, use it
		if (isset($this->defaults[$key])) {
			return $key;
		}
		// Otherwise try the enable_ map
		if (isset($this->enable_map[$key])) {
			return $this->enable_map[$key];
		}
		// Strip enable_ prefix and try
		if (strpos($key, 'enable_') === 0) {
			$plain = substr($key, 7);
			if (isset($this->defaults[$plain])) {
				return $plain;
			}
		}
		return $key;
	}

	/**
	 * Get option value with default fallback.
	 *
	 * @param string $key Option key (supports enable_ prefix)
	 * @return mixed
	 */
	public function get($key)
	{
		$canonical = $this->resolve($key);
		$value     = isset($this->options[$canonical])
			? $this->options[$canonical]
			: (isset($this->defaults[$canonical]) ? $this->defaults[$canonical] : null);

		// Apply Autopilot overrides
		if ($this->autopilot) {
			$value = $this->autopilot->getOverride($canonical, $value);
		}

		return $value;
	}

	/**
	 * Check if a feature is enabled.
	 *
	 * @param string $key Feature key (supports enable_ prefix)
	 * @return bool
	 */
	public function isEnabled($key)
	{
		return (bool) $this->get($key);
	}

	/**
	 * Get all options merged with defaults.
	 *
	 * @return array
	 */
	public function all()
	{
		return \wp_parse_args($this->options, $this->defaults);
	}
}
