<?php

namespace VNSPO\Services;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class LicenseManager {



	private $option_name = 'vnspo_license';
	private $api_url     = 'https://api.vn-nexus.com/v1/license/validate'; // Placeholder for future API

	public function __construct() {
		add_action( 'admin_init', array( $this, 'register_license_settings' ) );
	}

	public function register_license_settings() {
		register_setting( 'vnspo_options_group', $this->option_name, array( $this, 'sanitize_license' ) );
	}

	public function sanitize_license( $input ) {
		$new_input              = array();
		$new_input['key']       = isset( $input['key'] ) ? sanitize_text_field( $input['key'] ) : '';
		$new_input['status']    = 'invalid';
		$new_input['expires']   = '';
		$new_input['signature'] = '';

		if ( ! empty( $new_input['key'] ) ) {
			// ✅ SECURITY FIX: Mandatory API validation - NO offline bypass
			$validation = $this->validateWithAPI( $new_input['key'] );

			if ( $validation && ! empty( $validation['valid'] ) ) {
				$new_input['status']  = 'valid';
				$new_input['expires'] = $validation['expires'];

				// ✅ Store cryptographic signature to prevent tampering
				$new_input['signature'] = hash_hmac(
					'sha256',
					$new_input['key'] . get_site_url() . $new_input['expires'],
					wp_salt( 'auth' )
				);
			} else {
				// Log failed validation attempt
				error_log( 'VNSPO License: Validation failed for key: ' . substr( $new_input['key'], 0, 8 ) . '...' );
			}
		}

		return $new_input;
	}

	public static function is_pro() {
		// Forward to new LicenseValidator (Phase 4)
		if ( class_exists( '\\VNSPO\\Services\\PRO\\LicenseValidator' ) ) {
			$validator = new \VNSPO\Services\PRO\LicenseValidator();
			return $validator->is_pro_active();
		}

		$license = get_option( 'vnspo_license' );

		if ( empty( $license['status'] ) || $license['status'] !== 'valid' ) {
			return false;
		}

		// ✅ SECURITY: Verify signature to prevent manual DB tampering
		if ( empty( $license['signature'] ) || empty( $license['key'] ) ) {
			return false;
		}

		$expected_signature = hash_hmac(
			'sha256',
			$license['key'] . get_site_url() . ( $license['expires'] ?? '' ),
			wp_salt( 'auth' )
		);

		if ( ! hash_equals( $expected_signature, $license['signature'] ) ) {
			error_log( 'VNSPO Security: License signature mismatch - possible tampering detected' );
			return false;
		}

		// ✅ Check expiration
		if ( ! empty( $license['expires'] ) && $license['expires'] !== 'lifetime' ) {
			if ( strtotime( $license['expires'] ) < time() ) {
				return false;
			}
		}

		return true;
	}

	public static function get_license_data() {
		return get_option(
			'vnspo_license',
			array(
				'key'    => '',
				'status' => 'inactive',
			)
		);
	}

	/**
	 * Validate license key with API
	 *
	 * @param string $license_key License key to validate
	 * @return array|false Validation result or false on failure
	 */
	private function validateWithAPI( $license_key ) {
		// ✅ SECURITY FIX: Call real API with SSL verification
		$response = wp_remote_post(
			$this->api_url,
			array(
				'body'      => wp_json_encode(
					array(
						'license_key' => $license_key,
						'domain'      => get_site_url(),
						'version'     => defined( 'VNSPO_VERSION' ) ? VNSPO_VERSION : '1.0.0',
						'timestamp'   => time(),
					)
				),
				'headers'   => array(
					'Content-Type' => 'application/json',
					'User-Agent'   => 'VNSPO/' . ( defined( 'VNSPO_VERSION' ) ? VNSPO_VERSION : '1.0.0' ),
				),
				'timeout'   => 15,
				'sslverify' => true,  // ✅ CRITICAL: Always verify SSL
			)
		);

		if ( is_wp_error( $response ) ) {
			error_log( 'VNSPO License API Error: ' . $response->get_error_message() );
			return false;
		}

		$status_code = wp_remote_retrieve_response_code( $response );
		if ( $status_code !== 200 ) {
			return false;
		}

		$body = wp_remote_retrieve_body( $response );
		$data = json_decode( $body, true );

		if ( ! $data || ! isset( $data['valid'] ) ) {
			return false;
		}

		return $data;
	}
}
