<?php

/**
 * Dashboard Card (Command Center)
 *
 * Displays high-level status and quick actions.
 *
 * @package VNSPO\Services\Admin\Views\Cards
 * @since 1.1.0
 */

namespace VNSPO\Services\Admin\Views\Cards;

use VNSPO\Services\Admin\Views\Components\BaseComponent;

class DashboardCard extends BaseComponent
{

	private $cache_count;
	private $community_cdn;
	private $smart_optimized;

	public function __construct($options, $is_pro, $data = array())
	{
		parent::__construct($options, $is_pro);
		$this->cache_count     = isset($data['cache_count']) ? $data['cache_count'] : 0;
		$this->community_cdn   = isset($data['community_cdn']) ? $data['community_cdn'] : false;
		$this->smart_optimized = isset($data['smart_optimized']) ? $data['smart_optimized'] : false;
	}

	/**
	 * Render Dashboard
	 *
	 * @return string HTML output.
	 */
	public function render()
	{
		\ob_start();
?>
		<!-- COMMAND CENTER DASHBOARD -->
		<div class="vnspo-dashboard">
			<div class="vnspo-status-grid">
				<!-- Status: Cache -->
				<div class="vnspo-status-card">
					<div class="vnspo-status-icon <?php echo ($this->cache_count > 0) ? 'status-active' : 'status-inactive'; ?>">
						⚡
					</div>
					<div class="vnspo-status-info">
						<h3>Cache Engine</h3>
						<p><?php echo ($this->cache_count > 0) ? 'Active & Serving' : 'Not Cached'; ?></p>
					</div>
				</div>

				<!-- Status: Community Acceleration -->
				<div class="vnspo-status-card">
					<!-- phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Hardcoded class names -->
					<div class="vnspo-status-icon <?php echo $this->community_cdn ? 'status-active' : 'status-inactive'; ?>">
						🌐
					</div>
					<div class="vnspo-status-info">
						<h3>Community Cloud</h3>
						<!-- phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Hardcoded status strings -->
						<p><?php echo $this->community_cdn ? 'Active' : 'Disabled'; ?></p>
					</div>
				</div>

				<!-- Status: Optimization -->
				<div class="vnspo-status-card">
					<!-- phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Hardcoded class names -->
					<div class="vnspo-status-icon <?php echo $this->smart_optimized ? 'status-active' : 'status-warning'; ?>">
						🛠️
					</div>
					<div class="vnspo-status-info">
						<h3>Optimization</h3>
						<!-- phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Hardcoded status strings -->
						<p><?php echo $this->smart_optimized ? 'Fully Optimized' : 'Partial'; ?></p>
					</div>
				</div>
			</div>

			<!-- Quick Actions -->
			<div class="vnspo-quick-actions">
				<button type="submit" form="vnspo-clear-cache-form" class="vnspo-action-btn">
					🗑️ Clear Cache
				</button>
				<button type="button" onclick="vnspo_db_action('optimize_tables')" class="vnspo-action-btn btn-secondary">
					🧹 Optimize DB
				</button>
			</div>
		</div>
<?php
		return \ob_get_clean();
	}
}
