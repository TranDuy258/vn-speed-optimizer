<?php

namespace VNSPO\Services;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Gamification
 *
 * Tracks user contribution (bandwidth saved) and awards Speed Points.
 *
 * @package VNSPO\Services
 * @since 1.2.0
 */
class Gamification {

	public function __construct() {
		// Hook into optimization events to award points
		add_action( 'vnspo_image_optimized', array( $this, 'award_points_image' ), 10, 2 );
		add_action( 'vnspo_p2p_served', array( $this, 'award_points_p2p' ), 10, 1 );
	}

	/**
	 * Get current user points
	 */
	public static function get_points() {
		return (int) get_option( 'vnspo_speed_points', 0 );
	}

	/**
	 * Get user rank title
	 */
	public static function get_rank_title() {
		$points = self::get_points();

		if ( $points > 100000 ) {
			return '🚀 Speed Master';
		}
		if ( $points > 50000 ) {
			return '🏎️ Racer';
		}
		if ( $points > 10000 ) {
			return '🚗 Driver';
		}
		if ( $points > 1000 ) {
			return '🚲 Cyclist';
		}
		return '🚶 Walker';
	}

	/**
	 * Award points for image optimization
	 *
	 * @param int $original_size Bytes
	 * @param int $optimized_size Bytes
	 */
	public function award_points_image( $original_size, $optimized_size ) {
		$saved = max( 0, $original_size - $optimized_size );
		if ( $saved > 0 ) {
			// 1 KB saved = 1 Point
			$points = ceil( $saved / 1024 );
			$this->add_points( $points );
		}
	}

	/**
	 * Award points for P2P serving
	 *
	 * @param int $bytes_served
	 */
	public function award_points_p2p( $bytes_served ) {
		// P2P is valuable: 1 KB = 2 Points
		$points = ceil( $bytes_served / 1024 ) * 2;
		$this->add_points( $points );
	}

	/**
	 * Add points to total
	 */
	private function add_points( $amount ) {
		$current = self::get_points();
		update_option( 'vnspo_speed_points', $current + $amount );
	}
}
