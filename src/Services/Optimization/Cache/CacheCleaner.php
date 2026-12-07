<?php

namespace VNSPO\Services\Optimization\Cache;

if (! defined('ABSPATH')) {
	exit;
}

/**
 * CacheCleaner
 *
 * Comprehensive cache cleanup API mirroring WP Rocket's file management
 * (inc/functions/files.php). Handles:
 * - Cache files by URL
 * - Homepage cache
 * - Domain cache
 * - Term/taxonomy cache
 * - User cache
 * - Feed cache
 * - Minify cache
 * - Cache busting files
 *
 * Features:
 * - Preserve-dirs mechanism
 * - Non-latin URL encoding/decoding
 * - .mobile-active and .no-webp hidden file management
 * - Background-friendly with hooks
 *
 * @since 1.3.0
 */
class CacheCleaner {

	/**
	 * Cache root path
	 */
	private $cache_root;

	/**
	 * Constructor
	 */
	public function __construct() {
		$upload_dir   = wp_upload_dir();
		$this->cache_root = $upload_dir['basedir'] . '/vnspo-cache/';
	}

	/**
	 * Delete cache files for specific URLs
	 *
	 * @param string|array $urls URLs to purge
	 * @return void
	 */
	public function cleanFiles($urls) {
		$urls = (array) $urls;
		$urls = array_filter($urls);

		if (empty($urls)) {
			return;
		}

		foreach ($urls as $url) {
			$this->cleanFileByUrl($url);
		}

		do_action('vnspo_after_clean_files', $urls);
	}

	/**
	 * Delete a single URL's cache file
	 *
	 * @param string $url URL to purge
	 * @return void
	 */
	public function cleanFileByUrl($url) {
		$parsed = wp_parse_url($url);

		if (empty($parsed['host'])) {
			return;
		}

		$host = $parsed['host'];
		$path = isset($parsed['path']) ? $parsed['path'] : '/';

		// Non-latin URL encoding
		if (preg_match_all('/(?<non_latin>[^\x00-\x7F]+)/', $path, $matches)) {
			$cb = function ($non_latin) {
				return strtolower(rawurlencode($non_latin));
			};
			$path = str_replace($matches['non_latin'], array_map($cb, $matches['non_latin']), $path);
		}

		$dir = $this->cache_root . $host . $path;

		if (is_dir($dir)) {
			$this->rrmdir($dir);
		} elseif (is_file($dir)) {
			wp_delete_file($dir);
		}

		// Also check index file variants
		$index_variants = [
			$dir . '/index.html',
			$dir . '/index-https.html',
			$dir . '/index-http.html',
			$dir . '/index.html_gzip',
			$dir . '/index-https.html_gzip',
			$dir . '/index-http.html_gzip',
		];

		foreach ($index_variants as $file) {
			if (is_file($file)) {
				wp_delete_file($file);
			}
		}

		do_action('vnspo_after_clean_file', $url);
	}

	/**
	 * Delete homepage cache and pagination
	 *
	 * @param string $lang Language code (for WPML/Polylang)
	 * @return void
	 */
	public function cleanHome($lang = '') {
		$home_url = trailingslashit(home_url());
		$parsed   = wp_parse_url($home_url);

		$host = $parsed['host'];
		$path = isset($parsed['path']) ? rtrim($parsed['path'], '/') : '';

		$root = $this->cache_root . $host . $path;

		// Delete homepage index files
		$index_patterns = [
			'/\/index\.html$/',
			'/\/index-https\.html$/',
			'/\/index-http\.html$/',
			'/\/index\.html_gzip$/',
		];

		$files = glob($root . '/*');
		if ($files) {
			foreach ($files as $file) {
				$basename = basename($file);
				foreach ($index_patterns as $pattern) {
					if (preg_match($pattern, $basename)) {
						wp_delete_file($file);
						break;
					}
				}
			}
		}

		// Delete pagination directories
		$pagination_base = $GLOBALS['wp_rewrite']->pagination_base ?? 'page';
		$paged_dirs = glob($root . '/*/' . $pagination_base, GLOB_ONLYDIR);
		if ($paged_dirs) {
			foreach ($paged_dirs as $dir) {
				$this->rrmdir($dir);
			}
		}

		// Delete query string dirs (#/)
		$qs_dirs = glob($root . '/#*', GLOB_ONLYDIR);
		if ($qs_dirs) {
			foreach ($qs_dirs as $dir) {
				$this->rrmdir($dir);
			}
		}

		// Delete hidden marker files
		$markers = ['.mobile-active', '.no-webp'];
		foreach ($markers as $marker) {
			$marker_file = $root . '/' . $marker;
			if (is_file($marker_file)) {
				wp_delete_file($marker_file);
			}
		}

		do_action('vnspo_after_clean_home', $root, $lang);
	}

	/**
	 * Delete all cache for the domain
	 *
	 * @param string $lang Language code
	 * @return void
	 */
	public function cleanDomain($lang = '') {
		if (! is_dir($this->cache_root)) {
			return;
		}

		$host = wp_parse_url(trailingslashit(home_url()), PHP_URL_HOST);
		$host_cache_dirs = glob($this->cache_root . $host . '*', GLOB_ONLYDIR);

		if ($host_cache_dirs) {
			foreach ($host_cache_dirs as $dir) {
				$this->rrmdir($dir);
			}
		}

		do_action('vnspo_after_clean_domain', $lang);
	}

	/**
	 * Delete all cache (full purge)
	 *
	 * @return void
	 */
	public function cleanAll() {
		if (! is_dir($this->cache_root)) {
			return;
		}

		$dirs = glob($this->cache_root . '*', GLOB_ONLYDIR);
		if ($dirs) {
			foreach ($dirs as $dir) {
				$basename = basename($dir);
				// Preserve index.php and .htaccess
				if ($basename !== 'index.php' && $basename !== '.htaccess') {
					$this->rrmdir($dir);
				}
			}
		}

		// Also clear minify and busting caches
		$this->cleanMinify();
		$this->cleanCacheBusting();

		do_action('vnspo_after_clean_all');
	}

	/**
	 * Delete term/taxonomy cache and related homepage
	 *
	 * @param int    $term_id       Term ID
	 * @param string $taxonomy_slug Taxonomy slug
	 * @return void
	 */
	public function cleanTerm($term_id, $taxonomy_slug) {
		$term = get_term_by('id', $term_id, $taxonomy_slug);

		if (! $term) {
			return;
		}

		$permalink = get_term_link($term, $taxonomy_slug);

		if ($permalink && ! is_wp_error($permalink)) {
			$this->cleanFileByUrl($permalink);
		}

		// Also purge homepage
		$this->cleanHome();
	}

	/**
	 * Delete user-specific cache
	 *
	 * @param int $user_id User ID
	 * @param string $lang Language code
	 * @return void
	 */
	public function cleanUser($user_id, $lang = '') {
		$user = get_user_by('id', $user_id);

		if (! $user) {
			return;
		}

		$secret_key = get_option('vnspo_secret_cache_key', '');
		if (empty($secret_key)) {
			return;
		}

		$user_key = rawurlencode($user->user_login) . '-' . $secret_key;
		$host = wp_parse_url(trailingslashit(home_url()), PHP_URL_HOST);

		$user_cache_dir = $this->cache_root . $host . '-' . $user_key;

		if (is_dir($user_cache_dir)) {
			$this->rrmdir($user_cache_dir);
		}
	}

	/**
	 * Clean feed cache
	 *
	 * @return void
	 */
	public function cleanFeeds() {
		$feed_urls = [
			get_feed_link(),
			get_feed_link('comments_'),
		];

		foreach ($feed_urls as $url) {
			if ($url) {
				$this->cleanFileByUrl($url);
			}
		}
	}

	/**
	 * Delete minify cache
	 *
	 * @param array|string $extensions File extensions (default: ['js', 'css'])
	 * @return void
	 */
	public function cleanMinify($extensions = ['js', 'css']) {
		if (is_string($extensions)) {
			$extensions = (array) $extensions;
		}

		$min_path = $this->cache_root . 'min/';
		if (! is_dir($min_path)) {
			return;
		}

		foreach ($extensions as $ext) {
			$pattern = $min_path . '**/*.' . $ext;
			$files = glob($pattern, GLOB_BRACE);
			if ($files) {
				foreach ($files as $file) {
					if (is_file($file)) {
						wp_delete_file($file);
					}
				}
			}
		}

		do_action('vnspo_after_clean_minify', $extensions);
	}

	/**
	 * Delete cache busting files
	 *
	 * @param array|string $extensions File extensions (default: ['js', 'css'])
	 * @return void
	 */
	public function cleanCacheBusting($extensions = ['js', 'css']) {
		if (is_string($extensions)) {
			$extensions = (array) $extensions;
		}

		$busting_path = $this->cache_root . 'busting/';
		if (! is_dir($busting_path)) {
			return;
		}

		foreach ($extensions as $ext) {
			$pattern = $busting_path . '**/*.' . $ext;
			$files = glob($pattern, GLOB_BRACE);
			if ($files) {
				foreach ($files as $file) {
					if (is_file($file)) {
						wp_delete_file($file);
					}
				}
			}
		}

		do_action('vnspo_after_clean_cache_busting', $extensions);
	}

	/**
	 * Clean critical CSS cache
	 *
	 * @return void
	 */
	public function cleanCriticalCSS() {
		$crit_path = $this->cache_root . 'critical-css/';
		if (! is_dir($crit_path)) {
			return;
		}

		$this->rrmdir($crit_path);

		// Recreate directory
		wp_mkdir_p($crit_path);
		if (! function_exists('WP_Filesystem')) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}
		WP_Filesystem();
		global $wp_filesystem;
		if ($wp_filesystem instanceof \WP_Filesystem_Base) {
			$wp_filesystem->touch($crit_path . 'index.html');
		}
	}

	/**
	 * Recursive delete directory
	 *
	 * @param string $dir Directory path
	 * @param array  $dirs_to_preserve Dirs to keep
	 * @return void
	 */
	public function rrmdir($dir, $dirs_to_preserve = []) {
		if (! is_dir($dir)) {
			return;
		}

		$dir = untrailingslashit($dir);

		// Get entries
		try {
			$entries = [];
			$iterator = new \DirectoryIterator($dir);
			foreach ($iterator as $entry) {
				if ($entry->isDot()) {
					continue;
				}
				$entries[] = $entry->getPathname();
			}
		} catch (\Exception $e) {
			return;
		}

		// Remove from preserve list
		if (! empty($dirs_to_preserve)) {
			$entries = array_diff($entries, $dirs_to_preserve);
		}

		foreach ($entries as $entry) {
			if (is_dir($entry)) {
				$this->rrmdir($entry, $dirs_to_preserve);
			} else {
				wp_delete_file($entry);
			}
		}

		@rmdir($dir); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir
	}

	/**
	 * Create all cache directories
	 *
	 * @return void
	 */
	public function initCacheDir() {
		$dirs = [
			$this->cache_root,
			$this->cache_root . 'min/',
			$this->cache_root . 'busting/',
			$this->cache_root . 'critical-css/',
		];

		foreach ($dirs as $dir) {
			if (! file_exists($dir)) {
				wp_mkdir_p($dir);
			}

			$index = $dir . 'index.html';
			if (! file_exists($index)) {
				if (! function_exists('WP_Filesystem')) {
					require_once ABSPATH . 'wp-admin/includes/file.php';
				}
				WP_Filesystem();
				global $wp_filesystem;
				if ($wp_filesystem instanceof \WP_Filesystem_Base) {
					$wp_filesystem->touch($index);
				}
			}
		}

		// Create .htaccess in cache root
		$htaccess = $this->cache_root . '.htaccess';
		if (! file_exists($htaccess)) {
			file_put_contents($htaccess, "Order deny,allow\nDeny from all\n");
		}
	}

	/**
	 * Get cache size
	 *
	 * @return string Human-readable size
	 */
	public function getCacheSize() {
		if (! is_dir($this->cache_root)) {
			return '0 B';
		}

		$total = 0;

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_dir_size_dir
		$iterator = new \RecursiveIteratorIterator(
			new \RecursiveDirectoryIterator($this->cache_root, \RecursiveDirectoryIterator::SKIP_DOTS),
			\RecursiveIteratorIterator::LEAVES_ONLY
		);

		foreach ($iterator as $file) {
			if ($file->isFile()) {
				$total += $file->getSize();
			}
		}

		return size_format($total);
	}

	/**
	 * Get cached URL count
	 *
	 * @return int
	 */
	public function getCachedUrlCount() {
		if (! is_dir($this->cache_root)) {
			return 0;
		}

		$count = 0;

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_dir_size_dir
		$iterator = new \RecursiveIteratorIterator(
			new \RecursiveDirectoryIterator($this->cache_root, \RecursiveDirectoryIterator::SKIP_DOTS),
			\RecursiveIteratorIterator::LEAVES_ONLY
		);

		foreach ($iterator as $file) {
			if ($file->isFile() && strpos($file->getFilename(), 'index') === 0) {
				$count++;
			}
		}

		return $count;
	}

	/**
	 * Register all WordPress hooks
	 *
	 * @return void
	 */
	public function registerHooks() {
		// Purge on post publish/update
		add_action('publish_post', function ($post_id) {
			$this->purgePost($post_id);
		});

		// Purge on post delete
		add_action('delete_post', function ($post_id) {
			$this->purgePost($post_id);
		});

		// Purge on comment actions
		add_action('comment_post', [$this, 'purgePostComment']);
		add_action('comment deleted', [$this, 'purgePostComment']);

		// Purge on term actions
		add_action('edited_term', [$this, 'purgeTerm'], 10, 3);
		add_action('delete_term', [$this, 'purgeTerm'], 10, 3);

		// Cron cleanup
		add_action('vnspo_daily_maintenance', [$this, 'dailyMaintenance']);

		// Admin purge actions
		add_action('admin_post_vnspo_purge_cache', [$this, 'handleAdminPurge']);
		add_action('admin_post_vnspo_purge_home', [$this, 'handleAdminPurgeHome']);
	}

	/**
	 * Purge cache for a post
	 *
	 * @param int $post_id Post ID
	 * @return void
	 */
	public function purgePost($post_id) {
		$post = get_post($post_id);
		if (! $post) {
			return;
		}

		$permalink = get_permalink($post);
		if ($permalink && ! is_wp_error($permalink)) {
			$this->cleanFileByUrl($permalink);
		}

		// Also purge homepage when a post is published
		$this->cleanHome();
	}

	/**
	 * Purge cache for a term
	 *
	 * @param int $term_id Term ID
	 * @param int $tt_id Term taxonomy ID
	 * @param string $taxonomy Taxonomy slug
	 * @return void
	 */
	public function purgeTerm($term_id, $tt_id, $taxonomy) {
		$this->cleanTerm($term_id, $taxonomy);
	}

	/**
	 * Purge cache related to a comment
	 *
	 * @param int $comment_id Comment ID
	 * @return void
	 */
	public function purgePostComment($comment_id) {
		$comment = get_comment($comment_id);
		if (! $comment) {
			return;
		}

		$post_id = $comment->comment_post_ID;
		if ($post_id) {
			$this->purgePost($post_id);
		}
	}

	/**
	 * Daily maintenance: remove expired cache, orphaned files
	 *
	 * @return void
	 */
	public function dailyMaintenance() {
		// Clean old minify files
		$this->cleanMinify();
		$this->cleanCacheBusting();

		// Clean old critical CSS if older than 7 days
		$crit_path = $this->cache_root . 'critical-css/';
		if (is_dir($crit_path)) {
			$age = @filemtime($crit_path); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_filemtime
			if ($age && (time() - $age) > WEEK_IN_SECONDS) {
				$this->cleanCriticalCSS();
			}
		}
	}

	/**
	 * Handle admin purge cache action
	 *
	 * @return void
	 */
	public function handleAdminPurge() {
		if (! current_user_can('manage_options')) {
			wp_die('Unauthorized');
		}

		check_admin_referer('vnspo_purge_cache');

		$this->cleanAll();

		wp_safe_redirect(wp_get_referer());
		exit;
	}

	/**
	 * Handle admin purge home action
	 *
	 * @return void
	 */
	public function handleAdminPurgeHome() {
		if (! current_user_can('manage_options')) {
			wp_die('Unauthorized');
		}

		check_admin_referer('vnspo_purge_home');

		$this->cleanHome();

		wp_safe_redirect(wp_get_referer());
		exit;
	}
}
