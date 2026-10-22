<?php

namespace VNSPO\Services;

defined('ABSPATH') || exit;

class PageSpeedMonitor
{


	private $api_key;
	private $api_url = 'https://www.googleapis.com/pagespeedonline/v5/runPagespeed';

	public function __construct()
	{
		$options       = get_option('vnspo_options', array());
		$this->api_key = isset($options['pagespeed_api_key']) ? $options['pagespeed_api_key'] : '';

		// Hooks
		add_action('vnspo_daily_pagespeed_check', array($this, 'run_pagespeed_test'));
		add_action('admin_init', array($this, 'maybe_schedule_tests'));
		add_action('wp_dashboard_setup', array($this, 'add_dashboard_widget'));
	}

	/**
	 * Check if feature is enabled
	 */
	public function is_enabled()
	{
		$options = get_option('vnspo_options');
		return ! empty($options['enable_pagespeed_monitoring']);
	}

	/**
	 * Maybe schedule PageSpeed tests
	 */
	public function maybe_schedule_tests()
	{
		if (! $this->is_enabled()) {
			// Remove schedule if disabled
			$timestamp = wp_next_scheduled('vnspo_daily_pagespeed_check');
			if ($timestamp) {
				wp_unschedule_event($timestamp, 'vnspo_daily_pagespeed_check');
			}
			return;
		}

		if (! wp_next_scheduled('vnspo_daily_pagespeed_check')) {
			wp_schedule_event(time(), 'daily', 'vnspo_daily_pagespeed_check');
		}
	}

	/**
	 * Run PageSpeed test
	 */
	public function run_pagespeed_test()
	{
		$url = home_url();

		// Test mobile
		$mobile_score = $this->test_url($url, 'mobile');

		// Test desktop
		$desktop_score = $this->test_url($url, 'desktop');

		// Store results
		$history = get_option('vnspo_pagespeed_history', array());

		$history[] = array(
			'date'    => current_time('mysql'),
			'mobile'  => $mobile_score,
			'desktop' => $desktop_score,
			'url'     => $url,
		);

		// Keep last 30 days only
		$history = array_slice($history, -30);

		update_option('vnspo_pagespeed_history', $history);

		// Check if score dropped significantly
		if (count($history) >= 2) {
			$previous       = $history[count($history) - 2];
			$drop_threshold = 10;

			if ($mobile_score && ($previous['mobile'] - $mobile_score) > $drop_threshold) {
				$this->send_alert_email('mobile', $previous['mobile'], $mobile_score);
			}

			if ($desktop_score && ($previous['desktop'] - $desktop_score) > $drop_threshold) {
				$this->send_alert_email('desktop', $previous['desktop'], $desktop_score);
			}
		}
	}

	/**
	 * Test URL with PageSpeed Insights
	 */
	private function test_url($url, $strategy = 'mobile')
	{
		// Build API URL
		$api_url = add_query_arg(
			array(
				'url'      => $url,
				'strategy' => $strategy,
				'category' => 'performance',
			),
			$this->api_url
		);

		if ($this->api_key) {
			$api_url = add_query_arg('key', $this->api_key, $api_url);
		}

		// Make request
		$response = wp_remote_get(
			$api_url,
			array(
				'timeout' => 60,
			)
		);

		if (is_wp_error($response)) {
			error_log('PageSpeed API error: ' . $response->get_error_message());
			return null;
		}

		$body = json_decode(wp_remote_retrieve_body($response), true);

		if (! isset($body['lighthouseResult']['categories']['performance']['score'])) {
			return null;
		}

		// Score is 0-1, convert to 0-100
		return round($body['lighthouseResult']['categories']['performance']['score'] * 100);
	}

	/**
	 * Send alert email
	 */
	private function send_alert_email($device, $old_score, $new_score)
	{
		$admin_email = get_option('admin_email');
		$site_name   = get_bloginfo('name');

		$subject = sprintf('[%s] PageSpeed Score Dropped', $site_name);

		$message = sprintf(
			"PageSpeed score for %s has dropped significantly:\n\n" .
				"Device: %s\n" .
				"Previous Score: %d\n" .
				"Current Score: %d\n" .
				"Drop: -%d points\n\n" .
				"Please check your site for issues.\n\n" .
				'Dashboard: %s',
			home_url(),
			ucfirst($device),
			$old_score,
			$new_score,
			$old_score - $new_score,
			admin_url('admin.php?page=vnspo-settings')
		);

		wp_mail($admin_email, $subject, $message);
	}

	/**
	 * Add dashboard widget
	 */
	public function add_dashboard_widget()
	{
		if (! $this->is_enabled()) {
			return;
		}

		wp_add_dashboard_widget(
			'vnspo_pagespeed_widget',
			'VN-Nexus PageSpeed',
			array($this, 'render_dashboard_widget')
		);
	}

	/**
	 * Render dashboard widget
	 */
	public function render_dashboard_widget()
	{
		$history = get_option('vnspo_pagespeed_history', array());

		if (empty($history)) {
			echo '<p>No PageSpeed data yet. First test will run within 24 hours.</p>';
			echo '<p><a href="' . esc_url(admin_url('admin.php?page=vnspo-settings')) . '">Configure Settings</a></p>';
			return;
		}

		$latest = end($history);

?>
		<div class="vnspo-pagespeed-scores">
			<div style="display: grid; grid-template-columns: 1fr 1fr; gap: 20px; margin: 20px 0;">
				<div style="text-align: center; padding: 15px; background: #f0f0f1; border-radius: 4px;">
					<div style="font-size: 14px; color: #50575e;">Mobile</div>
					<div style="font-size: 36px; font-weight: bold; color: <?php echo esc_attr($this->get_score_color($latest['mobile'])); ?>;">
						<?php echo esc_html($latest['mobile']); ?>
					</div>
				</div>
				<div style="text-align: center; padding: 15px; background: #f0f0f1; border-radius: 4px;">
					<div style="font-size: 14px; color: #50575e;">Desktop</div>
					<div style="font-size: 36px; font-weight: bold; color: <?php echo esc_attr($this->get_score_color($latest['desktop'])); ?>;">
						<?php echo esc_html($latest['desktop']); ?>
					</div>
				</div>
			</div>

			<?php if (count($history) >= 2) : ?>
				<div style="margin-top: 15px;">
					<strong>Trend (Last 7 Days):</strong>
					<?php $this->render_mini_chart($history); ?>
				</div>
			<?php endif; ?>

			<p style="margin-top: 15px; font-size: 12px; color: #50575e;">
				Last checked: <?php echo esc_html(human_time_diff(strtotime($latest['date']), current_time('timestamp'))); ?> ago
			</p>
		</div>
<?php
	}

	/**
	 * Get color based on score
	 */
	private function get_score_color($score)
	{
		if ($score >= 90) {
			return '#0cce6b'; // Green
		}
		if ($score >= 50) {
			return '#ffa400'; // Orange
		}
		return '#ff4e42'; // Red
	}

	/**
	 * Render mini chart
	 */
	private function render_mini_chart($history)
	{
		$last_7 = array_slice($history, -7);

		echo '<div style="display: flex; align-items: flex-end; height: 50px; gap: 5px;">';

		foreach ($last_7 as $entry) {
			$mobile = isset($entry['mobile']) ? $entry['mobile'] : 0;
			$height = ($mobile / 100) * 50;
			$color  = $this->get_score_color($mobile);

			printf(
				'<div style="flex: 1; height: %dpx; background: %s; border-radius: 2px;" title="%s: %d"></div>',
				esc_attr((int) $height),
				esc_attr($color),
				esc_attr(\gmdate('M d', strtotime($entry['date']))),
				esc_attr((int) $mobile)
			);
		}

		echo '</div>';
	}
}
