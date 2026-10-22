<?php

/**
 * Integration Card
 *
 * Displays settings for Cloudflare and Generic CDN.
 *
 * @package VNSPO\Services\Admin\Views\Cards
 * @since 1.2.0
 */

namespace VNSPO\Services\Admin\Views\Cards;

use VNSPO\Services\Admin\Views\Components\BaseComponent;
use VNSPO\Services\Admin\Views\Components\Toggle;
use VNSPO\Services\Admin\Views\Components\Input;

class IntegrationCard extends BaseComponent
{


	/**
	 * Render Integration card
	 *
	 * @return string HTML output.
	 */
	public function render()
	{
		\ob_start();
?>
		<div class="vnspo-card">
			<h2>🔗 Cloud & CDN Integrations</h2>
			<p class="vnspo-description">Connect external services to accelerate delivery.</p>

			<div class="vnspo-row">
				<div class="vnspo-col">
					<h3>Cloudflare API</h3>
					<p class="vnspo-description-sm">Automatically clear Cloudflare cache when you purge plugin cache.</p>

					<?php
					$input = new Input(
						$this->options,
						$this->is_pro,
						array(
							'name'        => 'cloudflare_api_token',
							'label'       => 'API Token',
							'description' => 'Create a token with "Zone.Cache:Edit" & "Workers:Edit" permissions. <a href="https://dash.cloudflare.com/profile/api-tokens" target="_blank">Get Token Here</a>',
							'placeholder' => 'Ex: Your_Personal_Cloudflare_Token',
						)
					);
					echo $input->render(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped

					$input = new Input(
						$this->options,
						$this->is_pro,
						array(
							'name'        => 'cloudflare_zone_id',
							'label'       => 'Zone ID',
							'description' => 'Found on your Cloudflare Dashboard Overview.',
							'placeholder' => 'Ex: 023e105f4...',
						)
					);
					echo $input->render(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
					?>

					<div class="vnspo-worker-deploy" style="margin-top:15px; border-top:1px dashed #ccc; padding-top:10px;">
						<h4 style="margin:0 0 5px;">⚡ Edge Cache Worker (Pro)</h4>
						<p style="font-size:12px; color:#666;">Deploy "Cache Everything" worker. Requires connection above.</p>

						<button type="button" id="vnspo-deploy-worker" class="button button-primary">
							Cloudflare Deploy Worker
						</button>
						<span id="vnspo-worker-status" style="margin-left:10px; font-weight:bold;"></span>
					</div>

					<?php
					// Cloudflare Worker Button & UI
					$nonce = \wp_create_nonce('vnspo_deploy_worker_nonce');
					?>
					<script>
						jQuery(document).ready(function($) {
							$('#vnspo-deploy-worker').on('click', function() {
								const btn = $(this);
								const status = $('#vnspo-worker-status');

								if (!confirm('This will deploy/overwrite a Worker on your Cloudflare account to cache HTML. Ensure your Token has "Account:Workers:Edit" and "Zone:Workers:Edit" permissions. Continue?')) return;

								btn.prop('disabled', true).text('🚀 Deploying...');
								status.text('⏳ Connecting...');

								$.post(ajaxurl, {
									action: 'vnspo_deploy_worker',
									security: '<?php echo \esc_js($nonce); ?>'
								}, function(response) {
									if (response.success) {
										status.css('color', 'green').text('✅ ' + response.data);
										alert('Success! Please verify by visiting your site in Incognito mode.');
									} else {
										status.css('color', 'red').text('❌ Failed');
										alert('Error: ' + response.data);
									}
								});
							});
						});
					</script>
				</div>
				<div class='vnspo-col'>
					<h3>Generic CDN</h3>
					<p class='vnspo-description-sm'>Rewrite static assets (CSS/JS) to a pull-zone CDN.</p>

					<?php
					$toggle = new Toggle(
						$this->options,
						$this->is_pro,
						array(
							'name'        => 'generic_cdn_enabled',
							'label'       => 'Enable Generic CDN',
							'description' => 'Serve assets from a custom hostname.',
						)
					);
					echo $toggle->render(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped

					$input = new Input(
						$this->options,
						$this->is_pro,
						array(
							'name'        => 'generic_cdn_hostname',
							'label'       => 'CDN Hostname',
							'description' => 'Enter your CDN URL (e.g., https://cdn.mysite.com).',
							'placeholder' => 'https://cdn.mysite.com',
							'dependency'  => 'generic_cdn_enabled', // UI dependency logic if supported
						)
					);
					echo $input->render(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
					?>
				</div>
			</div>
		</div>
<?php
		return \ob_get_clean();
	}
}
