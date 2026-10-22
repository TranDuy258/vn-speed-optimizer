<?php

namespace VNSPO\Services;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class CompatibilityManager
 *
 * Handles compatibility with third-party plugins and page builders.
 * Automatically disables optimizations when page builders are active to prevent conflicts (e.g., "Black Screen" in UX Builder).
 *
 * @package VNSPO\Services
 * @since 1.2.0
 */
class CompatibilityManager {



	/**
	 * Boot the service
	 */
	public function boot() {
		// Run check early
		\add_action( 'wp', array( $this, 'check_page_builders' ), 0 );
		\add_action( 'admin_init', array( $this, 'check_page_builders' ), 0 );
	}

	/**
	 * Check for active page builders and disable optimizations if found.
	 */
	public function check_page_builders() {
		if ( $this->is_page_builder_active() ) {
			$this->disable_optimizations();
		}
	}

	/**
	 * Detect if a page builder editor is active.
	 *
	 * @return boolean
	 */
	private function is_page_builder_active() {

		// SECURITY: Sanitize $_GET parameters to prevent injection

		// 1. Flatsome UX Builder
		$app = isset( $_GET['app'] ) ? sanitize_text_field( wp_unslash( $_GET['app'] ) ) : '';
		if ( 'uxbuilder' === $app ) {
			return true;
		}
		if ( isset( $_GET['uxb_iframe'] ) ) {
			return true;
		}

		// 2. Elementor Editor
		$action_get = isset( $_GET['action'] ) ? sanitize_text_field( wp_unslash( $_GET['action'] ) ) : '';
		if ( 'elementor' === $action_get ) {
			return true;
		}
		$action_post = isset( $_POST['action'] ) ? sanitize_text_field( wp_unslash( $_POST['action'] ) ) : '';
		if ( 'elementor_ajax' === $action_post ) {
			return true;
		}

		// 3. Divi Builder
		if ( isset( $_GET['et_fb'] ) ) {
			return true;
		}

		// 4. Beaver Builder
		if ( isset( $_GET['fl_builder'] ) ) {
			return true;
		}

		// 5. WPBakery / Visual Composer
		$vc_editable = isset( $_GET['vc_editable'] ) ? sanitize_text_field( wp_unslash( $_GET['vc_editable'] ) ) : '';
		if ( 'true' === $vc_editable ) {
			return true;
		}

		// 6. Oxygen Builder
		$ct_builder = isset( $_GET['ct_builder'] ) ? sanitize_text_field( wp_unslash( $_GET['ct_builder'] ) ) : '';
		if ( 'true' === $ct_builder ) {
			return true;
		}

		return false;
	}

	/**
	 * Disable all optimizations for the current request.
	 */
	private function disable_optimizations() {
		// Define the constant if not already defined
		if ( ! defined( 'VNSPO_DISABLE_OPTIMIZATIONS' ) ) {
			define( 'VNSPO_DISABLE_OPTIMIZATIONS', true );
		}

		// Disable specific filters/actions used by optimization services

		// HTML Minification
		\add_filter( 'vnspo_minify_html', '__return_false' );

		// JS Optimization
		\add_filter( 'vnspo_minify_js', '__return_false' );
		\add_filter( 'vnspo_combine_js', '__return_false' );
		\add_filter( 'vnspo_delay_js', '__return_false' );
		\add_filter( 'vnspo_defer_js', '__return_false' );

		// CSS Optimization
		\add_filter( 'vnspo_minify_css', '__return_false' );
		\add_filter( 'vnspo_combine_css', '__return_false' );
		\add_filter( 'vnspo_critical_css', '__return_false' );

		// Lazy Load
		\add_filter( 'vnspo_lazy_load_images', '__return_false' );
		\add_filter( 'vnspo_lazy_load_iframes', '__return_false' );

		// Lazy Render (Phase 9)
		\add_filter( 'vnspo_lazy_render', '__return_false' );

		// Smart Facade
		\add_filter( 'vnspo_smart_facade_enabled', '__return_false' );

		// Rocket Loader (Cloudflare) - if managed by us
		// ...
	}
}
