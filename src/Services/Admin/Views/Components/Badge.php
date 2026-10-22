<?php

namespace VNSPO\Services\Admin\Views\Components;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Badge Component
 *
 * Renders status badges for auto features in admin UI.
 *
 * @package VNSPO
 * @since 1.1.0
 */
class Badge {


	/**
	 * Render feature badge
	 *
	 * @param string $feature_key Option key (e.g., 'db_optimizer')
	 * @param array  $options     Plugin options array
	 * @param bool   $is_pro_feature Whether feature is PRO-only
	 * @return string HTML badge or empty string
	 */
	public static function render( $feature_key, $options, $is_pro_feature = false ) {
		$is_enabled = isset( $options[ $feature_key ] ) && $options[ $feature_key ];

		if ( ! $is_enabled ) {
			return '';
		}

		$badge_class = $is_pro_feature ? 'vnspo-badge-pro-active' : 'vnspo-badge-auto-active';
		$badge_text  = $is_pro_feature ? 'PRO ACTIVE' : 'AUTO ACTIVE';

		return sprintf(
			'<span class="%s">%s</span>',
			\esc_attr( $badge_class ),
			\esc_html( $badge_text )
		);
	}
}
