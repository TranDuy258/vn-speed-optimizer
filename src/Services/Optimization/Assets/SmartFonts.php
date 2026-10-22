<?php

namespace VNSPO\Services\Optimization\Assets;

if (! defined('ABSPATH')) {
	exit;
}

/**
 * Class SmartFonts
 *
 * Automatically downloads and monitors Google Fonts locally.
 * Eliminates external DNS lookups (PSI) and improves GDPR compliance.
 *
 * @package VNSPO\Services
 * @since 1.2.0
 */
class SmartFonts
{


	private $fonts_dir;
	private $fonts_url;

	public function __construct()
	{
		$upload_dir      = wp_upload_dir();
		$this->fonts_dir = $upload_dir['basedir'] . '/vnspo-fonts';
		$this->fonts_url = $upload_dir['baseurl'] . '/vnspo-fonts';

		add_action('init', array($this, 'init_features'));
	}

	public function init_features()
	{
		$options = get_option('vnspo_options', array());

		// Only run if Smart Fonts (Local) is enabled
		if (empty($options['smart_fonts_local'])) {
			return;
		}

		// Intercept Styles
		add_filter('style_loader_src', array($this, 'intercept_google_fonts'), 10, 2);
	}

	/**
	 * Intercept Google Fonts URLs in Enqueued Styles
	 */
	public function intercept_google_fonts($src, $handle)
	{
		$parsed = wp_parse_url($src);
		if (isset($parsed['host']) && $parsed['host'] === 'fonts.googleapis.com') {
			return $this->process_font_url($src, $handle);
		}
		return $src;
	}

	/**
	 * Process, Download, and Cache Fonts
	 */
	private function process_font_url($url, $handle)
	{
		// Create hash for caching
		$url_hash       = md5($url);
		$local_css_path = $this->fonts_dir . '/' . $url_hash . '.css';
		$local_css_url  = $this->fonts_url . '/' . $url_hash . '.css';

		// Create directory if not exists
		if (! file_exists($this->fonts_dir)) {
			wp_mkdir_p($this->fonts_dir);
		}

		// Return cached CSS if exists
		if (file_exists($local_css_path)) {
			return $local_css_url;
		}

		// Fetch Google CSS (imitating Modern Browser for WOFF2)
		$css_content = $this->fetch_remote_css($url);
		if (! $css_content) {
			return $url; // Fail silently to remote
		}

		// Parse and Download Font Files
		$new_css = $this->download_font_files($css_content);

		// Save local CSS
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Caching processed Google Fonts CSS
		if (file_put_contents($local_css_path, $new_css)) {
			return $local_css_url;
		}

		return $url;
	}

	/**
	 * Fetch Remote CSS with User-Agent
	 */
	private function fetch_remote_css($url)
	{
		$response = wp_remote_get(
			$url,
			array(
				'user-agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36', // Req WOFF2
				'timeout'    => 10,
				'sslverify'  => false, // Google certs are trusted, but sometimes fail in local/dev envs. Set true in prod strict.
			)
		);

		if (is_wp_error($response)) {
			return false;
		}
		return wp_remote_retrieve_body($response);
	}

	/**
	 * Parse CSS, download fonts, replace URLs
	 */
	private function download_font_files($css)
	{
		// Parsing CSS to replace URLs and fix font-display
		$css = preg_replace('/@font-face\s*{/', '@font-face{font-display:swap;', $css);

		// Regex to find url(...)
		return preg_replace_callback(
			'/url\(([\'"]?)(.*?)\1\)/',
			function ($matches) {
				$remote_font_url = $matches[2];

				// Only process Google Fonts binaries
				if (strpos($remote_font_url, 'gstatic.com') === false) {
					return $matches[0];
				}

				// Filename: font-family-version.woff2 (Simplified)
				$filename = basename(wp_parse_url($remote_font_url, PHP_URL_PATH));

				// Download file
				$local_path = $this->fonts_dir . '/' . $filename;
				$local_url  = $this->fonts_url . '/' . $filename;

				if (! file_exists($local_path)) {
					// Use WP HTTP API instead of file_get_contents
					$response = wp_remote_get($remote_font_url, array('sslverify' => false));

					if (! is_wp_error($response) && wp_remote_retrieve_response_code($response) === 200) {
						$font_content = wp_remote_retrieve_body($response);
						if ($font_content) {
							// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Downloading Google Font file
							file_put_contents($local_path, $font_content);
						} else {
							return $matches[0]; // Fail fallback
						}
					} else {
						return $matches[0]; // Fail fallback
					}
				}

				return 'url("' . $local_url . '")';
			},
			$css
		);
	}
}
