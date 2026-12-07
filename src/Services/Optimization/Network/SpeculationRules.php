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
		if ( \is_admin() || \is_feed() || \defined( 'VNSPO_SPECULATION_INJECTED' ) ) {
			return;
		}
		\define( 'VNSPO_SPECULATION_INJECTED', true );

		// JSON Config
		// Prerender: moderate (hover > 200ms or pointer down)
		// Target: Same origin links
		//
		// IMPORTANT: The Speculation Rules API requires at least one of
		// 'prefetch' or 'prerender' rules with a valid 'source' field
		// that the browser can parse. Both are included here for
		// broader browser compatibility (prefetch for Firefox/Safari
		// once supported, prerender for Chrome 108+).
		$rules = array(
			'prefetch' => array(
				array(
					'source'    => 'document',
					'where'     => array(
						'and' => array(
							array( 'href_matches' => '/*' ),
							array( 'not' => array( 'href_matches' => '/wp-admin/*' ) ),
							array( 'not' => array( 'href_matches' => '/wp-login.php' ) ),
							array( 'not' => array( 'href_matches' => '/logout' ) ),
							array( 'not' => array( 'href_matches' => '/*\\?add-to-cart=*' ) ),
						),
					),
					'eagerness' => 'moderate',
				),
			),
			'prerender' => array(
				array(
					'source'    => 'document',
					'where'     => array(
						'and' => array(
							array( 'href_matches' => '/*' ),
							array( 'not' => array( 'href_matches' => '/wp-admin/*' ) ),
							array( 'not' => array( 'href_matches' => '/wp-login.php' ) ),
							array( 'not' => array( 'href_matches' => '/logout' ) ),
							array( 'not' => array( 'href_matches' => '/*\\?add-to-cart=*' ) ),
						),
					),
					'eagerness' => 'moderate',
				),
			),
		);

		echo '<script type="speculationrules">' . wp_json_encode( $rules ) . '</script>';
	}
}
