<?php

/**
 * LCP & Assets Card
 *
 * Displays core performance settings: Cache, Critical CSS, Async CSS, Defer JS.
 *
 * @package VNSPO\Services\Admin\Views\Cards
 * @since 1.1.0
 */

namespace VNSPO\Services\Admin\Views\Cards;

use VNSPO\Services\Admin\Views\Components\BaseComponent;
use VNSPO\Services\Admin\Views\Components\Toggle;
use VNSPO\Services\Admin\Views\Components\Textarea;
use VNSPO\Services\Admin\Views\Components\Input;

class LCPAssetsCard extends BaseComponent
{


	/**
	 * Render LCP & Assets card
	 *
	 * @return string HTML output.
	 */
	public function render()
	{
		\ob_start();
?>
		<div class="vnspo-card">
			<h2>🚀 LCP & Assets (Core)</h2>

			<?php
			// Static Page Cache
			$toggle = new Toggle(
				$this->options,
				$this->is_pro,
				array(
					'name'        => 'page_cache',
					'label'       => 'Static Page Cache',
					'description' => 'Cache HTML to disk (Essential).',
				)
			);
			echo $toggle->render(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped

			// Cache Preloading (New)
			$preloader_active = ! empty($this->options['preloader_enabled']);
			$toggle           = new Toggle(
				$this->options,
				$this->is_pro,
				array(
					'name'        => 'preloader_enabled',
					'name'        => 'preloader_enabled',
					'label'       => 'Cache Preloading',
					'badge'       => $this->is_pro ? ($preloader_active ? ' <span class="vnspo-badge-pro-active">PRO ONLY</span>' : '') : ' <span class="vnspo-badge-pro" style="background:#333; color:#fff; padding:2px 6px; border-radius:4px; font-size:10px; margin-left:5px; vertical-align:middle;">🔒 PRO ONLY</span>',
					'description' => 'Crawler warms up cache automatically.',
					'disabled'    => ! $this->is_pro,
				)
			);
			echo $toggle->render(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped

			// Sitemap URL (Hidden unless preloader active - simpler to just show for now)
			$input = new Input(
				$this->options,
				$this->is_pro,
				array(
					'name'        => 'vnspo_sitemap_url', // Note: This option name must match what CachePreloader expects
					'label'       => 'Sitemap URL',
					'description' => 'Auto-detected if empty.',
					'placeholder' => 'https://site.com/sitemap_index.xml',
				)
			);
			echo '<div class="vnspo-indent">' . $input->render() . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped

			// Browser Cache
			$toggle = new Toggle(
				$this->options,
				$this->is_pro,
				array(
					'name'        => 'browser_cache',
					'label'       => 'Browser Cache (TTL 1y)',
					'description' => 'Add .htaccess rules for static assets.',
				)
			);
			echo $toggle->render(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped

			// Inline Critical CSS
			$toggle = new Toggle(
				$this->options,
				$this->is_pro,
				array(
					'name'        => 'critical_css',
					'label'       => 'Inline Critical CSS',
					'description' => 'Fixes "Render-blocking resources".',
				)
			);
			echo $toggle->render(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped

			// [Compliance] Opt-in Agreement for Critical CSS
			$critical_css_active = ! empty($this->options['critical_css']);
			if ($critical_css_active && empty($this->options['critical_css_agreement'])) {
				echo '<div class="vnspo-notice-inline is-warning" style="margin-top:10px; padding:10px; background:#fff8e5; border-left:4px solid #ffb900;">
					<label style="font-size:13px; display:flex; gap:8px; align-items:center;">
						<input type="checkbox" name="vnspo_options[critical_css_agreement]" value="1">
						<span>I agree to send anonymous page data to <strong>VN-Speed Worker</strong> for processing. <a href="https://vnnexus.com/privacy" target="_blank">Privacy Policy</a>.</span>
					</label>
				</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			} elseif ($critical_css_active) {
				echo '<input type="hidden" name="vnspo_options[critical_css_agreement]" value="1">'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				echo '<p style="font-size:11px; color:var(--vnspo-text-muted); margin-top:5px;">✅ Data Processing Accepted.</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			}

			// Critical CSS Textarea (Hidden unless active, handled by JS usually, but here we just render)
			$textarea = new Textarea(
				$this->options,
				$this->is_pro,
				array(
					'name'        => 'critical_css_data',
					'label'       => 'Critical CSS Data',
					'description' => 'Paste your critical CSS here.',
					'placeholder' => '.header { ... }',
					'rows'        => 5,
					'monospace'   => true,
				)
			);
			// We only show textarea if critical_css is checked? Or always?
			// Beta always shows it inside a wrapper.
			echo '<div class="vnspo-indent">' . $textarea->render() . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped

			// Defer JS
			$toggle = new Toggle(
				$this->options,
				$this->is_pro,
				array(
					'name'        => 'defer_js',
					'label'       => 'Defer JavaScript',
					'description' => 'Move JS to footer.',
				)
			);
			echo $toggle->render(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped

			// Smart JS Delay
			$smart_js_active = ! empty($this->options['smart_js_delay']);
			$toggle          = new Toggle(
				$this->options,
				$this->is_pro,
				array(
					'name'        => 'smart_js_delay',
					'label'       => '⚡ Smart JS Delay',
					'badge'       => $this->is_pro ? ($smart_js_active ? ' <span class="vnspo-badge-pro-active">PRO ONLY</span>' : '') : ' <span class="vnspo-badge-pro" style="background:#333; color:#fff; padding:2px 6px; border-radius:4px; font-size:10px; margin-left:5px; vertical-align:middle;">🔒 PRO ONLY</span>',
					'description' => 'Delay JS until user interaction.',
					'disabled'    => ! $this->is_pro,
				)
			);
			echo $toggle->render(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped

			// Delay JS Keywords (New)
			$textarea = new Textarea(
				$this->options,
				$this->is_pro,
				array(
					'name'        => 'delay_js_keywords',
					'label'       => 'Delay Keywords',
					'description' => 'Scripts containing these will be delayed (one per line).',
					'placeholder' => "facebook\ngoogle-analytics\npixel",
					'rows'        => 3,
					'monospace'   => true,
				)
			);
			echo '<div class="vnspo-indent">' . $textarea->render() . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped

			// JS Delay Excludes
			$textarea = new Textarea(
				$this->options,
				$this->is_pro,
				array(
					'name'        => 'smart_js_delay_excludes',
					'label'       => 'Excluded Scripts',
					'description' => 'One per line (e.g. jquery, analytics).',
					'placeholder' => "jquery\nanalytics.js",
					'rows'        => 3,
					'monospace'   => true,
				)
			);
			echo '<div class="vnspo-indent">' . $textarea->render() . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped

			// Preload LCP
			$textarea = new Textarea(
				$this->options,
				$this->is_pro,
				array(
					'name'        => 'preload_lcp_url',
					'label'       => 'Preload LCP Image',
					'description' => 'Full URL of the Largest Contentful Paint image.',
					'placeholder' => 'https://site.com/wp-content/uploads/banner.jpg',
					'rows'        => 2,
				)
			);
			echo $textarea->render(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped

			// Preconnect Domains
			$textarea = new Textarea(
				$this->options,
				$this->is_pro,
				array(
					'name'        => 'preconnect_domains',
					'label'       => 'Preconnect Domains',
					'description' => 'Domains to establish early connections to (one per line).',
					'placeholder' => "https://fonts.gstatic.com\nhttps://analytics.google.com",
					'rows'        => 3,
				)
			);
			echo '<div class="vnspo-indent">' . $textarea->render() . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped

			// Font Display Swap (PRO)
			$swap_badge = $this->is_pro
				? ' <span class="vnspo-badge-pro-active">PRO ONLY</span>'
				: ' <span class="vnspo-badge-pro" style="background:#333; color:#fff; padding:2px 6px; border-radius:4px; font-size:10px; margin-left:5px; vertical-align:middle;">🔒 PRO ONLY</span>';

			$toggle = new Toggle(
				$this->options,
				$this->is_pro,
				array(
					'name'        => 'font_display_swap',
					'label'       => 'Font Display Swap ' . $swap_badge,
					'description' => 'Automatically add font-display:swap to all @font-face rules for faster LCP.',
					'show_border' => true,
					'disabled'    => ! $this->is_pro,
				)
			);
			echo $toggle->render(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped

			// Preconnect Hints (PRO)
			$hints_badge = $this->is_pro
				? ' <span class="vnspo-badge-pro-active">PRO ONLY</span>'
				: ' <span class="vnspo-badge-pro" style="background:#333; color:#fff; padding:2px 6px; border-radius:4px; font-size:10px; margin-left:5px; vertical-align:middle;">🔒 PRO ONLY</span>';

			$toggle = new Toggle(
				$this->options,
				$this->is_pro,
				array(
					'name'        => 'preconnect_hints',
					'label'       => 'Preconnect Hints ' . $hints_badge,
					'description' => 'Auto-add preconnect hints for critical external resources (fonts, CDNs).',
					'show_border' => true,
					'disabled'    => ! $this->is_pro,
				)
			);
			echo $toggle->render(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped

			// Custom Preconnect URLs (conditional)
			if (! empty($this->options['preconnect_hints'])) {
				$textarea = new Textarea(
					$this->options,
					$this->is_pro,
					array(
						'name'        => 'preconnect_urls',
						'label'       => 'Custom Preconnect URLs',
						'description' => 'One URL per line. Add |crossorigin for font domains',
						'placeholder' => "https://fonts.googleapis.com|crossorigin\nhttps://fonts.gstatic.com|crossorigin",
					)
				);
				echo '<div class="vnspo-indent">' . $textarea->render() . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			}
			?>
		</div>
<?php
		return \ob_get_clean();
	}
}
