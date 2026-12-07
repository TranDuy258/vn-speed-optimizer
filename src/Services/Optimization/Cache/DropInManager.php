<?php

namespace VNSPO\Services\Optimization\Cache;

if (! defined('ABSPATH')) {
	exit;
}

/**
 * DropInManager
 *
 * Manages wp-content/advanced-cache.php drop-in, WP_CACHE constant in wp-config.php,
 * and generates ready-to-paste Nginx server configuration snippets.
 */
class DropInManager {

	const MARKER = 'VNSPO_ADVANCED_CACHE';

	/**
	 * Install advanced-cache.php drop-in and enable WP_CACHE in wp-config.php.
	 *
	 * @return bool
	 */
	public static function install() {
		if (! defined('WP_CONTENT_DIR')) {
			return false;
		}

		$template = dirname(__DIR__, 3) . '/Templates/advanced-cache.php';
		$target   = rtrim(WP_CONTENT_DIR, '/\\') . '/advanced-cache.php';

		if (! is_readable($template)) {
			return false;
		}

		// Do not overwrite another plugin's drop-in unless it belongs to VNSPO.
		if (file_exists($target)) {
			$existing = (string) @file_get_contents($target);
			if (false === strpos($existing, self::MARKER)) {
				return false;
			}
		}

		$content = (string) @file_get_contents($template);
		// phpcs:ignore PluginCheck.CodeAnalysis.WriteFile.PluginDirectoryWrite -- WordPress requires advanced-cache.php drop-in directly in WP_CONTENT_DIR.
		if ('' === $content || false === @file_put_contents($target, $content)) {
			return false;
		}

		self::writeDropInConfig();
		self::setWpConfigCacheConstant(true);
		return true;
	}

	/**
	 * Remove VNSPO-owned advanced-cache.php drop-in and disable WP_CACHE.
	 *
	 * @return bool
	 */
	public static function uninstall() {
		if (! defined('WP_CONTENT_DIR')) {
			return false;
		}

		$target = rtrim(WP_CONTENT_DIR, '/\\') . '/advanced-cache.php';
		if (file_exists($target)) {
			$existing = (string) @file_get_contents($target);
			if (false !== strpos($existing, self::MARKER)) {
				@\wp_delete_file($target);
			}
		}

		$configFile = rtrim(WP_CONTENT_DIR, '/\\') . '/vnspo-config/advanced-cache-config.php';
		if (file_exists($configFile)) {
			@\wp_delete_file($configFile);
		}

		self::setWpConfigCacheConstant(false);
		return true;
	}

	/**
	 * Write lightweight PHP config read by advanced-cache.php.
	 */
	public static function writeDropInConfig() {
		if (! defined('WP_CONTENT_DIR') || ! function_exists('wp_upload_dir')) {
			return;
		}

		$uploadDir = \wp_upload_dir();
		$cacheDir  = ! empty($uploadDir['basedir'])
			? rtrim((string) $uploadDir['basedir'], '/\\') . '/vnspo-cache/'
			: rtrim(WP_CONTENT_DIR, '/\\') . '/uploads/vnspo-cache/';

		$options = function_exists('get_option') ? (array) \get_option('vnspo_options', array()) : array();
		$excludeUris = array(
			'/wp-admin',
			'/wp-login.php',
			'/wp-json',
			'/xmlrpc.php',
			'/wc-api',
			'/cart',
			'/checkout',
			'/my-account',
			'/gio-hang',
			'/thanh-toan',
			'/tai-khoan',
			'/feed',
		);
		if (! empty($options['cache_exclude_urls']) && is_string($options['cache_exclude_urls'])) {
			foreach (preg_split('/[\r\n,]+/', $options['cache_exclude_urls']) ?: array() as $customLine) {
				$cleanUri = trim(\sanitize_text_field((string) $customLine));
				if ('' !== $cleanUri && '/' !== $cleanUri) {
					$excludeUris[] = '/' . ltrim($cleanUri, '/');
				}
			}
		}

		$config  = array(
			'cache_dir'    => $cacheDir,
			'ttl'          => ! empty($options['cache_lifespan']) ? max(300, (int) $options['cache_lifespan']) : 86400,
			'cache_mobile' => ! empty($options['cache_mobile']),
			'cache_webp'   => ! empty($options['cache_webp']),
			'exclude_uris' => array_values(array_unique($excludeUris)),
		);

		$configDir = rtrim(WP_CONTENT_DIR, '/\\') . '/vnspo-config';
		if (! is_dir($configDir) && function_exists('wp_mkdir_p')) {
			\wp_mkdir_p($configDir);
		}
		if (is_dir($configDir)) {
			$php = "<?php\ndefined('ABSPATH') || exit;\nreturn " . var_export($config, true) . ";\n";
			// phpcs:ignore PluginCheck.CodeAnalysis.WriteFile.PluginDirectoryWrite -- Drop-in config read before WordPress uploads/DB load.
			@file_put_contents($configDir . '/advanced-cache-config.php', $php);
		}
	}

	/**
	 * Safely set or update define('WP_CACHE', true|false) in wp-config.php.
	 *
	 * @param bool $enabled Desired WP_CACHE value.
	 * @return bool
	 */
	public static function setWpConfigCacheConstant($enabled) {
		if (! defined('ABSPATH')) {
			return false;
		}

		$wpConfig = rtrim(ABSPATH, '/\\') . '/wp-config.php';
		if (! file_exists($wpConfig) && file_exists(dirname(rtrim(ABSPATH, '/\\')) . '/wp-config.php')) {
			$wpConfig = dirname(rtrim(ABSPATH, '/\\')) . '/wp-config.php';
		}

		if (! file_exists($wpConfig) || ! \wp_is_writable($wpConfig)) {
			return false;
		}

		$raw = (string) @file_get_contents($wpConfig);
		if ('' === $raw) {
			return false;
		}

		$line = "define( 'WP_CACHE', " . ($enabled ? 'true' : 'false') . " ); // Added by VN Speed Optimizer";
		if (preg_match('/define\s*\(\s*[\'"]WP_CACHE[\'"]\s*,\s*(true|false)\s*\)\s*;[^\r\n]*/i', $raw)) {
			$updated = preg_replace(
				'/define\s*\(\s*[\'"]WP_CACHE[\'"]\s*,\s*(true|false)\s*\)\s*;[^\r\n]*/i',
				$line,
				$raw,
				1
			);
		} elseif ($enabled) {
			$updated = preg_replace('/^<\?php\s*/', "<?php\n" . $line . "\n", $raw, 1);
		} else {
			return true;
		}

		if (! is_string($updated) || $updated === $raw) {
			return true;
		}

		// phpcs:ignore PluginCheck.CodeAnalysis.WriteFile.ABSPATHDetected -- Modifying wp-config.php to set WP_CACHE constant is required for advanced-cache drop-in.
		return false !== @file_put_contents($wpConfig, $updated);
	}

	/**
	 * Detect whether current server software is Nginx.
	 *
	 * @param string|null $serverSoftware Optional override for testing.
	 * @return bool
	 */
	public static function isNginx($serverSoftware = null) {
		$software = null !== $serverSoftware
			? (string) $serverSoftware
			: (isset($_SERVER['SERVER_SOFTWARE']) ? (string) $_SERVER['SERVER_SOFTWARE'] : '');
		return false !== stripos($software, 'nginx');
	}

	/**
	 * Build a copy-ready Nginx try_files snippet pointing to the site's cache directory.
	 *
	 * @param string|null $relativeCachePath Optional relative path from web root (for testing).
	 * @return string
	 */
	public static function getNginxSnippet($relativeCachePath = null) {
		if (null === $relativeCachePath) {
			$relativeCachePath = '/wp-content/uploads/vnspo-cache';
			if (function_exists('wp_upload_dir') && defined('ABSPATH')) {
				$uploadDir = \wp_upload_dir();
				if (! empty($uploadDir['basedir'])) {
					$absBase = str_replace('\\', '/', rtrim(ABSPATH, '/\\'));
					$upBase  = str_replace('\\', '/', rtrim((string) $uploadDir['basedir'], '/\\'));
					if (0 === strpos($upBase, $absBase)) {
						$relativeCachePath = substr($upBase, strlen($absBase)) . '/vnspo-cache';
					}
				}
			}
		}

		$base = '/' . trim((string) $relativeCachePath, '/');
		return "# BEGIN VN Speed Optimizer Nginx Cache\n"
			. "set \$vnspo_bypass 0;\n"
			. "if (\$request_method != GET) { set \$vnspo_bypass 1; }\n"
			. "if (\$query_string != \"\") { set \$vnspo_bypass 1; }\n"
			. "if (\$http_cookie ~* \"wordpress_logged_in_|woocommerce_items_in_cart|wp-postpass_|comment_author_\") { set \$vnspo_bypass 1; }\n"
			. "location / {\n"
			. "    try_files {$base}/\$http_host\$uri/index-https.html {$base}/\$http_host\$uri/index.html \$uri \$uri/ /index.php?\$args;\n"
			. "}\n"
			. "# END VN Speed Optimizer Nginx Cache";
	}
}
