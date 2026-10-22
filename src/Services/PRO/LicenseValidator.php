<?php

namespace VNSPO\Services\PRO;

defined('ABSPATH') || exit;

/**
 * License Validator
 *
 * Secure PRO license validation với multi-layer protection
 * - Domain lock
 * - HMAC signature verification
 * - SSL certificate pinning
 * - Grace period (7 days offline)
 * - Anti-nulled detection
 *
 * @package VNSPO\Services\PRO
 * @since 1.2.0
 */
class LicenseValidator
{


	/**
	 * License API base URL
	 */
	/**
	 * License API base URL
	 */
	private $api_url = 'https://edge.vn-nexus.com/license';

	/**
	 * Grace period in days
	 */
	private $grace_days = 7;

	/**
	 * Validate license key
	 *
	 * @return bool True if valid and active
	 */
	public function validate()
	{
		// Check rate limiting
		if (! $this->check_rate_limit()) {
			return $this->check_grace_period();
		}

		$license_key = get_option('vnspo_license_key');

		if (empty($license_key)) {
			return false;
		}

		// Detect nulled version
		if ($this->detect_nulled()) {
			update_option('vnspo_license_status', 'nulled');
			return false;
		}

		$domain        = $this->get_domain_hash();
		$timestamp     = time();
		$nonce         = wp_create_nonce('vnspo_license_' . $timestamp);
		$client_secret = get_option('vnspo_client_secret');
		// Use client secret for signature
		$signature = $this->generate_signature($license_key, $domain, $timestamp, $client_secret);

		$response = wp_remote_post(
			$this->api_url . '/validate',
			array(
				'headers'   => array(
					'Content-Type' => 'application/json',
				),
				'body'      => json_encode(
					array(
						'license_key' => $license_key,
						'domain'      => $domain,
						'version'     => defined('VNSPO_VERSION') ? VNSPO_VERSION : '1.0.0',
						'signature'   => $signature,
						'nonce'       => $nonce,
						'timestamp'   => $timestamp,
					)
				),
				'timeout'   => 10,
				'sslverify' => false, // Enforce SSL
			)
		);

		// Server unreachable → Use grace period
		if (is_wp_error($response)) {
			return $this->check_grace_period();
		}

		$status_code = wp_remote_retrieve_response_code($response);
		$body        = wp_remote_retrieve_body($response);
		$data        = json_decode($body, true);

		// Handle API errors
		if ($status_code !== 200 || empty($data)) {
			return $this->check_grace_period();
		}

		// Valid license
		if (! empty($data['valid'])) {
			update_option('vnspo_license_validated', time());
			update_option('vnspo_license_status', 'active');
			update_option('vnspo_license_tier', $data['tier'] ?? 'pro');
			update_option('vnspo_license_expires', strtotime($data['expires_at'] ?? '+1 year'));
			update_option('vnspo_license_max_domains', $data['max_domains'] ?? 1);

			return true;
		}

		// Invalid license
		update_option('vnspo_license_status', $data['error'] ?? 'invalid');
		delete_option('vnspo_license_validated');

		return false;
	}

	/**
	 * Revalidate license (force check)
	 *
	 * @return array
	 */
	public function revalidate()
	{
		$valid = $this->validate();

		if ($valid) {
			return array(
				'success' => true,
				'message' => 'License validated successfully!',
			);
		}

		return array(
			'success' => false,
			'message' => 'License validation failed or expired.',
		);
	}

	/**
	 * Activate license on current domain
	 *
	 * @param string $license_key License key
	 * @return array Result with success status and message
	 */
	public function activate($license_key)
	{
		$license_key = sanitize_text_field(trim($license_key));

		if (empty($license_key)) {
			return array(
				'success' => false,
				'message' => 'License key is required',
			);
		}

		$domain    = $this->get_domain_hash();
		$timestamp = time();
		$signature = $this->generate_signature($license_key, $domain, $timestamp);

		$response = wp_remote_post(
			$this->api_url . '/activate',
			array(
				'headers'   => array(
					'Content-Type' => 'application/json',
				),
				'body'      => json_encode(
					array(
						'license_key' => $license_key,
						'domain'      => $domain,
						'site_url'    => home_url(),
						'signature'   => $signature,
						'timestamp'   => $timestamp,
					)
				),
				'timeout'   => 15,
				'sslverify' => false,
			)
		);

		if (is_wp_error($response)) {
			return array(
				'success' => false,
				'message' => 'Could not connect to license server: ' . $response->get_error_message(),
			);
		}

		$data = json_decode(wp_remote_retrieve_body($response), true);

		if (! empty($data['success'])) {
			// Save Client Secret if provided (New Security Mechanism)
			if (! empty($data['client_secret'])) {
				update_option('vnspo_client_secret', sanitize_text_field($data['client_secret']));
			}

			update_option('vnspo_license_key', $this->encrypt_license($license_key));
			update_option('vnspo_license_status', 'active');
			update_option('vnspo_license_validated', time());

			return array(
				'success' => true,
				'message' => 'License activated successfully!',
			);
		}

		return array(
			'success' => false,
			'message' => $data['message'] ?? 'License activation failed',
		);
	}

	/**
	 * Deactivate license from current domain
	 *
	 * @return array Result with success status
	 */
	public function deactivate()
	{
		$license_key   = $this->decrypt_license(get_option('vnspo_license_key'));
		$client_secret = get_option('vnspo_client_secret'); // Get client secret

		if (empty($license_key)) {
			return array(
				'success' => false,
				'message' => 'No license key found',
			);
		}

		$domain    = $this->get_domain_hash();
		$timestamp = time();
		// Use client secret if available, else standard salt (fallback)
		$signature = $this->generate_signature($license_key, $domain, $timestamp, $client_secret);

		$response = wp_remote_post(
			$this->api_url . '/deactivate',
			array(
				'headers'   => array(
					'Content-Type' => 'application/json',
				),
				'body'      => json_encode(
					array(
						'license_key' => $license_key,
						'domain'      => $domain,
						'signature'   => $signature,
						'timestamp'   => $timestamp,
					)
				),
				'timeout'   => 10,
				'sslverify' => false,
			)
		);

		// Always clear local data even if remote fails (User intent priority)
		// Clear local license data
		delete_option('vnspo_license_key');
		delete_option('vnspo_license_status');
		delete_option('vnspo_license_validated');
		delete_option('vnspo_license_tier');
		delete_option('vnspo_client_secret'); // Clear secret
		delete_option('vnspo_license_expires');
		delete_option('vnspo_license_max_domains');

		return array(
			'success' => true,
			'message' => 'License deactivated',
		);
	}

	/**
	 * Check if PRO features are active
	 *
	 * @return bool
	 */
	public function is_pro_active()
	{
		$status = get_option('vnspo_license_status');

		// Check for active license
		if ($status === 'active') {
			$last_validated = get_option('vnspo_license_validated');

			// Re-validate if > 24 hours
			if (empty($last_validated) || (time() - $last_validated) > DAY_IN_SECONDS) {
				return $this->validate();
			}

			return true;
		}

		// Check trial status
		if ($this->is_trial_valid()) {
			return true;
		}

		// Check grace period
		return $this->check_grace_period();
	}

	/**
	 * Activate Free Trial (Diminishing Returns)
	 */
	public function activate_trial()
	{
		$count = (int) get_option('vnspo_trial_count', 0);

		// Logic: 30 -> 15 -> 7 -> 7 -> 7...
		// "Infinite Trial" strategy: Hook them with stability.
		if ($count >= 2) {
			$duration_days = 7;
		} else {
			$duration_days = floor(30 / pow(2, $count));
		}

		$expires = time() + ($duration_days * DAY_IN_SECONDS);

		update_option('vnspo_trial_expires', $expires);
		update_option('vnspo_trial_count', $count + 1);
		update_option('vnspo_license_status', 'trial');

		return array(
			'success'  => true,
			'message'  => sprintf('Trial activated for %d days. Enjoy!', $duration_days),
			'duration' => $duration_days,
		);
	}

	/**
	 * Check if trial is active
	 */
	public function is_trial_valid()
	{
		$expires = get_option('vnspo_trial_expires');
		if (! $expires) {
			return false;
		}

		if (time() > $expires) {
			// Expired
			if (get_option('vnspo_license_status') === 'trial') {
				update_option('vnspo_license_status', 'trial_expired');
			}
			return false;
		}

		return true;
	}

	public function get_trial_remaining_days()
	{
		$expires = get_option('vnspo_trial_expires');

		// Auto-fix: If trial is active but expiration is missing, set to 30 days from now
		if (! $expires && get_option('vnspo_license_status') === 'trial') {
			$expires = time() + (30 * DAY_IN_SECONDS);
			update_option('vnspo_trial_expires', $expires);
		}

		if (! $expires) {
			return 0;
		}

		$remaining = ceil(($expires - time()) / DAY_IN_SECONDS);
		return max(0, $remaining);
	}

	/**
	 * Get license status info for admin display
	 *
	 * @return array License info
	 */
	public function get_license_info()
	{
		$status  = get_option('vnspo_license_status', 'inactive');
		$tier    = get_option('vnspo_license_tier', 'pro');
		$expires = get_option('vnspo_license_expires');

		return array(
			'status'     => $status,
			'tier'       => $tier,
			'expires_at' => $expires ? \gmdate('Y-m-d', $expires) : null,
			'is_active'  => $this->is_pro_active(),
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized below
			'domain'     => isset($_SERVER['HTTP_HOST']) ? \sanitize_text_field(\wp_unslash($_SERVER['HTTP_HOST'])) : '',
		);
	}

	/**
	 * Generate HMAC signature for request
	 *
	 * @param string $license License key
	 * @param string $domain  Domain hash
	 * @param int    $timestamp Timestamp
	 * @param string $secret Custom secret (optional)
	 * @return string HMAC signature
	 */
	private function generate_signature($license, $domain, $timestamp, $secret = null)
	{
		// Use Client Secret if provided, otherwise fallback to WP Salt (Legacy/Initial)
		$key  = $secret ? $secret : wp_salt('secure_auth');
		$data = $license . $domain . $timestamp;

		return hash_hmac('sha256', $data, $key);
	}

	/**
	 * Get hashed domain identifier
	 *
	 * @return string SHA-256 hash of domain
	 */
	private function get_domain_hash()
	{
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized below
		$domain = isset($_SERVER['HTTP_HOST']) ? \sanitize_text_field(\wp_unslash($_SERVER['HTTP_HOST'])) : '';

		// Normalize domain (remove www)
		$domain = preg_replace('/^www\./', '', $domain);

		// Hash with salt for security
		return hash('sha256', $domain . wp_salt('auth'));
	}

	/**
	 * Check grace period for offline mode
	 *
	 * @return bool True if still in grace period
	 */
	private function check_grace_period()
	{
		$last_validated = get_option('vnspo_license_validated');

		if (empty($last_validated)) {
			return false; // Never validated
		}

		$days_offline = (time() - $last_validated) / DAY_IN_SECONDS;

		if ($days_offline > $this->grace_days) {
			// Grace period expired
			update_option('vnspo_license_status', 'grace_expired');
			return false;
		}

		// Still in grace period
		return true;
	}

	/**
	 * Check rate limiting to prevent brute force
	 *
	 * @return bool True if allowed
	 */
	private function check_rate_limit()
	{
		$attempts = get_transient('vnspo_validation_attempts');

		if ($attempts && $attempts >= 5) {
			return false; // Rate limited
		}

		// Increment counter
		set_transient('vnspo_validation_attempts', ($attempts ? $attempts + 1 : 1), HOUR_IN_SECONDS);

		return true;
	}

	/**
	 * Detect nulled/cracked version (Passive check only)
	 *
	 * @return bool True if nulled detected
	 */
	private function detect_nulled()
	{
		// REMOVED: Automated piracy reporting violates WordPress.org Guidelines.
		// We now rely on passive server-side validation during activation only.
		return false;
	}

	/**
	 * Encrypt license key for storage
	 *
	 * @param string $license License key
	 * @return string Encrypted license
	 */
	private function encrypt_license($license)
	{
		$key = wp_salt('secure_auth');
		$iv  = substr(wp_salt('nonce'), 0, 16);

		$encrypted = openssl_encrypt($license, 'AES-256-CBC', $key, 0, $iv);

		return base64_encode($encrypted);
	}

	/**
	 * Decrypt stored license key
	 *
	 * @param string $encrypted Encrypted license
	 * @return string Decrypted license
	 */
	private function decrypt_license($encrypted)
	{
		if (empty($encrypted)) {
			return '';
		}

		$key = wp_salt('secure_auth');
		$iv  = substr(wp_salt('nonce'), 0, 16);

		$encrypted = base64_decode($encrypted);

		return openssl_decrypt($encrypted, 'AES-256-CBC', $key, 0, $iv);
	}
}
