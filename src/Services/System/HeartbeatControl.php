<?php

namespace VNSPO\Services\System;

if (! defined('ABSPATH')) {
	exit;
}

/**
 * Class HeartbeatControl
 *
 * Controls WordPress Heartbeat API to reduce high CPU usage on admin-ajax.php.
 * Allows changing frequency or checking locations, and disables on frontend.
 *
 * @package VNSPO\Services\System
 * @since 1.2.0
 */
class HeartbeatControl
{
	private array $options;

	public function __construct()
	{
		$this->options = (array) \get_option('vnspo_options', array());
		\add_action('init', array($this, 'init_hooks'));
		\add_action('wp_enqueue_scripts', array($this, 'maybe_disable_frontend_heartbeat'), 1);
	}

	public function init_hooks(): void
	{
		if (empty($this->options['heartbeat_control'])) {
			return;
		}

		\add_filter('heartbeat_settings', array($this, 'modify_heartbeat_settings'));
	}

	/**
	 * Disable Heartbeat on frontend if configured.
	 */
	public function maybe_disable_frontend_heartbeat(): void
	{
		if (\is_admin()) {
			return;
		}

		$control = !empty($this->options['heartbeat_control']) ? $this->options['heartbeat_control'] : '';
		if ($control === 'disable_dashboard' || $control === 'aggressive' || !empty($this->options['disable_frontend_heartbeat'])) {
			\wp_deregister_script('heartbeat');
		}
	}

	/**
	 * Modify Heartbeat frequency
	 *
	 * @param array $settings
	 * @return array
	 */
	public function modify_heartbeat_settings($settings)
	{
		$frequency = isset($this->options['heartbeat_frequency']) ? (int) $this->options['heartbeat_frequency'] : 60;
		$location  = $this->get_current_screen_type();

		$control = isset($this->options['heartbeat_control']) ? $this->options['heartbeat_control'] : '';

		switch ($control) {
			case 'limit':
				$settings['interval'] = 60;
				break;
			case 'disable_dashboard':
				if ($location === 'dashboard') {
					$settings['interval'] = 120;
				} else {
					$settings['interval'] = 60;
				}
				break;
			case 'aggressive':
				$settings['interval'] = 120;
				break;
			default:
				if ($frequency >= 15 && $frequency <= 300) {
					$settings['interval'] = $frequency;
				}
				break;
		}

		return $settings;
	}

	/**
	 * Detect current screen type
	 */
	private function get_current_screen_type(): string
	{
		if (\is_admin()) {
			if (function_exists('get_current_screen')) {
				$screen = \get_current_screen();
				if ($screen && $screen->base === 'post') {
					return 'post-edit';
				}
			}
			return 'dashboard';
		}
		return 'frontend';
	}
}
