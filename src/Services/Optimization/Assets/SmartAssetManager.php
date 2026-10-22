<?php

namespace VNSPO\Services\Optimization\Assets;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SmartAssetManager {


	protected $options;

	public function __construct() {
		$this->options = \get_option( 'vnspo_options' );

		if ( ! empty( $this->options['disable_global_styles'] ) ) {
			\add_action( 'wp_enqueue_scripts', array( $this, 'remove_global_styles' ), 100 );
			\add_action( 'wp_body_open', array( $this, 'remove_global_styles_svg' ) );
		}

		if ( ! empty( $this->options['disable_woo_cart_fragments'] ) ) {
			\add_action( 'wp_enqueue_scripts', array( $this, 'dequeue_woo_fragments' ), 99 );
		}

		if ( ! empty( $this->options['disable_classic_theme_styles'] ) ) {
			\add_action( 'wp_enqueue_scripts', array( $this, 'dequeue_classic_styles' ), 100 );
		}
	}

	public function remove_global_styles() {
		\wp_dequeue_style( 'global-styles' );
	}

	public function remove_global_styles_svg() {
		\remove_action( 'wp_body_open', 'wp_global_styles_render_svg_filters' );
	}

	public function dequeue_woo_fragments() {
		if ( function_exists( 'is_woocommerce' ) ) {
			// Dequeue if not on WooCommerce pages
			if ( ! \is_woocommerce() && ! \is_cart() && ! \is_checkout() ) {
				\wp_dequeue_script( 'wc-cart-fragments' );
			}
		}
	}

	public function dequeue_classic_styles() {
		\wp_dequeue_style( 'classic-theme-styles' );
	}
}

