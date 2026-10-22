<?php

namespace VNSPO\Services\PRO;

defined( 'ABSPATH' ) || exit;

/**
 * Background Optimizer
 *
 * Schedules and executes automatic optimization tasks
 * Runs daily at 3 AM to refresh resources and critical CSS
 *
 * @package VNSPO\Services\PRO
 * @since 1.2.0
 */
class BackgroundOptimizer {


	/**
	 * Boot the service
	 */
	public function boot() {
		// PRO Lock
		$validator = new \VNSPO\Services\PRO\LicenseValidator();
		if ( ! $validator->is_pro_active() ) {
			return;
		}

		// Schedule daily cron
		add_action( 'init', array( $this, 'schedule_optimization' ) );

		// Hook cron event
		add_action( 'vnspo_daily_optimization', array( $this, 'run_optimization' ) );

		// Trigger on settings save
		add_action( 'update_option_vnspo_options', array( $this, 'trigger_on_save' ), 10, 2 );
	}

	/**
	 * Schedule daily optimization if not already scheduled
	 */
	public function schedule_optimization() {
		// PRO Lock
		$validator = new \VNSPO\Services\PRO\LicenseValidator();
		if ( ! $validator->is_pro_active() ) {
			return;
		}

		if ( ! wp_next_scheduled( 'vnspo_daily_optimization' ) ) {
			// Schedule for 3 AM daily
			$timestamp = strtotime( 'tomorrow 03:00:00' );
			wp_schedule_event( $timestamp, 'daily', 'vnspo_daily_optimization' );
		}
	}

	/**
	 * Run the optimization tasks
	 */
	public function run_optimization() {
		// PRO Lock
		$validator = new \VNSPO\Services\PRO\LicenseValidator();
		if ( ! $validator->is_pro_active() ) {
			return;
		}

		$log = array(
			'timestamp' => time(),
			'tasks'     => array(),
		);

		// Task 1: Scan external resources
		if ( class_exists( '\\VNSPO\\Services\\PRO\\ResourceScanner' ) ) {
			$scanner = new ResourceScanner();
			$domains = $scanner->scan_external_domains();

			if ( ! empty( $domains ) ) {
				$scanner->auto_populate_preconnect();
				$log['tasks']['resource_scan'] = array(
					'status' => 'success',
					'count'  => count( $domains ),
				);
			} else {
				$log['tasks']['resource_scan'] = array( 'status' => 'no_domains' );
			}
		}

		// Task 2: Regenerate homepage critical CSS
		if ( class_exists( '\\VNSPO\\Services\\PRO\\CriticalCSSGenerator' ) ) {
			$generator = new CriticalCSSGenerator();
			$result    = $generator->generate_for_homepage();

			$log['tasks']['critical_css'] = array(
				'status' => $result ? 'success' : 'failed',
			);
		}

		// Task 3: Clear all caches
		$this->clear_all_caches();
		$log['tasks']['cache_clear'] = array( 'status' => 'success' );

		// Save log
		$this->save_log( $log );

		// Update last run timestamp
		update_option( 'vnspo_last_optimization', time() );
	}

	/**
	 * Trigger optimization on settings save (if auto-optimization enabled)
	 *
	 * @param mixed $old_value Old option value
	 * @param mixed $new_value New option value
	 */
	public function trigger_on_save( $old_value, $new_value ) {
		// PRO Lock
		$validator = new \VNSPO\Services\PRO\LicenseValidator();
		if ( ! $validator->is_pro_active() ) {
			return;
		}

		// Only run if auto-optimization is enabled
		if ( empty( $new_value['auto_optimization'] ) ) {
			return;
		}

		// Check if relevant settings changed
		$relevant_keys = array( 'preconnect_hints', 'font_display_swap' );
		$should_run    = false;

		foreach ( $relevant_keys as $key ) {
			if ( ( $old_value[ $key ] ?? '' ) !== ( $new_value[ $key ] ?? '' ) ) {
				$should_run = true;
				break;
			}
		}

		if ( $should_run ) {
			// Run in background (use async if available)
			wp_schedule_single_event( time() + 5, 'vnspo_daily_optimization' );
		}
	}

	/**
	 * Clear all WordPress caches
	 */
	private function clear_all_caches() {
		// WordPress object cache
		if ( function_exists( 'wp_cache_flush' ) ) {
			wp_cache_flush();
		}

		// Page cache (if using plugin's cache)
		if ( class_exists( '\\VNSPO\\Services\\Database\\PageCache' ) ) {
			$cache = new \VNSPO\Services\Database\PageCache();
			if ( method_exists( $cache, 'clear_all' ) ) {
				$cache->clear_all();
			}
		}

		// Transients
		delete_transient( 'vnspo_detected_domains' );
		delete_transient( 'vnspo_critical_css_meta' );
		delete_transient( 'vnspo_lcp_element' );
	}

	/**
	 * Save optimization log
	 *
	 * @param array $log Log entry
	 */
	private function save_log( $log ) {
		$logs = get_option( 'vnspo_optimization_log', array() );

		// Keep last 10 entries
		array_unshift( $logs, $log );
		$logs = array_slice( $logs, 0, 10 );

		update_option( 'vnspo_optimization_log', $logs );
	}

	/**
	 * Get last optimization info
	 *
	 * @return array|null Last run info or null
	 */
	public function get_last_run_info() {
		$timestamp = get_option( 'vnspo_last_optimization' );

		if ( empty( $timestamp ) ) {
			return null;
		}

		return array(
			'timestamp'   => $timestamp,
			'time_ago'    => human_time_diff( $timestamp, time() ) . ' ago',
			'next_run'    => wp_next_scheduled( 'vnspo_daily_optimization' ),
			'next_run_in' => human_time_diff( time(), wp_next_scheduled( 'vnspo_daily_optimization' ) ),
		);
	}

	/**
	 * Get optimization logs
	 *
	 * @param int $limit Number of logs to retrieve
	 * @return array Logs
	 */
	public function get_logs( $limit = 10 ) {
		$logs = get_option( 'vnspo_optimization_log', array() );
		return array_slice( $logs, 0, $limit );
	}

	/**
	 * Manually trigger optimization (for admin button)
	 *
	 * @return bool Success status
	 */
	public function run_now() {
		// PRO Lock
		$validator = new \VNSPO\Services\PRO\LicenseValidator();
		if ( ! $validator->is_pro_active() ) {
			return false;
		}

		// Check if already running (prevent spam)
		$lock = get_transient( 'vnspo_optimization_lock' );
		if ( $lock ) {
			return false;
		}

		// Set lock for 5 minutes
		set_transient( 'vnspo_optimization_lock', true, 5 * MINUTE_IN_SECONDS );

		// Run optimization
		$this->run_optimization();

		// Release lock
		delete_transient( 'vnspo_optimization_lock' );

		return true;
	}
}
