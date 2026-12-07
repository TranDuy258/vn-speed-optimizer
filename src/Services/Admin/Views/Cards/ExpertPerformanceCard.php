<?php

/**
 * Expert Performance Card (Tier 3)
 *
 * Displays advanced "Flying Press" style optimizations.
 *
 * @package VNSPO\Services\Admin\Views\Cards
 * @since 1.2.0
 */

namespace VNSPO\Services\Admin\Views\Cards;

use VNSPO\Services\Admin\Views\Components\BaseComponent;
use VNSPO\Services\Admin\Views\Components\Toggle;
use VNSPO\Services\Admin\Views\Components\Textarea;

class ExpertPerformanceCard extends BaseComponent
{


	/**
	 * Render Expert Performance card
	 *
	 * @return string HTML output.
	 */
	public function render()
	{
		\ob_start();
?>
		<div class="vnspo-card" style="border-left: 4px solid #8e44ad;">
			<h2 style="color:#8e44ad;">🚀 Turbo Performance</h2>
			<p class="description">Advanced optimizations including Interaction Delay and Native Lazy Render.</p>

			<?php
			// Native Lazy Render
			$lazy_render_active = ! empty($this->options['enable_lazy_render']);
			$toggle             = new Toggle(
				$this->options,
				$this->is_pro,
				array(
					'name'        => 'enable_lazy_render',
					'label'       => 'Native Lazy Render (CSS)',
					'description' => 'Uses content-visibility to skip rendering off-screen elements. Great for TBT.',
					'disabled'    => false,
				)
			);
			echo $toggle->render(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped

			// Lazy Render Selectors
			$textarea = new Textarea(
				$this->options,
				$this->is_pro,
				array(
					'name'        => 'lazy_render_selectors',
					'label'       => 'Lazy Render Selectors',
					'description' => 'CSS selectors to skip rendering (e.g. #footer, .sidebar). One per line.',
					'placeholder' => "#comments\n#footer\n.sidebar",
					'rows'        => 3,
					'monospace'   => true,
					'disabled'    => false,
				)
			);
			echo '<div class="vnspo-indent">' . $textarea->render() . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped

			// Interaction Delay
			$interaction_delay_active = ! empty($this->options['enable_interaction_delay']);
			$toggle                   = new Toggle(
				$this->options,
				$this->is_pro,
				array(
					'name'        => 'enable_interaction_delay',
					'label'       => 'Interaction Delay (Crucial for TBT)',
					'description' => 'Delays non-essential scripts until user interaction (Click, Scroll).',
					'disabled'    => false,
				)
			);
			echo $toggle->render(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped

			// Delay Handles
			$textarea = new Textarea(
				$this->options,
				$this->is_pro,
				array(
					'name'        => 'delay_js_handles',
					'label'       => 'Delay JS Keywords',
					'description' => 'Scripts containing these keywords will be delayed. One per line.',
					'placeholder' => "fbq\ngt\ngoogle_tag_manager",
					'rows'        => 3,
					'monospace'   => true,
					'disabled'    => false,
				)
			);
			echo '<div class="vnspo-indent">' . $textarea->render() . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped

			// Local Analytics
			$local_analytics_active = ! empty($this->options['enable_local_analytics']);
			$toggle                 = new Toggle(
				$this->options,
				$this->is_pro,
				array(
					'name'        => 'enable_local_analytics',
					'label'       => 'Self-Host Analytics',
					'description' => 'Localize Google Analytics/FB Pixel to leverage browser cache.',
					'disabled'    => false,
				)
			);
			echo $toggle->render(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			// Instant Touch (Hover Preload)
			$instant_touch_active = ! empty($this->options['instant_touch']);
			$toggle               = new Toggle(
				$this->options,
				$this->is_pro,
				array(
					'name'        => 'instant_touch',
					'label'       => 'Instant Touch (Zero Latency)',
					'description' => 'Preload pages on hover/touch. Makes navigation feel instant.',
					'disabled'    => false, // Free feature for now (or PRO if desired)
				)
			);
			echo $toggle->render(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			?>
		</div>
<?php
		return \ob_get_clean();
	}
}
