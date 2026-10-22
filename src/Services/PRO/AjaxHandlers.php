<?php

namespace VNSPO\Services\PRO;

defined('ABSPATH') || exit;

/**
 * AJAX Handlers for PRO Features
 *
 * Handles admin AJAX requests for auto-optimization features
 *
 * @package VNSPO\Services\PRO
 * @since 1.2.0
 */
class AjaxHandlers
{

	/**
	 * @var \VNSPO\Services\Database\DatabaseOptimizer|null
	 */
	private $db_optimizer;

	/**
	 * @var \VNSPO\Services\Media\ImageOptimizer|null
	 */
	private $image_optimizer;

	/**
	 * @param \VNSPO\Services\Database\DatabaseOptimizer|null $db_optimizer
	 * @param \VNSPO\Services\Media\ImageOptimizer|null       $image_optimizer
	 */
	public function __construct($db_optimizer = null, $image_optimizer = null)
	{
		$this->db_optimizer    = $db_optimizer;
		$this->image_optimizer = $image_optimizer;
	}

	/**
	 * Boot AJAX handlers
	 */
	public function boot()
	{
		add_action('wp_ajax_vnspo_scan_resources', array($this, 'scan_resources'));
		add_action('wp_ajax_vnspo_generate_critical_css', array($this, 'generate_critical_css'));
		add_action('wp_ajax_vnspo_regenerate_page_critical_css', array($this, 'regenerate_page_css'));

		// License AJAX handlers
		add_action('wp_ajax_vnspo_activate_license', array($this, 'activate_license'));
		add_action('wp_ajax_vnspo_deactivate_license', array($this, 'deactivate_license'));
		add_action('wp_ajax_vnspo_revalidate_license', array($this, 'revalidate_license'));
		add_action('wp_ajax_vnspo_activate_trial', array($this, 'activate_trial'));
		add_action('wp_ajax_vnspo_update_max_width', array($this, 'update_max_width'));
		add_action('wp_ajax_vnspo_record_usage', array($this, 'record_usage'));
		add_action('wp_ajax_vnspo_optimize_image', array($this, 'optimize_image'));
		add_action('wp_ajax_vnspo_rescan_hardware', array($this, 'rescan_hardware'));

		add_action('wp_ajax_vnspo_scan_library', array($this, 'scan_library'));
		// Database Tools handler
		add_action('wp_ajax_vnspo_db_action', array($this, 'handle_db_action'));
	}

	/**
	 * Scan Library for Images
	 */
	public function scan_library()
	{
		check_ajax_referer('vnspo_scan_action', 'nonce');

		if (! current_user_can('upload_files')) {
			wp_send_json_error(array('message' => 'Unauthorized'));
		}

		// Lazy load ImageOptimizer if not injected
		if (! $this->image_optimizer) {
			$config                = new \VNSPO\Services\ConfigService(new \VNSPO\Services\AutoPilotService());
			$this->image_optimizer = new \VNSPO\Services\Media\ImageOptimizer($config);
		}

		$result = $this->image_optimizer->scan_library();

		wp_send_json_success($result);
	}

	/**
	 * Deactivate license - removes license key from database
	 */
	public function deactivate_license()
	{
		check_ajax_referer('vnspo_license', 'nonce');

		if (! current_user_can('manage_options')) {
			wp_send_json_error(array('message' => 'Unauthorized'));
		}

		// Use Validator for remote deactivation
		$validator = new \VNSPO\Services\PRO\LicenseValidator();
		$result    = $validator->deactivate();

		if ($result['success']) {
			wp_send_json_success(array('message' => $result['message']));
		} else {
			// Fallback success if local clean up worked but remote failed
			wp_send_json_success(array('message' => 'License deactivated locally.'));
		}
	}

	/**
	 * Activate license with key
	 */
	public function activate_license()
	{
		check_ajax_referer('vnspo_license', 'nonce');

		if (! current_user_can('manage_options')) {
			wp_send_json_error(array('message' => 'Unauthorized'));
		}

		$license_key = sanitize_text_field($_POST['license_key'] ?? '');

		if (empty($license_key)) {
			wp_send_json_error(array('message' => 'Please enter a license key.'));
		}

		// Validate with LicenseValidator
		if (class_exists('\\VNSPO\\Services\\PRO\\LicenseValidator')) {
			$validator = new \VNSPO\Services\PRO\LicenseValidator();
			$result    = $validator->activate($license_key);

			if ($result['success']) {
				wp_send_json_success(array('message' => $result['message'] ?? 'License activated successfully!'));
			} else {
				wp_send_json_error(array('message' => $result['message'] ?? 'Activation failed.'));
			}
		} else {
			// Fallback to old LicenseManager
			$license_manager = new \VNSPO\Services\LicenseManager();
			$sanitized       = $license_manager->sanitize_license(array('key' => $license_key));
			update_option('vnspo_license', $sanitized);

			if ($sanitized['status'] === 'valid') {
				wp_send_json_success(array('message' => 'License activated successfully!'));
			} else {
				wp_send_json_error(array('message' => 'Invalid license key.'));
			}
		}
	}

	/**
	 * Revalidate existing license
	 */
	public function revalidate_license()
	{
		check_ajax_referer('vnspo_license', 'nonce');

		if (! current_user_can('manage_options')) {
			wp_send_json_error(array('message' => 'Unauthorized'));
		}

		if (class_exists('\\VNSPO\\Services\\PRO\\LicenseValidator')) {
			$validator = new \VNSPO\Services\PRO\LicenseValidator();
			$result    = $validator->revalidate();

			if ($result['success']) {
				wp_send_json_success(array('message' => 'License validated successfully!'));
			} else {
				wp_send_json_error(array('message' => $result['message'] ?? 'Validation failed.'));
			}
		} else {
			wp_send_json_error(array('message' => 'Validator not available.'));
		}
	}

	/**
	 * Activate free trial
	 */
	public function activate_trial()
	{
		check_ajax_referer('vnspo_license', 'nonce');

		if (! current_user_can('manage_options')) {
			wp_send_json_error(array('message' => 'Unauthorized'));
		}

		if (class_exists('\\VNSPO\\Services\\PRO\\LicenseValidator')) {
			$validator = new \VNSPO\Services\PRO\LicenseValidator();
			// Call internal method
			$result = $validator->activate_trial();

			if ($result['success']) {
				wp_send_json_success($result);
			} else {
				wp_send_json_error($result);
			}
		} else {
			wp_send_json_error(array('message' => 'License Validator service missing.'));
		}
	}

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

		$action = sanitize_text_field($_POST['todo'] ?? '');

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
	// ... (skip other methods) ...
	/**
	 * Handle single image optimization
	 */
	public function optimize_image()
	{
		check_ajax_referer('vnspo_optimize_action', 'nonce'); // Dedicated write nonce

		if (! current_user_can('upload_files')) {
			wp_send_json_error(array('message' => 'Unauthorized'));
		}

		$id = absint($_POST['id'] ?? 0);
		if (! $id) {
			wp_send_json_error(array('message' => 'Invalid ID'));
		}

		// Use injected service
		if (! $this->image_optimizer) {
			// Fallback for safety until container wiring is perfect, but we should aim for DI
			$config                = new \VNSPO\Services\ConfigService(new \VNSPO\Services\AutoPilotService());
			$this->image_optimizer = new \VNSPO\Services\Media\ImageOptimizer($config);
		}

		$status = $this->image_optimizer->process_attachment($id);

		wp_send_json_success(
			array(
				'id'     => $id,
				'status' => $status,
			)
		);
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

		if (! \VNSPO\Services\LicenseManager::is_pro()) {
			wp_send_json_error(array('message' => 'PRO License Required'));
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

		$data = $_POST['data'] ?? array();
		if (empty($data) || ! is_array($data)) {
			wp_send_json_error(array('message' => 'No data'));
		}

		$updated = 0;

		if (is_array($data)) {
			foreach ($data as $id => $width) {
				$id    = absint($id);
				$width = absint($width);

				if (! $id || ! $width) {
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
