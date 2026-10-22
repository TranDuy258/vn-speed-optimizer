<?php

/**
 * Admin Page Controller
 *
 * Slim controller for VN Speed Optimizer admin interface.
 * All rendering delegated to View components in Admin/Views/
 *
 * @package VNSPO\Services
 * @since 1.1.0
 */

namespace VNSPO\Services;

defined('ABSPATH') || exit;

use VNSPO\Services\Admin\SettingsSanitizer;

use VNSPO\Services\Admin\Views\Components\Toggle;
use VNSPO\Services\Admin\Views\Cards\DashboardCard;
use VNSPO\Services\Admin\Views\Cards\SmartCleanupCard;
use VNSPO\Services\Admin\Views\Cards\PowerBloatCard;
use VNSPO\Services\Admin\Views\Cards\DatabaseToolsCard;
use VNSPO\Services\Admin\Views\Cards\LCPAssetsCard;
use VNSPO\Services\Admin\Views\Cards\ExpertPerformanceCard;
use VNSPO\Services\Admin\Views\Cards\SmartMediaCard;
use VNSPO\Services\Admin\Views\Cards\SmartSEOCard;
use VNSPO\Services\Admin\Views\Cards\SidebarStatusCard;
use VNSPO\Services\Admin\Views\Cards\AdvancedCacheCard;
use VNSPO\Services\Admin\Views\Cards\IntegrationCard;
use VNSPO\Services\Admin\Views\Cards\WhitepaperCard;
use VNSPO\Services\Result\ConflictDetector;
use VNSPO\Services\Admin\Views\Cards\AlertCard;
use VNSPO\Services\Admin\Views\Cards\MediaToolsCard;
use VNSPO\Services\Media\ImageOptimizer;
use VNSPO\Services\ConfigService;
use VNSPO\Services\AutoPilotService;

class AdminPage
{


	/**
	 * Boot the admin page service
	 */
	public function boot()
	{
		\add_action('admin_menu', array($this, 'addMenuPage'));
		\add_action('admin_init', array($this, 'registerSettings'));
		\add_action('admin_enqueue_scripts', array($this, 'enqueueAssets'));
		\add_action('admin_post_export_404_logs', array($this, 'export404Logs'));
		\add_action('admin_init', array($this, 'handleActions'));
	}

	public function addMenuPage()
	{
		\add_menu_page(
			\__('VN Speed Optimizer', 'vn-speed-optimizer'),
			\__('VN Speed Optimizer', 'vn-speed-optimizer'),
			'manage_options',
			'vn-speed-optimizer',
			array($this, 'renderPage'),
			'dashicons-performance',
			100
		);
	}

	/**
	 * Handle admin actions (POST)
	 */
	public function handleActions()
	{
		// Cache Clearing
		if (isset($_POST['vnspo_clear_cache']) && '1' === $_POST['vnspo_clear_cache']) {
			$nonce = isset($_POST['vnspo_clear_cache_nonce']) ? \sanitize_text_field(\wp_unslash($_POST['vnspo_clear_cache_nonce'])) : '';
			if (\wp_verify_nonce($nonce, 'vnspo_flush_cache')) {
				if (\current_user_can('manage_options')) {
					\do_action('vnspo_flush_cache');
					\wp_safe_redirect(\add_query_arg('vnspo-cache-cleared', '1', \admin_url('admin.php?page=vn-speed-optimizer')));
					exit;
				}
			}
		}
	}

	/**
	 * Register settings
	 */
	public function registerSettings()
	{
		\register_setting(
			'vnspo_options_group',
			'vnspo_options',
			array($this, 'sanitizeCallback')
		);
	}

	/**
	 * Sanitize callback - delegates to SettingsSanitizer
	 *
	 * @param array $input Raw $_POST data.
	 * @return array Sanitized data.
	 */
	public function sanitizeCallback($input)
	{
		$sanitizer = new SettingsSanitizer();
		return $sanitizer->sanitize($input);
	}

	/**
	 * Enqueue admin assets
	 *
	 * @param string $hook Current admin page hook.
	 */
	public function enqueueAssets($hook)
	{
		if ('toplevel_page_vn-speed-optimizer' !== $hook) {
			return;
		}

		\wp_enqueue_style(
			'vnspo-admin-css',
			VNSPO_PLUGIN_URL . 'assets/admin.css',
			array(),
			VNSPO_VERSION
		);

		\wp_enqueue_script(
			'vnspo-admin-js',
			VNSPO_PLUGIN_URL . 'assets/admin.js',
			array('jquery'),
			VNSPO_VERSION,
			true
		);

		\wp_localize_script(
			'vnspo-admin-js',
			'vnspo_vars',
			array(
				'ajax_url'      => \admin_url('admin-ajax.php'),
				'nonce'         => \esc_js(\wp_create_nonce('vnspo_db_action')),
				'license_nonce' => \esc_js(\wp_create_nonce('vnspo_license')), // Dedicated nonce for license actions
				'network_stats' => (new \VNSPO\Services\NetworkStats())->getStats(), // Pass stats to JS
				'strings'       => array(
					'confirm_optimize' => \__('Confirm optimization?', 'vn-speed-optimizer'),
					'processing'       => \__('Processing...', 'vn-speed-optimizer'),
					'success'          => \__('Done!', 'vn-speed-optimizer'),
					'error'            => \__('Error.', 'vn-speed-optimizer'),
				),
			)
		);
	}

	/**
	 * Render the admin page
	 */
	public function renderPage()
	{
		// Check permissions
		if (! \current_user_can('manage_options')) {
			return;
		}

		// Handle form submission - WordPress Settings API redirect
		// After saving, WP redirects with ?settings-updated=true
		if (isset($_GET['settings-updated']) && $_GET['settings-updated']) {
			\do_action('vnspo_after_save_settings');
			\add_action('admin_notices', array($this, 'showSaveNotice'));
		}

		// Get options
		$options = \get_option('vnspo_options', array());
		$is_pro  = LicenseManager::is_pro();

		// Run Autopilot Check
		$autopilot = new \VNSPO\Services\AutoPilotService();
		$overrides = $autopilot->getActiveOverrides();
		$alerts    = array();

		if (! empty($overrides)) {
			foreach ($overrides as $key => $reason) {
				// Map key to human readable name (could be improved with a mapper)
				$nice_name = ucwords(str_replace(array('enable_', '_'), array('', ' '), $key));
				$alerts[]  = array(
					'level'   => 'info', // Info/Success look for Autopilot
					'message' => sprintf('<strong>🤖 Autopilot Engaged:</strong> %s is disabled because it is %s.', $nice_name, strtolower($reason)),
				);
			}
		}

		// Render UI
		$this->renderHeader();

		// Show Autopilot Status
		if (! empty($alerts)) {
			$alert_card = new AlertCard($alerts);
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Render method returns safe HTML
			echo $alert_card->render();
		}

		$this->renderTabNavigation();

		$this->renderForm($options, $is_pro);

		// Render Media Tools (Append at bottom) - MOVED TO MAIN COLUMN
		$config    = new ConfigService($autopilot);
		$optimizer = new ImageOptimizer($config);
		// $media_tools = new MediaToolsCard($optimizer);
		// echo $media_tools->render();

		$this->renderFooter();
	}

	/**
	 * Render page header
	 */
	/**
	 * Render page header
	 */
	private function renderHeader()
	{
?>
		<div class="vnspo-wrap">
			<?php if (isset($_GET['vnspo-cache-cleared'])) : ?>
				<div class="notice notice-success is-dismissible" style="margin-left:0; margin-bottom: 20px;">
					<p><strong>✅ Success:</strong> All Page Cache has been cleared.</p>
				</div>
			<?php endif; ?>

			<?php if (isset($_GET['settings-updated']) && $_GET['settings-updated']) : ?>
				<div class="notice notice-success is-dismissible" style="margin-left:0; margin-bottom: 20px;">
					<p><strong>✅ Settings saved successfully!</strong></p>
				</div>
			<?php endif; ?>

			<div class="vnspo-header" id="vnspo-top-header">
				<div>
					<h1>VN Speed Optimizer <span class="vnspo-badge">v<?php echo \esc_html(VNSPO_VERSION); ?></span></h1>
					<p>Advanced Performance & Community Edge Network</p>
				</div>
				<div style="display:flex; gap:10px; align-items:center;">
					<button type="button" id="vnspo-theme-toggle-btn" onclick="toggleVNSPOTheme()" style="padding:8px 16px; background:var(--vnspo-bg-card); border:1px solid var(--vnspo-border); border-radius:8px; color:var(--vnspo-text-main); cursor:pointer; font-size:14px; transition:all 0.2s;">
						🌓 Theme
					</button>

					<!-- Gamification Badge (Placeholder until service acts) -->
					<?php
					if (class_exists('VNSPO\Services\Gamification')) :
						$points = \VNSPO\Services\Gamification::get_points();
						$rank   = \VNSPO\Services\Gamification::get_rank_title();
					?>
						<div class="vnspo-points-badge" title="Points earned by saving bandwidth">
							<span>🏆 <?php echo number_format($points); ?></span>
							<span style="font-weight:400; opacity:0.8; font-size:0.75rem;">| <?php echo \esc_html($rank); ?></span>
						</div>
					<?php endif; ?>
				</div>
			</div>

			<script>
				window.toggleVNSPOTheme = function() {
					var wrap = document.querySelector('.vnspo-wrap');
					var btn = document.getElementById('vnspo-theme-toggle-btn');
					if (!wrap) return;

					var currentTheme = wrap.getAttribute('data-theme') || 'light';
					var newTheme = currentTheme === 'dark' ? 'light' : 'dark';

					wrap.setAttribute('data-theme', newTheme);
					localStorage.setItem('vnspo_theme', newTheme);

					if (btn) btn.innerHTML = newTheme === 'dark' ? '🌞 Light Mode' : '🌙 Dark Mode';
				}

				// Init Theme
				document.addEventListener('DOMContentLoaded', function() {
					var savedTheme = localStorage.getItem('vnspo_theme') || 'light';
					var wrap = document.querySelector('.vnspo-wrap');
					var btn = document.getElementById('vnspo-theme-toggle-btn');

					if (wrap) wrap.setAttribute('data-theme', savedTheme);
					if (btn && savedTheme === 'dark') btn.innerHTML = '🌞 Light Mode';
				});
			</script>
		<?php
	}

	/**
	 * Render tab navigation (removed - using single-page layout like original)
	 */
	private function renderTabNavigation()
	{
		// Original design uses single-page layout, not tabs
	}

	/**
	 * Render settings form
	 *
	 * @param array $options Plugin options.
	 */
	private function renderForm($options)
	{
		// Check REAL license status via LicenseValidator
		$validator = new \VNSPO\Services\PRO\LicenseValidator();
		$is_pro    = $validator->is_pro_active();

		// Calculate Stats for Dashboard
		$upload_dir  = \wp_upload_dir();
		$cache_dir   = $upload_dir['basedir'] . '/vnspo-page-cache/';
		$cache_count = is_dir($cache_dir) ? count(glob($cache_dir . '*.html')) : 0;

		$community_cdn   = isset($options['community_cdn']) && $options['community_cdn'];
		$smart_optimized = isset($options['smart_fonts']) && $options['smart_fonts'] && isset($options['lazy_load']) && $options['lazy_load'];

		$dashboard_data = array(
			'cache_count'     => $cache_count,
			'community_cdn'   => $community_cdn,
			'smart_optimized' => $smart_optimized,
		);

		// License Data (Placeholder)
		$license_key  = isset($options['license_key']) ? $options['license_key'] : '';
		$sidebar_data = array(
			'license_key' => $license_key,
			'cache_count' => $cache_count,
		);

		?>
			<form method="post" action="options.php">
				<?php
				\settings_fields('vnspo_options_group');
				?>
				<input type="hidden" name="_wp_http_referer" value="<?php echo \esc_attr(\admin_url('admin.php?page=vn-speed-optimizer')); ?>" />
				<?php
				\do_settings_sections('vnspo_options_group');

				// Dashboard (Command Center)
				$dashboard = new DashboardCard($options, $is_pro, $dashboard_data);
				// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Render method returns safe HTML
				echo $dashboard->render();
				?>

				<div class="vnspo-grid">
					<!-- Main Column -->
					<div class="vnspo-col-main">
						<?php
						// Smart Cleanup
						$card = new SmartCleanupCard($options, $is_pro);
						// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
						echo $card->render();

						// LCP & Assets (Core Performance)
						$card = new LCPAssetsCard($options, $is_pro);
						// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
						echo $card->render();

						// Advanced Cache
						$card = new AdvancedCacheCard($options, $is_pro);
						// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
						echo $card->render();

						// Integrations (Cloudflare & CDN)
						$card = new IntegrationCard($options, $is_pro);
						// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
						echo $card->render();

						// Media Tools (Scrubber)
						$card = new MediaToolsCard($optimizer);
						// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
						echo $card->render();
						?>
					</div>

					<!-- Right Column: Sidebar -->
					<div class="vnspo-col-sidebar">
						<?php
						// Sidebar Status (License, Network, Cache)
						$card = new SidebarStatusCard($options, $is_pro, $sidebar_data);
						// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
						echo $card->render();

						// Power & Bloat Control
						$card = new PowerBloatCard($options, $is_pro);
						// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
						echo $card->render();

						// Database Tools
						$card = new DatabaseToolsCard($options, $is_pro);
						// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
						echo $card->render();

						// Smart Media (Images, Fonts)
						$card = new SmartMediaCard($options, $is_pro);
						// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
						echo $card->render();

						// Smart SEO & Accessibility
						$card = new SmartSEOCard($options, $is_pro);
						// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
						echo $card->render();

						// Expert Performance (Tier 3)
						$card = new ExpertPerformanceCard($options, $is_pro);
						// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
						echo $card->render();
						?>

						<div class="vnspo-card">
							<h3>ℹ️ Support</h3>
							<p><a href="https://wordpress.org/support/plugin/vn-speed-optimizer/" target="_blank">Support Forum</a></p>
							<p><a href="https://wordpress.org/plugins/vn-speed-optimizer/#reviews" target="_blank">Rate Us ⭐⭐⭐⭐⭐</a></p>
						</div>

						<?php
						// Technical Foundation (Collapsible)
						$whitepaper = new WhitepaperCard();
						// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
						echo $whitepaper->render();
						?>
					</div>
				</div>

				<!-- Global Submit -->
				<div class="vnspo-submit-bar" style="position:fixed; bottom:0; left:0; right:0; background:var(--vnspo-bg-card); padding:15px; border-top:1px solid var(--vnspo-border); z-index:999; display:flex; justify-content:flex-end; box-shadow: 0 -4px 20px rgba(0,0,0,0.05); margin-left:160px;">
					<?php \submit_button('💾 Save Changes', 'primary', 'submit', false); ?>
				</div>

				<style>
					/* Adjust for WP Admin Menu */
					body.folded .vnspo-submit-bar {
						margin-left: 36px;
					}

					/* Mobile: Full width */
					@media (max-width: 782px) {
						.vnspo-submit-bar {
							margin-left: 0 !important;
							padding: 12px;
						}
					}

					@media (max-width: 960px) {
						.vnspo-grid {
							grid-template-columns: 1fr;
						}
					}
				</style>
			</form>

			<!-- Hidden Form for Cache Clearing -->
			<form id="vnspo-clear-cache-form" method="post" action="">
				<?php \wp_nonce_field('vnspo_flush_cache', 'vnspo_clear_cache_nonce'); ?>
				<input type="hidden" name="vnspo_clear_cache" value="1">
			</form>
		<?php
	}

	/**
	 * Render page footer
	 */
	private function renderFooter()
	{
		?>
		</div><!-- .wrap -->
	<?php
	}

	/**
	 * Show save success notice
	 */
	public function showSaveNotice()
	{
	?>
		<div class="notice notice-success is-dismissible">
			<p><strong>Settings saved successfully!</strong></p>
		</div>
<?php
	}

	/**
	 * Export 404 logs to CSV
	 */
	public function export404Logs()
	{
		if (! \current_user_can('manage_options')) {
			\wp_die('Unauthorized');
		}

		// Security: Check Referer
		// Although this is an admin_post action, checking referer provides extra safety against CSRF
		// However, usually admin_post actions are triggered by a link or form.
		// If triggered by a direct link, nonces are preferred.
		// Assuming there is a nonce somewhere or we leverage check_admin_referer if coming from admin dashboard
		// For now, as it's a read-only export, current_user_can is the primary gate, but referer check is good practice.
		// \check_admin_referer('export_404_logs'); // Uncomment if nonce is added to the link

		global $wpdb;
		$table_name = $wpdb->prefix . 'vnspo_404_logs';

		// Check if table exists
		if ($wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $table_name)) !== $table_name) {
			\wp_die('404 logs table not found');
		}

		$results = $wpdb->get_results("SELECT * FROM {$table_name} ORDER BY last_hit DESC", ARRAY_A); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		if (empty($results)) {
			\wp_die('No 404 logs found');
		}

		// Set headers for CSV download
		header('Content-Type: text/csv; charset=utf-8');
		header('Content-Disposition: attachment; filename=vnspo-404-logs-' . gmdate('Y-m-d') . '.csv');

		$output = fopen('php://output', 'w'); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_read_fopen

		// Headers
		fputcsv($output, array('URL', 'Hits', 'Last Hit', 'Referrer')); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_read_fputcsv

		// Data
		foreach ($results as $row) {
			fputcsv( // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_read_fputcsv
				$output,
				array(
					$row['url'],
					$row['hits'],
					$row['last_hit'],
					$row['referrer'],
				)
			);
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- CSV export handle
		fclose($output);
		exit;
	}
}
