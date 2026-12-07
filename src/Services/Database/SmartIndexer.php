<?php

namespace VNSPO\Services\Database;

if (! defined('ABSPATH')) {
	exit;
}

/**
 * Class SmartIndexer
 *
 * Manages high-performance database indexes for vn-speed-optimizer.
 * Adds composite indexes to wp_postmeta and autoload index to wp_options.
 *
 * @package VNSPO\Services\Database
 * @since 1.2.0
 */
class SmartIndexer
{


	public function __construct()
	{
		// Only run manually or on activation, not on every request
		\add_action('vnspo_run_smart_indexer', array($this, 'add_critical_indexes'));
		\add_action('admin_init', array($this, 'check_admin_action'));
	}

	/**
	 * Check for admin action triggers
	 */
	public function check_admin_action()
	{
		if (! \is_admin() || ! \current_user_can('manage_options')) {
			return;
		}

		if (isset($_GET['vnspo_action']) && 'run_indexer' === $_GET['vnspo_action'] && \check_admin_referer('vnspo_indexer')) {
			$this->add_critical_indexes();
			\wp_safe_redirect(\remove_query_arg(array('vnspo_action', '_wpnonce')));
			exit;
		}
	}

	/**
	 * Add critical indexes to the database.
	 */
	public function add_critical_indexes()
	{
		global $wpdb;

		// 1. wp_postmeta Composite Index (meta_key + meta_value)
		// Standard WP only indexes meta_key, causing slow lookups for meta queries.
		if (! $this->index_exists($wpdb->postmeta, 'vnspo_idx_postmeta_key_value')) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- Creating index with WP table object
			$wpdb->query("CREATE INDEX vnspo_idx_postmeta_key_value ON {$wpdb->postmeta} (meta_key(30), meta_value(50))");
		}

		// 2. wp_options Autoload Index
		// Speeds up loading autoloaded options.
		if (! $this->index_exists($wpdb->options, 'vnspo_idx_options_autoload')) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- Creating index with WP table object
			$wpdb->query("CREATE INDEX vnspo_idx_options_autoload ON {$wpdb->options} (autoload)");
		}

		\do_action('vnspo_smart_indexer_completed');
	}

	/**
	 * Check if an index exists.
	 *
	 * @param string $table Table name.
	 * @param string $index_name Index name.
	 * @return bool
	 */
	private function index_exists($table, $index_name)
	{
		global $wpdb;
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- SHOW INDEX with WP table parameter
		$indexes = $wpdb->get_results("SHOW INDEX FROM `{$table}`");

		foreach ($indexes as $index) {
			if ($index->Key_name === $index_name) {
				return true;
			}
		}

		return false;
	}
}
