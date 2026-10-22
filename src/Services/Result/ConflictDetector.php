<?php

namespace VNSPO\Services\Result;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class ConflictDetector {


	/**
	 * Run all conflict checks
	 *
	 * @return array List of conflicts format: ['level' => 'critical|warning', 'message' => '...']
	 */
	public function detect() {
		$conflicts = array();

		// 1. Check for known Caching Plugins (Critical)
		$caching_plugins = array(
			'wp-rocket/wp-rocket.php'             => 'WP Rocket',
			'autoptimize/autoptimize.php'         => 'Autoptimize',
			'litespeed-cache/litespeed-cache.php' => 'LiteSpeed Cache',
			'w3-total-cache/w3-total-cache.php'   => 'W3 Total Cache',
			'wp-super-cache/wp-cache.php'         => 'WP Super Cache',
			'wp-fastest-cache/wpFastestCache.php' => 'WP Fastest Cache',
			'sg-cachepress/sg-cachepress.php'     => 'SG Optimizer',
		);

		foreach ( $caching_plugins as $path => $name ) {
			if ( is_plugin_active( $path ) ) {
				$conflicts[] = array(
					'level'   => 'critical',
					'message' => sprintf( '<strong>%s Detected:</strong> Multiple caching plugins will cause site breakage. Please deactivate %s or VN Speed Optimizer.', $name, $name ),
				);
			}
		}

		// 2. Check for Cloudflare Rocket Loader (Warning)
		// We can't easily detect Cloudflare headers in Admin, but we can check if user enabled Defer JS
		$options = get_option( 'vnspo_options', array() );

		// 3. Logic Conflicts (Self-Conflict)
		if ( ! empty( $options['enable_defer_js'] ) && ! empty( $options['enable_async_js'] ) ) {
			$conflicts[] = array(
				'level'   => 'warning',
				'message' => '<strong>Logic Conflict:</strong> You have enabled both "Defer JS" and "Async JS". This is redundant and may break scripts. Please choose one.',
			);
		}

		return $conflicts;
	}
}
