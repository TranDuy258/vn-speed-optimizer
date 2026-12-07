<?php

/**
 * RedirectLogger Service
 *
 * Logs all redirects with hit count tracking.
 *
 * @package VNSPO
 */

namespace VNSPO\Services\SEO;

defined('ABSPATH') || exit;

class RedirectLogger
{


	/**
	 * Database table name
	 *
	 * @var string
	 */
	private $table_name;

	/**
	 * Boot the service
	 */
	public function boot()
	{
		global $wpdb;
		$this->table_name = $wpdb->prefix . 'vnspo_redirect_logs';

		// Hook into wp_redirect
		add_filter('wp_redirect', array($this, 'log_redirect'), 10, 2);

		// Create table in admin only when schema option is not yet recorded
		add_action('admin_init', array($this, 'maybe_create_table'));
	}

	/**
	 * Create redirect logs table if not exists
	 */
	public function maybe_create_table()
	{
		if (function_exists('get_option') && '1' === (string) get_option('vnspo_redirect_logs_db_ver', '')) {
			return;
		}

		global $wpdb;

		$charset_collate = $wpdb->get_charset_collate();

		$sql = "CREATE TABLE IF NOT EXISTS {$this->table_name} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			source_url varchar(512) NOT NULL,
			target_url varchar(512) NOT NULL,
			redirect_type int(3) NOT NULL DEFAULT 301,
			hits bigint(20) unsigned NOT NULL DEFAULT 1,
			last_accessed datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
			created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY (id),
			UNIQUE KEY source_target (source_url(191), target_url(191)),
			KEY last_accessed (last_accessed)
		) $charset_collate;";

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta($sql);

		if (function_exists('update_option')) {
			update_option('vnspo_redirect_logs_db_ver', '1', false);
		}
	}

	/**
	 * Log redirect
	 *
	 * @param string $location The redirect location.
	 * @param int    $status   HTTP status code.
	 * @return string Unmodified location.
	 */
	public function log_redirect($location, $status)
	{
		$options = get_option('vnspo_options', array());

		if (empty($options['log_redirects'])) {
			return $location;
		}

		if (function_exists('get_option') && '1' !== (string) get_option('vnspo_redirect_logs_db_ver', '')) {
			$this->maybe_create_table();
		}

		global $wpdb;

		$source = isset($_SERVER['REQUEST_URI']) ? \esc_url_raw(\wp_unslash($_SERVER['REQUEST_URI'])) : '';

		if (empty($source) || empty($location)) {
			return $location;
		}

		// Insert or update hit count
		$wpdb->query(
			$wpdb->prepare(
				"INSERT INTO {$this->table_name} 
				(source_url, target_url, redirect_type, hits) 
				VALUES (%s, %s, %d, 1)
				ON DUPLICATE KEY UPDATE 
				hits = hits + 1,
				last_accessed = CURRENT_TIMESTAMP", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$source,
				$location,
				$status
			)
		);

		return $location;
	}

	/**
	 * Guard CSV cell values against spreadsheet formula injection.
	 *
	 * @param mixed $value Raw cell value.
	 * @return string Escaped CSV cell value.
	 */
	public static function escape_csv_cell($value)
	{
		$str = (string) $value;
		if ('' !== $str && in_array($str[0], array('=', '+', '-', '@', "\t", "\r"), true)) {
			return "'" . $str;
		}

		return $str;
	}

	/**
	 * Export redirect logs to CSV
	 */
	public function export_csv()
	{
		if (! function_exists('current_user_can') || ! current_user_can('manage_options')) {
			return;
		}

		global $wpdb;

		$results = $wpdb->get_results(
			"SELECT source_url, target_url, redirect_type, hits, last_accessed 
			FROM {$this->table_name} 
			ORDER BY hits DESC", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			ARRAY_A
		);

		if (empty($results)) {
			return;
		}

		// Set CSV headers
		header('Content-Type: text/csv; charset=utf-8');
		header('Content-Disposition: attachment; filename=vnspo-redirects-' . gmdate('Y-m-d') . '.csv');
		header('Pragma: no-cache');
		header('Expires: 0');

		$output = fopen('php://output', 'w');

		// CSV header
		fputcsv($output, array('Source URL', 'Target URL', 'Type', 'Hits', 'Last Accessed'));

		// CSV rows
		foreach ($results as $row) {
			$safe_row = array_map(array(__CLASS__, 'escape_csv_cell'), (array) $row);
			fputcsv($output, $safe_row);
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- CSV export handle
		fclose($output);
		exit;
	}
}
