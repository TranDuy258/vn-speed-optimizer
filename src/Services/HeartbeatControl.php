<?php

namespace VNSPO\Services;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class HeartbeatControl
 *
 * Controls WordPress Heartbeat API to reduce high CPU usage on admin-ajax.php.
 * Allows changing frequency or checking locations.
 *
 * @package VNSPO\Services
 * @since 1.2.0
 */
class HeartbeatControl {

	public function __construct() {
		add_action( 'init', array( $this, 'init_hooks' ) );
	}

	public function init_hooks() {
		$options = get_option( 'vnspo_options', array() );

		// Only run if configured
		if ( empty( $options['heartbeat_control'] ) ) {
			return;
		}

		add_filter( 'heartbeat_settings', array( $this, 'modify_heartbeat_settings' ) );
	}

	/**
	 * Modify Heartbeat frequency
	 *
	 * @param array $settings
	 * @return array
	 */
	public function modify_heartbeat_settings( $settings ) {
		$options   = get_option( 'vnspo_options', array() );
		$frequency = isset( $options['heartbeat_frequency'] ) ? (int) $options['heartbeat_frequency'] : 60;

		// Valid frequencies: 15, 60, etc.
		// 0 means disable (handled by not returning settings or separate logic, but WP expects 15-120 usually)

		// If set to 'disable', we can actually stop script execution via another hook,
		// but changing interval to max (e.g. 120s or 60s) is safer for autosave.

		// Let's implement the standard logic:
		// Locations: 'dashboard', 'frontend', 'post-edit'

		// For V1 (Quick Win): Global Frequency Cap (60s) or Disable everywhere except post-edit.

		$location = $this->get_current_screen_type();

		// Check if we should disable entirely for this location
		// NOTE: Totally disabling heartbeat can break Post Locking and Autosave.
		// Safer approach: Set to 60s everywhere, 120s on dashboard.

		switch ( $options['heartbeat_control'] ) {
			case 'limit': // Limit to 60s
				$settings['interval'] = 60;
				break;
			case 'disable_dashboard': // Disable on Dashboard, 60s elsewhere
				if ( $location === 'dashboard' || $location === 'frontend' ) {
					// To "disable", we can make it very long or remove the script (better handled in enqueue).
					// But changing interval is easier.
					// Let's try deregistering script in enqueue hook if needed?
					// For now, let's just set a very long interval.
					$settings['interval'] = 300;
				} else {
					$settings['interval'] = 60;
				}
				break;
			case 'aggressive': // 120s everywhere
				$settings['interval'] = 120;
				break;
		}

		// Override with specific frequency value if provided and valid
		if ( $frequency >= 15 && $frequency <= 300 ) {
			$settings['interval'] = $frequency;
		}

		return $settings;
	}

	/**
	 * Detect current screen type
	 */
	private function get_current_screen_type() {
		if ( is_admin() ) {
			$screen = get_current_screen();
			if ( $screen && $screen->base == 'post' ) {
				return 'post-edit';
			}
			return 'dashboard';
		}
		return 'frontend';
	}
}
