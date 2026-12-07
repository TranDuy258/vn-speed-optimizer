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

		static $printed = false;
		if ( $printed ) {
			return;
		}
		$printed = true;
		?>
		<script id="vnspo-a11y-fix">
		document.addEventListener("DOMContentLoaded", function() {
			document.querySelectorAll('a[href*="http://url"]').forEach(function(el) {
				el.style.display = 'none';
				el.setAttribute('aria-hidden', 'true');
			});

			document.querySelectorAll('form.searchform').forEach(function(form) {
				var input = form.querySelector('input[type="search"]');
				if (input && !input.getAttribute('aria-label')) {
					input.setAttribute('aria-label', 'Tim kiem');
				}
			});

			document.querySelectorAll('img:not([alt])').forEach(function(img) {
				img.setAttribute('alt', 'Hinh anh minh hoa');
			});

			document.querySelectorAll('figure.snip1573 a').forEach(function(link) {
				if (link.getAttribute('aria-label')) {
					return;
				}
				var container = link.closest('.col-inner');
				var titleEl = container ? container.querySelector('.body-dv-content h2') : null;
				var imgEl = link.parentElement ? link.parentElement.querySelector('img') : null;
				var label = titleEl ? titleEl.textContent.trim() : (imgEl && imgEl.alt ? imgEl.alt : 'Xem chi tiet dich vu');
				link.setAttribute('aria-label', label);
			});

			document.querySelectorAll('a').forEach(function(link) {
				var text = link.textContent.trim().toLowerCase();
				if (text !== 'xem them' && text !== 'read more' && text !== 'chi tiet') {
					return;
				}
				var article = link.closest('.col-inner, .box-text, article');
				var title = article ? article.querySelector('h3, h4, h5, .title') : null;
				if (title) {
					link.setAttribute('aria-label', 'Xem them ve ' + title.textContent.trim());
				}
			});
		});
		</script>
		<?php
	}
}
