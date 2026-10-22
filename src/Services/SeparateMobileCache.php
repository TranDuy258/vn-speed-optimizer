<?php

/**
 * SeparateMobileCache Service
 *
 * Creates separate cache for mobile devices based on User-Agent
 * Pattern from WP Rocket mobile cache optimization
 *
 * @package VNSPO
 */

namespace VNSPO\Services;

defined( 'ABSPATH' ) || exit;

class SeparateMobileCache {


	/**
	 * Mobile User-Agent patterns
	 *
	 * @var array
	 */
	private $mobile_agents = array(
		'Android',
		'iPhone',
		'iPad',
		'iPod',
		'BlackBerry',
		'IEMobile',
		'Opera Mini',
		'Mobile',
		'webOS',
	);

	/**
	 * Boot the service
	 */
	public function boot() {
		$options = get_option( 'vnspo_options', array() );

		if ( empty( $options['separate_mobile_cache'] ) ) {
			return;
		}

		// Modify cache key for mobile
		add_filter( 'vnspo_cache_key', array( $this, 'modify_cache_key' ), 10, 1 );
		add_filter( 'vnspo_cache_dir', array( $this, 'modify_cache_dir' ), 10, 1 );
	}

	/**
	 * Modify cache key to include device type
	 *
	 * @param string $key Original cache key.
	 * @return string Modified cache key.
	 */
	public function modify_cache_key( $key ) {
		if ( $this->is_mobile() ) {
			$key .= '-mobile';
		} else {
			$key .= '-desktop';
		}

		return $key;
	}

	/**
	 * Modify cache directory for mobile
	 *
	 * @param string $dir Original cache directory.
	 * @return string Modified cache directory.
	 */
	public function modify_cache_dir( $dir ) {
		if ( $this->is_mobile() ) {
			$dir = str_replace( '/cache/', '/cache/mobile/', $dir );
		} else {
			$dir = str_replace( '/cache/', '/cache/desktop/', $dir );
		}

		return $dir;
	}

	/**
	 * Detect if request is from mobile device
	 *
	 * @return bool True if mobile.
	 */
	private function is_mobile() {
		$user_agent = isset( $_SERVER['HTTP_USER_AGENT'] ) ? \sanitize_text_field( \wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';

		if ( empty( $user_agent ) ) {
			return false;
		}

		foreach ( $this->mobile_agents as $agent ) {
			if ( stripos( $user_agent, $agent ) !== false ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Get device type for current request
	 *
	 * @return string 'mobile' or 'desktop'.
	 */
	public function get_device_type() {
		return $this->is_mobile() ? 'mobile' : 'desktop';
	}
}
