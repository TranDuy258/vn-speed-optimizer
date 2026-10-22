<?php

/**
 * AvatarAltText Service
 *
 * Auto-generates alt text for avatars when missing
 * Inspired by Rank Math Pro Image SEO (class-image-seo-pro.php:270-325)
 *
 * @package VNSPO
 */

namespace VNSPO\Services\Media;

defined('ABSPATH') || exit;

class AvatarAltText
{


	/**
	 * Boot the service
	 */
	public function boot()
	{
		$options = get_option('vnspo_options', array());

		if (empty($options['avatar_alt_text'])) {
			return;
		}

		// Hook into avatar generation
		add_filter('get_avatar', array($this, 'add_missing_alt'), 99, 6);
	}

	/**
	 * Add alt attribute for avatars if missing
	 *
	 * @param string $avatar       Avatar HTML.
	 * @param mixed  $id_or_email  User ID or email.
	 * @param int    $size         Avatar size.
	 * @param string $default      Default avatar.
	 * @param string $alt          Alt text.
	 * @param array  $args         Additional args.
	 * @return string Modified avatar HTML.
	 */
	public function add_missing_alt($avatar, $id_or_email, $size, $default, $alt, $args)
	{
		// Skip in admin
		if (is_admin()) {
			return $avatar;
		}

		// If already has alt, skip
		if (! empty($alt)) {
			return $avatar;
		}

		// Extract existing attributes
		if (! preg_match('/<img ([^>]+)\/?>/i', $avatar, $matches)) {
			return $avatar;
		}

		// Check if alt already exists in attributes
		if (preg_match('/alt=["\']([^"\']*)["\']/', $matches[1])) {
			return $avatar;
		}

		// Generate alt text based on user info
		$new_alt = $this->generate_alt_text($id_or_email);

		if (empty($new_alt)) {
			return $avatar;
		}

		// Insert alt attribute
		$new_avatar = str_replace('<img ', '<img alt="' . esc_attr($new_alt) . '" ', $avatar);

		return $new_avatar;
	}

	/**
	 * Generate alt text from user info
	 *
	 * @param mixed $id_or_email User identifier.
	 * @return string Alt text.
	 */
	private function generate_alt_text($id_or_email)
	{
		$user = null;

		// Handle WP_Comment object
		if (is_a($id_or_email, 'WP_Comment')) {
			/* translators: %s: Author name */
			return sprintf(__('Avatar of %s', 'vn-speed-optimizer'), $id_or_email->comment_author);
		}

		// Handle user ID
		if (is_int($id_or_email)) {
			$user = get_user_by('id', $id_or_email);
		}

		// Handle email
		if (is_string($id_or_email) && is_email($id_or_email)) {
			$user = get_user_by('email', $id_or_email);
		}

		// Generate alt text
		if (is_a($user, 'WP_User')) {
			$display_name = $user->get('display_name');
			/* translators: %s: User display name */
			return sprintf(__('Avatar of %s', 'vn-speed-optimizer'), $display_name);
		}

		// Fallback for string (comment author name)
		if (is_string($id_or_email)) {
			/* translators: %s: Author name */
			return sprintf(__('Avatar of %s', 'vn-speed-optimizer'), $id_or_email);
		}

		return __('User avatar', 'vn-speed-optimizer');
	}
}
