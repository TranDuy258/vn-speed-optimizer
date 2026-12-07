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
		// Only valid for anonymous non-checkout frontend requests
		if ( \is_admin() || \is_feed() || \is_user_logged_in() || \defined( 'VNSPO_SPECULATION_INJECTED' ) ) {
			return;
		}
		if ( \function_exists( 'is_cart' ) && ( \is_cart() || \is_checkout() || \is_account_page() ) ) {
			return;
		}
		\define( 'VNSPO_SPECULATION_INJECTED', true );

		$exclusions = array(
			array( 'href_matches' => '/*' ),
			array( 'not' => array( 'href_matches' => '/wp-admin/*' ) ),
			array( 'not' => array( 'href_matches' => '/wp-login.php' ) ),
			array( 'not' => array( 'href_matches' => '/logout' ) ),
			array( 'not' => array( 'href_matches' => '/cart*' ) ),
			array( 'not' => array( 'href_matches' => '/checkout*' ) ),
			array( 'not' => array( 'href_matches' => '/my-account*' ) ),
			array( 'not' => array( 'href_matches' => '/gio-hang*' ) ),
			array( 'not' => array( 'href_matches' => '/thanh-toan*' ) ),
			array( 'not' => array( 'href_matches' => '/tai-khoan*' ) ),
			array( 'not' => array( 'href_matches' => '/*\\?add-to-cart=*' ) ),
			array( 'not' => array( 'href_matches' => '/*\\?remove_item=*' ) ),
			array( 'not' => array( 'href_matches' => '/*\\?wc-ajax=*' ) ),
			array( 'not' => array( 'selector_matches' => '.no-prerender, [rel~=nofollow]' ) ),
		);

		$rules = array(
			'prefetch' => array(
				array(
					'source'    => 'document',
					'where'     => array( 'and' => $exclusions ),
					'eagerness' => 'moderate',
				),
			),
			'prerender' => array(
				array(
					'source'    => 'document',
					'where'     => array( 'and' => $exclusions ),
					'eagerness' => 'moderate',
				),
			),
		);

		echo '<script type="speculationrules">' . wp_json_encode( $rules ) . '</script>';
	}
}
