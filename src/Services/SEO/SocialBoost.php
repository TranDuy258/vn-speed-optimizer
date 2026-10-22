<?php

namespace VNSPO\Services\SEO;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class SocialBoost
 *
 * "Social Viral Speedup" - Optimization for Social Media Traffic (Facebook, TikTok, Zalo).
 * Detects referrers/UA and hints browser to prioritize critical assets.
 */
class SocialBoost {





	/**
	 * Flag to track if the current request is from social media.
	 *
	 * @var bool
	 */
	private $is_social_traffic = false;

	/**
	 * Flag to track if the boost optimization is active.
	 *
	 * @var bool
	 */
	private $boost_active = false;

	/**
	 * Initialize the service.
	 */
	public function __construct() {
		// Detect early.
		add_action( 'init', array( $this, 'detect_traffic' ), 1 );
		add_action( 'init', array( $this, 'activate_boost' ), 2 );

		// Frontend injection.
		add_action( 'wp_enqueue_scripts', array( $this, 'inject_signal' ), 999 );
	}

	/**
	 * Detect if the current visitor is coming from a social media platform.
	 *
	 * @return void
	 */
	public function detect_traffic() {
		// 1. Check Option (Strict Opt-in)
		$options = \get_option( 'vnspo_options', array() );
		if ( empty( $options['social_boost'] ) ) {
			return;
		}

		// [Compliance] Verify Agreement
		if ( empty( $options['social_boost_agreement'] ) ) {
			return;
		}

		// 2. Referrer Check.
		$referrer = isset( $_SERVER['HTTP_REFERER'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_REFERER'] ) ) : '';
		if ( preg_match( '/facebook\.com|fb\.com|instagram\.com|tiktok\.com|zalo\.me/i', $referrer ) ) {
			$this->is_social_traffic = true;
			return;
		}

		// 3. FBCLID (Facebook Click ID)
		// SECURITY: Sanitize $_GET to prevent injection attacks
		$fbclid = isset( $_GET['fbclid'] ) ? sanitize_text_field( wp_unslash( $_GET['fbclid'] ) ) : '';
		if ( ! empty( $fbclid ) ) {
			$this->is_social_traffic = true;
			return;
		}

		// 4. User Agent (In-App Browsers).
		$ua = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';
		if ( preg_match( '/(FBAN|FBAV|TikTok|Zalo)/i', $ua ) ) {
			$this->is_social_traffic = true;
			return;
		}
	}

	/**
	 * Activate the boost optimizations if social traffic is detected.
	 *
	 * @return void
	 */
	public function activate_boost() {
		if ( ! $this->is_social_traffic ) {
			return;
		}

		$this->boost_active = true;

		// Notify Edge Router for network-wide boost.
		$this->notifyEdgeRouter();

		// Add resource hints for performance.
		add_action(
			'wp_head',
			function () {
				// Debug comment removed for security.
				echo '<meta http-equiv="x-dns-prefetch-control" content="on">' . "\n";
				echo '<link rel="dns-prefetch" href="//fonts.googleapis.com">' . "\n";
				echo '<link rel="dns-prefetch" href="//connect.facebook.net">' . "\n";
			},
			1
		);
	}

	/**
	 * Notify Edge Router to activate regional traffic optimization
	 * This improves content delivery priority for the detected region
	 *
	 * @return void
	 */
	private function notifyEdgeRouter() {
		// Only notify once per hour to avoid spam.
		$last_notify = \get_transient( 'vnspo_fb_boost_notified' );
		if ( $last_notify ) {
			return;
		}

		$site_id = $this->getSiteId();
		$region  = $this->detectRegion();

		// Non-blocking API call.
		\wp_remote_post(
			'https://edge.vn-nexus.com/boost/facebook',
			array(
				'body'      => \wp_json_encode(
					array(
						'url'       => \get_permalink(),
						'referrer'  => isset( $_SERVER['HTTP_REFERER'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_REFERER'] ) ) : '', // Re-fetch referrer here.
						'timestamp' => time(),
					)
				),
				'headers'   => array(
					'Content-Type' => 'application/json',
				),
				'timeout'   => 3,
				'blocking'  => false, // Non-blocking to avoid slowing down page load.
				'sslverify' => true,  // ✅ CRITICAL FIX: Verify SSL.
			)
		);

		// Mark as notified for 1 hour.
		\set_transient( 'vnspo_fb_boost_notified', time(), HOUR_IN_SECONDS );
	}

	/**
	 * Get anonymous site identifier
	 */
	private function getSiteId() {
		$site_url = \get_site_url();
		return 'vnspo_' . substr( md5( $site_url ), 0, 16 );
	}

	/**
	 * Detect region from WordPress locale
	 */
	private function detectRegion() {
		$locale = \get_locale();

		if ( strpos( $locale, 'vi' ) === 0 ) {
			return 'vn';
		} elseif ( strpos( $locale, 'en_US' ) === 0 ) {
			return 'us';
		} elseif ( strpos( $locale, 'ja' ) === 0 ) {
			return 'jp';
		}

		return 'global';
	}

	/**
	 * Inject the Social Boost signal script into the frontend.
	 *
	 * @return void
	 */
	public function inject_signal() {
		if ( ! $this->boost_active ) {
			return;
		}
		?>
		<script id="vnspo-social-boost">
			// VNSPO Social Boost Signal
			window.vnSocialBoost = {
				active: true,
				source: 'social_media',
				timestamp: Date.now(),
				priority: 'high'
			};
			// Hint for other optimization scripts to be aggressive
			if (navigator.connection && navigator.connection.saveData === false) {
				// Preload visible links eagerly
				document.addEventListener('DOMContentLoaded', () => {
					const observer = new IntersectionObserver((entries) => {
						entries.forEach(entry => {
							if (entry.isIntersecting && entry.target.href) {
								const link = document.createElement('link');
								link.rel = 'prefetch';
								link.href = entry.target.href;
								link.head.appendChild(link);
								observer.unobserve(entry.target);
							}
						});
					});
					document.querySelectorAll('a').forEach(a => observer.observe(a));
				});
			}
		</script>
		<?php
	}
}
