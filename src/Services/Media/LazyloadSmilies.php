<?php

namespace VNSPO\Services\Media;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class LazyloadSmilies {

	public function __construct() {
		$options = \get_option( 'vnspo_options', array() );

		// Check if enabled (default 0)
		if ( empty( $options['lazyload_smilies'] ) ) {
			return;
		}

		\add_action( 'init', array( $this, 'init' ) );
	}

	public function init() {
		$filters = array(
			'the_content'  => 10,
			'the_excerpt'  => 10,
			'comment_text' => 20,
		);

		foreach ( $filters as $filter => $prio ) {
			if ( \has_filter( $filter, 'convert_smilies' ) ) {
				\remove_filter( $filter, 'convert_smilies', $prio );
				\add_filter( $filter, array( $this, 'convertSmilies' ), $prio );
			}
		}

		\add_action( 'wp_head', array( $this, 'printInlineCSS' ) );
		\add_action( 'wp_footer', array( $this, 'printInlineJS' ) );
	}

	public function convertSmilies( $text ) {
		$content = \convert_smilies( $text );
		return $this->replaceSmilies( $content );
	}

	public function replaceSmilies( $content ) {
		return preg_replace_callback(
			'/<img[^>]+class="wp-smiley"[^>]*>/i',
			function ( $matches ) {
				return str_replace( ' src=', ' loading="lazy" src=', $matches[0] );
			},
			$content
		);
	}

	public function printInlineCSS() {
		echo '<style>.wp-smiley { vertical-align: middle; }</style>';
	}

	public function printInlineJS() {
		// JS not strictly needed if native lazy load is used
	}
}
