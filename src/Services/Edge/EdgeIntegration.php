<?php

namespace VNSPO\Services\Edge;

use VNSPO\Core\WhitepaperSpecs;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class EdgeIntegration
 *
 * Handles secure communication with the VN-Nexus Edge Network (Cloudflare Workers).
 * Implements the security protocol defined in Whitepaper v1.0 Section 4.
 *
 * @since 1.2.0
 */
class EdgeIntegration {


	const EDGE_ENDPOINT = 'https://edge.vn-nexus.com';

	private $site_id;
	private $api_secret;

	public function __construct() {
		$this->initialize_identities();
	}

	/**
	 * Get the configured Edge Endpoint
	 */
	public function get_endpoint() {
		return self::EDGE_ENDPOINT;
	}

	/**
	 * Setup Site ID and API Secret
	 * Uses WordPress salts to ensure unique, persistent identity without storing secrets in DB clearly.
	 */
	private function initialize_identities() {
		$site_url = \get_site_url();
		$salt     = \wp_salt( 'auth' );

		// Site ID (Public Identity)
		$this->site_id = 'vnspo_' . substr( hash( 'sha256', $site_url . $salt ), 0, 16 );

		// API Secret (Private Key for Signing)
		// In a real SaaS, this would be exchanged during registration.
		// For Defensive Publication / PoC, we derive it deterministically.
		$this->api_secret = hash( 'sha256', $salt . $site_url . WhitepaperSpecs::DOCUMENT_HASH );
	}

	/**
	 * Sign a payload for API request (HMAC-SHA256)
	 * Whitepaper Section 4.1
	 *
	 * @param array $payload
	 * @return string Signature
	 */
	public function sign_payload( $payload ) {
		$data = json_encode( $payload );
		return hash_hmac( 'sha256', $data, $this->api_secret );
	}

	/**
	 * Get Headers for API Request
	 *
	 * @return array
	 */
	public function get_auth_headers() {
		$timestamp = time();
		$payload   = array(
			'site_id' => $this->site_id,
			'ts'      => $timestamp,
		);
		$signature = $this->sign_payload( $payload );

		return array(
			'X-VN-Site-ID'   => $this->site_id,
			'X-VN-Timestamp' => $timestamp,
			'X-VN-Signature' => $signature,
			'User-Agent'     => 'VNSPO-Plugin/' . VNSPO_VERSION,
		);
	}

	/**
	 * Check connection to Edge
	 *
	 * @return bool|WP_Error
	 */
	public function test_connection() {
		$response = \wp_remote_get(
			self::EDGE_ENDPOINT . '/vnmesh/v1/health',
			array(
				'headers' => $this->get_auth_headers(),
				'timeout' => 5,
			)
		);

		if ( \is_wp_error( $response ) ) {
			return $response;
		}

		$code = \wp_remote_retrieve_response_code( $response );
		return $code >= 200 && $code < 300;
	}
}
