<?php

/**
 * Smart Cleanup Card
 *
 * Displays smart cleanup options including heartbeat control and auto DB detox.
 *
 * @package VNSPO\Services\Admin\Views\Cards
 * @since 1.1.0
 */

namespace VNSPO\Services\Admin\Views\Cards;

use VNSPO\Services\Admin\Views\Components\BaseComponent;
use VNSPO\Services\Admin\Views\Components\Toggle;
use VNSPO\Services\Admin\Views\Components\Badge;

class SmartCleanupCard extends BaseComponent
{


	/**
	 * Render Smart Cleanup card
	 *
	 * @return string HTML output.
	 */
	public function render()
	{
		\ob_start();
?>
		<div class="vnspo-card">
			<h2>⚡ Smart Cleanup</h2>

			<?php
			// Disable Emojis
			$toggle = new Toggle(
				$this->options,
				$this->is_pro,
				array(
					'name'        => 'disable_emojis',
					'label'       => 'Disable Emojis',
					'description' => 'Remove wp-emoji.js (Save ~5KB).',
				)
			);
			echo $toggle->render(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped

			// Disable Embeds
			$toggle = new Toggle(
				$this->options,
				$this->is_pro,
				array(
					'name'        => 'disable_embeds',
					'label'       => 'Disable Embeds',
					'description' => 'Prevent others from embedding your site.',
				)
			);
			echo $toggle->render(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped

			// Smart Head Cleanup
			$toggle = new Toggle(
				$this->options,
				$this->is_pro,
				array(
					'name'        => 'smart_cleanup_head',
					'label'       => 'Smart Head Cleanup',
					'description' => 'Remove metadata junk (Shortlink, RSD, WLW) for SEO.',
				)
			);
			echo $toggle->render(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped

			// Smart Security Headers
			$toggle = new Toggle(
				$this->options,
				$this->is_pro,
				array(
					'name'        => 'smart_security_headers',
					'label'       => 'Smart Security Headers',
					'description' => 'Add XSS/Frame protection. (SEO Trust).',
				)
			);
			echo $toggle->render(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped

			// Preconnect Hints (PRO)
			$preconnect_active   = ! empty($this->options['preconnect_hints']);
			$preconnect_badge    = '';
			$preconnect_disabled = false;

			if ($this->is_pro) {
				$preconnect_badge = $preconnect_active ? ' <span class="vnspo-badge-pro-active">PRO ONLY</span>' : ' <span class="vnspo-badge-pro">PRO</span>';
			} else {
				$preconnect_badge    = ' <span class="vnspo-badge-pro" style="background:#333; color:#fff; padding:2px 6px; border-radius:4px; font-size:10px; margin-left:5px; vertical-align:middle;">🔒 PRO ONLY</span>';
				$preconnect_disabled = true;
			}

			$toggle = new Toggle(
				$this->options,
				$this->is_pro,
				array(
					'name'        => 'preconnect_hints',
					'label'       => 'Preconnect Hints',
					'badge'       => $preconnect_badge,
					'description' => 'Auto-preconnect critical external resources.',
					'disabled'    => $preconnect_disabled,
				)
			);
			echo $toggle->render(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped

			// Disable Dashicons
			$toggle = new Toggle(
				$this->options,
				$this->is_pro,
				array(
					'name'        => 'disable_dashicons',
					'label'       => 'Disable Dashicons',
					'description' => 'Remove dashicons.min.css on frontend.',
				)
			);
			echo $toggle->render(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped

			echo '<hr style="border:0; border-top:1px solid var(--vnspo-border); margin:15px 0;">'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			echo '<h3>Advanced Bloat Control</h3>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped

			// Disable XML-RPC
			$toggle = new Toggle(
				$this->options,
				$this->is_pro,
				array(
					'name'        => 'disable_xmlrpc',
					'label'       => 'Disable XML-RPC',
					'description' => 'Block XML-RPC requests (Security).',
				)
			);
			echo $toggle->render(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped

			// Disable jQuery Migrate
			$toggle = new Toggle(
				$this->options,
				$this->is_pro,
				array(
					'name'        => 'disable_jquery_migrate',
					'label'       => 'Disable jQuery Migrate',
					'description' => 'Remove legacy JS support (Speed).',
				)
			);
			echo $toggle->render(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped

			// Disable RSS Feeds
			$toggle = new Toggle(
				$this->options,
				$this->is_pro,
				array(
					'name'        => 'disable_rss_feeds',
					'label'       => 'Disable RSS Feeds',
					'description' => 'Disable site feeds (Save CPU).',
				)
			);
			echo $toggle->render(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped

			// Disable Block CSS
			$toggle = new Toggle(
				$this->options,
				$this->is_pro,
				array(
					'name'        => 'disable_block_css',
					'label'       => 'Disable Block CSS',
					'description' => 'Remove Gutenberg CSS (if using Page Builder).',
				)
			);
			echo $toggle->render(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped

			// Woo Optimization
			if (class_exists('WooCommerce')) {
				$toggle = new Toggle(
					$this->options,
					$this->is_pro,
					array(
						'name'        => 'woo_optimize',
						'label'       => 'Smart WooCommerce',
						'description' => 'Unload Woo scripts on non-shop pages.',
					)
				);
				echo $toggle->render(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			}

			// Auto DB Detox (PRO)
			// Custom badge logic to show "PRO ONLY" when enabled
			$db_opt_active = ! empty($this->options['db_optimizer']);
			$db_badge      = '';
			$db_disabled   = false;

			if ($this->is_pro) {
				if ($db_opt_active) {
					$db_badge = '<span class="vnspo-badge-pro-active" style="background:#6f42c1; color:#fff; padding:2px 6px; border-radius:4px; font-size:10px; margin-left:5px;">PRO ONLY</span>';
				} else {
					$db_badge = '<span class="vnspo-badge-pro-active" style="background:#6f42c1; color:#fff; padding:2px 6px; border-radius:4px; font-size:10px; margin-left:5px;">PRO ONLY</span>';
				}
			} else {
				$db_disabled = true;
				$db_badge    = '<span class="vnspo-badge-pro" style="background:#333; color:#fff; padding:2px 6px; border-radius:4px; font-size:10px; margin-left:5px; vertical-align:middle;">🔒 PRO ONLY</span>';
			}

			$toggle = new Toggle(
				$this->options,
				$this->is_pro,
				array(
					'name'        => 'db_optimizer',
					'label'       => 'Auto DB Detox',
					'description' => 'Clean revisions daily.',
					'pro_only'    => false, // Manually handled
					'badge'       => $db_badge,
					'disabled'    => $db_disabled,
				)
			);
			echo $toggle->render(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			?>

			<!-- Heartbeat Control -->
			<div class="vnspo-toggle-wrapper">
				<div>
					<div class="vnspo-toggle-label">Heartbeat Control</div>
					<span class="vnspo-toggle-desc">Reduce admin-ajax.php usage (CPU Saver).</span>
				</div>
				<select name="vnspo_options[heartbeat_control]" style="max-width: 150px;">
					<option value="" <?php \selected(! isset($this->options['heartbeat_control']) || ! $this->options['heartbeat_control']); ?>>Default (WP)</option>
					<option value="limit" <?php \selected(isset($this->options['heartbeat_control']) && $this->options['heartbeat_control'] === 'limit'); ?>>Limit (60s)</option>
					<option value="aggressive" <?php \selected(isset($this->options['heartbeat_control']) && $this->options['heartbeat_control'] === 'aggressive'); ?>>Aggressive (120s)</option>
					<option value="disable_dashboard" <?php \selected(isset($this->options['heartbeat_control']) && $this->options['heartbeat_control'] === 'disable_dashboard'); ?>>Disable Dashboard</option>
				</select>
			</div>

		</div>
<?php
		return \ob_get_clean();
	}
}
