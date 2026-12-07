<?php

namespace VNSPO\Services\Database;

if (! defined('ABSPATH')) {
	exit;
}

/**
 * DatabaseCleanup
 *
 * Handles database optimization: revisions, auto-drafts, trashed posts,
 * spam comments, trashed comments, transients, and table optimization.
 * Mirrors WP Rocket's Optimization class (inc/Engine/Admin/Database/Optimization.php).
 *
 * @since 1.3.0
 */
class DatabaseCleanup {

	/**
	 * Background process instance
	 */
	protected $process;

	/**
	 * Constructor
	 *
	 * @param DatabaseCleanupProcess|null $process Background process
	 */
	public function __construct($process = null) {
		$this->process = $process;
	}

	/**
	 * Get available cleanup options with labels
	 *
	 * @return array
	 */
	public function getOptions() {
		return [
			'database_revisions'        => __('Post Revisions', 'vn-speed-optimizer'),
			'database_auto_drafts'      => __('Auto Drafts', 'vn-speed-optimizer'),
			'database_trashed_posts'    => __('Trashed Posts', 'vn-speed-optimizer'),
			'database_spam_comments'    => __('Spam Comments', 'vn-speed-optimizer'),
			'database_trashed_comments' => __('Trashed Comments', 'vn-speed-optimizer'),
			'database_all_transients'   => __('Transients', 'vn-speed-optimizer'),
			'database_optimize_tables'  => __('Optimize Tables', 'vn-speed-optimizer'),
		];
	}

	/**
	 * Process selected cleanup options
	 *
	 * @param array $options Selected option keys
	 * @return void
	 */
	public function processHandler($options) {
		if (empty($options) || ! is_array($options)) {
			return;
		}

		if ($this->process) {
			if (method_exists($this->process, 'cancel_process')) {
				$this->process->cancel_process();
			}

			foreach ($options as $option) {
				if (method_exists($this->process, 'push_to_queue')) {
					$this->process->push_to_queue($option);
				}
			}

			if (method_exists($this->process, 'save')) {
				$this->process->save()->dispatch();
			}
		} else {
			// Fallback: process synchronously if no background process
			foreach ($options as $option) {
				$this->processCleanup($option);
			}
		}
	}

	/**
	 * Process a single cleanup operation
	 *
	 * @param string $type Cleanup type
	 * @return array {deleted: int, freed: string}
	 */
	public function processCleanup($type) {
		global $wpdb;

		$result = ['deleted' => 0, 'freed' => '0 B'];

		switch ($type) {
			case 'database_revisions':
				$result['deleted'] = $this->cleanRevisions();
				break;

			case 'database_auto_drafts':
				$result['deleted'] = $this->cleanAutoDrafts();
				break;

			case 'database_trashed_posts':
				$result['deleted'] = $this->cleanTrashedPosts();
				break;

			case 'database_spam_comments':
				$result['deleted'] = $this->cleanSpamComments();
				break;

			case 'database_trashed_comments':
				$result['deleted'] = $this->cleanTrashedComments();
				break;

			case 'database_all_transients':
				$result['deleted'] = $this->cleanTransients();
				break;

			case 'database_optimize_tables':
				$result = $this->optimizeTables();
				break;
		}

		return $result;
	}

	/**
	 * Count items for each cleanup type
	 *
	 * @param string $type Cleanup type
	 * @return int
	 */
	public function countCleanupItems($type) {
		global $wpdb;

		$count = 0;

		switch ($type) {
			case 'database_revisions':
				$count = (int) $wpdb->get_var(
					"SELECT COUNT(ID) FROM {$wpdb->posts} WHERE post_type = 'revision'"
				);
				break;

			case 'database_auto_drafts':
				$count = (int) $wpdb->get_var(
					"SELECT COUNT(ID) FROM {$wpdb->posts} WHERE post_status = 'auto-draft'"
				);
				break;

			case 'database_trashed_posts':
				$trash_cutoff = gmdate('Y-m-d H:i:s', time() - (30 * DAY_IN_SECONDS));
				$count = (int) $wpdb->get_var(
					$wpdb->prepare(
						"SELECT COUNT(ID) FROM {$wpdb->posts} WHERE post_status = 'trash' AND post_modified_gmt < %s",
						$trash_cutoff
					)
				);
				break;

			case 'database_spam_comments':
				$count = (int) $wpdb->get_var(
					"SELECT COUNT(comment_ID) FROM {$wpdb->comments} WHERE comment_approved = 'spam'"
				);
				break;

			case 'database_trashed_comments':
				$count = (int) $wpdb->get_var(
					"SELECT COUNT(comment_ID) FROM {$wpdb->comments} WHERE comment_approved IN ('trash', 'post-trashed')"
				);
				break;

			case 'database_all_transients':
				$count = $this->countExpiredTransients();
				break;

			case 'database_optimize_tables':
				$count = (int) $wpdb->get_var(
					$wpdb->prepare(
						"SELECT COUNT(table_name) FROM information_schema.tables WHERE table_schema = %s AND Engine <> 'InnoDB' AND data_free > 0",
						DB_NAME
					)
				);
				break;
		}

		return $count;
	}

	/**
	 * Count expired transient timeout records before WordPress removes them.
	 *
	 * @return int
	 */
	private function countExpiredTransients() {
		global $wpdb;

		$now = time();
		$expired = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(option_id) FROM {$wpdb->options} WHERE option_name LIKE %s AND CAST(option_value AS UNSIGNED) < %d",
				$wpdb->esc_like('_transient_timeout_') . '%',
				$now
			)
		);

		if (is_multisite() && !empty($wpdb->sitemeta)) {
			$expired += (int) $wpdb->get_var(
				$wpdb->prepare(
					"SELECT COUNT(meta_id) FROM {$wpdb->sitemeta} WHERE meta_key LIKE %s AND CAST(meta_value AS UNSIGNED) < %d",
					$wpdb->esc_like('_site_transient_timeout_') . '%',
					$now
				)
			);
		}

		return $expired;
	}

	/**
	 * Count all cleanup items at once
	 *
	 * @return array
	 */
	public function countAll() {
		$options = array_keys($this->getOptions());
		$counts  = [];

		foreach ($options as $opt) {
			$counts[$opt] = $this->countCleanupItems($opt);
		}

		return $counts;
	}

	/**
	 * Delete post revisions
	 *
	 * @return int Number of deleted rows
	 */
	private function cleanRevisions() {
		global $wpdb;

		// Only delete revisions that are not currently being edited
		$result = $wpdb->query(
			"DELETE FROM {$wpdb->posts} WHERE post_type = 'revision' AND post_status = 'inherit'"
		);

		$this->logCleanup('revisions', $result);
		return (int) $result;
	}

	/**
	 * Delete auto drafts
	 *
	 * @return int Number of deleted rows
	 */
	private function cleanAutoDrafts() {
		global $wpdb;

		$result = $wpdb->query(
			"DELETE FROM {$wpdb->posts} WHERE post_status = 'auto-draft'"
		);

		$this->logCleanup('auto_drafts', $result);
		return (int) $result;
	}

	/**
	 * Delete trashed posts
	 *
	 * @return int Number of deleted rows
	 */
	private function cleanTrashedPosts() {
		global $wpdb;

		$trash_cutoff = gmdate('Y-m-d H:i:s', time() - (30 * DAY_IN_SECONDS));
		$result = $wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$wpdb->posts} WHERE post_status = 'trash' AND post_modified_gmt < %s",
				$trash_cutoff
			)
		);

		// Clean up postmeta for deleted posts
		$wpdb->query(
			"DELETE pm FROM {$wpdb->postmeta} pm LEFT JOIN {$wpdb->posts} p ON pm.post_id = p.ID WHERE p.ID IS NULL"
		);

		$this->logCleanup('trashed_posts', $result);
		return (int) $result;
	}

	/**
	 * Delete spam comments
	 *
	 * @return int Number of deleted rows
	 */
	private function cleanSpamComments() {
		global $wpdb;

		$result = $wpdb->query(
			"DELETE FROM {$wpdb->comments} WHERE comment_approved = 'spam'"
		);

		// Clean up commentmeta
		$wpdb->query(
			"DELETE cm FROM {$wpdb->commentmeta} cm LEFT JOIN {$wpdb->comments} c ON cm.comment_id = c.comment_ID WHERE c.comment_ID IS NULL"
		);

		$this->logCleanup('spam_comments', $result);
		return (int) $result;
	}

	/**
	 * Delete trashed comments
	 *
	 * @return int Number of deleted rows
	 */
	private function cleanTrashedComments() {
		global $wpdb;

		$result = $wpdb->query(
			"DELETE FROM {$wpdb->comments} WHERE comment_approved IN ('trash', 'post-trashed')"
		);

		// Clean up commentmeta
		$wpdb->query(
			"DELETE cm FROM {$wpdb->commentmeta} cm LEFT JOIN {$wpdb->comments} c ON cm.comment_id = c.comment_ID WHERE c.comment_ID IS NULL"
		);

		$this->logCleanup('trashed_comments', $result);
		return (int) $result;
	}

	/**
	 * Delete expired transients using WordPress core's expiry-aware cleanup.
	 *
	 * @return int Number of deleted rows
	 */
	private function cleanTransients() {
		$deleted = $this->countExpiredTransients();
		if (function_exists('delete_expired_transients')) {
			delete_expired_transients(true);
		}

		$this->logCleanup('transients', $deleted);
		return $deleted;
	}

	/**
	 * Optimize non-InnoDB tables with data_free > 0
	 *
	 * @return array {deleted: int, freed: string}
	 */
	private function optimizeTables() {
		global $wpdb;

		$freed_bytes = 0;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$tables = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT TABLE_NAME, data_free FROM information_schema.tables
				 WHERE table_schema = %s
				   AND Engine <> 'InnoDB'
				   AND data_free > 0",
				DB_NAME
			)
		);

		foreach ($tables as $table) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
			$wpdb->query("OPTIMIZE TABLE `{$table->TABLE_NAME}`");
			$freed_bytes += (int) $table->data_free;
		}

		$this->logCleanup('optimize_tables', count($tables));

		return [
			'deleted' => count($tables),
			'freed'   => size_format($freed_bytes),
		];
	}

	/**
	 * Log cleanup action
	 */
	private function logCleanup($type, $count) {
		if (defined('WP_DEBUG') && WP_DEBUG && defined('WP_DEBUG_LOG') && WP_DEBUG_LOG) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
			error_log(sprintf('[VNSPO][DatabaseCleanup] Cleaned %d items of type "%s"', $count, $type));
		}
	}

	/**
	 * Schedule automatic cleanup
	 *
	 * @param string $frequency 'daily', 'weekly', 'monthly'
	 * @return void
	 */
	public static function scheduleAutoCleanup($frequency = 'daily') {
		$hook = DatabaseCleanupProcess::CRON_HOOK;
		if (! wp_next_scheduled($hook)) {
			wp_schedule_event(time(), $frequency, $hook);
		}
	}

	/**
	 * Clear scheduled cleanup
	 *
	 * @return void
	 */
	public static function clearScheduledCleanup() {
		wp_clear_scheduled_hook(DatabaseCleanupProcess::CRON_HOOK);
	}
}
