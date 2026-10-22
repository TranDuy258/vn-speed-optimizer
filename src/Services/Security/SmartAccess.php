<?php

namespace VNSPO\Services\Security;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SmartAccess {


	public function __construct() {
		$options = \get_option( 'vnspo_options' );
		if ( empty( $options['smart_access'] ) ) {
			return;
		}

		\add_action( 'wp_enqueue_scripts', array( $this, 'enqueueScripts' ) );
		\add_action( 'template_redirect', array( $this, 'startBuffering' ), 2 ); // Run after other buffers
	}

	public function enqueueScripts() {
		\wp_enqueue_script(
			'vnspo-smart-access',
			VNSPO_URL . 'assets/js/vnspo-access.js',
			array(),
			VNSPO_VERSION,
			true // Footer
		);
	}

	public function startBuffering() {
		if ( \is_admin() || \is_feed() ) {
			return;
		}
		\ob_start( array( $this, 'processHTML' ) );
	}

	public function processHTML( $html ) {
		if ( \strlen( $html ) < 100 ) {
			return $html;
		}

		// 1. Robust Viewport Fix
		// Matches <meta ... name="viewport" ... > allowing newlines and mixed attributes
		$html = \preg_replace_callback(
			'/(<meta\s+[^>]*name=["\']viewport["\'][^>]*>)/is',
			function ( $matches ) {
				$tag = $matches[0];

				// Force user-scalable=yes
				if ( \stripos( $tag, 'user-scalable=no' ) !== false ) {
					$tag = \str_ireplace( 'user-scalable=no', 'user-scalable=yes', $tag );
				} elseif ( \stripos( $tag, 'user-scalable' ) === false ) {
					// If missing, it defaults to yes, but explicitly adding it is clearer for scanners
					// $tag = str_replace('content="', 'content="user-scalable=yes, ', $tag);
				}

				// Force maximum-scale=5
				if ( \stripos( $tag, 'maximum-scale' ) !== false ) {
					// Replace maximum-scale=1, 1.0, etc with 5
					$tag = \preg_replace( '/maximum-scale=[0-9.]+/i', 'maximum-scale=5', $tag );
				} else {
					// If missing, append it to content attribute
					$tag = \preg_replace( '/content=["\']([^"\']*)["\']/i', 'content="$1, maximum-scale=5"', $tag );
				}

				return $tag;
			},
			$html
		);

		// 2. Inject Accessibility CSS (Contrast Fixes)
		// Darkening #ed1c24 (Red) to #cf1010 (>4.5:1 ratio on white)
		$access_css = '<style id="vnspo-access-css">
            /* VNSPO: Accessibility Contrast Overrides */
            h3[style*="color:#ed1e24"], 
            span[style*="color: #ed1c24"], 
            .header-cart-title, 
            .post-title.is-large { 
                color: #cf1010 !important; 
            }
            /* Darken generic red text */
            *[style*="color: red"], *[style*="color: #ed1c24"], *[style*="color:#ed1c24"] {
                color: #cf1010 !important;
            }
            /* Ensure links in text have contrast */
            a { color: #0056b3; }
            a:hover { color: #003d82; }
            
            /* Fix potentially hidden focus elements */
            .header-vertical-menu[role="navigation"] { outline: none; }
        </style>';

		// Inject before </head>
		$html = \str_replace( '</head>', $access_css . '</head>', $html );

		return $html;
	}
}
