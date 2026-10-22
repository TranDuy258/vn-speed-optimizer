<?php

namespace VNSPO\Services\Optimization\Network;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class SpeculationRules
 *
 * Implements the Speculation Rules API for instant page navigation.
 * Modern replacement for Quicklink/InstantClick.
 *
 * @package VNSPO\Services\Optimization
 * @since 1.2.0
 * @see https://developer.chrome.com/docs/web-platform/prerender-pages
 */
class SpeculationRules {


	public function __construct() {
		$options = \get_option( 'vnspo_options', array() );

		// Check if enabled (Default: Disabled)
		if ( empty( $options['speculation_rules'] ) ) {
			return;
		}

		\add_action( 'wp_head', array( $this, 'inject_speculation_rules' ), 5 );
	}

	/**
	 * Inject API JSON
	 */
	public function inject_speculation_rules() {
		// Only valid for frontend
		if ( \is_admin() || \is_feed() ) {
			return;
		}

		// JSON Config
		// Prerender: moderate (hover > 200ms or pointer down)
		// Target: Same origin links
		$rules = array(
			'prerender' => array(
				array(
					'source'    => 'document',
					'where'     => array(
						'and' => array(
							array( 'href_matches' => '/*' ), // All links
							array( 'href_not_matches' => '/wp-admin/*' ), // Exclude admin
							array( 'href_not_matches' => '/wp-login.php' ), // Exclude login
							array( 'href_not_matches' => '/logout' ),
							array( 'href_not_matches' => '/*add-to-cart=*' ), // Exclude actions
						),
					),
					'eagerness' => 'moderate', // Balance between speed and data usage
				),
			),
		);

		echo '<script type="speculationrules">' . wp_json_encode( $rules ) . '</script>';
	}
}
