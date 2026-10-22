<?php

namespace VNSPO\Services\Admin\Views\Cards;

use VNSPO\Core\WhitepaperSpecs;

class WhitepaperCard
{


	public function render()
	{
		$specs = WhitepaperSpecs::get_specs();

		ob_start();
?>
		<div class="vnspo-card vnspo-card-whitepaper">
			<div class="vnspo-card-header" style="cursor: pointer; user-select: none;" onclick="this.parentElement.querySelector('.vnspo-whitepaper-body').classList.toggle('vnspo-collapsed');">
				<div>
					<h3 style="margin:0;">📖 Technical Foundation</h3>
					<p style="margin:5px 0 0 0; font-size:12px; color:var(--vnspo-text-muted);">Learn about the technology behind this plugin</p>
				</div>
				<span class="vnspo-toggle-icon" style="font-size:20px; transition: transform 0.3s;">▼</span>
			</div>
			<div class="vnspo-whitepaper-body vnspo-collapsed" style="max-height: 0; overflow: hidden; transition: max-height 0.3s ease;">
				<div class="vnspo-card-body">
					<span class="vnspo-badge-pro" style="display:inline-block; margin-bottom:10px;">Whitepaper v<?php echo esc_html(WhitepaperSpecs::VERSION); ?></span>
					<p style="font-size:13px; color:var(--vnspo-text-muted); margin-bottom:15px;">
						This system operates according to the <a href="https://github.com/TranDuy258/vn-nexus-whitepaper" target="_blank">VN-Nexus Technical Whitepaper</a> standards.
					</p>

					<div style="display:grid; grid-template-columns: 1fr 1fr; gap:10px;">
						<?php foreach ($specs as $key => $value) : ?>
							<div class="vnspo-spec-item" style="border-bottom:1px solid var(--vnspo-border); padding:8px 0;">
								<strong style="display:block; font-size:11px; text-transform:uppercase; color:var(--vnspo-text-muted);"><?php echo esc_html($key); ?></strong>
								<span style="font-family:monospace; font-size:12px; color:var(--vnspo-text-main); word-break:break-all;">
									<?php echo esc_html($value); ?>
								</span>
							</div>
						<?php endforeach; ?>
					</div>

					<div style="margin-top:15px; background:var(--vnspo-bg-dark); padding:10px; border-radius:6px; font-size:11px;">
						<strong>Immutable Proof:</strong><br>
						<code style="color:#00ff00; word-break:break-all;"><?php echo esc_html(WhitepaperSpecs::DOCUMENT_HASH); ?></code>
					</div>
				</div>
			</div>
		</div>

		<style>
			.vnspo-card-header {
				display: flex;
				justify-content: space-between;
				align-items: center;
			}

			.vnspo-whitepaper-body.vnspo-collapsed {
				max-height: 0 !important;
			}

			.vnspo-whitepaper-body:not(.vnspo-collapsed) {
				max-height: 1000px !important;
			}

			.vnspo-collapsed~.vnspo-card-header .vnspo-toggle-icon {
				transform: rotate(-90deg);
			}
		</style>

		<script>
			// Auto-rotate icon
			document.querySelectorAll('.vnspo-card-whitepaper .vnspo-card-header').forEach(header => {
				header.addEventListener('click', function() {
					const icon = this.querySelector('.vnspo-toggle-icon');
					const body = this.parentElement.querySelector('.vnspo-whitepaper-body');

					if (body.classList.contains('vnspo-collapsed')) {
						icon.style.transform = 'rotate(0deg)';
					} else {
						icon.style.transform = 'rotate(-90deg)';
					}
				});
			});
		</script>
<?php
		return ob_get_clean();
	}
}
