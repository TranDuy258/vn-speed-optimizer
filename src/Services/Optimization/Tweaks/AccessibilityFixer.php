<?php

namespace VNSPO\Services\Optimization\Tweaks;

defined( 'ABSPATH' ) || exit;

class AccessibilityFixer {

	public function __construct() {
		\add_action( 'wp_footer', array( $this, 'inject_fixes' ), 9999 );
	}

	public function inject_fixes() {
		if ( \is_admin() ) {
			return;
		}
		?>
		<script id="vnspo-a11y-fix">
			document.addEventListener("DOMContentLoaded", function() {
				// 1. Fix Empty Links (Flatsome default placeholder)
				document.querySelectorAll('a[href*="http://url"]').forEach(function(el) {
					// Hide broken social links entirely if they are placeholders
					el.style.display = 'none';
					el.setAttribute('aria-hidden', 'true');
				});

				// 2. Fix Search Form Missing Labels
				document.querySelectorAll('form.searchform').forEach(function(form) {
					var input = form.querySelector('input[type="search"]');
					if (input && !input.getAttribute('aria-label')) {
						input.setAttribute('aria-label', 'Tìm kiếm');
					}
				});

				// 3. Fix missing alt on images (Emergency fallback)
				document.querySelectorAll('img:not([alt])').forEach(function(img) {
					img.setAttribute('alt', 'Hinh anh minh hoa');
				});

				// 4. Fix Service Box Links (snip1573) - Empty <a> covering the box
				document.querySelectorAll('figure.snip1573 a').forEach(function(link) {
					if (!link.getAttribute('aria-label')) {
						// Try to find the title in the previous sibling .body-dv-content
						var container = link.closest('.col-inner');
						var titleEl = container ? container.querySelector('.body-dv-content h2') : null;
						var imgEl = link.parentElement.querySelector('img');

						var label = '';
						if (titleEl) label = titleEl.innerText.trim();
						else if (imgEl && imgEl.alt) label = imgEl.alt;
						else label = 'Xem chi tiết dịch vụ';

						link.setAttribute('aria-label', label);
					}
				});

				// 5. Fix "Xem Thêm" / "Read More" Generic Links
				document.querySelectorAll('a').forEach(function(link) {
					var text = link.innerText.trim().toLowerCase();
					if (text === 'xem thêm' || text === 'read more' || text === 'chi tiết') {
						// Inherit label from nearest heading if possible
						var article = link.closest('.col-inner, .box-text, article');
						var title = article ? article.querySelector('h3, h4, h5, .title') : null;
						if (title) {
							link.setAttribute('aria-label', 'Xem thêm về ' + title.innerText.trim());
						}
					}
				});
			});
		</script>
		<?php
	}
}
