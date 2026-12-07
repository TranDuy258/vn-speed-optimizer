<?php

namespace VNSPO\Services\Edge;

use function add_action;
use function check_ajax_referer;
use function current_user_can;
use function wp_send_json_success;
use function wp_send_json_error;
use function sanitize_text_field;
use function update_option;
use function get_option;
use function absint;
use function get_post_meta;
use function update_post_meta;
use function defined;

defined('ABSPATH') || exit;

/**
 * AJAX Handlers for optimization features
 *
 * Handles admin AJAX requests for auto-optimization features
 *
 * @package VNSPO\\Services\\Edge
 * @since 1.2.0
 */
class AjaxHandlers
{

	/**
	 * @var \VNSPO\Services\Database\DatabaseOptimizer|null
	 */
	private $db_optimizer;

	/**
	 * Constructor
	 * 
	 * @param \VNSPO\Services\Database\DatabaseOptimizer|null $db_optimizer
	 */
	public function __construct($db_optimizer = null)
	{
		$this->db_optimizer = $db_optimizer;
	}

	/**
	 * Boot AJAX handlers
	 */
	public function boot()
	{
		add_action('wp_ajax_vnspo_update_max_width', array($this, 'update_max_width'));
		add_action('wp_ajax_vnspo_record_usage', array($this, 'record_usage'));
		add_action('wp_ajax_vnspo_rescan_hardware', array($this, 'rescan_hardware'));

		// Database Tools handler
		add_action('wp_ajax_vnspo_db_action', array($this, 'handle_db_action'));
	}

	// Local media optimization is provided by the Media services; no placeholder
	// AJAX success handlers are registered for legacy Edge-only image actions.

	/**
	 * Re-scan Hardware Capabilities
	 */
	public function rescan_hardware()
	{
		check_ajax_referer('vnspo_config', 'nonce');

		if (! current_user_can('manage_options')) {
			wp_send_json_error(array('message' => 'Unauthorized'));
		}

		if (! class_exists('\\VNSPO\\Services\\System\\ServerProfiler')) {
			require_once __DIR__ . '/../System/ServerProfiler.php';
		}

		$profiler = new \VNSPO\Services\System\ServerProfiler();
		$profile  = $profiler->get_profile(true); // Force refresh

		wp_send_json_success(
			array(
				'message' => 'Hardware scanned successfully',
				'tier'    => $profile['tier'],
				'score'   => $profile['cpu_score'],
			)
		);
	}

	/**
	 * Handle database optimization actions
	 */
	public function handle_db_action()
	{
		check_ajax_referer('vnspo_db_action', 'nonce');

		if (! current_user_can('manage_options')) {
			wp_send_json_error(array('message' => 'Unauthorized'));
		}

		$raw_action = isset($_POST['db_action']) ? $_POST['db_action'] : '';
		$action     = \sanitize_key((string) \wp_unslash($raw_action));

		// Use injected optimizer or fallback (for now, but we will inject it)
		$optimizer = $this->db_optimizer ?: new \VNSPO\Services\Database\DatabaseOptimizer();

		switch ($action) {
			case 'clean_revisions':
				$count = $optimizer->clean_post_revisions();
				wp_send_json_success(array('message' => sprintf('Cleaned %d post revisions.', $count)));
				break;

			case 'clean_transients':
				$count = $optimizer->clean_transients();
				wp_send_json_success(array('message' => sprintf('Cleaned %d expired transients.', $count)));
				break;

			case 'optimize_tables':
				$count = $optimizer->optimize_tables();
				wp_send_json_success(array('message' => sprintf('Optimized %d database tables.', $count)));
				break;

			default:
				wp_send_json_error(array('message' => 'Invalid action: ' . $action));
				break;
		}
	}


	/**
	 * Update Max Width Option
	 */
	public function update_max_width()
	{
		check_ajax_referer('vnspo_config', 'nonce');

		if (! current_user_can('manage_options')) {
			wp_send_json_error(array('message' => 'Unauthorized'));
		}

		$width = isset($_POST['width']) ? absint($_POST['width']) : 2560;

		if ($width < 300) {
			wp_send_json_error(array('message' => 'Width too small (min 300px)'));
		}

		$options                     = get_option('vnspo_options', array());
		$options['upload_max_width'] = $width;

		update_option('vnspo_options', $options);

		wp_send_json_success(array('message' => 'Saved'));
	}

	/**
	 * Record Real-Time Image Usage
	 */
	public function record_usage()
	{
		// Nonce check (can use general nonce or specific)
		// Using 'vnspo_scan_action' for simplicity as per other frontend tools
		// But the JS uses 'vnspo_config' or similar?
		// Let's rely on check_ajax_referer passing if nonce is valid.
		// In the JS I used 'vnspo_tracker.nonce'. I need to make sure I send a valid nonce.
		check_ajax_referer('vnspo_tracker', 'nonce');

		if (! current_user_can('edit_posts')) {
			wp_send_json_error(array('message' => 'Unauthorized'));
		}

		$data = isset($_POST['data']) && is_array($_POST['data']) ? wp_unslash($_POST['data']) : array();
		if (empty($data) || ! is_array($data)) {
			wp_send_json_error(array('message' => 'No data'));
		}
		if (count($data) > 100) {
			wp_send_json_error(array('message' => 'Too many images'), 400);
			return;
		}

		$updated = 0;

		if (is_array($data)) {
			foreach ($data as $id => $width) {
				if (!is_scalar($width)) continue;
				$id    = absint($id);
				$width = absint($width);

				if (! $id || ! $width || $width > 16384
					|| 'attachment' !== get_post_type($id) || !wp_attachment_is_image($id)
					|| !current_user_can('edit_post', $id)) {
					continue;
				}

				// Get existing observed width
				$prev_max = (int) get_post_meta($id, '_vnspo_max_observed_width', true);

				// Only update if we found a larger usage (or first time)
				if ($width > $prev_max) {
					update_post_meta($id, '_vnspo_max_observed_width', $width);
					update_post_meta($id, '_vnspo_detected_at', time());
					++$updated;
				}
			}
		}

		wp_send_json_success(array('updated' => $updated));
	}

}
