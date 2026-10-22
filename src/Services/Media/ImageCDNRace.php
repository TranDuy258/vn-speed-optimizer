<?php

namespace VNSPO\Services\Media;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Image CDN Race Condition
 * Tests multiple CDN sources (Origin, Weserv, VN-Nexus nodes) and selects the fastest
 */
class ImageCDNRace {


	public function __construct() {
		// TEMPORARILY ENABLED FOR TESTING (No setting required)
		// $options = \get_option('vnspo_options');
		// if (empty($options['image_cdn_race'])) {
		// return;
		// }

		\add_action( 'wp_footer', array( $this, 'inject_race_script' ), 5 );
	}

	public function inject_race_script() {
		?>
		<script id="vnspo-cdn-race">
			(function() {
				'use strict';

				// CDN Endpoints to test (CUSTOMIZE THESE)
				const cdnEndpoints = [{
						name: 'Origin',
						urlTemplate: (url) => url // Original server
					},
					{
						name: 'Weserv',
						urlTemplate: (url) => {
							const encodedUrl = encodeURIComponent(url.replace(/^https?:\/\//, ''));
							return `https://images.weserv.nl/?url=${encodedUrl}&output=webp&w=1000&q=75`;
						}
					}
					// Add VN-Nexus nodes here when Edge Router supports image proxy
					// {
					//     name: 'VN-Nexus SG',
					//     urlTemplate: (url) => `https://sg.vn-nexus.com/image-proxy?url=${encodeURIComponent(url)}`
					// }
				];

				// Race condition: test image load speed from all CDNs
				async function raceCDN(originalUrl) {
					console.log(`[VNSPO CDN Race] Testing ${cdnEndpoints.length} sources for:`, originalUrl);

					const results = [];

					await Promise.all(cdnEndpoints.map(async (cdn) => {
						const startTime = performance.now();
						const testUrl = cdn.urlTemplate(originalUrl);

						try {
							const img = new Image();

							await new Promise((resolve, reject) => {
								img.onload = () => resolve();
								img.onerror = () => reject(new Error('Failed to load'));
								img.src = testUrl;
							});

							const loadTime = performance.now() - startTime;
							results.push({
								cdn: cdn.name,
								url: testUrl,
								loadTime: loadTime,
								success: true
							});

							console.log(`✅ [${cdn.name}] Loaded in ${loadTime.toFixed(0)}ms`);

						} catch (error) {
							console.warn(`❌ [${cdn.name}] Failed:`, error.message);
							results.push({
								cdn: cdn.name,
								url: testUrl,
								success: false
							});
						}
					}));

					// Sort by load time (fastest first)
					const successful = results.filter(r => r.success).sort((a, b) => a.loadTime - b.loadTime);

					if (successful.length > 0) {
						const winner = successful[0];
						console.log(`🏆 [VNSPO CDN Race] Winner: ${winner.cdn} (${winner.loadTime.toFixed(0)}ms)`);

						// Store winner in localStorage
						try {
							const raceHistory = JSON.parse(localStorage.getItem('vnspo_cdn_race') || '{}');
							raceHistory[originalUrl] = {
								winner: winner.cdn,
								winnerUrl: winner.url,
								loadTime: winner.loadTime,
								timestamp: Date.now(),
								allResults: successful
							};
							localStorage.setItem('vnspo_cdn_race', JSON.stringify(raceHistory));
						} catch (e) {
							console.warn('[VNSPO] Cannot save race results:', e);
						}

						return winner;
					}

					console.error('[VNSPO CDN Race] All CDNs failed!');
					return null;
				}

				// Test LCP image on page load
				window.addEventListener('load', async () => {
					// Find LCP candidate (first large image in viewport)
					const images = Array.from(document.querySelectorAll('img[src]'));
					const lcpCandidate = images.find(img => {
						const rect = img.getBoundingClientRect();
						return rect.width * rect.height > 50000 && rect.top < window.innerHeight; // Large & visible
					});

					if (lcpCandidate) {
						const originalUrl = lcpCandidate.src;
						console.log('[VNSPO CDN Race] Testing LCP image:', originalUrl);
						await raceCDN(originalUrl);
					}
				});

				// Expose race function globally for manual testing
				window.vnspoCDNRace = raceCDN;

			})();
		</script>
		<?php
	}
}
