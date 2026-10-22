<?php

/**
 * Smart Media Card
 *
 * Displays Smart Image CDN and Smart Font optimization settings.
 *
 * @package VNSPO\Services\Admin\Views\Cards
 * @since 1.1.0
 */

namespace VNSPO\Services\Admin\Views\Cards;

defined('ABSPATH') || exit;

use VNSPO\Services\Admin\Views\Components\BaseComponent;
use VNSPO\Services\Admin\Views\Components\Toggle;
use VNSPO\Services\Admin\Views\Components\Input;

use function checked;
use function ob_start;
use function ob_get_clean;
use function absint;

class SmartMediaCard extends BaseComponent
{


	/**
	 * Render Smart Media card
	 *
	 * @return string HTML output.
	 */
	public function render()
	{
		\ob_start();
?>
		<div class="vnspo-card">
			<h2>🖼️ Smart Media (Cloud CDN)</h2>

			<div class="vnspo-grid-2">
				<div>
					<h3>Video & Maps</h3>
					<?php
					// YouTube Lazy Load
					$youtube_lazy_active = ! empty($this->options['youtube_lazy']);
					$toggle              = new Toggle(
						$this->options,
						$this->is_pro,
						array(
							'name'        => 'youtube_lazy',
							'label'       => 'Lazy Load YouTube',
							'badge'       => $this->is_pro ? ($youtube_lazy_active ? ' <span class="vnspo-badge-pro-active">PRO ONLY</span>' : '') : ' <span class="vnspo-badge-pro" style="background:#333; color:#fff; padding:2px 6px; border-radius:4px; font-size:10px; margin-left:5px; vertical-align:middle;">🔒 PRO ONLY</span>',
							'description' => 'Replace iframes with clickable preview.',
							'disabled'    => ! $this->is_pro,
						)
					);
					echo $toggle->render(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped

					// Smart Maps (Click-to-Load)
					$maps_lazy_active = ! empty($this->options['google_maps_lazy']);
					$toggle           = new Toggle(
						$this->options,
						$this->is_pro,
						array(
							'name'        => 'google_maps_lazy',
							'label'       => 'Smart Maps (Click-to-Load)',
							'badge'       => $this->is_pro ? ($maps_lazy_active ? ' <span class="vnspo-badge-pro-active">PRO ONLY</span>' : '') : ' <span class="vnspo-badge-pro" style="background:#333; color:#fff; padding:2px 6px; border-radius:4px; font-size:10px; margin-left:5px; vertical-align:middle;">🔒 PRO ONLY</span>',
							'description' => 'Replace Maps with clickable preview (Fastest).',
							'disabled'    => ! $this->is_pro,
						)
					);
					echo $toggle->render(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
					?>
				</div>
			</div>
			<hr style="border:0; border-top:1px solid var(--vnspo-border); margin:15px 0;">

			<h3>Image Optimization</h3>

			<?php
			// Smart Image CDN
			$smart_images_active = ! empty($this->options['smart_images']);
			$desc                = 'Auto-compress & cache via Cloud.';
			if ($smart_images_active) {
				$desc .= ' <br><span style="color:var(--vnspo-success); font-weight:bold;">✓ Active: Images served via Edge.</span>';
			}

			$toggle = new Toggle(
				$this->options,
				$this->is_pro,
				array(
					'name'        => 'smart_images',
					'label'       => 'Smart Image CDN',
					'badge'       => $this->is_pro ? ($smart_images_active ? ' <span class="vnspo-badge-pro-active">PRO ONLY</span>' : '') : ' <span class="vnspo-badge-pro" style="background:#333; color:#fff; padding:2px 6px; border-radius:4px; font-size:10px; margin-left:5px; vertical-align:middle;">🔒 PRO ONLY</span>',
					'description' => $desc,
					'disabled'    => ! $this->is_pro,
				)
			);
			echo $toggle->render(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped

			// [Compliance] Opt-in Agreement for Smart Images
			if ($smart_images_active && empty($this->options['smart_images_agreement'])) {
				echo '<div class="vnspo-notice-inline is-warning" style="margin-top:10px; padding:10px; background:#fff8e5; border-left:4px solid #ffb900;">
					<label style="font-size:13px; display:flex; gap:8px; align-items:center;">
						<input type="checkbox" name="vnspo_options[smart_images_agreement]" value="1">
						<span>I agree to the <a href="https://github.com/weserv/images/blob/5.x/Privacy-Policy.md" target="_blank">Privacy Policy</a> & <a href="https://github.com/weserv/images/blob/5.x/LICENSE" target="_blank">Terms</a> of Weserv.nl Image CDN.</span>
					</label>
				</div>';
			} elseif ($smart_images_active) {
				echo '<input type="hidden" name="vnspo_options[smart_images_agreement]" value="1">';
				echo '<p style="font-size:11px; color:var(--vnspo-text-muted); margin-top:5px;">✅ Service Terms Accepted.</p>';
			}

			// Local Gravatar (FlyingPress)
			$local_gravatar_active = ! empty($this->options['local_gravatar']);
			$toggle                = new Toggle(
				$this->options,
				$this->is_pro,
				array(
					'name'        => 'local_gravatar',
					'label'       => 'Local Gravatar',
					'badge'       => $this->is_pro ? ($local_gravatar_active ? ' <span class="vnspo-badge-pro-active">PRO ONLY</span>' : '') : ' <span class="vnspo-badge-pro" style="background:#333; color:#fff; padding:2px 6px; border-radius:4px; font-size:10px; margin-left:5px; vertical-align:middle;">🔒 PRO ONLY</span>',
					'description' => 'Cache avatars locally to reduce DNS lookups.',
					'disabled'    => ! $this->is_pro,
				)
			);
			echo $toggle->render(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped

			$webp_active = ! empty($this->options['webp_converter']);
			$toggle      = new Toggle(
				$this->options,
				$this->is_pro,
				array(
					'name'        => 'webp_converter',
					'label'       => 'Auto WebP Conversion',
					'badge'       => $this->is_pro ? ($webp_active ? ' <span class="vnspo-badge-pro-active">PRO ONLY</span>' : '') : ' <span class="vnspo-badge-pro" style="background:#333; color:#fff; padding:2px 6px; border-radius:4px; font-size:10px; margin-left:5px; vertical-align:middle;">🔒 PRO ONLY</span>',
					'description' => 'Convert uploads to WebP automatically.',
					'disabled'    => ! $this->is_pro,
				)
			);
			echo $toggle->render(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped

			/**
			 * Bulk WebP Conversion Button
			 *
			 * Add this snippet after line 112 in SmartMediaCard.php
			 * (after echo $toggle->render(); for webp_converter)
			 */
			?>
			<!-- Bulk WebP Conversion Tool -->
			<?php if ($this->is_pro) : ?>
				<div class="vnspo-tool-section" style="margin-top:15px; padding:15px; border:1px solid #ddd; border-radius:8px; background:#f9f9f9;">
					<h4 style="margin:0 0 10px 0;">🚀 Bulk WebP Conversion</h4>
					<p style="margin:0 0 10px 0; color:#666; font-size:13px;">
						Convert all existing JPG/PNG images to WebP format. Reduces file sizes by ~70% and improves LCP scores significantly.
					</p>
					<button type="button" id="vnspo-bulk-webp-btn" class="button button-primary">
						🖼️ Convert All Images to WebP
					</button>
					<div id="vnspo-bulk-webp-progress" style="display:none; margin-top:10px;">
						<div style="background:#f0f0f0; border-radius:4px; height:20px; overflow:hidden;">
							<div id="vnspo-bulk-webp-bar" style="background:linear-gradient(90deg, #00a32a, #00d084); height:100%; width:0%; transition:width 0.3s;"></div>
						</div>
						<p id="vnspo-bulk-webp-status" style="margin:5px 0 0 0; font-size:12px; color:#666;"></p>
					</div>
				</div>
				<script>
					(function($) {
						$('#vnspo-bulk-webp-btn').on('click', function() {
							if (!confirm('This will convert all JPG/PNG images to WebP. Continue?')) return;

							const btn = $(this);
							const progress = $('#vnspo-bulk-webp-progress');
							const bar = $('#vnspo-bulk-webp-bar');
							const status = $('#vnspo-bulk-webp-status');

							btn.prop('disabled', true).text('\u23F3 Converting...');
							progress.show();
							bar.css('width', '0%');
							status.text('Starting conversion...');

							function processBatch(offset = 0) {
								$.ajax({
									url: ajaxurl,
									type: 'POST',
									data: {
										action: 'vnspo_bulk_webp',
										security: '<?php echo \esc_js(\wp_create_nonce('vnspo_bulk_webp_nonce')); ?>',
										offset: offset
									},
									success: function(resp) {
										if (resp.success) {
											if (resp.data.done) {
												bar.css('width', '100%');
												status.text('\u2705 ' + resp.data.message);
												btn.prop('disabled', false).text('\u2705 Conversion Complete!');
												setTimeout(function() {
													btn.text('\uD83D\uDDBC\uFE0F Convert All Images to WebP');
													progress.fadeOut();
												}, 3000);
											} else {
												const progress_pct = Math.min(95, (offset / 100) * 10);
												bar.css('width', progress_pct + '%');
												status.text(resp.data.message + ' (Processed: ' + resp.data.processed + ')');
												processBatch(resp.data.offset);
											}
										} else {
											status.text('\u274C Error: ' + (resp.data || 'Unknown error'));
											btn.prop('disabled', false).text('\uD83D\uDDBC\uFE0F Convert All Images to WebP');
										}
									},
									error: function() {
										status.text('\u274C Network error. Please try again.');
										btn.prop('disabled', false).text('\uD83D\uDDBC\uFE0F Convert All Images to WebP');
									}
								});
							}

							processBatch(0);
						});
					})(jQuery);
				</script>
			<?php endif; ?>
			<?php
			// Custom CDN URL
			$input = new Input(
				$this->options,
				$this->is_pro,
				array(
					'name'        => 'smart_images_url',
					'label'       => 'Custom CDN / Worker URL',
					'description' => 'Optional.',
					'placeholder' => 'https://images.weserv.nl/?url=',
				)
			);
			echo $input->render(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			?>
		</div>

		<div class="vnspo-card">
			<h2>🅰️ Smart Fonts (Fix CLS)</h2>

			<?php
			// Smart Fonts
			$toggle = new Toggle(
				$this->options,
				$this->is_pro,
				array(
					'name'        => 'smart_fonts',
					'label'       => 'Smart Font Fallback',
					'description' => 'Eliminate Layout Shift (CLS).',
				)
			);
			echo $toggle->render(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped

			// Local Fonts
			$toggle = new Toggle(
				$this->options,
				$this->is_pro,
				array(
					'name'        => 'smart_fonts_local',
					'label'       => 'Local Google Fonts',
					'description' => 'Host fonts locally (Speed + GDPR).',
				)
			);
			echo $toggle->render(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped

			// Font Display Swap (PRO)
			$swap_active   = ! empty($this->options['font_display_swap']);
			$swap_badge    = '';
			$swap_disabled = false;

			if ($this->is_pro) {
				$swap_badge = $swap_active ? ' <span class="vnspo-badge-pro-active">PRO ONLY</span>' : '';
			} else {
				$swap_badge    = ' <span class="vnspo-badge-pro" style="background:#333; color:#fff; padding:2px 6px; border-radius:4px; font-size:10px; margin-left:5px; vertical-align:middle;">🔒 PRO ONLY</span>';
				$swap_disabled = true;
			}

			$toggle = new Toggle(
				$this->options,
				$this->is_pro,
				array(
					'name'        => 'font_display_swap',
					'label'       => 'Font Display Swap ' . $swap_badge,
					'description' => 'Automatically add font-display:swap to all @font-face rules for faster LCP.',
					'disabled'    => $swap_disabled,
				)
			);
			echo $toggle->render(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped

			// Primary Font Name
			$input = new Input(
				$this->options,
				$this->is_pro,
				array(
					'name'        => 'smart_fonts_name',
					'label'       => 'Primary Font Name',
					'placeholder' => 'Lato',
				)
			);
			echo $input->render(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			?>
		</div>
<?php
		return \ob_get_clean();
	}
}
