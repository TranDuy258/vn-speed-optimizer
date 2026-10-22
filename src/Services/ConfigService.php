<?php

namespace VNSPO\Services;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class ConfigService {


	/**
	 * Default Configuration ("Safe Mode")
	 */
	private $defaults = array(
		'enable_page_cache'        => true,  // Safe
		'enable_browser_cache'     => true,  // Safe
		'enable_asset_minify'      => false, // Risk
		'enable_defer_js'          => false, // Risk
		'enable_smart_images'      => false, // Cloud
		'enable_community_cdn'     => false, // Cloud
		'enable_lazy_load'         => true,  // Safe
		'preload_lcp'              => true,  // Safe
		'upload_max_width'         => 2560,  // Image Opt
		'enable_auto_resize'       => true,  // Image Opt

		// Tier 3 Performance (Flying Press DNA)
		'enable_lazy_render'       => true,  // Content-Visibility (Safe)
		'lazy_render_selectors'    => "#comments\n#footer\n.sidebar",
		'enable_interaction_delay' => false, // Risk (Manual Toggle)
		'delay_js_handles'         => "fbq\ngt\ngoogle_tag_manager",
		'enable_local_analytics'   => false, // Risk (Manual Toggle)

		// Phase 21: Sleeping Giants Activation
		'smart_maps'               => true,  // Safe (Click-to-Load)
		'social_boost'             => false, // Opt-in required (External Call)
		'smart_schema'             => true,  // Safe (JSON-LD)
		'instant_touch'            => true,  // Safe (Preload)

		// Smart Accessibility defaults
		'fix_img_dimensions'       => true,
		'fix_touch_targets'        => true,
		'fix_empty_links'          => true,
		'auto_meta_desc'           => true,
		'enable_auto_fix_404'      => true,

		// Smart Cleanup Merged
		'smart_security_headers'   => true,
		'woo_optimize'             => true,
		'smart_cleanup_head'       => true,
	);

	/**
	 * @var \VNSPO\Services\AutoPilotService|null
	 */
	private $autopilot;

	/**
	 * @var array Plugin Options
	 */
	public $options = array();

	public function __construct( $autopilot = null ) {
		$this->autopilot = $autopilot;
		$this->options   = \get_option( 'vnspo_options', array() );
	}

	/**
	 * Get option value with default fallback
	 *
	 * @param string $key Option key
	 * @return mixed
	 */
	public function get( $key ) {
		$value = isset( $this->options[ $key ] ) ? $this->options[ $key ] : ( isset( $this->defaults[ $key ] ) ? $this->defaults[ $key ] : null );

		// Apply Autopilot Overrides
		if ( $this->autopilot ) {
			$value = $this->autopilot->getOverride( $key, $value );
		}

		return $value;
	}

	/**
	 * Check if a feature is enabled
	 *
	 * @param string $key Feature constant/key
	 * @return bool
	 */
	public function isEnabled( $key ) {
		// Force boolean cast
		return (bool) $this->get( $key );
	}

	/**
	 * Get all options
	 *
	 * @return array
	 */
	public function all() {
		return \wp_parse_args( $this->options, $this->defaults );
	}
}
