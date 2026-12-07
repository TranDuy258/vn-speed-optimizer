<?php

namespace VNSPO\Services\Optimization\Tweaks;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class InstantTouch
 *
 * "Instant Touch" - Preloads pages on hover/touchstart for near-zero latency navigation.
 * Uses <link rel="prefetch"> dynamically.
 *
 * @package VNSPO\Services\Optimization\Tweaks
 * @since 1.2.0
 */
class InstantTouch {

	public function __construct() {
		$options = get_option( 'vnspo_options', array() );

		// Only run if enabled
		if ( empty( $options['instant_touch'] ) ) {
			return;
		}

		// Don't run on Admin or Customize
		if ( is_admin() || is_customize_preview() ) {
			return;
		}

		add_action( 'wp_footer', array( $this, 'inject_script' ), 99 );
	}

	public function inject_script() {
		if ( defined( 'VNSPO_INSTANT_PAGE_INJECTED' ) ) {
			return;
		}
		// Mark that instant.page has been injected so Edge\InstantTouch skips.
		// Tweaks\InstantTouch runs at priority 99; Edge\InstantTouch runs at 9999.
		define( 'VNSPO_INSTANT_PAGE_INJECTED', true );
		?>
		<script id="vnspo-instant-touch">
			(function() {
				// strict mode
				'use strict';

				// Respect Data Saver
				if (navigator.connection && (navigator.connection.saveData || navigator.connection.effectiveType.includes('2g'))) {
					return;
				}

				// Check for Admin Links exclusion
				const admin_url = "<?php echo esc_url( admin_url() ); ?>";
				const home_url = "<?php echo esc_url( home_url() ); ?>";

				const preloaded = new Set();

				function prefetch(url) {
					if (preloaded.has(url)) return;
					preloaded.add(url);

					const link = document.createElement('link');
					link.rel = 'prefetch';
					link.href = url;
					document.head.appendChild(link);
				}

				function onHover(e) {
					const link = e.target.closest('a');
					if (!link) return;

					const url = link.href;

					// Validation
					if (!url || !url.startsWith(home_url) || url.startsWith(admin_url) || url.includes('#') || url.includes('wp-login')) return;

					prefetch(url);
				}

				// Interaction Events
				// We use 'mouseover' (desktop hover) and 'touchstart' (mobile touch begin)
				// 'mousedown' is also good for desktop but hover is earlier (60-100ms head start)
				document.addEventListener('mouseover', onHover, {
					passive: true
				});
				document.addEventListener('touchstart', onHover, {
					passive: true
				});
				// MENU DROPDOWN FIXER (Polyfill)
				// Force handle hover events for Flatsome menu if theme JS fails
				document.querySelectorAll('.menu-item-has-children').forEach(item => {
					item.addEventListener('mouseenter', () => {
						const dropdown = item.querySelector('.nav-dropdown');
						if (dropdown) {
							dropdown.style.visibility = 'visible';
							dropdown.style.opacity = '1';
							dropdown.style.display = 'block';
							dropdown.style.left = '0';
							item.classList.add('current-dropdown');
						}
					});
					item.addEventListener('mouseleave', () => {
						const dropdown = item.querySelector('.nav-dropdown');
						if (dropdown) {
							dropdown.style.visibility = '';
							dropdown.style.opacity = '';
							dropdown.style.display = '';
							dropdown.style.left = '';
							item.classList.remove('current-dropdown');
						}
					});
				});

			})();
		</script>
		<?php
	}
}
