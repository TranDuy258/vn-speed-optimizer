<?php

namespace VNSPO\Services\Admin\Views\Cards;

defined('ABSPATH') || exit;

use VNSPO\Services\Admin\Views\Components\BaseComponent;

class MediaToolsCard extends BaseComponent
{

	private $optimizer;

	public function __construct($optimizer)
	{
		parent::__construct(array(), false);
		$this->optimizer = $optimizer;
	}

	public function render()
	{
		ob_start();

		// Check if a scan was requested
		$scan_result = null;
		if (isset($_POST['vnspo_scan_images']) && check_admin_referer('vnspo_scan_action', 'vnspo_scan_nonce')) {
			$scan_result = $this->optimizer->scan_library();
		}

		// Check if Batch Optimization was requested (AJAX would be better, but simple POST for MVP)
		// Actually, for batch, we need JS. Let's provide a simple JS button.
?>
		<div class="vnspo-card">
			<div class="vnspo-card-header" style="display:flex; justify-content:space-between; align-items:center;">
				<h3>🖼️ Image Tools (Media Scrubber)</h3>
				<?php
				// Hosting Profiler Badge
				$autopilot = new \VNSPO\Services\AutoPilotService();
				$tier      = $autopilot->getHostingTier();
				$is_turbo  = $autopilot->isTurboMode();
				?>
				<div class="vnspo-hosting-badge" style="display:flex; align-items:center; gap:10px;">
					<span class="vnspo-badge" style="background:<?php echo esc_attr($tier['color']); ?>; color:#fff; padding:4px 8px; border-radius:4px; font-size:11px; font-weight:bold;">
						<?php echo esc_html($tier['label']); ?>
					</span>
					<?php if ($is_turbo) : ?>
						<span class="vnspo-badge-turbo" style="background:#f59e0b; color:#fff; padding:4px 8px; border-radius:4px; font-size:11px; font-weight:bold; animation: pulse 2s infinite;">
							⚡ TURBO MODE
						</span>
						<style>
							@keyframes pulse {
								0% {
									opacity: 1;
								}

								50% {
									opacity: 0.8;
								}

								100% {
									opacity: 1;
								}
							}
						</style>
					<?php endif; ?>
					<button type="button" id="vnspo-rescan-hardware" class="button button-small" title="Re-scan hardware capabilities">🔄</button>
				</div>
			</div>
			<div class="vnspo-card-body">
				<?php
				// PRO GATING: Real-Time Usage Tracker is PRO-only feature
				$is_pro = \VNSPO\Services\LicenseManager::is_pro();
				?>

				<!-- ... PRO CHECK CODE ... -->

				<?php if ($is_pro) : ?>
					<!-- PRO VERSION: Show Real-Time Usage Tracker -->
					<div style="background:#f0f6fc; border:1px solid #cce5ff; padding:15px; border-radius:8px; margin-bottom:15px;">
						<h4 style="margin-top:0;">📡 Real-Time Usage Tracker</h4>
						<?php
						// Calculate Stats
						global $wpdb;
						$tracked_count = $wpdb->get_var("SELECT COUNT(*) FROM $wpdb->postmeta WHERE meta_key = '_vnspo_max_observed_width'");
						$has_data      = $tracked_count > 0;
						?>
						<p>
							<strong>Status:</strong> <?php echo $has_data ? \wp_kses_post('<span style="color:green">Active & Collecting Data</span>') : \wp_kses_post('<span style="color:orange">Waiting for Data... (Browse your site to collect)</span>'); ?> <br>
							<strong>Tracked Images:</strong> <?php echo intval($tracked_count); ?> items.
						</p>
						<p class="description">The system monitors your actual image usage to provide "Exact Fit" optimization.</p>
					</div>
				<?php else : ?>
					<!-- FREE VERSION: Show PRO Upsell -->
					<div class="vnspo-pro-feature" style="background:#fff3cd; border:1px solid #ffc107; padding:15px; border-radius:8px; margin-bottom:15px;">
						<h4 style="margin-top:0;">
							📡 Real-Time Usage Tracker
							<span class="vnspo-badge-pro" style="background:#333; color:#fff; padding:2px 6px; border-radius:4px; font-size:10px; margin-left:5px; vertical-align:middle;">🔒 PRO ONLY</span>
						</h4>
						<p>Track image usage in real-time to optimize with "Exact Fit" precision!</p>
						<p style="font-size:0.9em; opacity:0.8; margin-top:10px;">Upgrade to PRO to unlock real-time image tracking and optimization.</p>
					</div>
				<?php endif; ?>

				<p>To optimize images, first <strong>Scan</strong> your library to load candidates.</p>

				<?php
				// Check if we have a cached scan result in a transient (optional, but for now we rely on AJAX)
				$last_scan    = get_transient('vnspo_last_scan_result');
				$candidates   = $last_scan ? $last_scan['candidates'] : array();
				$total_images = $last_scan ? $last_scan['total_images'] : 0;
				?>

				<div style="display:flex; gap:10px; align-items:center;">
					<button type="button" id="vnspo-scan-images-btn" class="button button-large button-secondary">
						🔍 Scan Library (Load Images)
					</button>
					<span id="vnspo-scan-status" style="margin-left:10px; font-weight:bold; display:none;"></span>
				</div>

				<!-- phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Ternary with hardcoded display CSS -->
				<div id="vnspo-scan-results-area" style="margin-top: 15px; padding:10px; display:<?php echo $total_images ? 'block' : 'none'; ?>;">
					<p><strong>Scan Result:</strong> Loaded <strong id="vnspo-scan-count"><?php echo intval($total_images); ?></strong> images.</p>

					<div id="vnspo-fix-ui" style="margin-top:15px; background:#fff; padding:15px; border:1px solid #ddd; border-left:4px solid #2271b1; display:<?php echo ! empty($candidates) ? 'block' : 'none'; ?>;">
						<h4 style="margin:0 0 10px 0;">🚀 Bulk Optimizer</h4>
						<p>Ready to process. The system will apply <strong>Smart Scale (Exact Fit)</strong> where data exists, and Global Max Width otherwise.</p>

						<?php if ($is_turbo) : ?>
							<p style="color:#d97706; font-size:12px;">⚡ <strong>Turbo Mode Active:</strong> Processing 5 images concurrently.</p>
						<?php endif; ?>

						<button type="button" id="vnspo-btn-fix-all" class="button button-primary button-hero">
							✨ Fix All Images Now
						</button>

						<div id="vnspo-progress-wrap" style="display:none; margin-top:15px;">
							<div style="background:#f0f0f1; border-radius:20px; overflow:hidden; height:24px; box-shadow:inset 0 1px 3px rgba(0,0,0,0.1);">
								<div id="vnspo-progress-bar" style="width:0%; height:100%; background:var(--vnspo-primary, #2271b1); transition:width 0.2s; background-image: linear-gradient(45deg,rgba(255,255,255,.15) 25%,transparent 25%,transparent 50%,rgba(255,255,255,.15) 50%,rgba(255,255,255,.15) 75%,transparent 75%,transparent); background-size: 40px 40px;"></div>
							</div>
							<p class="description" id="vnspo-progress-text" style="font-size:13px; margin-top:5px; text-align:center;">Initializing...</p>
						</div>
					</div>
					<script>
						jQuery(document).ready(function($) {
							var candidates = <?php echo json_encode($candidates); ?>;
							var total = candidates.length;
							var processed = 0;
							// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Integer in JavaScript
							var concurrency = <?php echo $is_turbo ? 5 : 1; ?>;
							var active_workers = 0;

							// Handle Scan Library Button (AJAX)
							$('#vnspo-scan-images-btn').on('click', function() {
								var btn = $(this);
								var status = $('#vnspo-scan-status');

								btn.addClass('updating').prop('disabled', true).text('⏳ Scanning...');
								status.show().text('Querying database...');

								$.post(ajaxurl, {
									action: 'vnspo_scan_library',
									nonce: '<?php echo \esc_js(\wp_create_nonce('vnspo_scan_action')); ?>'
								}, function(res) {
									btn.removeClass('updating').prop('disabled', false).text('🔍 Scan Library (Load Images)');

									if (res.success) {
										var data = res.data;
										candidates = data.candidates;
										total = data.total_images;

										$('#vnspo-scan-count').text(total);
										$('#vnspo-scan-results-area').show();

										if (candidates.length > 0) {
											$('#vnspo-fix-ui').show();
											status.css('color', 'green').text('✅ Found ' + total + ' images.');
										} else {
											$('#vnspo-fix-ui').hide();
											status.css('color', 'orange').text('⚠️ No images found locally.');
										}
									} else {
										status.css('color', 'red').text('❌ Error: ' + (res.data.message || 'Unknown'));
										alert('Scan failed: ' + (res.data.message || 'Unknown error'));
									}
								}).fail(function() {
									btn.removeClass('updating').prop('disabled', false).text('🔍 Scan Library (Load Images)');
									status.css('color', 'red').text('❌ Network Error');
									alert('Scan failed due to network error.');
								});
							});

							// Handle Hardware Re-scan
							$('#vnspo-rescan-hardware').on('click', function() {
								var btn = $(this);
								btn.addClass('updating').prop('disabled', true);

								$.post(ajaxurl, {
									action: 'vnspo_rescan_hardware',
									nonce: '<?php echo \esc_js(\wp_create_nonce('vnspo_config')); ?>'
								}, function(res) {
									if (res.success) {
										alert('\u2705 Hardware scanned! Tier: ' + res.data.tier.toUpperCase() + '\nReloading page...');
										location.reload();
									} else {
										alert('\u274C Scan failed.');
										btn.removeClass('updating').prop('disabled', false);
									}
								});
							});

							$('#vnspo-btn-fix-all').on('click', function() {
								if (!confirm('Start processing ' + total + ' images? ' + (concurrency > 1 ? '⚡ Turbo Mode: 5x Speed' : ''))) return;

								$(this).prop('disabled', true).hide();
								$('#vnspo-progress-wrap').show();

								// Spawn workers
								for (var i = 0; i < concurrency; i++) {
									processNext(i);
								}
							});

							function processNext(workerId) {
								if (candidates.length === 0) {
									if (active_workers <= 0) { // Only finish if all workers done
										$('#vnspo-progress-text').text('\u2705 All Done! ' + processed + ' images optimized.');
										$('#vnspo-progress-bar').css('background', '#46b450');
										alert('Optimization Complete!');
									}
									return;
								}

								var id = candidates.shift(); // Thread-safe in JS event loop
								if (!id) return;

								active_workers++;

								var pct = Math.round((processed / total) * 100);
								$('#vnspo-progress-bar').css('width', pct + '%');
								$('#vnspo-progress-text').text('Optimizing ID: ' + id + ' (' + processed + '/' + total + ') ' + (concurrency > 1 ? '⚡ Turbo Active' : ''));

								$.post(ajaxurl, {
									action: 'vnspo_optimize_image',
									id: id,
									nonce: '<?php echo \esc_js(\wp_create_nonce('vnspo_optimize_action')); ?>'
								}).always(function(res) {
									processed++;
									active_workers--;
									processNext(workerId); // Loop
								});
							}
						});
					</script>
				</div>


				<hr style="margin: 20px 0; border: none; border-bottom: 1px solid #eee;">


				<div style="margin-top:10px; padding:10px; background:#f9f9f9; border:1px solid #ddd; border-radius:5px;">
					<label><strong>Max Width (px):</strong></label>
					<?php
					$opts      = \get_option('vnspo_options', array());
					$max_width = isset($opts['upload_max_width']) ? intval($opts['upload_max_width']) : 2560;
					$is_active = isset($opts['enable_auto_resize']) ? $opts['enable_auto_resize'] : true;
					?>
					<input type="number" id="vnspo-max-width" name="vnspo_options[upload_max_width]" value="<?php echo esc_attr($max_width); ?>" style="width:100px; margin-left:10px;">
					<button type="button" id="vnspo-save-width" class="button button-small">💾 Save</button>

					<p class="description" style="margin-top:5px;">
						New uploads resized to <strong id="vnspo-width-display"><?php echo esc_html($max_width); ?>px</strong>.
						Status: <?php echo $is_active ? \wp_kses_post('<span style="color:green">Active</span>') : \wp_kses_post('<span style="color:red">Inactive</span>'); ?>
					</p>
				</div>

				<script>
					jQuery(document).ready(function($) {
						$('#vnspo-save-width').on('click', function() {
							var width = $('#vnspo-max-width').val();
							var btn = $(this);
							btn.text('Saving...').prop('disabled', true);

							$.post(ajaxurl, {
								action: 'vnspo_update_max_width',
								width: width,
								nonce: '<?php echo \esc_js(\wp_create_nonce('vnspo_config')); ?>'
							}, function(res) {
								btn.text('💾 Save').prop('disabled', false);
								if (res.success) {
									$('#vnspo-width-display').text(width + 'px');
									alert('\u2705 Settings Saved!');
								} else {
									alert('\u274C Error: ' + (res.data.message || 'Unknown'));
								}
							});
						});
					});
				</script>
			</div>
		</div>
<?php
		return ob_get_clean();
	}
}
