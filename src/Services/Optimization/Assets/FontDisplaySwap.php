<?php

namespace VNSPO\Services\Optimization\Assets;

defined( 'ABSPATH' ) || exit;

/**
 * Font Display Swap Service
 *
 * Auto-inject font-display:swap to @font-face rules for faster LCP.
 * Inspired by WP Rocket's Minify/CSS pattern.
 */
class FontDisplaySwap {

	public function __construct() {
		add_action( 'wp_loaded', array( $this, 'maybe_enable' ) );
	}

	/**
	 * Enable output buffering if feature is active
	 */
	public function maybe_enable() {
		$options = get_option( 'vnspo_options', array() );

		if ( empty( $options['font_display_swap'] ) ) {
			return;
		}

		if ( is_admin() ) {
			return;
		}

		// Start output buffering to inject font-display
		add_action( 'template_redirect', array( $this, 'start_buffering' ), 2 );
	}

	/**
	 * Start output buffering
	 */
	public function start_buffering() {
		ob_start( array( $this, 'apply_font_display' ) );
	}

	/**
	 * Apply font-display:swap to all @font-face rules
	 *
	 * @param string $html HTML content
	 * @return string Modified HTML
	 */
	public function apply_font_display( $html ) {
		if ( empty( $html ) ) {
			return $html;
		}

		// Find all <style> blocks
		$html = preg_replace_callback(
			'/<style([^>]*)>(.*?)<\/style>/is',
			array( $this, 'process_style_block' ),
			$html
		);

		// Find all inline CSS in <link> tags (if stylesheet has font-face)
		// Note: This only affects inline CSS; external stylesheets need server-side processing

		return $html;
	}

	/**
	 * Process a single <style> block
	 *
	 * @param array $matches Regex matches
	 * @return string Modified style block
	 */
	private function process_style_block( $matches ) {
		$attributes  = $matches[1];
		$css_content = $matches[2];

		// Check if this CSS contains @font-face
		if ( stripos( $css_content, '@font-face' ) === false ) {
			return $matches[0]; // No @font-face, return original
		}

		// Process each @font-face rule
		$css_content = preg_replace_callback(
			'/@font-face\s*\{([^}]+)\}/i',
			array( $this, 'add_display_swap' ),
			$css_content
		);

		return '<style' . $attributes . '>' . $css_content . '</style>';
	}

	/**
	 * Add font-display:swap to a @font-face rule
	 *
	 * @param array $matches Regex matches
	 * @return string Modified @font-face rule
	 */
	private function add_display_swap( $matches ) {
		$rule_content = $matches[1];

		// Check if font-display already exists
		if ( preg_match( '/font-display\s*:/i', $rule_content ) ) {
			return $matches[0]; // Already has font-display, skip
		}

		// Add font-display:swap before the closing brace
		$modified_content = trim( $rule_content ) . '; font-display: swap';

		return '@font-face { ' . $modified_content . ' }';
	}
}

