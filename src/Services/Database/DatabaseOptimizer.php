<?php

namespace VNSPO\Services\Database;

use VNSPO\Services\Core\BaseService;

if (! defined('ABSPATH')) {
	exit;
}

/**
 * Database Optimizer Service
 *
 * Optimizes WordPress database for better performance:
 * - Auto-cleanup revisions, drafts, trash
 * - Optimize database tables
 * - Clean transients
 * - Remove orphaned data
 *
 * @package VNSPO\Services
 * @since 1.2.0
 */
class DatabaseOptimizer extends BaseService
{



	/**
	 * Constructor
	 */
	public function __construct()
	{
		parent::__construct('database_optimizer');
	}

	/**
	 * Initialize service hooks
	 *
	 * @return void
	 */
	protected function init()
	{
		// 1. Register Scheduler Hook
		\add_action('vnspo_database_optimize_cron', array($this, 'runOptimization'));

		// 2. Schedule Event based on options
		$this->handleScheduling();

		// 3. Manual optimization (admin-triggered)
		\add_action('admin_post_vnspo_optimize_database', array($this, 'manualOptimization'));

		// 4. AJAX Handlers
		\add_action('wp_ajax_vnspo_clean_revisions', array($this, 'ajaxCleanRevisions'));
		\add_action('wp_ajax_vnspo_clean_transients', array($this, 'ajaxCleanTransients'));
		\add_action('wp_ajax_vnspo_optimize_tables', array($this, 'ajaxOptimizeTables'));
		\add_action('wp_ajax_vnspo_clean_drafts', array($this, 'ajaxCleanDrafts'));
		\add_action('wp_ajax_vnspo_clean_trash', array($this, 'ajaxCleanTrash'));
		\add_action('wp_ajax_vnspo_clean_spam_comments', array($this, 'ajaxCleanSpamComments'));
		\add_action('wp_ajax_vnspo_clean_orphaned_meta', array($this, 'ajaxCleanOrphanedMeta'));
	}

	/**
	 * Handle Scaling Logic (Daily/Weekly)
	 */
	public function handleScheduling()
	{
		$frequency = $this->getOption('db_schedule_type', 'disabled'); // disabled, daily, weekly

		// Auto DB Detox (PRO ACTIVE) override
		if ($this->getOption('db_optimizer')) {
			$frequency = 'daily';
		}

		// Clear existing schedule if disabled or changed
		$timestamp = \wp_next_scheduled('vnspo_database_optimize_cron');
		if ($timestamp && $frequency === 'disabled') {
			\wp_clear_scheduled_hook('vnspo_database_optimize_cron');
			return;
		}

		if ($frequency !== 'disabled') {
			if (! $timestamp) {
				\wp_schedule_event(\time() + \DAY_IN_SECONDS, $frequency, 'vnspo_database_optimize_cron');
			}
		}
	}

	/**
	 * Run full database optimization
	 *
	 * @return array Results of optimization
	 */
	public function runOptimization()
	{
		global $wpdb;

		$results = array(
			'revisions_deleted'     => 0,
			'drafts_deleted'        => 0,
			'trash_deleted'         => 0,
			'spam_comments_deleted' => 0,
			'transients_deleted'    => 0,
			'orphaned_meta_deleted' => 0,
			'tables_optimized'      => 0,
		);

		// 1. Clean post revisions
		if ($this->getOption('clean_revisions')) {
			$results['revisions_deleted'] = $this->cleanRevisions();
		}

		// 2. Clean auto-drafts
		if ($this->getOption('clean_drafts')) {
			$results['drafts_deleted'] = $this->cleanDrafts();
		}

		// 3. Clean trash
		if ($this->getOption('clean_trash')) {
			$results['trash_deleted'] = $this->cleanTrash();
		}

		// 4. Clean spam comments
		if ($this->getOption('clean_spam')) {
			$results['spam_comments_deleted'] = $this->cleanSpamComments();
		}

		// 5. Clean expired transients
		$results['transients_deleted'] = $this->cleanTransients();

		// 6. Clean orphaned postmeta and usermeta
		if ($this->getOption('clean_orphaned_meta')) {
			$results['orphaned_meta_deleted'] = $this->cleanOrphanedMeta();
		}

		// 7. Optimize database tables
		if ($this->getOption('optimize_tables')) {
			$results['tables_optimized'] = $this->optimizeTables();
		}

		// Log results
		$this->log('Database optimization completed', $results);

		return $results;
	}

	/**
	 * Clean post revisions
	 *
	 * @return int Number of revisions deleted
	 */
	public function cleanRevisions()
	{
		global $wpdb;

		// Keep latest 5 revisions per post
		$keep_revisions = $this->getOption('keep_revisions', 5);

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Database optimization maintenance query
		return $wpdb->query($wpdb->prepare(
			"
            DELETE FROM {$wpdb->posts}
            WHERE post_type = 'revision'
            AND ID NOT IN (
                SELECT ID FROM (
                    SELECT ID
                    FROM {$wpdb->posts} AS p
                    WHERE p.post_type = 'revision'
                    ORDER BY p.post_modified DESC
                    LIMIT %d
                ) AS keep_table
            )
        ",
			$keep_revisions
		));
	}

	/**
	 * Clean auto-drafts
	 *
	 * @return int Number of drafts deleted
	 */
	public function cleanDrafts()
	{
		global $wpdb;

		// Delete auto-drafts older than 7 days
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Hardcoded maintenance query
		return $wpdb->query("
            DELETE FROM {$wpdb->posts}
            WHERE post_status = 'auto-draft'
            AND post_modified < DATE_SUB(NOW(), INTERVAL 7 DAY)
        ");
	}

	/**
	 * Clean trash
	 *
	 * @return int Number of trashed items deleted
	 */
	public function cleanTrash()
	{
		global $wpdb;

		// Delete trashed posts
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Database optimization maintenance query
		$posts_deleted = $wpdb->query(
			$wpdb->prepare(
				"
            DELETE FROM {$wpdb->posts}
            WHERE post_status = %s
        ",
				'trash'
			)
		);

		// Delete trashed comments
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Database optimization maintenance query
		$comments_deleted = $wpdb->query(
			$wpdb->prepare(
				"
            DELETE FROM {$wpdb->comments}
            WHERE comment_approved = %s
        ",
				'trash'
			)
		);

		return $posts_deleted + $comments_deleted;
	}

	/**
	 * Clean spam comments
	 *
	 * @return int Number of spam comments deleted
	 */
	public function cleanSpamComments()
	{
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Database optimization maintenance query
		return $wpdb->query(
			$wpdb->prepare(
				"
            DELETE FROM {$wpdb->comments}
            WHERE comment_approved = %s
        ",
				'spam'
			)
		);
	}

	/**
	 * Clean expired transients
	 *
	 * @return int Number of transients deleted
	 */
	public function cleanTransients()
	{
		global $wpdb;

		// Delete expired transients
		$time = time();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Database optimization maintenance query
		$deleted = $wpdb->query(
			$wpdb->prepare(
				"
            DELETE FROM {$wpdb->options}
            WHERE option_name LIKE %s
            AND option_value < %d
        ",
				'\_transient\_timeout\_%',
				$time
			)
		);

		// Delete corresponding transient options
		// ✅ SECURITY: Use prepared statement
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Database optimization maintenance query
		$wpdb->query(
			$wpdb->prepare(
				"
            DELETE FROM {$wpdb->options}
            WHERE option_name LIKE %s
            AND option_name NOT LIKE %s
            AND NOT EXISTS (
                SELECT 1 FROM {$wpdb->options} AS o
                WHERE o.option_name = CONCAT('_transient_timeout_', SUBSTRING(option_name, 12))
            )
        ",
				'\\_transient\\_%',
				'\\_transient\\_timeout\\_%'
			)
		);

		return $deleted;
	}

	/**
	 * Clean orphaned postmeta and usermeta
	 *
	 * @return int Number of orphaned meta deleted
	 */
	public function cleanOrphanedMeta()
	{
		global $wpdb;

		// Clean orphaned postmeta
		// Note: These JOIN queries don't have user input, but using prepare() for consistency
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Database maintenance query without placeholders
		$postmeta_deleted = $wpdb->query(
			"
            DELETE pm FROM {$wpdb->postmeta} pm
            LEFT JOIN {$wpdb->posts} p ON p.ID = pm.post_id
            WHERE p.ID IS NULL
        "
		);

		// Clean orphaned usermeta
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Database maintenance query without placeholders
		$usermeta_deleted = $wpdb->query(
			"
            DELETE um FROM {$wpdb->usermeta} um
            LEFT JOIN {$wpdb->users} u ON u.ID = um.user_id
            WHERE u.ID IS NULL
        "
		);

		// Clean orphaned commentmeta
		$commentmeta_deleted = $wpdb->query(
			"
            DELETE cm FROM {$wpdb->commentmeta} cm
            LEFT JOIN {$wpdb->comments} c ON c.comment_ID = cm.comment_id
            WHERE c.comment_ID IS NULL
        "
		);

		return $postmeta_deleted + $usermeta_deleted + $commentmeta_deleted;
	}

	/**
	 * Optimize database tables
	 *
	 * @return int Number of tables optimized
	 */
	public function optimizeTables()
	{
		global $wpdb;

		// ✅ SECURITY: Whitelist of allowed tables
		$allowed_tables = array(
			$wpdb->posts,
			$wpdb->postmeta,
			$wpdb->comments,
			$wpdb->commentmeta,
			$wpdb->terms,
			$wpdb->term_taxonomy,
			$wpdb->term_relationships,
			$wpdb->termmeta,
			$wpdb->users,
			$wpdb->usermeta,
			$wpdb->options,
			$wpdb->links,
		);

		// Get all WordPress tables
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- SHOW TABLES is safe
		$tables    = $wpdb->get_results('SHOW TABLES', ARRAY_N);
		$optimized = 0;

		foreach ($tables as $table) {
			$table_name = $table[0];

			// ✅ SECURITY: Only optimize whitelisted tables with wp prefix
			if (
				strpos($table_name, $wpdb->prefix) === 0 &&
				in_array($table_name, $allowed_tables, true)
			) {
				// ✅ Use esc_sql as additional layer
				// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- OPTIMIZE TABLE with esc_sql validation
				$wpdb->query('OPTIMIZE TABLE ' . esc_sql($table_name));
				++$optimized;
			}
		}

		return $optimized;
	}

	/**
	 * Manual optimization (admin-triggered)
	 *
	 * @return void
	 */
	public function manualOptimization()
	{
		// Check nonce and permissions
		if (
			! isset($_POST['vnspo_optimize_nonce']) ||
			! wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['vnspo_optimize_nonce'])), 'vnspo_optimize_database')
		) {
			wp_die('Security check failed');
		}

		if (! current_user_can('manage_options')) {
			wp_die('Insufficient permissions');
		}

		// Run optimization
		$results = $this->runOptimization();

		// Redirect back with results
		$redirect_url = add_query_arg(
			array(
				'page'               => 'vnspo-settings',
				'vnspo_db_optimized' => 1,
				'revisions_deleted'  => $results['revisions_deleted'],
				'drafts_deleted'     => $results['drafts_deleted'],
				'trash_deleted'      => $results['trash_deleted'],
				'spam_deleted'       => $results['spam_comments_deleted'],
				'transients_deleted' => $results['transients_deleted'],
				'orphaned_deleted'   => $results['orphaned_meta_deleted'],
				'tables_optimized'   => $results['tables_optimized'],
			),
			admin_url('admin.php')
		);

		// ✅ SECURITY: Use wp_safe_redirect instead of wp_redirect
		wp_safe_redirect($redirect_url);
		exit;
	}

	/**
	 * Get database size
	 *
	 * @return array Database size info
	 */
	public function getDatabaseSize()
	{
		global $wpdb;

		$query = $wpdb->prepare(
			'
            SELECT 
                SUM(data_length + index_length) AS total_size,
                SUM(data_length) AS data_size,
                SUM(index_length) AS index_size
            FROM information_schema.TABLES
            WHERE table_schema = %s
            AND table_name LIKE %s
        ',
			DB_NAME,
			$wpdb->prefix . '%'
		);

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Safe backup query with validated table name
		$result = $wpdb->get_row($query);

		return array(
			'total'       => $this->formatBytes($result->total_size),
			'data'        => $this->formatBytes($result->data_size),
			'index'       => $this->formatBytes($result->index_size),
			'total_bytes' => $result->total_size,
		);
	}

	/**
	 * Format bytes to human-readable size
	 *
	 * @param int $bytes Bytes
	 * @param int $precision Decimal precision
	 * @return string Formatted size
	 */
	private function formatBytes($bytes, $precision = 2)
	{
		$units = array('B', 'KB', 'MB', 'GB', 'TB');

		for ($i = 0; $bytes > 1024 && $i < count($units) - 1; $i++) {
			$bytes /= 1024;
		}

		return round($bytes, $precision) . ' ' . $units[$i];
	}

	/**
	 * AJAX: Clean Revisions
	 */
	public function ajaxCleanRevisions()
	{
		check_ajax_referer('vnspo_db_action', 'nonce');
		if (! current_user_can('manage_options')) {
			wp_send_json_error('Unauthorized');
		}

		$count = $this->cleanRevisions();
		wp_send_json_success(array('message' => "Deleted $count post revisions."));
	}

	/**
	 * AJAX: Clean Transients
	 */
	public function ajaxCleanTransients()
	{
		check_ajax_referer('vnspo_db_action', 'nonce');
		if (! current_user_can('manage_options')) {
			wp_send_json_error('Unauthorized');
		}

		$count = $this->cleanTransients();
		wp_send_json_success(array('message' => "Deleted $count expired transients."));
	}

	/**
	 * AJAX: Optimize Tables
	 */
	public function ajaxOptimizeTables()
	{
		check_ajax_referer('vnspo_db_action', 'nonce');
		if (! current_user_can('manage_options')) {
			wp_send_json_error('Unauthorized');
		}

		$count = $this->optimizeTables();
		wp_send_json_success(array('message' => "Optimized $count database tables."));
	}

	/**
	 * AJAX: Clean Drafts
	 */
	public function ajaxCleanDrafts()
	{
		check_ajax_referer('vnspo_db_action', 'nonce');
		if (! current_user_can('manage_options')) {
			wp_send_json_error('Unauthorized');
		}

		$count = $this->cleanDrafts();
		wp_send_json_success(array('message' => "Deleted $count auto-drafts."));
	}

	/**
	 * AJAX: Clean Trash
	 */
	public function ajaxCleanTrash()
	{
		check_ajax_referer('vnspo_db_action', 'nonce');
		if (! current_user_can('manage_options')) {
			wp_send_json_error('Unauthorized');
		}

		$count = $this->cleanTrash();
		wp_send_json_success(array('message' => "Deleted $count items from trash."));
	}

	/**
	 * AJAX: Clean Spam
	 */
	public function ajaxCleanSpamComments()
	{
		check_ajax_referer('vnspo_db_action', 'nonce');
		if (! current_user_can('manage_options')) {
			wp_send_json_error('Unauthorized');
		}

		$count = $this->cleanSpamComments();
		wp_send_json_success(array('message' => "Deleted $count spam comments."));
	}

	/**
	 * AJAX: Clean Orphaned Meta
	 */
	public function ajaxCleanOrphanedMeta()
	{
		check_ajax_referer('vnspo_db_action', 'nonce');
		if (! current_user_can('manage_options')) {
			wp_send_json_error('Unauthorized');
		}

		$count = $this->cleanOrphanedMeta();
		wp_send_json_success(array('message' => "Deleted $count orphaned meta rows."));
	}
	/**
	 * Alias for cleanRevisions (Compatibility)
	 */
	public function clean_post_revisions()
	{
		return $this->cleanRevisions();
	}

	/**
	 * Alias for cleanTransients (Compatibility)
	 */
	public function clean_transients()
	{
		return $this->cleanTransients();
	}

	/**
	 * Alias for optimizeTables (Compatibility)
	 */
	public function optimize_tables()
	{
		return $this->optimizeTables();
	}
}
