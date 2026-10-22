<?php

namespace VNSPO\Services\Optimization\Rendering;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class NoJSFallback {

	public function __construct() {
		// Only run if lazyload is active
		$options = \get_option( 'vnspo_options', array() );

		$lazy_images  = ! empty( $options['smart_images'] );
		$lazy_iframes = ! empty( $options['lazyload_iframes'] );

		if ( ! $lazy_images && ! $lazy_iframes ) {
			return;
		}

		\add_action( 'wp_head', array( $this, 'insertNoJSCSS' ) );
	}

	public function insertNoJSCSS() {
		echo '<noscript><style id="vnspo-lazyload-nojs">img.lazyload,iframe.lazyload{display:none!important}</style></noscript>';
	}
}

