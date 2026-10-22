<?php

namespace VNSPO\Services\PRO;

defined('ABSPATH') || exit;

/**
 * Page Optimization Meta Box
 *
 * Per-page optimization controls in post edit screen
 *
 * @package VNSPO\Services\PRO
 * @since 1.2.0
 */
class PageOptimizationMeta
{


	/**
	 * Boot the service
	 */
	public function boot()
	{
		add_action('add_meta_boxes', array($this, 'add_meta_box'));
		add_action('save_post', array($this, 'save_meta'), 10, 2);
	}

	/**
	 * Add meta box to post/page edit screen
	 */
	public function add_meta_box()
	{
		$post_types = array('post', 'page');

		foreach ($post_types as $post_type) {
			add_meta_box(
				'vnspo_page_optimization',
				'⚡ VN-Speed Optimization',
				array($this, 'render_meta_box'),
				$post_type,
				'side',
				'default'
			);
		}
	}

	/**
	 * Render meta box content
	 *
	 * @param WP_Post $post Post object
	 */
	public function render_meta_box($post)
	{
		// PRO Lock Check
		$validator = new \VNSPO\Services\PRO\LicenseValidator();
		if (! $validator->is_pro_active()) {
?>
			<div class="vnspo-meta-box vnspo-locked">
				<style>
					.vnspo-locked {
						text-align: center;
						padding: 20px;
						background: #f9f9f9;
					}

					.vnspo-lock-icon {
						font-size: 24px;
						margin-bottom: 10px;
					}
				</style>
				<div class="vnspo-lock-icon">🔒</div>
				<p><strong>PRO Feature</strong></p>
				<p>This optimization panel is locked.</p>
				<a href="<?php echo esc_url(admin_url('admin.php?page=vn-speed-optimizer#license')); ?>" class="button button-primary">Activate License</a>
			</div>
		<?php
			return;
		}

		// Nonce for security
		wp_nonce_field('vnspo_meta_box', 'vnspo_meta_nonce');

		// Get current values
		$lcp_url           = get_post_meta($post->ID, '_vnspo_lcp_url', true);
		$critical_css      = get_post_meta($post->ID, '_vnspo_critical_css', true);
		$critical_css_size = get_post_meta($post->ID, '_vnspo_critical_css_size', true);
		$critical_css_time = get_post_meta($post->ID, '_vnspo_critical_css_generated', true);
		$exclude_cache     = get_post_meta($post->ID, '_vnspo_exclude_cache', true);
		$disable_js_delay  = get_post_meta($post->ID, '_vnspo_disable_js_delay', true);

		?>
		<div class="vnspo-meta-box">
			<style>
				.vnspo-meta-box {
					font-size: 13px;
				}

				.vnspo-meta-box label {
					display: block;
					margin: 10px 0 5px;
					font-weight: 600;
				}

				.vnspo-meta-box input[type="text"] {
					width: 100%;
				}

				.vnspo-meta-box textarea {
					width: 100%;
					height: 60px;
					font-family: monospace;
					font-size: 11px;
				}

				.vnspo-meta-box .vnspo-status {
					padding: 8px;
					background: #f0f0f1;
					border-left: 3px solid #2271b1;
					margin: 10px 0;
				}

				.vnspo-meta-box .vnspo-status.success {
					border-color: #00a32a;
					background: #edfaef;
				}

				.vnspo-meta-box button {
					margin-top: 5px;
				}
			</style>

			<!-- LCP Preload URL -->
			<label for="vnspo_lcp_url">LCP Image URL (Override)</label>
			<input
				type="text"
				id="vnspo_lcp_url"
				name="vnspo_lcp_url"
				value="<?php echo esc_attr($lcp_url); ?>"
				placeholder="https://site.com/image.jpg">
			<p class="description">Override global LCP preload for this page only.</p>

			<!-- Critical CSS Status -->
			<label>Critical CSS</label>
			<?php if (! empty($critical_css)) : ?>
				<div class="vnspo-status success">
					<strong>✅ Generated</strong><br>
					Size: <?php echo esc_html(round($critical_css_size / 1024, 2)); ?> KB<br>
					<?php if ($critical_css_time) : ?>
						Generated: <?php echo esc_html(human_time_diff($critical_css_time, time())); ?> ago
					<?php endif; ?>
				</div>
				<button type="button" class="button button-small" onclick="vnspoViewCriticalCSS()">📄 View CSS</button>
				<button type="button" class="button button-small" onclick="vnspoRegenerateCriticalCSS(<?php echo esc_js($post->ID); ?>)">🔄 Regenerate</button>

				<!-- Hidden textarea for viewing -->
				<textarea id="vnspo_critical_css_view" style="display:none;"><?php echo esc_textarea($critical_css); ?></textarea>

				<script>
					function vnspoViewCriticalCSS() {
						const textarea = document.getElementById('vnspo_critical_css_view');
						textarea.style.display = textarea.style.display === 'none' ? 'block' : 'none';
					}

					function vnspoRegenerateCriticalCSS(postId) {
						if (!confirm('Regenerate critical CSS for this page?')) return;

						const btn = event.target;
						btn.disabled = true;
						btn.textContent = '⏳ Generating...';

						fetch(ajaxurl, {
								method: 'POST',
								headers: {
									'Content-Type': 'application/x-www-form-urlencoded'
								},
								body: new URLSearchParams({
									action: 'vnspo_regenerate_page_critical_css',
									post_id: postId,
									// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
									nonce: '<?php echo esc_js(wp_create_nonce('vnspo_regenerate_css')); ?>'
								})
							})
							.then(r => r.json())
							.then(data => {
								btn.disabled = false;
								btn.textContent = '🔄 Regenerate';
								alert(data.success ? '✅ Regenerated!' : '❌ Failed: ' + data.data.message);
								if (data.success) location.reload();
							})
							.catch(err => {
								btn.disabled = false;
								btn.textContent = '🔄 Regenerate';
								alert('❌ Error: ' + err);
							});
					}
				</script>
			<?php else : ?>
				<div class="vnspo-status">
					<strong>⏳ Not generated yet</strong>
				</div>
				<button type="button" class="button button-small button-primary" onclick="vnspoRegenerateCriticalCSS(<?php echo esc_js($post->ID); ?>)">⚡ Generate Now</button>
			<?php endif; ?>

			<!-- Optimization Exclusions -->
			<label style="margin-top: 15px;">
				<input type="checkbox" name="vnspo_exclude_cache" value="1" <?php checked($exclude_cache, '1'); ?>>
				Exclude from page cache
			</label>

			<label>
				<input type="checkbox" name="vnspo_disable_js_delay" value="1" <?php checked($disable_js_delay, '1'); ?>>
				Disable JS delay for this page
			</label>

			<p class="description" style="margin-top: 10px;">
				💡 Use these options for pages with complex interactions or third-party widgets.
			</p>
		</div>
<?php
	}

	/**
	 * Save meta box data
	 *
	 * @param int     $post_id Post ID
	 * @param WP_Post $post    Post object
	 */
	public function save_meta($post_id, $post)
	{
		// Security checks
		if (! isset($_POST['vnspo_meta_nonce']) || ! wp_verify_nonce(sanitize_key($_POST['vnspo_meta_nonce']), 'vnspo_meta_box')) {
			return;
		}

		if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) {
			return;
		}

		if (! current_user_can('edit_post', $post_id)) {
			return;
		}

		// PRO Lock
		$validator = new \VNSPO\Services\PRO\LicenseValidator();
		if (! $validator->is_pro_active()) {
			return;
		}

		// Save LCP URL
		if (isset($_POST['vnspo_lcp_url'])) {
			$lcp_url = esc_url_raw(wp_unslash($_POST['vnspo_lcp_url']));
			update_post_meta($post_id, '_vnspo_lcp_url', $lcp_url);
		}

		// Save checkboxes
		update_post_meta($post_id, '_vnspo_exclude_cache', isset($_POST['vnspo_exclude_cache']) ? '1' : '');
		update_post_meta($post_id, '_vnspo_disable_js_delay', isset($_POST['vnspo_disable_js_delay']) ? '1' : '');
	}
}
