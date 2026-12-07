<?php

namespace VNSPO\Services\Optimization\Rendering;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class HTMLMinifier
 *
 * Minifies HTML output by removing unnecessary whitespace and comments.
 * Uses output buffering.
 *
 * @package VNSPO\Services\Optimization\Rendering
 * @since 1.2.0
 */
class HTMLMinifier {

	public function __construct() {
		$options = get_option( 'vnspo_options', array() );

		if ( empty( $options['enable_html_minify'] ) ) {
			return;
		}

		if ( is_admin() || is_feed() || ( defined( 'DOING_AJAX' ) && DOING_AJAX ) ) {
			return;
		}

		// Check compatibility (Page Builders, etc.)
		if ( ! apply_filters( 'vnspo_minify_html', true ) ) {
			return;
		}

		add_action( 'template_redirect', array( $this, 'start_buffering' ), 1 );
	}

	public function start_buffering() {
		// Guard: prevent double-buffering with other VNSPO ob layers
		if ( defined( 'VNSPO_HTML_MINIFIER_BUFFERING' ) ) {
			return;
		}
		ob_start( array( $this, 'minify_html' ) );
		define( 'VNSPO_HTML_MINIFIER_BUFFERING', true );
	}

	public function minify_html( $buffer ) {
		if ( ! $buffer ) {
			return $buffer;
		}

		// 1. Protect special tags (script, style, pre, textarea)
		// We protect these to ensure their content (formatting, JS comments, etc.) remains untouched.
		$protected = array();
		$holder    = 'VNSPO_PROTECTED_BLOCK_';

		$buffer = preg_replace_callback(
			'/(<(script|style|pre|textarea)[^>]*>.*?<\/\2>)/si',
			function ( $matches ) use ( &$protected, $holder ) {
				$key               = $holder . count( $protected ) . '___';
				$protected[ $key ] = $matches[0];
				return $key;
			},
			$buffer
		);

		// 2. Remove HTML comments (but keep IE conditionals and preserved comments)
		$buffer = preg_replace( '/<!--(?!\s*(?:\[if [^\]]+]|<!|>))(?:(?!-->).)*-->/s', '', $buffer );

		// 3. Safe Minification Strategy (Line-based)
		// Instead of collapsing everything to one line (risky for JS // comments and inline-block),
		// we essentially just remove indentation and empty lines.

		// Normalize line endings
		$buffer = str_replace( array( "\r\n", "\r" ), "\n", $buffer );

		// Remove whitespace from start and end of lines
		$buffer = preg_replace( '/^\s+/m', '', $buffer );
		$buffer = preg_replace( '/\s+$/m', '', $buffer );

		// Remove empty lines
		$buffer = preg_replace( '/\n+/', "\n", $buffer );

		// Optional: Remove spaces between tags ONLY if safe (skipped for now to prevent layout breaks)
		// $buffer = preg_replace('/>\s+</', '><', $buffer);

		// 4. Restore protected tags
		if ( ! empty( $protected ) ) {
			$buffer = str_replace( array_keys( $protected ), array_values( $protected ), $buffer );
		}

		return trim( $buffer );
	}
}
