<?php

/**
 * Advanced Cache Control Card
 *
 * Displays regex cache exclusions and separate mobile cache features.
 *
 * @package VNSPO\Services\Admin\Views\Cards
 * @since 1.1.0
 */

namespace VNSPO\Services\Admin\Views\Cards;

use VNSPO\Services\Admin\Views\Components\BaseComponent;
use VNSPO\Services\Admin\Views\Components\Toggle;
use VNSPO\Services\Admin\Views\Components\Textarea;
use VNSPO\Services\Admin\Views\Components\Input;

class AdvancedCacheCard extends BaseComponent
{


	/**
	 * Render Advanced Cache Control card
	 *
	 * @return string HTML output.
	 */
	public function render()
	{
		\ob_start();
?>
		<div class="vnspo-card">
			<h2>⚙️ Advanced Cache Control</h2>

			<!-- Regex Cache Exclusions -->
			<?php
			$textarea = new Textarea(
				$this->options,
				$this->is_pro,
				array(
					'name'        => 'regex_cache_exclusions',
					'label'       => 'Regex Cache Exclusions' . ($this->is_pro ? (! empty($this->options['regex_cache_exclusions']) ? ' <span class="vnspo-badge-pro-active">PRO ONLY</span>' : '') : ' <span class="vnspo-badge-pro" style="background:#333; color:#fff; padding:2px 6px; border-radius:4px; font-size:10px; margin-left:5px; vertical-align:middle;">🔒 PRO ONLY</span>'),
					'description' => 'One regex pattern per line. WooCommerce auto-excluded.',
					'placeholder' => "/cart/.*\n/checkout/?.*\n# Comments start with #",
					'rows'        => 4,
					'monospace'   => true,
					'disabled'    => ! $this->is_pro,
				)
			);
			echo $textarea->render(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped

			// Separate Mobile Cache
			$toggle = new Toggle(
				$this->options,
				$this->is_pro,
				array(
					'name'        => 'separate_mobile_cache',
					'label'       => 'Separate Mobile Cache',
					'badge'       => $this->is_pro ? (! empty($this->options['separate_mobile_cache']) ? ' <span class="vnspo-badge-pro-active">PRO ONLY</span>' : '') : ' <span class="vnspo-badge-pro" style="background:#333; color:#fff; padding:2px 6px; border-radius:4px; font-size:10px; margin-left:5px; vertical-align:middle;">🔒 PRO ONLY</span>',
					'description' => 'Split cache for mobile/desktop User-Agents.',
					'show_border' => false,
					'disabled'    => ! $this->is_pro,
				)
			);
			echo $toggle->render(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			// Object Cache (Redis)
			$object_cache_active = ! empty($this->options['object_cache_enabled']);
			$toggle              = new Toggle(
				$this->options,
				$this->is_pro,
				array(
					'name'        => 'object_cache_enabled',
					'label'       => 'Redis Object Cache',
					'badge'       => $this->is_pro ? ($object_cache_active ? ' <span class="vnspo-badge-pro-active">PRO ONLY</span>' : '') : ' <span class="vnspo-badge-pro" style="background:#333; color:#fff; padding:2px 6px; border-radius:4px; font-size:10px; margin-left:5px; vertical-align:middle;">🔒 PRO ONLY</span>',
					'description' => 'Enable Redis-based object caching (Requires PHP Redis extension).',
					'show_border' => true,
					'disabled'    => ! $this->is_pro,
				)
			);
			echo $toggle->render(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			// Cache Preloader
			$preloader_active = ! empty($this->options['preloader_enabled']);
			$toggle           = new Toggle(
				$this->options,
				$this->is_pro,
				array(
					'name'        => 'preloader_enabled',
					'label'       => 'Cache Preloader',
					'badge'       => $this->is_pro ? ($preloader_active ? ' <span class="vnspo-badge-pro-active">PRO ONLY</span>' : '') : ' <span class="vnspo-badge-pro" style="background:#333; color:#fff; padding:2px 6px; border-radius:4px; font-size:10px; margin-left:5px; vertical-align:middle;">🔒 PRO ONLY</span>',
					'description' => 'Automatically crawls your sitemap to warm up the cache.',
					'show_border' => true,
					'disabled'    => ! $this->is_pro,
				)
			);
			echo $toggle->render(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped

			// Sitemap URL (Optional)
			$input = new Input(
				$this->options,
				$this->is_pro,
				array(
					'name'        => 'vnspo_sitemap_url',
					'label'       => 'Sitemap URL (Optional)',
					'description' => 'Leave empty to auto-detect (usually /sitemap_index.xml).',
					'placeholder' => 'https://site.com/sitemap.xml',
				)
			);
			echo $input->render(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			// HTML Minification
			$minify_active = ! empty($this->options['enable_html_minify']);
			$toggle        = new Toggle(
				$this->options,
				$this->is_pro,
				array(
					'name'        => 'enable_html_minify',
					'label'       => 'Minify HTML',
					'badge'       => $this->is_pro ? ($minify_active ? ' <span class="vnspo-badge-pro-active">PRO ONLY</span>' : '') : ' <span class="vnspo-badge-pro" style="background:#333; color:#fff; padding:2px 6px; border-radius:4px; font-size:10px; margin-left:5px; vertical-align:middle;">🔒 PRO ONLY</span>',
					'description' => 'Remove unnecessary whitespace/comments to reduce page size.',
					'disabled'    => ! $this->is_pro,
				)
			);
			echo $toggle->render(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			?>
		</div>
<?php
		return \ob_get_clean();
	}
}
