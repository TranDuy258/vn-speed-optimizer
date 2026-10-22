<?php

/**
 * Power & Bloat Control Card
 *
 * Displays power features like Social Boost and Instant Touch.
 *
 * @package VNSPO\Services\Admin\Views\Cards
 * @since 1.1.0
 */

namespace VNSPO\Services\Admin\Views\Cards;

use VNSPO\Services\Admin\Views\Components\BaseComponent;
use VNSPO\Services\Admin\Views\Components\Toggle;

class PowerBloatCard extends BaseComponent
{


	/**
	 * Render Power & Bloat Control card
	 *
	 * @return string HTML output.
	 */
	public function render()
	{
		\ob_start();
?>
		<div class="vnspo-card vnspo-power-card">
			<h2>🔥 Power & Bloat Control</h2>

			<?php
			// Social Viral Speedup
			$toggle = new Toggle(
				$this->options,
				$this->is_pro,
				array(
					'name'        => 'social_boost',
					'label'       => 'Social Viral Speedup',
					'description' => 'Boost loading speed for Facebook/TikTok visitors.',
				)
			);
			echo $toggle->render(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped

			// [Compliance] Opt-in Agreement for Social Boost
			if (! empty($this->options['social_boost']) && empty($this->options['social_boost_agreement'])) {
				echo '<div class="vnspo-notice-inline is-warning" style="margin-top:10px; padding:10px; background:#fff8e5; border-left:4px solid #ffb900;">
					<label style="font-size:13px; display:flex; gap:8px; align-items:center;">
						<input type="checkbox" name="vnspo_options[social_boost_agreement]" value="1">
						<span>I agree to share anonymous traffic data with <a href="https://vnnexus.com/terms" target="_blank">VN-Nexus Edge Network</a> (Privacy Safe).</span>
					</label>
				</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			} elseif (! empty($this->options['social_boost'])) {
				echo '<p style="font-size:12px; color:var(--vnspo-success); margin-top:-10px; margin-bottom:15px; margin-left:55px;">✅ Connected to VN-Nexus Edge.</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			}

			// Instant Touch
			$toggle = new Toggle(
				$this->options,
				$this->is_pro,
				array(
					'name'        => 'instant_touch',
					'label'       => 'Smart Instant Page',
					'description' => 'Preload links on hover (Instant Navigation).',
					'show_border' => false,
				)
			);
			echo $toggle->render(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped

			// Lazy Render
			$toggle = new Toggle(
				$this->options,
				$this->is_pro,
				array(
					'name'        => 'lazy_render',
					'label'       => 'Lazy Render HTML',
					'description' => 'Skip rendering off-screen elements (High Performance).',
					'show_border' => false,
				)
			);
			echo $toggle->render(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			?>
		</div>
<?php
		return \ob_get_clean();
	}
}
