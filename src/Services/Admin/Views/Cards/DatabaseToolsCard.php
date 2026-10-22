<?php

/**
 * Database Tools Card
 *
 * Displays manual database cleanup tools and schedule settings.
 *
 * @package VNSPO\Services\Admin\Views\Cards
 * @since 1.1.0
 */

namespace VNSPO\Services\Admin\Views\Cards;

use VNSPO\Services\Admin\Views\Components\BaseComponent;

class DatabaseToolsCard extends BaseComponent
{

	/**
	 * Render Database Tools card
	 *
	 * @return string HTML output.
	 */
	public function render()
	{
		\ob_start();
?>
		<div class="vnspo-card">
			<h2>🛠️ Database Maintenance</h2>
			<p class="vnspo-card-desc">Manual cleanup tools. Use with caution.</p>

			<div class="vnspo-tools-grid">
				<div class="vnspo-tool-row">
					<div>
						<strong>Post Revisions</strong>
						<p>Clean old versions of posts.</p>
					</div>
					<button type="button" class="vnspo-btn-small" onclick="vnspo_db_action('clean_revisions')">Run</button>
				</div>
				<div class="vnspo-tool-row">
					<div>
						<strong>Transients</strong>
						<p>Expired temporary data.</p>
					</div>
					<button type="button" class="vnspo-btn-small" onclick="vnspo_db_action('clean_transients')">Run</button>
				</div>
				<select name="vnspo_options[db_schedule_type]" style="width:100%; padding: 8px; border-radius: 6px; border: 1px solid var(--vnspo-border); background: var(--vnspo-bg-input); color: var(--vnspo-text-main);">
					<option value="disabled" <?php \selected('disabled', isset($this->options['db_schedule_type']) ? $this->options['db_schedule_type'] : 'disabled'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped 
												?>>Disabled (Manual Only)</option>
					<option value="daily" <?php \selected('daily', isset($this->options['db_schedule_type']) ? $this->options['db_schedule_type'] : ''); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped 
											?>>Run Daily</option>
					<option value="weekly" <?php \selected('weekly', isset($this->options['db_schedule_type']) ? $this->options['db_schedule_type'] : ''); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped 
											?>>Run Weekly</option>
				</select>
				<div class="vnspo-tool-row">
					<div>
						<strong>Optimize Tables</strong>
						<p>Defrag database overhead.</p>
					</div>
					<button type="button" class="vnspo-btn-small" onclick="vnspo_db_action('optimize_tables')">Run</button>
				</div>
		<?php
		return \ob_get_clean();
	}
}
