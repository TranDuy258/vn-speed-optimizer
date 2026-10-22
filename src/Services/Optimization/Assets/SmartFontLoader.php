<?php

namespace VNSPO\Services\Optimization\Assets;

defined('ABSPATH') || exit;

class SmartFontLoader
{

	private $fonts_dir;
	private $fonts_url;

	public function __construct()
	{
		$upload_dir      = wp_upload_dir();
		$this->fonts_dir = $upload_dir['basedir'] . '/vnspo-fonts/';
		$this->fonts_url = $upload_dir['baseurl'] . '/vnspo-fonts/';

		// Hooks
		// We check the option in the hook callback to allow for dynamic enabling/disabling if needed
		add_action('wp_head', array($this, 'replace_google_fonts'), 1);
		add_filter('style_loader_tag', array($this, 'filter_style_tag'), 10, 2);
	}

	/**
	 * Check if feature is enabled
	 */
	public function is_enabled()
	{
		$options = get_option('vnspo_options_group');
		return ! empty($options['smart_fonts']);
	}

	/**
	 * Replace Google Fonts links
	 */
	public function replace_google_fonts()
	{
		if (! $this->is_enabled()) {
			return;
		}
		ob_start(array($this, 'replace_google_fonts_callback'));
	}

	/**
	 * Replace Google Fonts in HTML buffer
	 */
	public function replace_google_fonts_callback($html)
	{
		// Find all Google Fonts links
		if (preg_match_all('/<link[^>]+href=["\']([^"\']*fonts\.googleapis\.com[^"\']*)["\'][^>]*>/i', $html, $matches)) {
			foreach ($matches[1] as $index => $google_font_url) {
				// Download and host locally
				$local_css = $this->download_google_font($google_font_url);

				if ($local_css) {
					// Replace with local version
					// phpcs:ignore WordPress.WP.EnqueuedResources.NonEnqueuedStylesheet -- Dynamic font localization, cannot use wp_enqueue
					$local_link = '<link rel="stylesheet" href="' . esc_url($local_css) . '" media="all">';
					$html       = str_replace($matches[0][$index], $local_link, $html);
				}
			}
		}
		return $html;
	}

	/**
	 * Filter style tags
	 */
	public function filter_style_tag($tag, $handle)
	{
		if (! $this->is_enabled()) {
			return $tag;
		}

		// Check if it's a Google Fonts URL
		if (strpos($tag, 'fonts.googleapis.com') !== false) {
			if (preg_match('/href=["\']([^"\']+)["\']/', $tag, $matches)) {
				if (! empty($matches[1])) {
					$local_css = $this->download_google_font($matches[1]);

					if ($local_css) {
						$tag = str_replace($matches[1], $local_css, $tag);
					}
				}
			}
		}

		return $tag;
	}

	/**
	 * Download Google Font and create local CSS
	 */
	private function download_google_font($url)
	{
		// Ensure directory exists
		if (! file_exists($this->fonts_dir)) {
			wp_mkdir_p($this->fonts_dir);
		}

		// Generate hash for this font URL
		$url_hash = md5($url);
		$css_file = $this->fonts_dir . $url_hash . '.css';
		$css_url  = $this->fonts_url . $url_hash . '.css';

		// Return if already exists
		if (file_exists($css_file)) {
			return $css_url;
		}

		// Fetch Google Fonts CSS
		// Identify as a modern browser to get WOFF2
		$response = wp_remote_get(
			$url,
			array(
				'user-agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/90.0.4430.93 Safari/537.36',
				'timeout'    => 10,
				'sslverify'  => true,
			)
		);

		if (is_wp_error($response) || wp_remote_retrieve_response_code($response) !== 200) {
			return false;
		}

		$css_content = wp_remote_retrieve_body($response);

		// Extract font file URLs
		if (preg_match_all('/url\(([^)]+)\)/', $css_content, $font_urls) && ! empty($font_urls[1])) {
			// Download each font file
			foreach ($font_urls[1] as $font_url) {
				$font_url = trim($font_url, '\'"');

				// Generate local filename
				$path_parts      = \wp_parse_url($font_url);
				$font_filename   = basename($path_parts['path']);
				$local_font_path = $this->fonts_dir . $font_filename;
				$local_font_url  = $this->fonts_url . $font_filename;

				// Download font if not exists
				if (! file_exists($local_font_path)) {
					$font_content_response = wp_remote_get($font_url, array('sslverify' => true));
					$font_content          = wp_remote_retrieve_body($font_content_response);

					if (! is_wp_error($font_content_response) && ! empty($font_content)) {
						// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Downloading font file
						file_put_contents($local_font_path, $font_content);
					}
				}

				// Replace URL in CSS
				if (file_exists($local_font_path)) {
					$css_content = str_replace($font_url, $local_font_url, $css_content);
				}
			}
		}

		// Add font-display: swap if missing
		if (strpos($css_content, 'font-display') === false) {
			$css_content = preg_replace(
				'/(@font-face\s*\{[^}]*)(font-style[^;]+;)/i',
				'$1$2 font-display: swap;',
				$css_content
			);
		}

		// Save local CSS file
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Saving processed font CSS
		file_put_contents($css_file, $css_content);

		return $css_url;
	}
}
