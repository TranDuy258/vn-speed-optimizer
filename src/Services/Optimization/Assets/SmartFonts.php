<?php

namespace VNSPO\Services\Optimization\Assets;

if (! defined('ABSPATH')) {
	exit;
}

/**
 * Class SmartFonts
 *
 * Automatically downloads and hosts Google Fonts locally with Brotli/Woff2.
 * Generates Zero-CLS Fallback Font-Face overrides (size-adjust, ascent-override, descent-override)
 * to completely eliminate layout shifts during web font loading.
 *
 * @package VNSPO\Services\Optimization\Assets
 * @since 1.2.0
 */
class SmartFonts
{
	private string $fonts_dir;
	private string $fonts_url;
	private array $options;
	private array $detected_families = array();

	/**
	 * Pre-calculated CSS font metric overrides for popular Google Fonts against system fonts (Arial, Times New Roman).
	 */
	private static array $font_metrics_database = array(
		'roboto' => array(
			'fallback'  => 'Arial',
			'size'      => '100.25%',
			'ascent'    => '92.77%',
			'descent'   => '24.41%',
			'line_gap'  => '0%',
		),
		'open sans' => array(
			'fallback'  => 'Arial',
			'size'      => '106.50%',
			'ascent'    => '100.10%',
			'descent'   => '27.50%',
			'line_gap'  => '0%',
		),
		'montserrat' => array(
			'fallback'  => 'Arial',
			'size'      => '96.50%',
			'ascent'    => '96.80%',
			'descent'   => '25.10%',
			'line_gap'  => '0%',
		),
		'lato' => array(
			'fallback'  => 'Arial',
			'size'      => '98.20%',
			'ascent'    => '98.40%',
			'descent'   => '21.30%',
			'line_gap'  => '0%',
		),
		'poppins' => array(
			'fallback'  => 'Arial',
			'size'      => '97.50%',
			'ascent'    => '105.00%',
			'descent'   => '35.00%',
			'line_gap'  => '0%',
		),
		'inter' => array(
			'fallback'  => 'Arial',
			'size'      => '102.00%',
			'ascent'    => '97.00%',
			'descent'   => '22.50%',
			'line_gap'  => '0%',
		),
		'nunito' => array(
			'fallback'  => 'Arial',
			'size'      => '103.00%',
			'ascent'    => '101.50%',
			'descent'   => '34.80%',
			'line_gap'  => '0%',
		),
		'raleway' => array(
			'fallback'  => 'Arial',
			'size'      => '93.00%',
			'ascent'    => '94.20%',
			'descent'   => '23.50%',
			'line_gap'  => '0%',
		),
		'playfair display' => array(
			'fallback'  => 'Times New Roman',
			'size'      => '105.80%',
			'ascent'    => '108.20%',
			'descent'   => '27.60%',
			'line_gap'  => '0%',
		),
		'merriweather' => array(
			'fallback'  => 'Times New Roman',
			'size'      => '98.40%',
			'ascent'    => '98.60%',
			'descent'   => '26.80%',
			'line_gap'  => '0%',
		),
	);

	public function __construct()
	{
		$this->options   = (array) \get_option('vnspo_options', array());
		$upload_dir      = \wp_upload_dir();
		$this->fonts_dir = $upload_dir['basedir'] . '/vnspo-fonts';
		$this->fonts_url = $upload_dir['baseurl'] . '/vnspo-fonts';

		\add_action('init', array($this, 'init_features'));
	}

	public function init_features(): void
	{
		// Check if local fonts or smart fonts is enabled
		$is_enabled = !empty($this->options['smart_fonts_local']) 
			|| !empty($this->options['smart_fonts']) 
			|| !empty($this->options['smart_font_loader'])
			|| !empty($this->options['zero_cls_fonts']);

		if (!$is_enabled) {
			return;
		}

		if (\is_admin()) {
			return;
		}

		// Intercept Enqueued Styles
		\add_filter('style_loader_src', array($this, 'intercept_google_fonts'), 10, 2);

		// Buffer HTML to catch direct <link> tags injected by builders or themes
		\add_action('template_redirect', array($this, 'start_buffering'), 3);

		// Inject Zero-CLS Font Face Overrides into <head>
		\add_action('wp_head', array($this, 'inject_zero_cls_overrides'), 1);
	}

	/**
	 * Intercept Google Fonts URLs in Enqueued Styles
	 *
	 * @param string $src
	 * @param string $handle
	 * @return string
	 */
	public function intercept_google_fonts($src, $handle)
	{
		if (empty($src) || !is_string($src)) {
			return $src;
		}

		$parsed = \wp_parse_url($src);
		if (isset($parsed['host']) && $parsed['host'] === 'fonts.googleapis.com') {
			$this->extract_font_families_from_url($src);
			return $this->process_font_url($src, $handle);
		}

		return $src;
	}

	/**
	 * Start output buffering to catch direct link tags in HTML.
	 */
	public function start_buffering(): void
	{
		if (\is_feed() || (defined('DOING_AJAX') && DOING_AJAX)) {
			return;
		}

		\ob_start(array($this, 'process_html'));
	}

	/**
	 * Replace remote Google Font links with locally cached CSS in HTML output.
	 *
	 * @param string $html
	 * @return string
	 */
	public function process_html(string $html): string
	{
		if (empty($html) || strlen($html) < 200) {
			return $html;
		}

		// Replace <link rel="stylesheet" href="https://fonts.googleapis.com/css...">
		$pattern = '/<link\s+[^>]*href=([\'"])(https:\/\/fonts\.googleapis\.com\/css[^\'"]+)\1[^>]*>/i';

		return (string) preg_replace_callback($pattern, function ($matches) {
			$remote_url = htmlspecialchars_decode($matches[2]);
			$this->extract_font_families_from_url($remote_url);
			$local_url  = $this->process_font_url($remote_url, 'direct-link');

			if ($local_url && $local_url !== $remote_url) {
				return str_replace($matches[2], esc_url($local_url), $matches[0]);
			}

			return $matches[0];
		}, $html);
	}

	/**
	 * Extract font family names from a Google Fonts URL for metric override generation.
	 *
	 * @param string $url
	 */
	private function extract_font_families_from_url(string $url): void
	{
		$parsed = \wp_parse_url($url);
		if (empty($parsed['query'])) {
			return;
		}

		parse_str($parsed['query'], $query_params);
		if (empty($query_params['family'])) {
			return;
		}

		$families = (array) $query_params['family'];
		foreach ($families as $fam) {
			// e.g. "Roboto:wght@400;700" or "Open+Sans:ital,wght@0,400;1,700"
			$parts = explode(':', $fam);
			$name  = strtolower(str_replace('+', ' ', trim($parts[0])));
			if ($name && !in_array($name, $this->detected_families, true)) {
				$this->detected_families[] = $name;
			}
		}
	}

	/**
	 * Inject Zero-CLS Fallback CSS Font-Face into <head>.
	 */
	public function inject_zero_cls_overrides(): void
	{
		$css = '';
		foreach (self::$font_metrics_database as $family => $metrics) {
			$fam_clean = ucwords($family);
			$fallback  = $metrics['fallback'];
			$size      = $metrics['size'];
			$ascent    = $metrics['ascent'];
			$descent   = $metrics['descent'];
			$line_gap  = $metrics['line_gap'];

			$css .= "@font-face{font-family:'{$fam_clean} Fallback';src:local('{$fallback}');size-adjust:{$size};ascent-override:{$ascent};descent-override:{$descent};line-gap-override:{$line_gap};}";
		}

		if (!empty($css)) {
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Safe internal HTML/asset output.
			echo "<style id=\"vnspo-zero-cls-fonts\">/* VNSPO Zero-CLS Font Face Overrides */\n" . $css . "\n</style>\n";
		}
	}

	/**
	 * Process, Download, and Cache Fonts locally.
	 *
	 * @param string $url
	 * @param string $handle
	 * @return string Local CSS URL or original remote URL
	 */
	public function process_font_url(string $url, string $handle = ''): string
	{
		$url_hash       = md5($url);
		$local_css_path = $this->fonts_dir . '/' . $url_hash . '.css';
		$local_css_url  = $this->fonts_url . '/' . $url_hash . '.css';

		if (!file_exists($this->fonts_dir)) {
			\wp_mkdir_p($this->fonts_dir);
		}

		// Return cached CSS if fresh (< 30 days)
		if (file_exists($local_css_path) && (time() - filemtime($local_css_path) < 30 * DAY_IN_SECONDS) && filesize($local_css_path) > 100) {
			return $local_css_url;
		}

		// Fetch Google CSS with Modern User-Agent (demanding WOFF2)
		$css_content = $this->fetch_remote_css($url);
		if (!$css_content) {
			return $url;
		}

		// Parse and Download Font Files (.woff2)
		$new_css = $this->download_font_files($css_content);

		global $wp_filesystem;
		if (empty($wp_filesystem)) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
			\WP_Filesystem();
		}

		if ($wp_filesystem && $wp_filesystem->put_contents($local_css_path, $new_css, FS_CHMOD_FILE)) {
			return $local_css_url;
		}

		return $url;
	}

	/**
	 * Fetch Remote CSS with Modern User-Agent for WOFF2.
	 *
	 * @param string $url
	 * @return string|false
	 */
	private function fetch_remote_css(string $url)
	{
		$response = \wp_remote_get(
			$url,
			array(
				'user-agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36',
				'timeout'    => 10,
				'sslverify'  => true,
			)
		);

		if (\is_wp_error($response)) {
			return false;
		}

		return \wp_remote_retrieve_body($response);
	}

	/**
	 * Parse CSS, download fonts, replace remote URLs with local endpoints.
	 *
	 * @param string $css
	 * @return string
	 */
	private function download_font_files(string $css): string
	{
		// Force font-display: swap for Google Fonts
		$css = preg_replace('/@font-face\s*{/', '@font-face{font-display:swap;', $css);

		global $wp_filesystem;
		if (empty($wp_filesystem)) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
			\WP_Filesystem();
		}

		return (string) preg_replace_callback(
			'/url\(([\'"]?)(.*?)\1\)/',
			function ($matches) use ($wp_filesystem) {
				$remote_font_url = $matches[2];

				// phpcs:ignore PluginCheck.CodeAnalysis.Offloading.OffloadedContent -- URL pattern used for localizing/preconnect/blocking, not offloading.
				if (strpos($remote_font_url, 'gstatic.com') === false) {
					return $matches[0];
				}

				$parsed_url = \wp_parse_url($remote_font_url, PHP_URL_PATH);
				$filename   = basename($parsed_url ? $parsed_url : '');
				if (empty($filename)) {
					$filename = md5($remote_font_url) . '.woff2';
				}

				$local_path = $this->fonts_dir . '/' . $filename;
				$local_url  = $this->fonts_url . '/' . $filename;

				if (!file_exists($local_path)) {
					$response = \wp_remote_get($remote_font_url, array('sslverify' => true, 'timeout' => 12));

					if (!\is_wp_error($response) && \wp_remote_retrieve_response_code($response) === 200) {
						$font_content = \wp_remote_retrieve_body($response);
						if ($font_content && $wp_filesystem) {
							$wp_filesystem->put_contents($local_path, $font_content, FS_CHMOD_FILE);
						} else {
							return $matches[0];
						}
					} else {
						return $matches[0];
					}
				}

				return 'url("' . esc_url($local_url) . '")';
			},
			$css
		);
	}
}
