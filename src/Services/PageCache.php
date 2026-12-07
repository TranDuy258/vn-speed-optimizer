<?php

namespace VNSPO\Services;

use VNSPO\Services\Optimization\Cache\CacheQueryPolicy;

if (! defined('ABSPATH')) {
	exit;
}

class PageCache
{


	private $cache_dir;
	private $collecting_purges = false;
	private $pending_purge_urls = array();

	public function __construct()
	{
		// Cache management hooks (Run in admin too)
		\add_action('save_post', array($this, 'onPostSaved'), 10, 3);
		\add_action('comment_post', array($this, 'onCommentPosted'), 10, 2);
		\add_action('wp_trash_post', array($this, 'onPostTrashed'), 10, 1);
		\add_action('switch_theme', array($this, 'clearCache'));
		\add_action('vnspo_flush_cache', array($this, 'clearCache'));
		\add_action('update_option_vnspo_options', array($this, 'syncDropIn'), 10, 2);

		// Only run cache serving on frontend
		if (\is_admin()) {
			return;
		}

		// Hook early to serve cache
		\add_action('template_redirect', array($this, 'serveCache'), 1);

		// Hook to start buffering
		\add_action('template_redirect', array($this, 'startBuffer'), 2);
	}

	public function startBuffer()
	{
		if (! $this->shouldCache()) {
			$options = \get_option('vnspo_options', array());
			if (! empty($options['page_cache']) && isset($_SERVER['REQUEST_METHOD']) && 'GET' === $_SERVER['REQUEST_METHOD'] && ! headers_sent()) {
				header('X-VNSPO-Cache: BYPASS');
			}
			return;
		}
		// Guard: only one PageCache buffer layer per request
		if ( defined( 'VNSPO_PAGE_CACHE_BUFFERING' ) ) {
			return;
		}
		if (! $this->ensureCacheDir()) {
			return;
		}
		// Use a callback that handles the buffering
		ob_start(array($this, 'cacheOutput'));
		define( 'VNSPO_PAGE_CACHE_BUFFERING', true );

		// Ensure buffer is closed correctly
		add_action('shutdown', array($this, 'endBuffer'), 999);
	}

	public function endBuffer()
	{
		if (ob_get_level() && ob_get_length()) {
			ob_end_flush();
		}
	}

	public function cacheOutput($buffer)
	{
		if (! headers_sent()) {
			header('X-VNSPO-Cache: MISS-PHP');
		}
		if (strlen($buffer) < 1000) {
			return $buffer;
		}
		if (! $this->ensureCacheDir()) {
			return $buffer;
		}

		global $wp_filesystem;
		if (empty($wp_filesystem)) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
			\WP_Filesystem();
		}

		$key       = $this->getCacheKey();
		if ('' === $key) {
			return $buffer;
		}
		$file      = $this->cache_dir . $key . '.html';
		$cache_path = dirname($file);
		\wp_mkdir_p($cache_path);
		$index_file = $cache_path . DIRECTORY_SEPARATOR . 'index.php';
		if (! file_exists($index_file)) {
			$wp_filesystem->put_contents($index_file, '<?php // Silence is golden', FS_CHMOD_FILE);
		}
		$buffer = \apply_filters('vnspo_process_html_output', $buffer);
		$signature = '<!-- VN-Speed Cached: ' . gmdate('r') . ' -->';
		$content   = $buffer . "\n" . $signature;

		// Use WP Filesystem to write HTML cache
		$wp_filesystem->put_contents($file, $content, FS_CHMOD_FILE);

		// Write pre-compressed Brotli version (15-20% smaller than Gzip)
		if (function_exists('brotli_compress')) {
			$br = brotli_compress($content, 11);
			if (false !== $br) {
				$wp_filesystem->put_contents($file . '.br', $br, FS_CHMOD_FILE);
			}
		}

		// Write pre-compressed Gzip version for ultra-fast serving
		if (function_exists('gzencode')) {
			$gz = gzencode($content, 9);
			if (false !== $gz) {
				$wp_filesystem->put_contents($file . '.gz', $gz, FS_CHMOD_FILE);
				$wp_filesystem->put_contents($file . '_gzip', $gz, FS_CHMOD_FILE);
			}
		}

		return $buffer;
	}

	public function serveCache()
	{
		// Check Request Method safely
		if (\is_admin() || ! isset($_SERVER['REQUEST_METHOD']) || $_SERVER['REQUEST_METHOD'] !== 'GET' || ! $this->shouldCache()) {
			return;
		}

		$options = \get_option('vnspo_options', array());
		if (empty($options['page_cache'])) {
			return;
		}
		if (! $this->ensureCacheDir()) {
			return;
		}

		$key  = $this->getCacheKey();
		if ('' === $key) {
			return;
		}
		$file = $this->cache_dir . $key . '.html';
		$ttl  = ! empty($options['cache_lifespan']) ? max(300, (int) $options['cache_lifespan']) : 86400;

		if (file_exists($file) && (time() - filemtime($file) < $ttl)) {
			$real_file      = realpath($file);
			$real_cache_dir = realpath($this->cache_dir);

			// Additional check to ensure file really exists on disk
			if (! $real_file || ! file_exists($real_file)) {
				return;
			}

			// Path traversal check against actual cache directory
			if ($real_cache_dir && strpos($real_file, $real_cache_dir) !== 0) {
				if (defined('WP_DEBUG') && WP_DEBUG && defined('WP_DEBUG_LOG') && WP_DEBUG_LOG) {
					// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
					error_log('VNSPO Security: Path traversal blocked - ' . $file);
				}
				return;
			}

			// ETag & Conditional 304 Not Modified
			$etag = '"' . md5_file($real_file) . '"';
			if (isset($_SERVER['HTTP_IF_NONE_MATCH']) && trim(\sanitize_text_field(\wp_unslash($_SERVER['HTTP_IF_NONE_MATCH']))) === $etag) {
				header('HTTP/1.1 304 Not Modified');
				exit;
			}

			header('ETag: ' . $etag);
			header('X-VNSPO-Cache: HIT-PHP');
			header('Content-Type: text/html; charset=UTF-8');

			$accept_encoding = isset($_SERVER['HTTP_ACCEPT_ENCODING']) ? \sanitize_text_field(\wp_unslash($_SERVER['HTTP_ACCEPT_ENCODING'])) : '';
			$accept_br   = false !== strpos($accept_encoding, 'br');
			$accept_gzip = false !== strpos($accept_encoding, 'gzip');
			$br_file     = $real_file . '.br';
			$gz_file     = $real_file . '.gz';

			// Serve pre-compressed Brotli if client supports it (highest priority)
			if ($accept_br && file_exists($br_file) && is_readable($br_file)) {
				header('Content-Encoding: br');
				header('Vary: Accept-Encoding');
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile -- Serving cached HTML
				readfile($br_file);
				exit;
			}

			// Serve pre-compressed Gzip if client supports it
			if ($accept_gzip && file_exists($gz_file) && is_readable($gz_file)) {
				header('Content-Encoding: gzip');
				header('Vary: Accept-Encoding');
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile -- Serving cached HTML
				readfile($gz_file);
				exit;
			}

			// Fallback uncompressed stream
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile -- Serving cached HTML
			readfile($real_file);
			exit;
		}

		// Hook for buffering if cache miss
		$this->startBuffer();
	}

	public function syncDropIn($oldValue = array(), $newValue = array())
	{
		unset($oldValue);
		$options = is_array($newValue) ? $newValue : (array) \get_option('vnspo_options', array());
		if (! class_exists('\\VNSPO\\Services\\Optimization\\Cache\\DropInManager')) {
			return;
		}
		if (! empty($options['page_cache'])) {
			\VNSPO\Services\Optimization\Cache\DropInManager::install();
		} else {
			\VNSPO\Services\Optimization\Cache\DropInManager::uninstall();
		}
	}

	public function clearCache()
	{
		global $wp_filesystem;
		if (empty($wp_filesystem)) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
			\WP_Filesystem();
		}

		$upload_dir = \wp_upload_dir();
		$dir        = trailingslashit($upload_dir['basedir']) . 'vnspo-cache/';

		// Check if exists
		if ($wp_filesystem->is_dir($dir)) {
			// Delete recursively or just files? recursive is better for cache dirs
			$wp_filesystem->delete($dir, true);

			// Recreate dir and index
			$wp_filesystem->mkdir($dir);
			$wp_filesystem->put_contents($dir . 'index.php', '<?php // Silence is golden', FS_CHMOD_FILE);
		}
	}

	/**
	 * Resolve and create the cache directory only when a request needs it.
	 *
	 * @return bool Whether the cache directory is ready.
	 */
	private function ensureCacheDir(): bool
	{
		if (is_string($this->cache_dir) && '' !== $this->cache_dir && is_dir($this->cache_dir)) {
			return true;
		}

		$upload_dir = \wp_upload_dir();
		if (empty($upload_dir['basedir']) || ! is_string($upload_dir['basedir'])) {
			return false;
		}

		$cache_dir = trailingslashit($upload_dir['basedir']) . 'vnspo-cache/';
		if (! is_dir($cache_dir) && ! \wp_mkdir_p($cache_dir)) {
			return false;
		}
		if (! is_dir($cache_dir)) {
			return false;
		}

		$this->cache_dir = $cache_dir;
		$index_file      = $this->cache_dir . 'index.php';
		if (! file_exists($index_file)) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Guard file creation
			file_put_contents($index_file, '<?php // Silence is golden');
		}

		return true;
	}

	/**
	 * Purge cache files for a specific URL (Desktop and Mobile, HTML, Gzip, Brotli).
	 *
	 * @param string $url Target page URL
	 * @return bool True if executed
	 */
	public function purgeUrl(string $url): bool
	{
		if (empty($url)) {
			return false;
		}

		$parsed = \wp_parse_url($url);
		if (empty($parsed['host'])) {
			return false;
		}

		$host = $parsed['host'];
		$uri  = isset($parsed['path']) ? $parsed['path'] : '/';

		$upload_dir = \wp_upload_dir();
		$dir = trailingslashit($upload_dir['basedir']) . 'vnspo-cache/';
		$key = $this->getCacheKey($host, $uri, false, false, false);
		if ('' === $key) return false;
		$variant_dir = dirname($dir . $key);
		foreach (glob($variant_dir . DIRECTORY_SEPARATOR . 'index*.html*') ?: array() as $file) {
			if (is_file($file)) @\wp_delete_file($file);
		}

		$this->pending_purge_urls[] = $url;
		if (! $this->collecting_purges) {
			$this->dispatchPendingPurges();
		}

		return true;
	}

	/**
	 * Dispatch the exact URLs whose local page-cache variants were invalidated.
	 *
	 * @return void
	 */
	private function dispatchPendingPurges(): void
	{
		$urls = array_values(array_unique(array_filter($this->pending_purge_urls, 'is_string')));
		$this->pending_purge_urls = array();
		if (! empty($urls)) {
			\do_action('vnspo_page_cache_urls_purged', $urls);
			\do_action('vnspo_cache_purged', $urls);
		}
	}

	/**
	 * Smart Targeted Cache Invalidation: Purge only affected post, terms, author archive, and home page.
	 *
	 * @param int $post_id
	 */
	public function purgePostRelations(int $post_id): void
	{
		if (!$post_id || \wp_is_post_revision($post_id) || \wp_is_post_autosave($post_id)) {
			return;
		}

		$status = \get_post_status($post_id);
		if (!in_array($status, array('publish', 'trash', 'inherit'), true)) {
			return;
		}

		$was_collecting = $this->collecting_purges;
		if (! $was_collecting) {
			$this->pending_purge_urls = array();
		}
		$this->collecting_purges = true;

		try {
			// 1. Purge the post/page URL
			$post_url = \get_permalink($post_id);
			if ($post_url) {
				$this->purgeUrl($post_url);
			}

			// 2. Purge Home Page (where recent posts appear)
			$this->purgeUrl(\home_url('/'));

			// 3. Purge RSS feeds
			$feed_url = \get_feed_link();
			if ($feed_url) {
				$this->purgeUrl($feed_url);
			}

			// 4. Purge Related Taxonomies (Categories, Tags, Custom Taxonomies)
			$taxonomies = \get_post_taxonomies($post_id);
			if (!empty($taxonomies)) {
				foreach ($taxonomies as $tax) {
					$terms = \get_the_terms($post_id, $tax);
					if (!empty($terms) && !\is_wp_error($terms)) {
						foreach ($terms as $term) {
							$term_link = \get_term_link($term, $tax);
							if (!\is_wp_error($term_link) && $term_link) {
								$this->purgeUrl($term_link);
							}
						}
					}
				}
			}

			// 5. Purge Author Archive
			$author_id = (int) \get_post_field('post_author', $post_id);
			if ($author_id > 0) {
				$author_url = \get_author_posts_url($author_id);
				if ($author_url) {
					$this->purgeUrl($author_url);
				}
			}

			// 6. Purge WooCommerce Shop Page if applicable
			if (function_exists('wc_get_page_id') && \get_post_type($post_id) === 'product') {
				$shop_page_id = \wc_get_page_id('shop');
				if ($shop_page_id > 0) {
					$shop_url = \get_permalink($shop_page_id);
					if ($shop_url) {
						$this->purgeUrl($shop_url);
					}
				}
			}
		} finally {
			$this->collecting_purges = $was_collecting;
			if (! $was_collecting) {
				$this->dispatchPendingPurges();
			}
		}
	}

	public function onPostSaved($post_id, $post = null, $update = false): void
	{
		$this->purgePostRelations((int) $post_id);
	}

	public function onCommentPosted($comment_id, $comment_approved = 1): void
	{
		$comment = \get_comment($comment_id);
		if ($comment && !empty($comment->comment_post_ID)) {
			$this->purgePostRelations((int) $comment->comment_post_ID);
		}
	}

	public function onPostTrashed($post_id): void
	{
		$this->purgePostRelations((int) $post_id);
	}

	private function shouldCache()
	{
		if (is_user_logged_in() || (isset($_SERVER['REQUEST_METHOD']) && \sanitize_text_field(\wp_unslash($_SERVER['REQUEST_METHOD'])) !== 'GET') || is_search() || is_404()) {
			return false;
		}

		$uri = isset($_SERVER['REQUEST_URI']) ? (string) \esc_url_raw(\wp_unslash($_SERVER['REQUEST_URI'])) : '/';
		$path = (string) wp_parse_url($uri, PHP_URL_PATH);
		if ('' === $path) {
			$path = '/';
		}
		// The default WooCommerce endpoints are known bypasses. Decide these
		// before resolving all configured WooCommerce page permalinks below.
		if (preg_match('#^/(?:cart|checkout|my-account|gio-hang|thanh-toan|tai-khoan)(?:/|$)#i', $path)) {
			return false;
		}
		$query = isset($_SERVER['QUERY_STRING']) ? (string) \sanitize_text_field(\wp_unslash($_SERVER['QUERY_STRING'])) : (string) wp_parse_url($uri, PHP_URL_QUERY);
		if (! CacheQueryPolicy::isCacheSafe($query)) {
			return false;
		}

		$options = (array) get_option('vnspo_options', array());
		if (class_exists('\VNSPO\Services\Optimization\Cache\PageCacheCompatibility')
			&& '' !== \VNSPO\Services\Optimization\Cache\PageCacheCompatibility::activeExternalOwner()) {
			return false;
		}

		// Keep the PHP cache consistent with server rewrites, including WordPress
		// installs whose core or public site lives below the domain root.
		$protected_paths = array(
			'/wp-admin', '/wp-login.php', '/wp-register.php', '/xmlrpc.php', '/wp-json',
			'/wc-api', '/cart', '/checkout', '/my-account',
			'/gio-hang', '/thanh-toan', '/tai-khoan',
		);
		$protected_urls = array(
			home_url('/wp-json'),
			site_url('/wp-admin'),
			site_url('/wp-login.php'),
			site_url('/wp-register.php'),
			site_url('/xmlrpc.php'),
		);
		foreach ($protected_urls as $url) {
			$protected_path = wp_parse_url($url, PHP_URL_PATH);
			if (is_string($protected_path) && '' !== $protected_path && '/' !== $protected_path) {
				$protected_paths[] = untrailingslashit($protected_path);
			}
		}
		if (function_exists('wc_get_page_permalink')) {
			foreach (array('cart', 'checkout', 'myaccount') as $page) {
				$protected_path = wp_parse_url(wc_get_page_permalink($page), PHP_URL_PATH);
				if (is_string($protected_path) && '' !== $protected_path && '/' !== $protected_path) {
					$protected_paths[] = untrailingslashit($protected_path);
				}
			}
		}
		$protected_patterns = array_map(static function ($protected_path) {
			return preg_quote($protected_path, '#') . '(?:/|$)';
		}, array_unique($protected_paths));
		if (preg_match('#^(?:' . implode('|', $protected_patterns) . ')#i', $path)) {
			return false;
		}

		$default_rejected_cookies = array(
			'wordpress_logged_in',
			'wp-postpass',
			'comment_author',
			'woocommerce_items_in_cart',
			'woocommerce_cart_hash',
			'woocommerce_recently_viewed',
			'wp_woocommerce_session_',
			'yith_wcwl_session_',
			'edd_items_in_cart',
		);
		$configured_rejected_cookies = isset($options['cache_reject_cookies']) ? $options['cache_reject_cookies'] : array();
		if (! is_array($configured_rejected_cookies)) {
			$configured_rejected_cookies = '' !== trim((string) $configured_rejected_cookies) ? preg_split('/[\r\n,]+/', (string) $configured_rejected_cookies) : array();
		}
		$filtered_rejected_cookies = apply_filters('vnspo_cache_reject_cookies', $configured_rejected_cookies);
		$rejected_cookies = array_merge($default_rejected_cookies, is_array($filtered_rejected_cookies) ? $filtered_rejected_cookies : array());
		$cookie_header = isset($_SERVER['HTTP_COOKIE']) ? (string) \sanitize_text_field(\wp_unslash($_SERVER['HTTP_COOKIE'])) : '';
		foreach ($rejected_cookies as $cookie_name) {
			$cookie_name = trim((string) $cookie_name);
			if ('' !== $cookie_name && false !== stripos($cookie_header, $cookie_name)) {
				return false;
			}
		}

		// Auto-exclude WooCommerce (Free)
		if (function_exists('is_woocommerce') && (is_cart() || is_checkout() || is_account_page())) {
			return false;
		}

		if (empty($options['page_cache'])) {
			return false;
		}

		// Regex Exclusions
		if (! empty($options['cache_exclusions'])) {
			$patterns = explode("\n", $options['cache_exclusions']);
			$uri      = \sanitize_text_field(\wp_unslash($_SERVER['REQUEST_URI'] ?? ''));

			foreach ($patterns as $pattern) {
				$pattern = trim($pattern);
				if (empty($pattern)) {
					continue;
				}
				// Handle comments
				if (strpos($pattern, '#') === 0) {
					continue;
				}

				// Regex check
				if (@preg_match('#' . $pattern . '#', $uri)) {
					return false;
				}
			}
		}

		return true;
	}

	private function getCacheKey($host_override = null, $uri_override = null, $mobile_override = null, $ssl_override = null, $webp_override = null)
	{
		// SECURITY: Enhanced validation for HTTP_HOST
		$host = '';
		if (null !== $host_override) {
			$raw_host = (string) $host_override;
		} elseif (isset($_SERVER['HTTP_HOST'])) {
			$raw_host = \sanitize_text_field(\wp_unslash($_SERVER['HTTP_HOST']));
		} else {
			$raw_host = (string) \wp_parse_url(\home_url(), PHP_URL_HOST);
		}
		$host = strtolower(preg_replace('/:\\d+$/', '', (string) $raw_host));
		if (strlen($host) > 253 || ! preg_match('/^[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?(?:\\.[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?)*$/', $host)) {
			return '';
		}

		// SECURITY: Enhanced validation for REQUEST_URI
		$uri = '';
		$raw_uri = null !== $uri_override ? (string) $uri_override : (isset($_SERVER['REQUEST_URI']) ? (string) \esc_url_raw(\wp_unslash($_SERVER['REQUEST_URI'])) : '/');
		$uri = (string) \wp_parse_url($raw_uri, PHP_URL_PATH);
		if ('' === $uri) $uri = '/';
		if (preg_match('/[\\\\\\x00-\\x1F]/', $uri)) return '';
		$segments = array();
		foreach (explode('/', trim($uri, '/')) as $segment) {
			if ('' === $segment) continue;
			$decoded = rawurldecode($segment);
			if ('.' === $decoded || '..' === $decoded || false !== strpos($decoded, '/') || false !== strpos($decoded, '\\')) return '';
			$segments[] = rawurlencode($decoded);
		}

		// Detect mobile variant
		$options = (array) \get_option('vnspo_options', array());
		$mobile_suffix = '';
		$ua = isset($_SERVER['HTTP_USER_AGENT']) ? strtolower((string) \sanitize_text_field(\wp_unslash($_SERVER['HTTP_USER_AGENT']))) : '';
		$is_mobile = null !== $mobile_override ? (bool) $mobile_override : (! empty($options['cache_mobile']) && (bool) preg_match('/mobile|android|iphone|ipod|iemobile|windows phone/', $ua));
		if ($is_mobile) {
			$mobile_suffix = '-mobile';
		}
		$ssl_suffix = (null !== $ssl_override ? (bool) $ssl_override : $this->isHttpsRequest()) ? '-https' : '';
		$accept = isset($_SERVER['HTTP_ACCEPT']) ? (string) \sanitize_text_field(\wp_unslash($_SERVER['HTTP_ACCEPT'])) : '';
		$webp_suffix = (null !== $webp_override ? (bool) $webp_override : (! empty($options['cache_webp']) && false !== strpos($accept, 'image/webp'))) ? '-webp' : '';
		$path = implode('/', $segments);
		return $host . ('' !== $path ? '/' . $path : '') . '/index' . $ssl_suffix . $webp_suffix . $mobile_suffix;
	}

	/**
	 * Match the HTTPS signals used by HtaccessManager's static-file rewrite.
	 *
	 * @return bool
	 */
	private function isHttpsRequest()
	{
		if (function_exists('is_ssl') && is_ssl()) {
			return true;
		}

		// HtaccessManager also recognizes HTTPS requests terminated by a trusted
		// reverse proxy. Keep the PHP cache filename variant in the same tree.
		return isset($_SERVER['HTTP_X_FORWARDED_PROTO'])
			&& 'https' === strtolower(trim((string) \sanitize_text_field(\wp_unslash($_SERVER['HTTP_X_FORWARDED_PROTO']))));
	}
}
