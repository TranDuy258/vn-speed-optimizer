<?php

namespace VNSPO\Services\SEO;

defined('ABSPATH') || exit;

class AutoFix404
{


	protected $is_pro;
	protected $table_name;

	public function __construct()
	{
		global $wpdb;
		// Fix: Use correct namespace or service
		// $this->is_pro = \VNSPO\Services\LicenseManager::is_pro();
		// Better: specific check to avoid class loading issues if absent
		$this->is_pro     = get_option('vnspo_license_status') === 'active';
		$this->table_name = $wpdb->prefix . 'vnspo_404_logs';

		add_action('template_redirect', array($this, 'handle404'));

		// Admin AJAX for CSV export
		add_action('wp_ajax_vnspo_export_404_csv', array($this, 'export_csv'));

		// Create table on activation
		register_activation_hook(VNSPO_PLUGIN_FILE, array($this, 'create_table'));
	}

	/**
	 * Create 404 logs table
	 */
	public function create_table()
	{
		global $wpdb;
		$charset_collate = $wpdb->get_charset_collate();

		$sql = "CREATE TABLE IF NOT EXISTS {$this->table_name} (
            id bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            uri varchar(255) NOT NULL,
            referer varchar(255) DEFAULT NULL,
            user_agent varchar(255) DEFAULT NULL,
            ip_address varchar(45) DEFAULT NULL,
            hits int(11) UNSIGNED DEFAULT 1,
            created_at datetime DEFAULT CURRENT_TIMESTAMP,
            last_hit datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY uri (uri),
            KEY hits (hits)
        ) $charset_collate;";

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta($sql);
	}

	public function handle404()
	{
		if (! is_404()) {
			return;
		}

		// Log 404 (even for free users)
		$this->log_404();

		// Feature requires PRO license
		if (! $this->is_pro) {
			return;
		}

		$options = get_option('vnspo_options');
		if (empty($options['auto_fix_404'])) {
			return;
		}

		global $wp, $wpdb;

		// Extract the potential slug from the request
		// e.g. /category/2023/my-post-title -> my-post-title
		$request_slug = basename($wp->request);

		// Remove file extensions if present (e.g. .html, .php)
		$request_slug = preg_replace('/\.[^.]+$/', '', $request_slug);

		if (empty($request_slug)) {
			return;
		}

		// 1. Try to find a publish post with this exact slug (post_name)
		// This handles cases where permalink structure changed (e.g. date removed)
		$post_id = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT ID FROM $wpdb->posts WHERE post_name = %s AND post_status = 'publish' AND post_type IN ('post', 'page', 'product') LIMIT 1",
				$request_slug
			)
		);

		if ($post_id) {
			$this->redirect(get_permalink($post_id));
		}

		// 2. Try partial match (LIKE) if exact match fails
		// This helps with slight typos or changes in slug
		// Limit to 1 result for safety
		$post_id = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT ID FROM $wpdb->posts WHERE post_name LIKE %s AND post_status = 'publish' AND post_type IN ('post', 'page', 'product') LIMIT 1",
				'%' . $wpdb->esc_like($request_slug) . '%'
			)
		);

		if ($post_id) {
			$this->redirect(get_permalink($post_id));
		}
	}

	protected function redirect($url)
	{
		if ($url) {
			\wp_safe_redirect($url, 301);
			exit;
		}
	}

	/**
	 * Log 404 error with hit tracking
	 */
	protected function log_404()
	{
		global $wpdb, $wp;

		$uri        = '/' . ltrim($wp->request, '/');
		$referer    = isset($_SERVER['HTTP_REFERER']) ? esc_url_raw(wp_unslash($_SERVER['HTTP_REFERER'])) : null;
		$user_agent = isset($_SERVER['HTTP_USER_AGENT']) ? sanitize_text_field(wp_unslash($_SERVER['HTTP_USER_AGENT'])) : null;
		$ip         = $this->get_client_ip();

		// Check if URL already exists
		$existing = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT id, hits FROM {$this->table_name} WHERE uri = %s", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$uri
			)
		);

		if ($existing) {
			// Increment hit count
			$wpdb->query(
				$wpdb->prepare(
					"UPDATE {$this->table_name} SET hits = hits + 1, last_hit = NOW() WHERE id = %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					$existing->id
				)
			);
		} else {
			// Insert new 404
			$wpdb->insert(
				$this->table_name,
				array(
					'uri'        => $uri,
					'referer'    => $referer,
					'user_agent' => $user_agent,
					'ip_address' => $ip,
					'hits'       => 1,
				),
				array('%s', '%s', '%s', '%s', '%d')
			);
		}
	}

	/**
	 * Get client IP address
	 */
	protected function get_client_ip()
	{
		$ip = '';
		if (isset($_SERVER['HTTP_X_FORWARDED_FOR'])) {
			$ip = sanitize_text_field(wp_unslash($_SERVER['HTTP_X_FORWARDED_FOR']));
		} elseif (isset($_SERVER['REMOTE_ADDR'])) {
			$ip = sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR']));
		}
		return $ip;
	}

	/**
	 * Export 404 logs as CSV
	 */
	public function export_csv()
	{
		// Security checks
		if (! current_user_can('manage_options')) {
			wp_die('Unauthorized');
		}

		check_ajax_referer('vnspo_404_export', 'nonce');

		global $wpdb;

		// Get date range from request
		$start_date = isset($_GET['start_date']) ? sanitize_text_field(wp_unslash($_GET['start_date'])) : '';
		$end_date   = isset($_GET['end_date']) ? sanitize_text_field(wp_unslash($_GET['end_date'])) : '';

		$where = '1=1';
		if ($start_date) {
			$where .= $wpdb->prepare(' AND created_at >= %s', $start_date . ' 00:00:00');
		}
		if ($end_date) {
			$where .= $wpdb->prepare(' AND created_at <= %s', $end_date . ' 23:59:59');
		}

		$results = $wpdb->get_results(
			"SELECT uri, referer, user_agent, ip_address, hits, created_at, last_hit 
             FROM {$this->table_name} 
             WHERE {$where} 
             ORDER BY hits DESC", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			ARRAY_A
		);

		// Output CSV
		$filename = 'vnspo-404-logs-' . gmdate('Y-m-d') . '.csv';
		header('Content-Type: text/csv; charset=utf-8');
		header('Content-Disposition: attachment; filename=' . $filename);
		header('Pragma: no-cache');
		header('Expires: 0');

		$output = fopen('php://output', 'w');

		// Header row
		fputcsv($output, array('URI', 'Referer', 'User Agent', 'IP Address', 'Hits', 'First Seen', 'Last Hit'));

		// Data rows
		foreach ($results as $row) {
			fputcsv($output, $row);
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- CSV export handle
		fclose($output);
		exit;
	}
}
