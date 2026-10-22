<?php

namespace VNSPO\Services\Database;

use VNSPO\Services\LicenseManager;

defined( 'ABSPATH' ) || exit;

/**
 * Scheduled Actions Service
 *
 * Enable time-based activation/deactivation of features using ActionScheduler.
 * Example: Disable compression during peak hours, enable during off-peak.
 */
class ScheduledActions {


	protected $is_pro;

	public function __construct() {
		$this->is_pro = LicenseManager::is_pro();

		// Register scheduled action hooks
		add_action( 'vnspo_scheduled_enable_feature', array( $this, 'scheduled_enable' ), 10, 1 );
		add_action( 'vnspo_scheduled_disable_feature', array( $this, 'scheduled_disable' ), 10, 1 );

		// Admin AJAX for managing schedules
		add_action( 'wp_ajax_vnspo_save_schedule', array( $this, 'save_schedule' ) );
	}

	/**
	 * Schedule feature activation
	 *
	 * @param string $feature Feature key (e.g. 'gzip_compression')
	 * @param int    $timestamp Unix timestamp
	 */
	public function schedule_enable( $feature, $timestamp ) {
		if ( ! function_exists( 'as_schedule_single_action' ) ) {
			return; // ActionScheduler not available
		}

		as_schedule_single_action(
			$timestamp,
			'vnspo_scheduled_enable_feature',
			array( 'feature' => $feature ),
			'vnspo'
		);
	}

	/**
	 * Schedule feature deactivation
	 *
	 * @param string $feature Feature key
	 * @param int    $timestamp Unix timestamp
	 */
	public function schedule_disable( $feature, $timestamp ) {
		if ( ! function_exists( 'as_schedule_single_action' ) ) {
			return;
		}

		as_schedule_single_action(
			$timestamp,
			'vnspo_scheduled_disable_feature',
			array( 'feature' => $feature ),
			'vnspo'
		);
	}

	/**
	 * Clear all scheduled actions for a feature
	 *
	 * @param string $feature Feature key
	 */
	public function clear_schedules( $feature ) {
		if ( ! function_exists( 'as_unschedule_all_actions' ) ) {
			return;
		}

		as_unschedule_all_actions( 'vnspo_scheduled_enable_feature', array( 'feature' => $feature ), 'vnspo' );
		as_unschedule_all_actions( 'vnspo_scheduled_disable_feature', array( 'feature' => $feature ), 'vnspo' );
	}

	/**
	 * ActionScheduler callback: Enable feature
	 *
	 * @param array $args Contains 'feature' key
	 */
	public function scheduled_enable( $args ) {
		// PRO Lock
		if ( ! $this->is_pro ) {
			return;
		}

		$feature = isset( $args['feature'] ) ? $args['feature'] : '';
		if ( empty( $feature ) ) {
			return;
		}

		$options             = get_option( 'vnspo_options', array() );
		$options[ $feature ] = 1;
		update_option( 'vnspo_options', $options );

		// Log event
		error_log( "VNSPO: Scheduled activation of feature '{$feature}'" );
	}

	/**
	 * ActionScheduler callback: Disable feature
	 *
	 * @param array $args Contains 'feature' key
	 */
	public function scheduled_disable( $args ) {
		// PRO Lock
		if ( ! $this->is_pro ) {
			return;
		}

		$feature = isset( $args['feature'] ) ? $args['feature'] : '';
		if ( empty( $feature ) ) {
			return;
		}

		$options             = get_option( 'vnspo_options', array() );
		$options[ $feature ] = 0;
		update_option( 'vnspo_options', $options );

		// Log event
		error_log( "VNSPO: Scheduled deactivation of feature '{$feature}'" );
	}

	/**
	 * Get next scheduled enable time for a feature
	 *
	 * @param string $feature Feature key
	 * @return int|false Timestamp or false
	 */
	public static function get_next_enable( $feature ) {
		if ( ! function_exists( 'as_next_scheduled_action' ) ) {
			return false;
		}

		return as_next_scheduled_action( 'vnspo_scheduled_enable_feature', array( 'feature' => $feature ), 'vnspo' );
	}

	/**
	 * Get next scheduled disable time for a feature
	 *
	 * @param string $feature Feature key
	 * @return int|false Timestamp or false
	 */
	public static function get_next_disable( $feature ) {
		if ( ! function_exists( 'as_next_scheduled_action' ) ) {
			return false;
		}

		return as_next_scheduled_action( 'vnspo_scheduled_disable_feature', array( 'feature' => $feature ), 'vnspo' );
	}

	/**
	 * AJAX: Save schedule for a feature
	 */
	public function save_schedule() {
		// Security
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Unauthorized' );
		}

		check_ajax_referer( 'vnspo_schedule', 'nonce' );

		$feature      = isset( $_POST['feature'] ) ? sanitize_text_field( wp_unslash( $_POST['feature'] ) ) : '';
		$enable_date  = isset( $_POST['enable_date'] ) ? sanitize_text_field( wp_unslash( $_POST['enable_date'] ) ) : '';
		$disable_date = isset( $_POST['disable_date'] ) ? sanitize_text_field( wp_unslash( $_POST['disable_date'] ) ) : '';

		if ( empty( $feature ) ) {
			wp_send_json_error( 'Invalid feature' );
		}

		// Clear existing schedules
		$this->clear_schedules( $feature );

		// Schedule new actions
		if ( ! empty( $enable_date ) ) {
			$enable_timestamp = strtotime( $enable_date );
			if ( $enable_timestamp > time() ) {
				$this->schedule_enable( $feature, $enable_timestamp );
			}
		}

		if ( ! empty( $disable_date ) ) {
			$disable_timestamp = strtotime( $disable_date );
			if ( $disable_timestamp > time() ) {
				$this->schedule_disable( $feature, $disable_timestamp );
			}
		}

		wp_send_json_success( 'Schedule saved' );
	}
}
