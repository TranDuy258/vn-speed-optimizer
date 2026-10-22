<?php

namespace VNSPO\Services\PRO;

defined('ABSPATH') || exit;

/**
 * LCP Detector
 *
 * Auto-detects LCP (Largest Contentful Paint) element using PerformanceObserver API
 * and auto-populates preload URL
 *
 * @package VNSPO\Services\PRO
 * @since 1.2.0
 */
class LCPDetector
{


	/**
	 * Boot the service
	 */
	public function boot()
	{
		// PRO Lock
		$validator = new \VNSPO\Services\PRO\LicenseValidator();
		if (! $validator->is_pro_active()) {
			return;
		}

		// Register REST API endpoint
		add_action('rest_api_init', array($this, 'register_rest_route'));

		// Inject detector script on frontend (only for logged-in admins)
		if (current_user_can('manage_options')) {
			add_action('wp_footer', array($this, 'inject_detector_script'), 999);
		}
	}

	/**
	 * Inject LCP detection script
	 */
	public function inject_detector_script()
	{
?>
		<script>
			(function() {
				// Only run once
				if (window.vnspoLCPDetected) return;
				window.vnspoLCPDetected = true;

				try {
					const observer = new PerformanceObserver((list) => {
						const entries = list.getEntries();
						const lastEntry = entries[entries.length - 1];

						if (!lastEntry) return;

						const lcpData = {
							element: lastEntry.element?.tagName || 'unknown',
							url: lastEntry.url || lastEntry.element?.currentSrc || lastEntry.element?.src || '',
							size: lastEntry.size || 0,
							renderTime: lastEntry.renderTime || 0,
							loadTime: lastEntry.loadTime || 0,
						};

						// Send to server
						fetch('<?php echo esc_url(rest_url('vnspo/v1/lcp-report')); ?>', {
							method: 'POST',
							headers: {
								'Content-Type': 'application/json',
								// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
								'X-WP-Nonce': '<?php echo esc_js(wp_create_nonce('wp_rest')); ?>'
							},
							body: JSON.stringify(lcpData)
						}).catch(err => console.error('VN-Speed LCP Report failed:', err));
					});

					observer.observe({
						type: 'largest-contentful-paint',
						buffered: true
					});
				} catch (e) {
					console.error('VN-Speed LCP Observer failed:', e);
				}
			})();
		</script>
<?php
	}

	/**
	 * Register REST API endpoint
	 */
	public function register_rest_route()
	{
		register_rest_route(
			'vnspo/v1',
			'/lcp-report',
			array(
				'methods'             => 'POST',
				'callback'            => array($this, 'handle_lcp_report'),
				'permission_callback' => function () {
					return current_user_can('manage_options');
				},
			)
		);
	}

	/**
	 * Handle LCP report from client
	 *
	 * @param WP_REST_Request $request Request object
	 * @return WP_REST_Response
	 */
	public function handle_lcp_report($request)
	{
		$data = $request->get_json_params();

		if (empty($data)) {
			return new \WP_REST_Response(
				array(
					'success' => false,
					'message' => 'No data received',
				),
				400
			);
		}

		// Validate Data Structure
		$validated_data = array(
			'element'    => isset($data['element']) ? \sanitize_text_field($data['element']) : 'unknown',
			'url'        => isset($data['url']) ? \esc_url_raw($data['url']) : '',
			'size'       => isset($data['size']) ? \absint($data['size']) : 0,
			'renderTime' => isset($data['renderTime']) ? \floatval($data['renderTime']) : 0.0,
			'loadTime'   => isset($data['loadTime']) ? \floatval($data['loadTime']) : 0.0,
		);

		// Save to transient (1 week)
		\set_transient('vnspo_lcp_element', $validated_data, \WEEK_IN_SECONDS);

		// Auto-populate preload URL if available
		if (! empty($validated_data['url'])) {
			$options = \get_option('vnspo_options', array());

			// Only auto-populate if not already set
			if (empty($options['lcp_preload_url'])) {
				$options['lcp_preload_url'] = $validated_data['url'];
				\update_option('vnspo_options', $options);
			}
		}

		return new \WP_REST_Response(
			array(
				'success' => true,
				'message' => 'LCP data saved',
				'data'    => $data,
			),
			200
		);
	}

	/**
	 * Get detected LCP data
	 *
	 * @return array|null LCP data or null if not detected
	 */
	public function get_lcp_data()
	{
		return get_transient('vnspo_lcp_element');
	}

	/**
	 * Clear LCP data
	 */
	public function clear_lcp_data()
	{
		delete_transient('vnspo_lcp_element');
	}

	/**
	 * Get formatted LCP info for admin display
	 *
	 * @return string HTML formatted LCP info
	 */
	public function get_lcp_info_html()
	{
		$lcp_data = $this->get_lcp_data();

		if (empty($lcp_data)) {
			return '<p class="vnspo-description-sm">⏳ No LCP data detected yet. Visit your homepage as admin to detect.</p>';
		}

		$element = esc_html($lcp_data['element'] ?? 'Unknown');
		$url     = esc_html($lcp_data['url'] ?? 'N/A');
		$size    = absint($lcp_data['size'] ?? 0);
		$time    = round(($lcp_data['renderTime'] ?? 0) / 1000, 2);

		$output  = '<div class="vnspo-lcp-info">';
		$output .= '<p><strong>Element:</strong> ' . $element . '</p>';

		if ($url !== 'N/A') {
			$output .= '<p><strong>URL:</strong> <code>' . $url . '</code></p>';
		}

		$output .= '<p><strong>Size:</strong> ' . $size . ' bytes</p>';
		$output .= '<p><strong>Render Time:</strong> ' . $time . 's</p>';
		$output .= '<button type="button" class="button button-small" onclick="vnspoRefreshLCP()">🔄 Re-detect</button>';
		$output .= '</div>';

		return $output;
	}
}
