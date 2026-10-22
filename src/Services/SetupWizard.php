<?php

namespace VNSPO\Services;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class SetupWizard
 *
 * Handles the onboarding experience and one-click configuration.
 *
 * @package VNSPO\Services
 * @since 1.2.0
 */
class SetupWizard {


	public function __construct() {
		add_action( 'wp_ajax_vnspo_wizard_save', array( $this, 'save_wizard_settings' ) );
	}

	/**
	 * Verify if wizard should be shown
	 */
	public static function should_show_wizard() {
		$options = get_option( 'vnspo_options', array() );

		// If option is explicitly set to completed, don't show
		if ( ! empty( $options['wizard_completed'] ) ) {
			return false;
		}

		// If plugin is seemingly configured (legacy users), assume completed
		if ( ! empty( $options['smart_images'] ) || ! empty( $options['page_cache'] ) ) {
			// Mark as completed silently for old users so they don't get annoyed
			$options['wizard_completed'] = 1;
			update_option( 'vnspo_options', $options );
			return false;
		}

		return true;
	}

	/**
	 * AJAX: Save Wizard Settings
	 */
	public function save_wizard_settings() {
		check_ajax_referer( 'vnspo_wizard_nonce', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => 'Unauthorized' ) );
		}

		$mode = sanitize_text_field( $_POST['mode'] ); // 'safe', 'balanced', 'aggressive'
		$p2p  = isset( $_POST['p2p'] ) && $_POST['p2p'] === 'true';

		$options = get_option( 'vnspo_options', array() );

		// 1. Apply Preset based on Mode
		/*
		 * Safe: Basic Cleanup, Local Fonts, Heartbeat Limit.
		 * Balanced: + Smart Images, Page Cache, Browser Cache, LazyLoad.
		 * Aggressive: + Critical CSS, Defer JS, Heartbeat Aggressive.
		 */

		// Common defaults
		$options['smart_fonts_local'] = 1; // Always good
		$options['heartbeat_control'] = 'limit'; // 60s
		$options['disable_emojis']    = 1;
		$options['disable_embeds']    = 1;

		if ( $mode === 'balanced' || $mode === 'aggressive' ) {
			$options['smart_images']   = 1;
			$options['page_cache']     = 1;
			$options['browser_cache']  = 1;
			$options['auto_meta_desc'] = 1;
		}

		if ( $mode === 'aggressive' ) {
			$options['defer_js'] = 1;
			// async_css removed
			$options['heartbeat_control'] = 'aggressive';
			$options['smart_js_delay']    = 1;
		}

		// 2. Apply P2P
		if ( $p2p ) {
			$options['community_cdn'] = 1;
		}

		// 3. Mark Completed
		$options['wizard_completed'] = 1;

		update_option( 'vnspo_options', $options );

		// Verify License if Aggressive? (Skip for now, keep flow simple)

		wp_send_json_success( array( 'message' => 'Configuration saved!' ) );
	}
}
