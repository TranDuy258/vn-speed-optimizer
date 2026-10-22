<?php

namespace VNSPO\Services\Admin\Views\Cards;

defined('ABSPATH') || exit;

use VNSPO\Services\Admin\Views\Components\Toggle;
use VNSPO\Services\Admin\Views\Components\BaseComponent;

/**
 * Auto-Optimization Card (PRO)
 *
 * Displays auto-detected resources and one-click optimization
 *
 * @package VNSPO\Services\Admin\Views\Cards
 * @since 1.2.0
 */
class AutoOptimizationCard extends BaseComponent
{


	/**
	 * Render the card
	 *
	 * @return string HTML output
	 */
	public function render()
	{
		ob_start();
?>
		<div class="vnspo-card">
			<h2>⚡ Auto-Optimization (PRO)</h2>
			<p class="vnspo-description">Automatically detect and optimize your site's performance bottlenecks.</p>

			<?php
			// Master toggle
			$toggle = new Toggle(
				$this->options,
				$this->is_pro,
				array(
					'name'        => 'auto_optimization',
					'label'       => 'Enable Auto-Optimization',
					'badge'       => $this->is_pro ? (! empty($this->options['auto_optimization']) ? ' <span class="vnspo-badge-pro-active">PRO ONLY</span>' : '') : ' <span class="vnspo-badge-pro" style="background:#333; color:#fff; padding:2px 6px; border-radius:4px; font-size:10px; margin-left:5px; vertical-align:middle;">🔒 PRO ONLY</span>',
					'description' => 'Automatically scan resources, detect LCP, and generate critical CSS.',
					'show_border' => true,
					'disabled'    => ! $this->is_pro,
				)
			);
			echo $toggle->render(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped

			// Show details if enabled
			if (! empty($this->options['auto_optimization'])) {
				$this->render_resource_scanner();
				$this->render_lcp_detector();
				$this->render_critical_css();
			}
			?>
		</div>
	<?php
		return ob_get_clean();
	}

	/**
	 * Render Resource Scanner section
	 */
	private function render_resource_scanner()
	{
	?>
		<div class="vnspo-auto-section">
			<h3>🌐 External Resources</h3>
			<p class="vnspo-description-sm">Auto-detected domains for preconnect optimization.</p>

			<?php
			// Try to get scanner instance
			if (class_exists('\\VNSPO\\Services\\PRO\\ResourceScanner')) {
				$scanner = new \VNSPO\Services\PRO\ResourceScanner();
				$domains = get_transient('vnspo_detected_domains');

				if (! empty($domains)) {
					echo '<div class="vnspo-detected-resources">';
					echo '<ul>';
					foreach ($domains as $domain => $crossorigin) {
						$icon = $crossorigin ? '🔤' : '🔗';
						echo '<li>' . \esc_html($icon) . ' <code>' . \esc_html($domain) . '</code></li>';
					}
					echo '</ul>';
					echo '</div>';
				} else {
					echo '<p class="vnspo-description-sm">⏳ No resources detected yet.</p>';
				}

			?>
				<button type="button" class="button button-primary" onclick="vnspoScanResources()">
					🔍 Scan Now
				</button>
				<script>
					function vnspoScanResources() {
						const btn = event.target;
						btn.disabled = true;
						btn.textContent = '⏳ Scanning...';

						fetch(ajaxurl, {
								method: 'POST',
								headers: {
									'Content-Type': 'application/x-www-form-urlencoded'
								},
								body: new URLSearchParams({
									action: 'vnspo_scan_resources',
									nonce: '<?php echo \esc_js(\wp_create_nonce('vnspo_scan')); ?>'
								})
							})
							.then(r => r.json())
							.then(data => {
								btn.disabled = false;
								btn.textContent = '🔍 Scan Now';
								if (data.success) {
									alert('✅ Found ' + data.data.count + ' external domains!');
									location.reload();
								} else {
									alert('❌ Scan failed: ' + data.data.message);
								}
							})
							.catch(err => {
								btn.disabled = false;
								btn.textContent = '🔍 Scan Now';
								alert('❌ Error: ' + err);
							});
					}
				</script>
			<?php
			}
			?>
		</div>
	<?php
	}

	/**
	 * Render LCP Detector section
	 */
	private function render_lcp_detector()
	{
	?>
		<div class="vnspo-auto-section">
			<h3>🎯 LCP Element</h3>
			<p class="vnspo-description-sm">Largest Contentful Paint element auto-detection.</p>

			<?php
			if (class_exists('\\VNSPO\\Services\\PRO\\LCPDetector')) {
				$detector = new \VNSPO\Services\PRO\LCPDetector();
				echo $detector->get_lcp_info_html(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			?>
				<script>
					function vnspoRefreshLCP() {
						if (confirm('Visit your homepage to trigger LCP detection. Continue?')) {
							window.open('<?php echo esc_url(home_url('/')); ?>', '_blank');
							setTimeout(() => location.reload(), 3000);
						}
					}
				</script>
			<?php
			}
			?>
		</div>
	<?php
	}

	/**
	 * Render Critical CSS section
	 */
	private function render_critical_css()
	{
	?>
		<div class="vnspo-auto-section">
			<h3>🎨 Critical CSS</h3>
			<p class="vnspo-description-sm">Above-the-fold CSS for faster First Contentful Paint.</p>

			<?php
			if (class_exists('\\VNSPO\\Services\\PRO\\CriticalCSSGenerator')) {
				$generator = new \VNSPO\Services\PRO\CriticalCSSGenerator();
				echo $generator->get_meta_html(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			?>
				<script>
					function vnspoRegenerateCriticalCSS() {
						if (!confirm('This may take 30-60 seconds. Continue?')) return;

						const btn = event.target;
						btn.disabled = true;
						btn.textContent = '⏳ Generating...';

						fetch(ajaxurl, {
								method: 'POST',
								headers: {
									'Content-Type': 'application/x-www-form-urlencoded'
								},
								body: new URLSearchParams({
									action: 'vnspo_generate_critical_css',
									nonce: '<?php echo \esc_js(\wp_create_nonce('vnspo_critical_css')); ?>'
								})
							})
							.then(r => r.json())
							.then(data => {
								btn.disabled = false;
								btn.textContent = '🔄 Regenerate';
								if (data.success) {
									alert('✅ Critical CSS generated!');
									location.reload();
								} else {
									alert('❌ Failed: ' + data.data.message);
								}
							})
							.catch(err => {
								btn.disabled = false;
								btn.textContent = '🔄 Regenerate';
								alert('❌ Error: ' + err);
							});
					}
				</script>
			<?php
			}
			?>
		</div>
<?php
	}
}
