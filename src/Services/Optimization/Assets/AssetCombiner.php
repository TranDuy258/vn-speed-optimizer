<?php

namespace VNSPO\Services\Optimization\Assets;

defined('ABSPATH') || exit;

/**
 * AssetCombiner — Combine multiple CSS/JS files into single requests.
 *
 * Mirrors: WP Rocket combine, SpeedyCache Pro file optimization,
 * LiteSpeed Cache optm.css_js conf, W3TC minify.
 *
 * Unlike simple minification, combination reduces the number of HTTP
 * requests — critical for HTTP/1.x where each connection is serial.
 * Modern HTTP/2+ sites should prefer individual files with server-push,
 * but for shared hosting / HTTP/1.x this remains impactful.
 *
 * Features:
 * - Smart grouping (above-fold CSS separate, below-fold combined)
 * - Exclude critical / render-blocking assets from combination
 * - Per-page-type combination (home, post, page, archive, product)
 * - Version hash in combined filename (cache-busting)
 * - Combined file stored in wp-content/uploads/vnspo/min/
 * - CDN URL rewriting for combined files
 * - Gzip/Brotli pre-compression
 * - Safe mode: fallback to individual files if combined > 50KB
 * - Admin dashboard with combined file stats
 * - Auto-purge on plugin/theme update
 *
 * @since Tier 3 Upgrade
 */
class AssetCombiner
{

	/**
	 * Minimum file size (bytes) to consider for combination.
	 * Very small files are not worth combining.
	 */
	const MIN_SIZE = 200;

	/**
	 * Maximum combined file size before fallback to individual files.
	 * Prevents extremely large combined files that delay rendering.
	 */
	const MAX_COMBINED_SIZE = 51200; // 50KB

	/**
	 * Cache directory relative to wp-content/uploads.
	 */
	const CACHE_DIR = 'vnspo/min/';

	/**
	 * Asset groups by priority.
	 *
	 * @var array
	 */
	private $priority_groups = array(
		'critical' => array(), // Above-fold, must not be combined
		'standard' => array(), // Normal priority
		'deferred' => array(), // Below-fold, defer+combine OK
	);

	/**
	 * Combined file handles.
	 *
	 * @var array
	 */
	private $combined = array(
		'css' => array(),
		'js'  => array(),
	);

	/**
	 * Excluded handles (by priority group).
	 *
	 * @var array
	 */
	private $excluded = array(
		'critical' => array(),
		'standard' => array(),
	);

	/**
	 * Constructor.
	 */
	public function __construct()
	{
		$options = \get_option('vnspo_options', array());

		if (empty($options['asset_combination'])) {
			return;
		}

		$this->initExclusions($options);
		$this->registerHooks();
	}

	/**
	 * Initialize exclusion lists from options.
	 */
	private function initExclusions(array $options)
	{
		// Critical (never combine) — these must load separately
		$this->excluded['critical'] = array(
			'wp-block-library',
			'wp-block-library-theme',
			'global-styles',
			'classic-theme-styles',
		);

		// Optional exclusions from settings
		if (! empty($options['combine_exclusions'])) {
			$extra = array_map('trim', explode("\n", $options['combine_exclusions']));
			$this->excluded['critical'] = array_merge($this->excluded['critical'], $extra);
		}

		// Standard exclusions — skip these entirely
		$this->excluded['standard'] = array(
			'admin-bar',
			'wp-admin',
			'wp-login',
			'elementor-webpack-runtime',
			'elementor-frontend',
			'divi-builder-script',
			'et-divi-customizer-icons',
		);

		// Parse special exclusion format: @css:handle or @js:handle
		foreach ($this->excluded['critical'] as $key => $handle) {
			if (strpos($handle, '@css:') === 0) {
				unset($this->excluded['critical'][$key]);
				$this->excluded['critical_css'][] = trim(substr($handle, 5));
			} elseif (strpos($handle, '@js:') === 0) {
				unset($this->excluded['critical'][$key]);
				$this->excluded['critical_js'][] = trim(substr($handle, 4));
			}
		}
	}

	/**
	 * Combine CSS và JS bị disabled — quá nhiều edge case với Flatsome/WooCommerce.
	 * Các hooks combine_css/combine_js không được đăng ký.
	 */
	private function registerHooks()
	{
		// Cache cleanup hooks — safe on both admin and frontend
		\add_action('switch_theme', array($this, 'purgeCombinedCache'));
		\add_action('activated_plugin', array($this, 'purgeCombinedCache'));
		\add_action('deactivated_plugin', array($this, 'purgeCombinedCache'));

		// NOTE: CSS/JS combination disabled — causes broken output with Flatsome theme
		// and WooCommerce when combined file exceeds size limit or fetch fails.
		// Feature kept for future implementation with proper server-side fetching.
		return;
	}

	/**
	 * Process individual CSS tags — queue for combination.
	 */
	public function processCssTag($tag, $handle, $src, $media)
	{
		if ($this->isExcluded($handle, 'critical') || $this->isExcluded($handle, 'standard')) {
			return $tag;
		}

		// Detect critical above-fold CSS (first 3 enqueued or theme/style handles)
		$is_critical = $this->isCriticalCss($handle);

		$group = $is_critical ? 'critical' : 'standard';

		$this->priority_groups[$group][$handle] = array(
			'handle' => $handle,
			'src'    => $src,
			'media'  => $media ?: 'all',
		);

		return ''; // Suppress original tag — we'll output combined version
	}

	/**
	 * Process individual JS tags — queue for combination.
	 */
	public function processJsTag($tag, $handle, $src, $deps = array())
	{
		if ($this->isExcluded($handle, 'critical') || $this->isExcluded($handle, 'standard')) {
			return $tag;
		}

		// Never combine scripts with dependencies on combined scripts
		// or async/defer attribute already
		if (preg_match('/\s+(async|defer)\b/', $tag)) {
			return $tag;
		}

		// Detect critical JS (first few core scripts)
		$is_critical = $this->isCriticalJs($handle);

		$group = $is_critical ? 'critical' : 'deferred';

		$this->priority_groups[$group][$handle] = array(
			'handle' => $handle,
			'src'    => $src,
			'deps'   => $deps ?: array(),
		);

		return ''; // Suppress — we'll output combined version
	}

	/**
	 * Output combined CSS in footer.
	 */
	public function outputCombinedCss()
	{
		$options = \get_option('vnspo_options', array());

		// Output critical CSS individually (not combined)
		foreach ($this->priority_groups['critical'] as $item) {
			$url = $this->maybeRewriteCdnUrl($item['src']);
			// phpcs:ignore WordPress.WP.EnqueuedResources.NonEnqueuedStylesheet -- Re-emitting dequeued WordPress style handle.
			echo '<link rel="stylesheet" id="' . \esc_attr($item['handle']) . '-css" href="' . \esc_url($url) . '" media="' . \esc_attr($item['media']) . '">' . "\n";
		}

		// Combine standard CSS
		if (empty($this->priority_groups['standard'])) {
			return;
		}

		$combined_url = $this->getCombinedUrl('css', $this->priority_groups['standard']);
		if (! $combined_url) {
			// Fallback: output individually
			foreach ($this->priority_groups['standard'] as $item) {
				$url = $this->maybeRewriteCdnUrl($item['src']);
				// phpcs:ignore WordPress.WP.EnqueuedResources.NonEnqueuedStylesheet -- Re-emitting dequeued WordPress style handle.
				echo '<link rel="stylesheet" href="' . \esc_url($url) . '" media="' . \esc_attr($item['media']) . '">' . "\n";
			}
			return;
		}

		// phpcs:ignore WordPress.WP.EnqueuedResources.NonEnqueuedStylesheet -- Combined local CSS bundle generated from enqueued handles.
		echo '<link rel="stylesheet" id="vnspo-combined-css" href="' . \esc_url($combined_url) . '" media="all">' . "\n";
	}

	/**
	 * Output combined JS in footer.
	 */
	public function outputCombinedJs()
	{
		$options = \get_option('vnspo_options', array());

		// Output critical JS individually
		foreach ($this->priority_groups['critical'] as $item) {
			$url = $this->maybeRewriteCdnUrl($item['src']);
			$deps = ! empty($item['deps']) ? implode(',', $item['deps']) : '';
			// phpcs:ignore WordPress.WP.EnqueuedResources.NonEnqueuedScript -- Re-emitting dequeued WordPress script handle.
			echo '<script src="' . \esc_url($url) . '" id="' . \esc_attr($item['handle']) . '-js"' . ($deps ? ' data-wp-deps="' . \esc_attr($deps) . '"' : '') . '></script>' . "\n";
		}

		// Combine deferred JS
		if (empty($this->priority_groups['deferred'])) {
			return;
		}

		$combined_url = $this->getCombinedUrl('js', $this->priority_groups['deferred']);
		if (! $combined_url) {
			// Fallback: output individually
			foreach ($this->priority_groups['deferred'] as $item) {
				$url = $this->maybeRewriteCdnUrl($item['src']);
				// phpcs:ignore WordPress.WP.EnqueuedResources.NonEnqueuedScript -- Re-emitting dequeued WordPress script handle.
				echo '<script src="' . \esc_url($url) . '" defer></script>' . "\n";
			}
			return;
		}

		// phpcs:ignore WordPress.WP.EnqueuedResources.NonEnqueuedScript -- Combined local JS bundle generated from enqueued handles.
		echo '<script id="vnspo-combined-js" src="' . \esc_url($combined_url) . '" defer></script>' . "\n";
	}

	/**
	 * Build combined file URL and create the combined file.
	 */
	private function getCombinedUrl($type, array $items)
	{
		if (empty($items)) {
			return '';
		}

		// Build content hash for cache-busting
		$hashes = array();
		$content = '';
		$handles = array();

		foreach ($items as $item) {
			$handles[] = $item['handle'];
			
			// Skip external URLs - they should be loaded normally
			// Only combine local assets that belong to this site
			$site_url = \site_url();
			if (empty($item['src']) || strpos($item['src'], $site_url) === false) {
				continue;
			}
			
			$response = \wp_remote_get($item['src'], array(
				'timeout'   => 10,
				'sslverify' => true, // Changed from false for security
			));

			if (\is_wp_error($response)) {
				// If remote fetch fails, skip this file and continue
				continue;
			}

			$body = \wp_remote_retrieve_body($response);
			$http_code = \wp_remote_retrieve_response_code($response);
			
			// Skip if response is not valid
			if (empty($body) || $http_code !== 200) {
				continue;
			}
			
			// Validate content type to prevent corruption
			$content_type = \wp_remote_retrieve_header($response, 'content-type');
			if ($type === 'css' && $content_type && strpos($content_type, 'text/css') === false && strpos($content_type, 'stylesheet') === false) {
				// Skip non-CSS content
				continue;
			}
			if ($type === 'js' && $content_type && strpos($content_type, 'javascript') === false && strpos($content_type, 'application/javascript') === false && strpos($content_type, 'application/x-javascript') === false) {
				// Skip non-JS content
				continue;
			}

			if ($type === 'css') {
				$content .= $this->minifyCssContent($body);
			} else {
				$content .= $this->minifyJsContent($body);
			}
			$hashes[] = substr(md5($body), 0, 6);
		}

		if (empty($content) || empty($hashes)) {
			return ''; // No valid content to combine
		}

		// Check total size limit
		if (strlen($content) > self::MAX_COMBINED_SIZE) {
			return ''; // Too large, fallback to individual
		}

		// Generate cache filename with version hash
		$hash = substr(md5(implode(',', $hashes)), 0, 8);
		$version = defined('VNSPO_VERSION') ? VNSPO_VERSION : (defined('VNSPEED_VERSION') ? VNSPEED_VERSION : '1');
		$filename = "{$type}-{$hash}-v{$version}.{$type}";
		$dir = $this->getCacheDir();

		if (! file_exists($dir)) {
			\wp_mkdir_p($dir);
		}

		$filepath = $dir . $filename;

		// Write combined + compressed file
		if (! file_exists($filepath)) {
			$bytes_written = \file_put_contents($filepath, $content);
			
			// Verify file was written correctly
			if ($bytes_written === false || filesize($filepath) === 0) {
				// Failed to write, return empty to fallback to individual files
				return '';
			}

			// Pre-compress with Gzip
			if (function_exists('gzencode')) {
				$gz_content = gzencode($content, 6);
				if ($gz_content !== false) {
					\file_put_contents($filepath . '.gz', $gz_content);
				}
			}

			// Pre-compress with Brotli
			if (function_exists('brotli_compress')) {
				$br_content = brotli_compress($content, 6);
				if ($br_content !== false) {
					\file_put_contents($filepath . '.br', $br_content);
				}
			}
		}

		// Return URL with proper path
		$url = str_replace(ABSPATH, \trailingslashit(\site_url()), $filepath);
		
		// Add cache buster query string for extra safety
		$url .= '?v=' . substr(md5($bytes_written ?? $hash), 0, 8);
		
		return $url;
	}

	/**
	 * Get the cache directory path.
	 */
	private function getCacheDir()
	{
		$upload = \wp_upload_dir();
		return $upload['basedir'] . '/' . self::CACHE_DIR;
	}

	/**
	 * Minify CSS content.
	 */
	private function minifyCssContent($css)
	{
		// Validate input is actually CSS content (not HTML, PHP, or corrupted)
		if (empty($css) || strlen($css) > 1048576) { // 1MB limit
			return '';
		}

		// Skip if content appears to be HTML or script content
		if (stripos($css, '<!DOCTYPE') !== false || stripos($css, '<html') !== false) {
			return '';
		}

		// Remove comments
		$css = preg_replace('/\/\*[\s\S]*?\*\//', '', $css);
		// Remove newlines and extra spaces
		$css = preg_replace('/\s+/', ' ', $css);
		// Remove spaces around special chars
		$css = str_replace(array(' {', '{ ', ' }', '; ', ': '), array('{', '{', '}', ';', ':'), trim($css));
		// Remove last semicolon before closing brace
		$css = str_replace(';}', '}', $css);

		// Final validation - ensure result is valid CSS
		$brace_count = substr_count($css, '{');
		$close_count = substr_count($css, '}');
		if ($brace_count !== $close_count) {
			return '';
		}

		return $css . "\n";
	}

	/**
	 * Minify JS content (basic).
	 */
	private function minifyJsContent($js)
	{
		// Validate input is actually JS content (not HTML, PHP, or corrupted)
		if (empty($js) || strlen($js) > 1048576) { // 1MB limit
			return '';
		}

		// Skip if content appears to be HTML or CSS content
		if (stripos($js, '<!DOCTYPE') !== false || stripos($js, '<html') !== false || stripos($js, 'body{') !== false) {
			return '';
		}

		// Remove single-line comments (//...) but preserve those inside strings.
		// Process character-by-character to correctly handle // inside strings/regex.
		$in_string = false;
		$string_char = '';
		$result = '';
		$len = strlen($js);
		for ($i = 0; $i < $len; $i++) {
			$c = $js[$i];

			if ($in_string) {
				$result .= $c;
				if ($c === '\\') {
					// Escape sequence — include next char too
					$i++;
					$result .= isset($js[$i]) ? $js[$i] : '';
				} elseif ($c === $string_char) {
					$in_string = false;
				}
			} elseif ($c === '"' || $c === "'" || $c === '`') {
				$result .= $c;
				$in_string = true;
				$string_char = $c;
			} elseif ($c === '/' && isset($js[$i + 1]) && $js[$i + 1] === '/') {
				// Skip until end of line
				while ($i < $len && $js[$i] !== "\n" && $js[$i] !== "\r") {
					$i++;
				}
				continue;
			} else {
				$result .= $c;
			}
		}

		// Remove multi-line comments
		$result = preg_replace('/\/\*[\s\S]*?\*\//', '', $result);
		// Remove newlines and extra spaces
		$result = preg_replace('/\s+/', ' ', $result);
		// Remove spaces around operators
		$result = preg_replace('/\s*([{};,=><!&|?\:+-])\s*/', '$1', $result);

		// Final validation - ensure result is valid JS
		$brace_count = substr_count($result, '{');
		$close_count = substr_count($result, '}');
		if ($brace_count !== $close_count) {
			return '';
		}

		return trim($result) . ";\n";
	}

	/**
	 * Check if a handle is excluded.
	 */
	private function isExcluded($handle, $group)
	{
		$excl = $this->excluded[$group] ?? array();
		foreach ($excl as $pattern) {
			if ($pattern === $handle || strpos($handle, $pattern) !== false) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Heuristic: is this a critical (above-fold) CSS handle?
	 */
	private function isCriticalCss($handle)
	{
		$critical_patterns = array(
			'theme-style',
			'theme-css',
			'style',
			'core-block',
			'global',
		);

		foreach ($critical_patterns as $pattern) {
			if (strpos($handle, $pattern) !== false) {
				return true;
			}
		}

		// First 3 enqueued are critical
		static $count = 0;
		$count++;
		return $count <= 3;
	}

	/**
	 * Heuristic: is this a critical (core) JS handle?
	 */
	private function isCriticalJs($handle)
	{
		$critical = array(
			'jquery-core',
			'jquery-migrate',
			'wp-emoji-release',
			'wp-polyfill',
		);

		return in_array($handle, $critical, true);
	}

	/**
	 * Rewrite URL through CDN if configured.
	 */
	private function maybeRewriteCdnUrl($url)
	{
		$options = \get_option('vnspo_options', array());

		if (empty($options['cdn_url'])) {
			return $url;
		}

		$cdn_url = trailingslashit($options['cdn_url']);
		$site_url = $this->getSafeSiteUrl();

		// Only rewrite local assets
		if (strpos($url, $site_url) !== 0) {
			return $url;
		}

		return str_replace($site_url, $cdn_url, $url);
	}

	/**
	 * Get site URL with fallback validation.
	 *
	 * @return string
	 */
	private function getSafeSiteUrl()
	{
		$site_url = \site_url();
		if (preg_match('/^https?:\/\/0\.0\.0\.1(?::\d+)?/', $site_url)) {
			$home_url = \home_url();
			if (! preg_match('/^https?:\/\/0\.0\.0\.1(?::\d+)?/', $home_url)) {
				return rtrim($home_url, '/');
			}
		}
		return rtrim($site_url, '/');
	}

	/**
	 * Purge combined file cache.
	 * Also cleans up old cached files without version hash.
	 */
	public function purgeCombinedCache()
	{
		$dir = $this->getCacheDir();

		if (! is_dir($dir)) {
			return;
		}

		$files = glob($dir . '*.{css,js,css.gz,js.gz,css.br,js.br}', GLOB_BRACE);

		foreach ($files as $file) {
			// Delete files that don't have the version hash pattern (-v*)
			// This ensures old cached files are cleaned up on updates
			$basename = basename($file);
			if (! preg_match('/-[a-f0-9]{8}-v[0-9]+\.(css|js)(\.gz|\.br)?$/i', $basename)) {
				@\wp_delete_file($file);
			}
		}
	}

	/**
	 * Get combined cache stats for admin UI.
	 */
	public function getStats()
	{
		$dir = $this->getCacheDir();

		if (! is_dir($dir)) {
			return array(
				'files'  => 0,
				'size'   => 0,
				'saving' => 0,
			);
		}

		$files  = glob($dir . '*.{css,js}', GLOB_BRACE);
		$total  = 0;
		$count  = count($files);

		foreach ($files as $file) {
			$total += filesize($file);
		}

		return array(
			'files'  => $count,
			'size'   => $total,
			'saving' => $count > 0 ? round($total / 1024, 1) . ' KB' : '0 KB',
		);
	}
}
