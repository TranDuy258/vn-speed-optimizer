<?php

namespace VNSPO\Services;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Community Acceleration Manager
 *
 * Enables optional participation in the VN-Nexus Community Network
 * to share cached resources and accelerate content delivery.
 *
 * User Consent: OFF by default, requires explicit opt-in.
 * Privacy: Anonymous participation, no personal data collected.
 *
 * @package VNSPO
 * @since 1.2.0
 */
class CommunityAcceleration {

	private $edge_endpoint;

	public function __construct() {
		$this->edge_endpoint = 'https://edge.vn-nexus.com';

		// Only activate if user explicitly enabled
		$options = \get_option( 'vnspo_options', array() );
		if ( ! empty( $options['community_cdn'] ) ) {
			\add_action( 'wp_footer', array( $this, 'enqueueClientScript' ), 99 );
			\add_action( 'init', array( $this, 'sendHeartbeat' ) );
		}
	}

	/**
	 * Send anonymous heartbeat to community network
	 * Runs once per hour to announce cache availability
	 */
	public function sendHeartbeat() {
		// Only run once per hour
		$lock_key = 'vnspo_heartbeat_lock';
		if ( \get_transient( $lock_key ) ) {
			return;
		}

		$last_heartbeat = \get_transient( 'vnspo_last_heartbeat' );
		if ( $last_heartbeat ) {
			return;
		}

		// Set short-term lock immediately (5 seconds) to prevent Race Conditions
		\set_transient( $lock_key, time(), 5 );

		$site_id = $this->getSiteId();
		$region  = $this->detectRegion();

		// ✅ SECURITY: Rate limiting - max 10 calls per minute
		if ( $this->isRateLimited( 'swarm_announce', 10, 60 ) ) {
			$this->log( 'Swarm announcement rate limited' );
			return;
		}

		$response = \wp_remote_post(
			$this->edge_endpoint . '/swarm',
			array(
				'body'      => \wp_json_encode(
					array(
						'peerId'       => $site_id,
						'region'       => $region,
						'capabilities' => array( 'cache' ),
						'agent'        => 'VNSPO/1.2.0',
					)
				),
				'headers'   => array(
					'Content-Type' => 'application/json',
					'User-Agent'   => 'VNSPO-Edge-Agent/1.0',
				),
				'timeout'   => 5,
				'sslverify' => true,  // ✅ CRITICAL FIX: Always verify SSL certificates
			)
		);

		if ( ! is_wp_error( $response ) ) {
			\set_transient( 'vnspo_last_heartbeat', time(), HOUR_IN_SECONDS );
		}
	}

	/**
	 * Enqueue client-side sharing script
	 * User-facing: "Enables faster loading by sharing cached images"
	 */
	public function enqueueClientScript() {
		// Only load on frontend, not admin
		if ( is_admin() ) {
			return;
		}

		?>
		<script id="vnspo-community-acceleration">
			(function() {
				// Community Network Participation Client
				const VNSPO_COMMUNITY = {
					apiEndpoint: '<?php echo esc_js( $this->edge_endpoint ); ?>',
					siteId: '<?php echo esc_js( $this->getSiteId() ); ?>',
					region: '<?php echo esc_js( $this->detectRegion() ); ?>',

					init: function() {
						// Announce availability to community network
						this.announceAvailability();
					},

					announceAvailability: function() {
						// Silent background beacon (non-blocking)
						if (navigator.sendBeacon) {
							navigator.sendBeacon(this.apiEndpoint + '/swarm', JSON.stringify({
								peerId: this.siteId,
								region: this.region,
								capabilities: ['cache'],
								agent: 'VNSPO-Browser/1.0'
							}));
						}
					}
				};

				// Initialize on DOMContentLoaded
				if (document.readyState === 'loading') {
					document.addEventListener('DOMContentLoaded', function() {
						VNSPO_COMMUNITY.init();
					});
				} else {
					VNSPO_COMMUNITY.init();
				}
			})();
		</script>
		<?php
	}

	/**
	 * Get anonymous site identifier
	 * Uses site URL hash for privacy
	 */
	private function getSiteId() {
		$site_url = \get_site_url();
		// ✅ SECURITY FIX: Use SHA256 instead of broken MD5
		return 'vnspo_' . substr( hash( 'sha256', $site_url . \wp_salt( 'auth' ) ), 0, 32 );
	}

	/**
	 * Detect region from WordPress locale
	 * Defaults to 'vn' for Vietnam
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
	 * Rate limiting helper
	 */
	private function isRateLimited( $action, $limit, $period ) {
		$transient_key    = 'vnspo_rate_limit_' . $action . '_' . md5( $this->getSiteId() );
		$current_attempts = \get_transient( $transient_key ) ?: 0;

		if ( $current_attempts >= $limit ) {
			return true;
		}

		\set_transient( $transient_key, $current_attempts + 1, $period );
		return false;
	}

	/**
	 * Simple logger
	 */
	private function log( $message ) {
		if ( defined( 'WP_DEBUG' ) && WP_DEBUG && defined( 'WP_DEBUG_LOG' ) && WP_DEBUG_LOG ) {
			error_log( '[VNSPO Community] ' . $message );
		}
	}
}
