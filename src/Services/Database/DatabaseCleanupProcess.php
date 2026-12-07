<?php

namespace VNSPO\Services\Database;

if (! defined('ABSPATH')) {
	exit;
}

/**
 * DatabaseCleanupProcess
 *
 * Background async processor for database cleanup tasks.
 * Runs each cleanup type as a separate async batch to avoid timeout.
 * Mirrors WP Rocket's OptimizationProcess.
 *
 * @since 1.3.0
 */
class DatabaseCleanupProcess {

	/**
	 * Action hook name
	 */
	const ACTION = 'vnspo_db_cleanup_task';

	/**
	 * Cron hook name
	 */
	const CRON_HOOK = 'vnspo_database_cleanup';

	/**
	 * Batch size per task
	 */
	const BATCH_SIZE = 100;

	/**
	 * Constructor
	 */
	public function __construct() {
		$this->initHooks();
	}

	/**
	 * Initialize WordPress hooks
	 */
	private function initHooks() {
		add_action(self::ACTION, [$this, 'handleTask']);
		add_action(self::CRON_HOOK, [$this, 'runAutoCleanup']);
		add_action('update_option_vnspo_options', [$this, 'syncAutoCleanupFromOptions'], 10, 3);
		add_action('init', [$this, 'syncAutoCleanupFromOptions'], 30);
	}

	/**
	 * Synchronize scheduled cleanup with the opt-in settings exposed in the UI.
	 *
	 * @param mixed $old_value Previous option value, when called by update_option.
	 * @param mixed $new_value New option value, when called by update_option.
	 * @param string|null $option Option name.
	 * @return void
	 */
	public function syncAutoCleanupFromOptions($old_value = null, $new_value = null, $option = null) {
		$options = is_array($new_value) ? $new_value : get_option('vnspo_options', []);
		$options = is_array($options) ? $options : [];

		$option_map = [
			'db_auto_revisions'  => 'database_revisions',
			'db_auto_drafts'     => 'database_auto_drafts',
			'db_auto_trash'      => 'database_trashed_posts',
			'db_auto_spam'       => 'database_spam_comments',
			'db_auto_transients' => 'database_all_transients',
		];
		$scheduled = [];
		foreach ($option_map as $setting => $cleanup_type) {
			if (!empty($options[$setting])) {
				$scheduled[] = $cleanup_type;
			}
		}

		$current = get_option('vnspo_db_cleanup_scheduled_types', []);
		$current = is_array($current) ? array_values($current) : [];
		if ($current !== $scheduled) {
			update_option('vnspo_db_cleanup_scheduled_types', $scheduled, false);
		}

		if (empty($scheduled)) {
			DatabaseCleanup::clearScheduledCleanup();
			return;
		}

		DatabaseCleanup::scheduleAutoCleanup('daily');
	}

	/**
	 * Handle a single cleanup task
	 *
	 * @param string $type Cleanup type
	 */
	public function handleTask($type) {
		$cleanup = new DatabaseCleanup();

		$options_map = [
			'database_revisions',
			'database_auto_drafts',
			'database_trashed_posts',
			'database_spam_comments',
			'database_trashed_comments',
			'database_all_transients',
			'database_optimize_tables',
		];

		if (! in_array($type, $options_map, true)) {
			return;
		}

		$result = $cleanup->processCleanup($type);

		// Update last run timestamp
		update_option('vnspo_db_cleanup_last_run_' . $type, time(), false);

		do_action('vnspo_db_cleanup_completed', $type, $result);
	}

	/**
	 * Run automatic cleanup based on saved preferences
	 *
	 * @return void
	 */
	public function runAutoCleanup() {
		$scheduled = get_option('vnspo_db_cleanup_scheduled_types', []);

		if (empty($scheduled) || ! is_array($scheduled)) {
			return;
		}

		foreach ($scheduled as $type) {
			$this->push_to_queue($type);
		}

		$this->dispatch();
	}

	/**
	 * Push a task to the queue
	 *
	 * @param string $type Cleanup type
	 */
	public function push_to_queue($type) {
		$queue = get_option('vnspo_db_cleanup_queue', []);
		$queue[] = $type;
		update_option('vnspo_db_cleanup_queue', $queue, false);
	}

	/**
	 * Save and dispatch the queue
	 *
	 * @return $this
	 */
	public function save() {
		return $this;
	}

	/**
	 * Dispatch pending tasks
	 *
	 * @return void
	 */
	public function dispatch() {
		$queue = get_option('vnspo_db_cleanup_queue', []);

		foreach ($queue as $type) {
			// Use async cron for non-blocking execution
			wp_schedule_single_event(
				time() + \wp_rand(1, 5),
				self::ACTION,
				[$type]
			);
		}

		// Clear the queue
		delete_option('vnspo_db_cleanup_queue');
	}

	/**
	 * Cancel all pending tasks
	 *
	 * @return void
	 */
	public function cancel_process() {
		delete_option('vnspo_db_cleanup_queue');

		// Clear scheduled cron events
		$scheduled = wp_get_scheduled_event(self::ACTION);
		if ($scheduled) {
			wp_clear_scheduled_hook(self::ACTION);
		}
	}

	/**
	 * Get queue status
	 *
	 * @return array
	 */
	public function getStatus() {
		$queue = get_option('vnspo_db_cleanup_queue', []);
		return [
			'pending'  => count($queue),
			'running' => get_transient('vnspo_db_cleanup_running') ? true : false,
		];
	}
}
