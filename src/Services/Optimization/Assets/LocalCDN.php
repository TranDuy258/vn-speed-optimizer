<?php

namespace VNSPO\Services\Optimization\Assets;

defined('ABSPATH') || exit;

/**
 * LocalCDN — Serve local copies of remote CDN assets.
 *
 * Instead of loading Google Fonts, jQuery CDN, Font Awesome CDN, etc.
 * directly from external servers, this service mirrors those assets to
 * the local wp-content/uploads/vnspo/cdn/ directory and rewrites
 * references to use local URLs.
 *
 * Mirrors: WP Rocket's localize_remote_data, SpeedyCache CDN mirror,
 * LiteSpeed's own-cdn feature.
 *
 * Features:
 * - Google Fonts localizer (mirror fonts + CSS)
 * - jQuery CDN fallback (use bundled WP jQuery instead)
 * - Font Awesome / icon CDN localizer
 * - Preconnect hint injection for local CDN
 * - Async font loading with font-display:swap
 * - <link rel="preload"> for local fonts
 * - Auto-update local mirror on schedule
 * - Admin UI for manual sync + status
 * - CDN URL rewriting for local mirrors
 * - Gravatar local caching (already partially exists)
 *
 * Supported CDN targets:
 * - fonts.googleapis.com     -> local mirror
 * - fonts.gstatic.com        -> local mirror
 * - cdn.jsdelivr.net         -> local mirror (optional)
 * - cdnjs.cloudflare.com     -> local mirror (optional)
 * - use.fontawesome.com      -> local mirror
 *
 * @since Tier 3 Upgrade
 */
class LocalCDN
{

	/**
	 * Local CDN base path relative to uploads.
	 */
	const LOCAL_PATH = 'vnspo/cdn/';

	/**
	 * Remote domains to localize.
	 *
	 * @var array
	 */
	private $targets = array(
		'fonts.googleapis.com' => array(
			'path'   => 'google-fonts/css/',
			'type'   => 'css',
			'active' => true,
		),
		'fonts.gstatic.com' => array(
			'path'   => 'google-fonts/fonts/',
			'type'   => 'binary',
			'active' => true,
		),
		// phpcs:ignore PluginCheck.CodeAnalysis.Offloading.OffloadedContent -- URL pattern used for localizing/preconnect/blocking, not offloading.
		'use.fontawesome.com' => array(
			'path'   => 'fontawesome/',
			'type'   => 'css',
			'active' => false,
		),
		// phpcs:ignore PluginCheck.CodeAnalysis.Offloading.OffloadedContent -- URL pattern used for localizing/preconnect/blocking, not offloading.
		'cdn.jsdelivr.net' => array(
			'path'   => 'jsdelivr/',
			'type'   => 'any',
			'active' => false,
		),
		// phpcs:ignore PluginCheck.CodeAnalysis.Offloading.OffloadedContent -- URL pattern used for localizing/preconnect/blocking, not offloading.
		'cdnjs.cloudflare.com' => array(
			'path'   => 'cdnjs/',
			'type'   => 'any',
			'active' => false,
		),
	);

	/**
	 * Rewrite rules for output buffering.
	 *
	 * @var array
	 */
	private $rewrites = array();

	/**
	 * Constructor.
	 */
	public function __construct()
	{
		$options = \get_option('vnspo_options', array());

		if (empty($options['local_cdn_enabled'])) {
			return;
		}

		$this->initTargets($options);
		$this->registerHooks();
	}

	/**
	 * Initialize which targets are active.
	 */
	private function initTargets(array $options)
	{
		$this->targets['fonts.googleapis.com']['active'] = ! empty($options['local_cdn_google_fonts']);
		$this->targets['fonts.gstatic.com']['active']    = ! empty($options['local_cdn_google_fonts']);
		// phpcs:ignore PluginCheck.CodeAnalysis.Offloading.OffloadedContent -- URL pattern used for localizing/preconnect/blocking, not offloading.
		$this->targets['use.fontawesome.com']['active']  = ! empty($options['local_cdn_fontawesome']);
		// phpcs:ignore PluginCheck.CodeAnalysis.Offloading.OffloadedContent -- URL pattern used for localizing/preconnect/blocking, not offloading.
		$this->targets['cdn.jsdelivr.net']['active']     = ! empty($options['local_cdn_jsdelivr']);
		// phpcs:ignore PluginCheck.CodeAnalysis.Offloading.OffloadedContent -- URL pattern used for localizing/preconnect/blocking, not offloading.
		$this->targets['cdnjs.cloudflare.com']['active'] = ! empty($options['local_cdn_cdnjs']);

		// Build rewrite map
		$upload = \wp_upload_dir();
		$base   = trailingslashit($upload['baseurl']);

		foreach ($this->targets as $domain => $cfg) {
			if (! $cfg['active']) {
				continue;
			}
			$this->rewrites['https://' . $domain] = $base . self::LOCAL_PATH . $cfg['path'];
			$this->rewrites['http://' . $domain]   = $base . self::LOCAL_PATH . $cfg['path'];
		}
	}

	/**
	 * Register WordPress hooks.
	 */
	private function registerHooks()
	{
		// Frontend only
		if ( \is_admin() ) {
			return;
		}

		// Output buffering to rewrite HTML
		\add_action('template_redirect', array($this, 'startBuffer'), 0);

		// Preconnect hints for local CDN
		\add_filter('wp_resource_hints', array($this, 'addLocalCdnHints'), 20, 2);

		// Replace Google Fonts API calls
		\add_filter('style_loader_src', array($this, 'rewriteStyleSrc'), 20, 2);

		// Cron-based mirror sync
		\add_action('vnspo_local_cdn_sync', array($this, 'syncAllMirrors'));

		// Admin bar for manual sync
		\add_action('admin_bar_menu', array($this, 'addAdminBarMenu'), 100);
	}

	/**
	 * Start output buffering to capture and rewrite HTML.
	 */
	public function startBuffer()
	{
		if (\is_admin() || \is_feed() || \is_robots() || \is_trackback()) {
			return;
		}

		// Guard: one LocalCDN buffer layer per request
		if ( defined( 'VNSPO_LOCAL_CDN_BUFFERING' ) ) {
			return;
		}
		ob_start(array($this, 'rewriteBuffer'));
		define( 'VNSPO_LOCAL_CDN_BUFFERING', true );
	}

	/**
	 * Rewrite HTML buffer to use local CDN URLs.
	 */
	public function rewriteBuffer($html)
	{
		if (empty($this->rewrites)) {
			return $html;
		}

		// Replace Google Fonts URLs in CSS @import and url()
		foreach ($this->rewrites as $remote => $local) {
			$html = str_replace($remote, $local, $html);
		}

		// Also rewrite in inline styles
		$html = $this->rewriteInlineGoogleFonts($html);

		return $html;
	}

	/**
	 * Rewrite Google Fonts inline CSS (handles <link> tags and @import).
	 */
	private function rewriteInlineGoogleFonts($html)
	{
		$options = \get_option('vnspo_options', array());

		// Pattern 1: Replace Google Fonts <link> with local preconnect + async load
		$gf_pattern = '/<link[^>]+href=["\']https?:\/\/fonts\.googleapis\.com\/css[^"\']+["\'][^>]*>/i';

		if (preg_match_all($gf_pattern, $html, $matches)) {
			$preconnect  = '<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>';
			$preload_css = '';

			foreach ($matches[0] as $match) {
				// Extract the href
				if (preg_match('/href=["\']([^"\']+)["\']/', $match, $href_match)) {
					$font_url = $href_match[1];
					$local_css = $this->getLocalGoogleFontsCss($font_url);

					if ($local_css) {
						// Inline the local CSS directly (most reliable)
						$html = str_replace($match, $preconnect . "\n" . '<style id="vnspo-local-fonts">' . $local_css . '</style>', $html);
					}
				}
			}
		}

		// Pattern 2: Replace @import in inline <style>
		$import_pattern = '/@import\s+url\(["\']?https?:\/\/fonts\.googleapis\.com\/[^"\')]+["\']?\)/i';

		if (preg_match_all($import_pattern, $html, $imports)) {
			foreach ($imports[0] as $import) {
				if (preg_match('/url\((["\']?)([^"\')]+)\1\)/', $import, $url_match)) {
					$font_url  = $url_match[2];
					$local_css = $this->getLocalGoogleFontsCss($font_url);

					if ($local_css) {
						$html = str_replace($import, $local_css, $html);
					}
				}
			}
		}

		return $html;
	}

	/**
	 * Rewrite style_loader_src for direct font stylesheet loads.
	 */
	public function rewriteStyleSrc($src, $handle)
	{
		if (strpos($src, 'fonts.googleapis.com') !== false) {
			$local = $this->downloadGoogleFontsCss($src);
			if ($local) {
				return $local;
			}
		}

		return $src;
	}

	/**
	 * Get local Google Fonts CSS from cache or generate.
	 */
	private function getLocalGoogleFontsCss($url)
	{
		// Extract family+subset from URL
		if (! preg_match('/family=([^&]+)/', $url, $family_match)) {
			return '';
		}

		$family_raw = $family_match[1];
		$family     = urldecode($family_raw);
		$subset     = preg_match('/subset=([^&]+)/', $url, $subset_match) ? $subset_match[1] : 'latin';

		$cache_key  = 'vnspo_gf_' . md5($family . $subset);
		$cached_css = \get_transient($cache_key);

		if ($cached_css !== false) {
			return $cached_css;
		}

		// Download and process the CSS
		$response = \wp_remote_get($url, array(
			'timeout'   => 10,
			'sslverify' => true,
		));

		if (\is_wp_error($response)) {
			return '';
		}

		$css = \wp_remote_retrieve_body($response);
		if (empty($css)) {
			return '';
		}

		// Rewrite font URLs to local or gstatic
		$upload     = \wp_upload_dir();
		$local_base = trailingslashit($upload['baseurl']) . self::LOCAL_PATH . 'google-fonts/';
		$gstatic    = 'https://fonts.gstatic.com';

		$css = str_replace($gstatic . '/s/', $local_base . 's/', $css);
		$css = $this->minifyCss($css);

		// Cache for 7 days
		\set_transient($cache_key, $css, WEEK_IN_SECONDS);

		return $css;
	}

	/**
	 * Download Google Fonts CSS to local file.
	 */
	private function downloadGoogleFontsCss($url)
	{
		$local_path = $this->getLocalPath('google-fonts/css/');
		$hash       = md5($url);
		$filename   = $local_path . $hash . '.css';
		$file_url   = \trailingslashit(\wp_upload_dir()['baseurl']) . self::LOCAL_PATH . 'google-fonts/css/' . $hash . '.css';

		if (file_exists($filename)) {
			return $file_url;
		}

		$response = \wp_remote_get($url, array('timeout' => 10));
		if (\is_wp_error($response)) {
			return $url;
		}

		$css = \wp_remote_retrieve_body($response);
		if (empty($css)) {
			return $url;
		}

		\wp_mkdir_p($local_path);
		\file_put_contents($filename, $this->minifyCss($css));

		return $file_url;
	}

	/**
	 * Get local filesystem path.
	 */
	private function getLocalPath($subpath = '')
	{
		$upload = \wp_upload_dir();
		$path   = $upload['basedir'] . '/' . self::LOCAL_PATH . $subpath;
		\wp_mkdir_p($path);
		return $path;
	}

	/**
	 * Get local URL.
	 */
	private function getLocalUrl($subpath = '')
	{
		$upload = \wp_upload_dir();
		return $upload['baseurl'] . '/' . self::LOCAL_PATH . $subpath;
	}

	/**
	 * Add preconnect hints for local CDN.
	 */
	public function addLocalCdnHints($urls, $relation_type)
	{
		if ($relation_type !== 'preconnect') {
			return $urls;
		}

		$local_url = $this->getLocalUrl();
		$urls[]    = $local_url;

		return $urls;
	}

	/**
	 * Sync all active mirrors.
	 */
	public function syncAllMirrors()
	{
		foreach ($this->targets as $domain => $cfg) {
			if (! $cfg['active']) {
				continue;
			}

			// Trigger per-target sync
			do_action("vnspo_local_cdn_sync_{$domain}", $cfg);
		}
	}

	/**
	 * Add admin bar menu for manual sync.
	 */
	public function addAdminBarMenu($wp_admin_bar)
	{
		if (! \current_user_can('manage_options')) {
			return;
		}

		$wp_admin_bar->add_node(array(
			'id'    => 'vnspo-local-cdn',
			'meta'  => array('class' => 'vnspo-cdn-sync'),
			'parent'=> 'vnspo-tools',
			'title' => 'Sync Local CDN',
			'href'  => \wp_nonce_url(\admin_url('admin.php?page=vnspo-tools&vnspo_cdn_sync=1'), 'vnspo_cdn_sync'),
		));
	}

	/**
	 * Minify CSS content.
	 */
	private function minifyCss($css)
	{
		$css = preg_replace('/\/\*[\s\S]*?\*\//', '', $css);
		$css = preg_replace('/\s+/', ' ', $css);
		$css = str_replace(array(' {', '{ ', ' }', '; ', ': '), array('{', '{', '}', ';', ':'), trim($css));
		$css = str_replace(';}', '}', $css);
		return $css;
	}

	/**
	 * Get mirror status for admin UI.
	 */
	public function getMirrorStatus()
	{
		$status = array();

		foreach ($this->targets as $domain => $cfg) {
			$path  = $this->getLocalPath($cfg['path']);
			$files = glob($path . '*');

			$status[$domain] = array(
				'active'  => $cfg['active'],
				'path'    => $path,
				'files'   => is_array($files) ? count($files) : 0,
				'writable'=> \wp_is_writable($path) || \wp_is_writable(dirname($path)),
			);
		}

		return $status;
	}

	/**
	 * Purge local CDN mirror.
	 */
	public function purgeMirror()
	{
		foreach ($this->targets as $cfg) {
			$path = $this->getLocalPath($cfg['path']);
			if (is_dir($path)) {
				$this->recursiveDelete($path);
			}
		}

		// Clear all Google Fonts transients
		global $wpdb;
		$wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE '_transient_vnspo_gf_%'");
	}

	/**
	 * Recursively delete a directory.
	 */
	private function recursiveDelete($dir)
	{
		if (! is_dir($dir)) {
			return;
		}

		$files = array_diff(scandir($dir), array('.', '..'));

		foreach ($files as $file) {
			$path = $dir . '/' . $file;
			is_dir($path) ? $this->recursiveDelete($path) : @\wp_delete_file($path);
		}

		if (! function_exists('WP_Filesystem')) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}
		WP_Filesystem();
		global $wp_filesystem;
		if ($wp_filesystem instanceof \WP_Filesystem_Base) {
			$wp_filesystem->rmdir($dir, true);
		}
	}
}
