<?php

namespace VNSPO\Services\SEO;

if (! defined('ABSPATH')) {
	exit;
}

/**
 * Class FourOhFourMonitor
 *
 * Monitors and logs 404 errors to help admins fix broken links.
 * Inspired by Rank Math Pro.
 *
 * @package VNSPO\Services\SEO
 * @since 1.2.0
 */
class FourOhFourMonitor
{


	/**
	 * Table name for 404 logs.
	 *
	 * @var string
	 */
	private $table_name;

	public function __construct()
	{
		global $wpdb;
		$this->table_name = $wpdb->prefix . 'vnspo_404_logs';

		$options = \get_option('vnspo_options', array());

		if (empty($options['404_monitor'])) {
			return;
		}

		\add_action('template_redirect', array($this, 'log_404'));
		\add_action('admin_init', array($this, 'maybe_create_table'));
	}

	/**
	 * Create the 404 logs table if it doesn't exist.
	 * Runs on admin_init to avoid frontend overhead, but ensures table exists before viewing logs.
	 */
	public function maybe_create_table()
	{
		if (\get_option('vnspo_404_table_created')) {
			return;
		}

		global $wpdb;
		$charset_collate = $wpdb->get_charset_collate();

		$sql = "CREATE TABLE {$this->table_name} (
			id bigint(20) NOT NULL AUTO_INCREMENT,
			uri text NOT NULL,
			referer text NOT NULL,
			user_agent text NOT NULL,
			ip_address varchar(100) NOT NULL,
			accessed_at datetime DEFAULT '0000-00-00 00:00:00' NOT NULL,
			PRIMARY KEY  (id)
		) $charset_collate;";

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		\dbDelta($sql);

		\update_option('vnspo_404_table_created', true);
	}

	/**
	 * Log 404 errors.
	 */
	public function log_404()
	{
		if (! \is_404()) {
			return;
		}

		// Ensure table exists (Lazy Creation)
		if (! \get_option('vnspo_404_table_created')) {
			$this->maybe_create_table();
		}

		// Ignore skip patterns (e.g., bot files)
		$uri         = isset($_SERVER['REQUEST_URI']) ? \esc_url_raw(\wp_unslash($_SERVER['REQUEST_URI'])) : '';
		$ignore_list = array('/favicon.ico', '/robots.txt', '.css', '.js', '.map', '.png', '.jpg', '.jpeg', '.gif', '.svg', '.woff', '.woff2', '.ttf', '.eot');
		foreach ($ignore_list as $ignore) {
			if (false !== strpos($uri, $ignore)) {
				return;
			}
		}

		global $wpdb;

		// Double check table existence in DB if option is true but table meant be missing (manual deletion)
		// We catch the error to avoid fatal crash if something is wrong
		$suppress = $wpdb->suppress_errors();

		$referer = isset($_SERVER['HTTP_REFERER']) ? \esc_url_raw(\wp_unslash($_SERVER['HTTP_REFERER'])) : '';
		$ua      = isset($_SERVER['HTTP_USER_AGENT']) ? \sanitize_text_field(\wp_unslash($_SERVER['HTTP_USER_AGENT'])) : '';
		$ip      = isset($_SERVER['REMOTE_ADDR']) ? \sanitize_text_field(\wp_unslash($_SERVER['REMOTE_ADDR'])) : '';

		$result = $wpdb->insert(
			$this->table_name,
			array(
				'uri'         => $uri,
				'referer'     => $referer,
				'user_agent'  => $ua,
				'ip_address'  => $ip, // Privacy: In real implementation, this should be anonymized or hashed
				'accessed_at' => \current_time('mysql'),
			),
			array('%s', '%s', '%s', '%s', '%s')
		);

		if ($result === false && $wpdb->last_error) {
			// If error is about missing table, create it and retry once
			if (strpos($wpdb->last_error, "doesn't exist") !== false) {
				$this->maybe_create_table();
				$wpdb->insert(
					$this->table_name,
					array(
						'uri'         => $uri,
						'referer'     => $referer,
						'user_agent'  => $ua,
						'ip_address'  => $ip,
						'accessed_at' => \current_time('mysql'),
					),
					array('%s', '%s', '%s', '%s', '%s')
				);
			}
		}

		$wpdb->suppress_errors($suppress);
	}
}
