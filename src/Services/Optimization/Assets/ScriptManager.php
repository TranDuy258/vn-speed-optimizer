<?php

namespace VNSPO\Services\Optimization\Assets;

if (! defined('ABSPATH')) {
	exit;
}

/**
 * Class ScriptManager
 *
 * Advanced Bloat Control & Script Manager (Perfmatters / Asset CleanUp competitor).
 * Allows granular un-enqueuing of JavaScript and CSS assets per URL, Post Type, or sitewide.
 *
 * @package VNSPO\Services\Optimization\Assets
 * @since 1.2.5
 */
class ScriptManager
{
	private array $rules;
	private array $options;

	public function __construct()
	{
		$this->options = (array) \get_option('vnspo_options', array());
		$this->rules   = (array) \get_option('vnspo_script_manager_rules', array());

		\add_action('init', array($this, 'init_hooks'));
	}

	public function init_hooks(): void
	{
		// Enforcement runs on frontend only
		if (!\is_admin()) {
			\add_action('wp_enqueue_scripts', array($this, 'enforce_rules'), 99999);
			\add_action('wp_print_styles', array($this, 'enforce_rules_styles'), 99999);
		}

		// AJAX Endpoints (Admins only)
		\add_action('wp_ajax_vnspo_sm_get_page_assets', array($this, 'ajax_get_page_assets'));
		\add_action('wp_ajax_vnspo_sm_save_rule', array($this, 'ajax_save_rule'));
		\add_action('wp_ajax_vnspo_sm_delete_rule', array($this, 'ajax_delete_rule'));
	}

	/**
	 * Enforce un-enqueue rules for scripts and styles.
	 */
	public function enforce_rules(): void
	{
		$is_safe_preview = isset($_GET['vnspo_preview']) && is_string($_GET['vnspo_preview'])
			&& '1' === \wp_unslash($_GET['vnspo_preview'])
			&& \current_user_can('manage_options')
			&& (new \VNSPO\Services\AI\ReviewQueue())->activePreviewItem() !== null;
		if (\is_admin() || \current_user_can('manage_options') && isset($_GET['vnspo_sm_preview'])) {
			return;
		}
		if (empty($this->rules) && ! $is_safe_preview) {
			return;
		}

		$current_id        = (int) \get_queried_object_id();
		$current_post_type = \get_post_type();
		$current_uri       = isset($_SERVER['REQUEST_URI']) ? \esc_url_raw(\wp_unslash($_SERVER['REQUEST_URI'])) : '';

		foreach ($this->rules as $rule) {
			if (empty($rule['handle']) || empty($rule['scope'])) {
				continue;
			}

			$handle = $rule['handle'];
			$type   = isset($rule['type']) ? $rule['type'] : 'script';
			$scope  = $rule['scope'];
			$target = isset($rule['target']) ? $rule['target'] : '';

			$should_unload = false;

			switch ($scope) {
				case 'everywhere':
					$should_unload = true;
					break;
				case 'current_url':
					if ($current_id > 0 && (int) $target === $current_id) {
						$should_unload = true;
					} elseif ($target && strpos($current_uri, (string) $target) !== false) {
						$should_unload = true;
					}
					break;
				case 'not_current_url':
					if ($current_id > 0 && (int) $target !== $current_id) {
						$should_unload = true;
					}
					break;
				case 'post_type':
					if ($current_post_type === $target) {
						$should_unload = true;
					}
					break;
			}

			if ($should_unload) {
				if ($type === 'script') {
					\wp_dequeue_script($handle);
					\wp_deregister_script($handle);
				} elseif ($type === 'style') {
					\wp_dequeue_style($handle);
					\wp_deregister_style($handle);
				}
			}
		}

		// Only this administrator's signed preview is affected; persistent Script Manager rules are untouched.
		if ($is_safe_preview) {
			$queue = new \VNSPO\Services\AI\ReviewQueue();
			foreach ($queue->temporaryPreviewExclusions() as $handle) {
				\wp_dequeue_script($handle);
			}
		}
	}

	/**
	 * Secondary style sweep at wp_print_styles.
	 */
	public function enforce_rules_styles(): void
	{
		$this->enforce_rules();
	}

	/**
	 * AJAX: Get enqueued assets on the current page for visual manager.
	 */
	public function ajax_get_page_assets(): void
	{
		\check_ajax_referer('vnspo_sm_nonce', 'nonce');

		if (!\current_user_can('manage_options')) {
			\wp_send_json_error(array('message' => 'Unauthorized'), 403);
		}

		global $wp_scripts, $wp_styles;

		$scripts = array();
		if ($wp_scripts instanceof \WP_Scripts) {
			foreach ($wp_scripts->queue as $handle) {
				if (isset($wp_scripts->registered[$handle])) {
					$item = $wp_scripts->registered[$handle];
					$scripts[] = array(
						'handle' => $handle,
						'src'    => $item->src,
						'deps'   => $item->deps,
					);
				}
			}
		}

		$styles = array();
		if ($wp_styles instanceof \WP_Styles) {
			foreach ($wp_styles->queue as $handle) {
				if (isset($wp_styles->registered[$handle])) {
					$item = $wp_styles->registered[$handle];
					$styles[] = array(
						'handle' => $handle,
						'src'    => $item->src,
						'deps'   => $item->deps,
					);
				}
			}
		}

		\wp_send_json_success(array(
			'scripts' => $scripts,
			'styles'  => $styles,
			'rules'   => $this->rules,
		));
	}

	/**
	 * AJAX: Save a rule.
	 */
	public function ajax_save_rule(): void
	{
		\check_ajax_referer('vnspo_sm_nonce', 'nonce');

		if (!\current_user_can('manage_options')) {
			\wp_send_json_error(array('message' => 'Unauthorized'), 403);
		}

		$handle = isset($_POST['handle']) ? \sanitize_key($_POST['handle']) : '';
		$type   = isset($_POST['type']) && $_POST['type'] === 'style' ? 'style' : 'script';
		$scope  = isset($_POST['scope']) ? \sanitize_key($_POST['scope']) : 'everywhere';
		$target = isset($_POST['target']) ? \sanitize_text_field(\wp_unslash($_POST['target'])) : '';

		if (empty($handle)) {
			\wp_send_json_error(array('message' => 'Invalid handle'));
		}

		$rule_key = md5($handle . '_' . $type . '_' . $scope . '_' . $target);
		$this->rules[$rule_key] = array(
			'handle' => $handle,
			'type'   => $type,
			'scope'  => $scope,
			'target' => $target,
		);

		\update_option('vnspo_script_manager_rules', $this->rules, false);

		\wp_send_json_success(array('message' => 'Rule saved successfully', 'rules' => $this->rules));
	}

	/**
	 * AJAX: Delete a rule.
	 */
	public function ajax_delete_rule(): void
	{
		\check_ajax_referer('vnspo_sm_nonce', 'nonce');

		if (!\current_user_can('manage_options')) {
			\wp_send_json_error(array('message' => 'Unauthorized'), 403);
		}

		$rule_key = isset($_POST['rule_key']) ? \sanitize_key($_POST['rule_key']) : '';
		if (isset($this->rules[$rule_key])) {
			unset($this->rules[$rule_key]);
			\update_option('vnspo_script_manager_rules', $this->rules, false);
		}

		\wp_send_json_success(array('message' => 'Rule removed', 'rules' => $this->rules));
	}
}
