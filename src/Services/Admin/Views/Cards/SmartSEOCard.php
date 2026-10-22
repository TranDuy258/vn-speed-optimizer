<?php

/**
 * Smart SEO & Accessibility Card
 *
 * Displays SEO and A11y fixes + Webmaster Verification.
 *
 * @package VNSPO\Services\Admin\Views\Cards
 * @since 1.1.0
 */

namespace VNSPO\Services\Admin\Views\Cards;

use VNSPO\Services\Admin\Views\Components\BaseComponent;
use VNSPO\Services\Admin\Views\Components\Toggle;
use VNSPO\Services\Admin\Views\Components\Input;
use VNSPO\Services\Admin\Views\Components\Badge;

class SmartSEOCard extends BaseComponent
{


	/**
	 * Render Smart SEO card
	 *
	 * @return string HTML output.
	 */
	public function render()
	{
		\ob_start();
?>
		<div class="vnspo-card">
			<h2>♿ Smart SEO & Accessibility</h2>

			<?php
			// Auto Meta Description
			$auto_meta_badge = '';
			// Add AUTO badge if enabled
			if ($this->is_pro) {
				if (isset($this->options['auto_meta_desc']) && $this->options['auto_meta_desc']) {
					$auto_meta_badge = ' <span class="vnspo-badge-pro-active">PRO ONLY</span>';
				}
			} else {
				$auto_meta_badge = ' <span class="vnspo-badge-pro" style="background:#333; color:#fff; padding:2px 6px; border-radius:4px; font-size:10px; margin-left:5px; vertical-align:middle;">🔒 PRO ONLY</span>';
			}

			$toggle = new Toggle(
				$this->options,
				$this->is_pro,
				array(
					'name'        => 'auto_meta_desc',
					'label'       => 'Auto Meta Description',
					'badge'       => $auto_meta_badge,
					'badge'       => $auto_meta_badge,
					'description' => 'Fix "Missing Meta" error.',
					'disabled'    => ! $this->is_pro,
				)
			);
			echo $toggle->render(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped

			// Fix Image Ratios
			$toggle = new Toggle(
				$this->options,
				$this->is_pro,
				array(
					'name'        => 'fix_img_dimensions',
					'label'       => 'Fix Image Ratios',
					'badge'       => $this->is_pro ? (! empty($this->options['fix_img_dimensions']) ? ' <span class="vnspo-badge-pro-active">PRO ONLY</span>' : '') : ' <span class="vnspo-badge-pro" style="background:#333; color:#fff; padding:2px 6px; border-radius:4px; font-size:10px; margin-left:5px; vertical-align:middle;">🔒 PRO ONLY</span>',
					'description' => 'Prevent layout shifts (Flatsome).',
					'disabled'    => ! $this->is_pro,
				)
			);
			echo $toggle->render(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped

			// Fix Touch Targets
			$toggle = new Toggle(
				$this->options,
				$this->is_pro,
				array(
					'name'        => 'fix_touch_targets',
					'label'       => 'Mobile Touch Targets',
					'badge'       => $this->is_pro ? (! empty($this->options['fix_touch_targets']) ? ' <span class="vnspo-badge-pro-active">PRO ONLY</span>' : '') : ' <span class="vnspo-badge-pro" style="background:#333; color:#fff; padding:2px 6px; border-radius:4px; font-size:10px; margin-left:5px; vertical-align:middle;">🔒 PRO ONLY</span>',
					'description' => 'Expand small links for mobile.',
					'disabled'    => ! $this->is_pro,
				)
			);
			echo $toggle->render(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped

			// Fix Empty Links
			$toggle = new Toggle(
				$this->options,
				$this->is_pro,
				array(
					'name'        => 'fix_empty_links',
					'label'       => 'Fix Empty Links',
					'badge'       => $this->is_pro ? (! empty($this->options['fix_empty_links']) ? ' <span class="vnspo-badge-pro-active">PRO ONLY</span>' : '') : ' <span class="vnspo-badge-pro" style="background:#333; color:#fff; padding:2px 6px; border-radius:4px; font-size:10px; margin-left:5px; vertical-align:middle;">🔒 PRO ONLY</span>',
					'description' => 'Add aria-label to icons.',
					'show_border' => false,
					'disabled'    => ! $this->is_pro,
				)
			);
			echo $toggle->render(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			?>

			<!-- Webmaster Verification -->
			<div class="vnspo-toggle-wrapper" style="display:block; border:none; border-top: 1px solid var(--vnspo-border); margin-top:15px; padding-top:15px;">
				<div class="vnspo-toggle-label">Site Verification</div>
				<span class="vnspo-toggle-desc">Get your site on Google & Bing (Search Console).</span>
				<div style="margin-top: 10px; display:flex; gap:10px; flex-direction:column;">
					<input type="text" name="vnspo_options[google_verify]" aria-label="Google Verification ID" style="width:100%; border:1px solid var(--vnspo-border); border-radius:6px; padding:8px; background:var(--vnspo-bg-input); color:var(--vnspo-text-main);" placeholder="Google Verification ID (e.g. HTML Tag content)" value="<?php echo isset($this->options['google_verify']) ? \esc_attr($this->options['google_verify']) : ''; ?>">
					<input type="text" name="vnspo_options[bing_verify]" aria-label="Bing Verification ID" style="width:100%; border:1px solid var(--vnspo-border); border-radius:6px; padding:8px; background:var(--vnspo-bg-input); color:var(--vnspo-text-main);" placeholder="Bing Verification ID" value="<?php echo isset($this->options['bing_verify']) ? \esc_attr($this->options['bing_verify']) : ''; ?>">
				</div>
			</div>
		</div>
<?php
		return \ob_get_clean();
	}
}
