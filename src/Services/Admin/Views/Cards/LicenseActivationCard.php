<?php

namespace VNSPO\Services\Admin\Views\Cards;

defined('ABSPATH') || exit;

/**
 * License Activation Card
 *
 * Admin UI for PRO license activation/deactivation
 *
 * @package VNSPO\Services\Admin\Views\Cards
 * @since 1.2.0
 */
class LicenseActivationCard
{


	/**
	 * License validator instance
	 *
	 * @var \VNSPO\Services\PRO\LicenseValidator
	 */
	private $validator;

	/**
	 * Constructor
	 */
	public function __construct()
	{
		$this->validator = new \VNSPO\Services\PRO\LicenseValidator();
	}

	/**
	 * Render the card
	 */
	public function render()
	{
		$license_info = $this->validator->get_license_info();
		$is_active    = $license_info['is_active'];
		$status       = $license_info['status'];

?>
		<div class="vnspo-card">
			<div class="vnspo-card-header">
				<h2>🔑 License Activation</h2>
			</div>

			<div class="vnspo-card-body">
				<?php if ($is_active) : ?>
					<?php $this->render_active_license($license_info); ?>
				<?php else : ?>
					<?php $this->render_activation_form($status); ?>
				<?php endif; ?>
			</div>
		</div>

		<style>
			.vnspo-license-status {
				padding: 15px;
				border-radius: 5px;
				margin: 15px 0;
			}

			.vnspo-license-status.active {
				background: #edfaef;
				border-left: 4px solid #00a32a;
			}

			.vnspo-license-status.inactive {
				background: #fcf3f0;
				border-left: 4px solid #d63638;
			}

			.vnspo-license-status.grace {
				background: #fcf9e8;
				border-left: 4px solid #dba617;
			}

			.vnspo-license-info {
				display: grid;
				gap: 10px;
				margin: 15px 0;
			}

			.vnspo-license-info dt {
				font-weight: 600;
				color: #2c3338;
			}

			.vnspo-license-info dd {
				margin: 0 0 10px 0;
				color: #50575e;
			}

			.vnspo-license-input {
				width: 100%;
				max-width: 400px;
				font-family: monospace;
				font-size: 14px;
				padding: 8px 12px;
			}

			.vnspo-btn-group {
				display: flex;
				gap: 10px;
				margin-top: 15px;
			}
		</style>

		<script>
			jQuery(document).ready(function($) {
				// Activate license
				$('#vnspo-activate-license').on('click', function(e) {
					e.preventDefault();

					const btn = $(this);
					const key = $('#vnspo_license_key').val();

					if (!key) {
						alert('Please enter a license key');
						return;
					}

					btn.prop('disabled', true).text('⏳ Activating...');

					$.post(ajaxurl, {
						action: 'vnspo_activate_license',
						license_key: key,
						nonce: '<?php echo \esc_js(\wp_create_nonce('vnspo_license')); ?>'
					}, function(response) {
						btn.prop('disabled', false).text('Activate License');

						if (response.success) {
							alert('✅ ' + response.data.message);
							location.reload();
						} else {
							alert('❌ ' + (response.data.message || 'Activation failed'));
						}
					});
				});

				// Deactivate license
				$('#vnspo-deactivate-license').on('click', function(e) {
					e.preventDefault();

					if (!confirm('Deactivate license on this domain?')) {
						return;
					}

					const btn = $(this);
					btn.prop('disabled', true).text('⏳ Deactivating...');

					$.post(ajaxurl, {
						action: 'vnspo_deactivate_license',
						nonce: '<?php echo \esc_js(\wp_create_nonce('vnspo_license')); ?>'
					}, function(response) {
						btn.prop('disabled', false).text('Deactivate');

						if (response.success) {
							alert('✅ License deactivated');
							location.reload();
						} else {
							alert('❌ Failed to deactivate');
						}
					});
				});

				// Re-validate license
				$('#vnspo-revalidate-license').on('click', function(e) {
					e.preventDefault();

					const btn = $(this);
					btn.prop('disabled', true).text('⏳ Validating...');

					$.post(ajaxurl, {
						action: 'vnspo_revalidate_license',
						nonce: '<?php echo \esc_js(\wp_create_nonce('vnspo_license')); ?>'
					}, function(response) {
						btn.prop('disabled', false).text('Re-validate');

						if (response.success) {
							alert('✅ License validated successfully');
							location.reload();
						} else {
							alert('❌ Validation failed');
						}
					});
				});
			});
		</script>
	<?php
	}

	/**
	 * Render active license status
	 *
	 * @param array $info License info
	 */
	private function render_active_license($info)
	{
		$status_class = $info['status'] === 'grace_expired' ? 'grace' : 'active';
		$tier_display = strtoupper($info['tier'] ?? 'PRO');

	?>
		<div class="vnspo-license-status <?php echo esc_attr($status_class); ?>">
			<h3 style="margin-top:0;">
				<?php if ($status_class === 'active') : ?>
					✅ License Active (<?php echo esc_html($tier_display); ?>)
				<?php else : ?>
					⚠️ Grace Period Active
				<?php endif; ?>
			</h3>

			<dl class="vnspo-license-info">
				<dt>Domain:</dt>
				<dd><code><?php echo esc_html($info['domain']); ?></code></dd>

				<?php if (! empty($info['expires_at'])) : ?>
					<dt>Expires:</dt>
					<dd><?php echo esc_html($info['expires_at']); ?></dd>
				<?php endif; ?>

				<dt>Tier:</dt>
				<dd><?php echo esc_html($tier_display); ?></dd>
			</dl>

			<?php if ($status_class === 'grace') : ?>
				<p style="color: #d63638;">
					<strong>⚠️ Warning:</strong> Unable to connect to license server.
					Please check again or your PRO features will be disabled.
				</p>
			<?php endif; ?>
		</div>

		<div class="vnspo-btn-group">
			<button type="button" id="vnspo-revalidate-license" class="button">
				🔄 Re-validate
			</button>
			<button type="button" id="vnspo-deactivate-license" class="button">
				🔓 Deactivate
			</button>
		</div>
	<?php
	}

	/**
	 * Render activation form
	 *
	 * @param string $status Current license status
	 */
	private function render_activation_form($status)
	{
		$message = '';

		switch ($status) {
			case 'domain_mismatch':
				$message = '❌ This license is registered to a different domain. Please deactivate it there first.';
				break;
			case 'expired':
				$message = '⏰ Your license has expired. Please renew to continue using PRO features.';
				break;
			case 'invalid':
				$message = '❌ Invalid license key. Please check and try again.';
				break;
			case 'nulled':
				$message = '🚫 Nulled version detected. PRO features disabled.';
				break;
		}

	?>
		<div class="vnspo-license-status inactive">
			<h3 style="margin-top:0;">🔒 PRO Features Locked</h3>
			<p>Enter your license key to unlock PRO features:</p>

			<?php if ($message) : ?>
				<p style="color: #d63638;"><strong><?php echo esc_html($message); ?></strong></p>
			<?php endif; ?>

			<label for="vnspo_license_key" style="display:block; margin-bottom:5px; font-weight:600;">
				License Key:
			</label>
			<input
				type="text"
				id="vnspo_license_key"
				class="vnspo-license-input"
				placeholder="VNSPRO-XXXX-XXXX-XXXX"
				autocomplete="off">

			<div class="vnspo-btn-group">
				<button type="button" id="vnspo-activate-license" class="button button-primary">
					⚡ Activate License
				</button>
				<a href="https://vnnexus.com/pricing" target="_blank" class="button">
					🛒 Purchase License
				</a>
			</div>
		</div>

		<div style="margin-top: 20px; padding: 15px; background: #f0f0f1; border-radius: 5px;">
			<h4 style="margin-top:0;">💎 PRO Features:</h4>
			<ul style="list-style: none; padding: 0;">
				<li>✅ Auto-optimize resources</li>
				<li>✅ Critical CSS generation</li>
				<li>✅ LCP auto-detection</li>
				<li>✅ Background scheduler</li>
				<li>✅ Per-page optimization</li>
				<li>✅ Smart JS whitelist</li>
			</ul>
		</div>
	<?php
	}
	/**
	 * Render trial active status
	 *
	 * @param array $info License info
	 */
	private function render_trial_active($info)
	{
		$remaining  = $this->validator->get_trial_remaining_days();
		$expires_at = gmdate('Y-m-d', get_option('vnspo_trial_expires'));
	?>
		<div class="vnspo-license-status grace">
			<h3 style="margin-top:0;">⏳ Trial Active (<?php echo intval($remaining); ?> days left)</h3>

			<dl class="vnspo-license-info">
				<dt>Expires:</dt>
				<dd><?php echo esc_html($expires_at); ?></dd>

				<dt>Status:</dt>
				<dd>Fully Functional (Evaluation)</dd>
			</dl>

			<p style="font-size:0.9em;">
				Enjoying the speed? <a href="https://vnnexus.com/pricing" target="_blank">Upgrade to PRO</a> to keep it forever.
			</p>
		</div>

		<div class="vnspo-btn-group">
			<button type="button" id="vnspo-deactivate-license" class="button">
				🔓 Deactivate Trial
			</button>
			<a href="https://vnnexus.com/pricing" target="_blank" class="button button-primary">
				💎 Buy PRO License
			</a>
		</div>
<?php
	}
}
