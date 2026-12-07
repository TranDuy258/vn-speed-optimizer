<?php
/* VNSPO_ADVANCED_CACHE */
/**
 * VN Speed Optimizer - Advanced Cache Drop-in.
 * Serves cached static HTML before WordPress loads themes and plugins.
 */

if (! defined('ABSPATH')) {
	exit;
}

// phpcs:disable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- Drop-in template executes before WordPress core initializes; superglobals are read safely for pre-flight static caching.
if (! function_exists('vnspo_serve_advanced_cache')) {
	function vnspo_serve_advanced_cache() {
		$vnspoStart = microtime(true);
		$method     = isset($_SERVER['REQUEST_METHOD']) ? strtoupper((string) $_SERVER['REQUEST_METHOD']) : 'GET';
		if ('GET' !== $method && 'HEAD' !== $method) {
			return;
		}
		$isHead = ('HEAD' === $method);

		$rawUri = isset($_SERVER['REQUEST_URI']) ? (string) $_SERVER['REQUEST_URI'] : '/';
		if (false !== strpos($rawUri, '?')) {
			$query = (string) /* phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url */ parse_url($rawUri, PHP_URL_QUERY);
			if ('' !== $query) {
				$queryParams = array();
				parse_str($query, $queryParams);
				$ignoredTracking = array(
					'fbclid'   => true,
					'gclid'    => true,
					'ttclid'   => true,
					'msclkid'  => true,
					'yclid'    => true,
					'zarsrc'   => true,
					'utm_id'   => true,
				);
				$hasNonTracking = false;
				if (is_array($queryParams)) {
					foreach ($queryParams as $paramKey => $paramVal) {
						$keyLower = strtolower((string) $paramKey);
						if ('' === $keyLower || isset($ignoredTracking[$keyLower]) || 0 === strpos($keyLower, 'utm_')) {
							continue;
						}
						$hasNonTracking = true;
						break;
					}
				}
				if ($hasNonTracking) {
					// Bypass when non-tracking query string is present (e.g. vnspo_preview=1, nocache, wc-ajax, search).
					return;
				}
			}
		}

		if (! empty($_COOKIE) && is_array($_COOKIE)) {
			foreach (array_keys($_COOKIE) as $cookieName) {
				$name = (string) $cookieName;
				if (
					0 === strpos($name, 'wordpress_logged_in_') ||
					0 === strpos($name, 'wp-postpass_') ||
					0 === strpos($name, 'comment_author_') ||
					'woocommerce_items_in_cart' === $name ||
					'woocommerce_cart_hash' === $name ||
					'woocommerce_recently_viewed' === $name ||
					0 === strpos($name, 'wp_woocommerce_session_') ||
					0 === strpos($name, 'yith_wcwl_session_')
				) {
					return;
				}
			}
		}

		$rawHost = isset($_SERVER['HTTP_HOST']) ? (string) $_SERVER['HTTP_HOST'] : '';
		$host = strtolower((string) preg_replace('/:\d+$/', '', $rawHost));
		if ('' === $host || strlen($host) > 253 || ! preg_match('/^[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?(?:\.[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?)*$/', $host)) {
			return;
		}

		$uriPath = (string) /* phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url */ parse_url($rawUri, PHP_URL_PATH);
		if ('' === $uriPath) {
			$uriPath = '/';
		}
		if (preg_match('/[\x00-\x1F\\\\]/', $uriPath)) {
			return;
		}

		$segments = array();
		foreach (explode('/', trim($uriPath, '/')) as $segment) {
			if ('' === $segment) {
				continue;
			}
			$decoded = rawurldecode($segment);
			if ('.' === $decoded || '..' === $decoded || false !== strpos($decoded, '/') || false !== strpos($decoded, '\\')) {
				return;
			}
			$segments[] = rawurlencode($decoded);
		}

		$isHttps = (
			(! empty($_SERVER['HTTPS']) && 'off' !== strtolower((string) $_SERVER['HTTPS'])) ||
			(isset($_SERVER['SERVER_PORT']) && '443' === (string) $_SERVER['SERVER_PORT']) ||
			(isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && 'https' === strtolower((string) $_SERVER['HTTP_X_FORWARDED_PROTO']))
		);

		$cacheDir    = defined('WP_CONTENT_DIR') ? rtrim(WP_CONTENT_DIR, '/\\') . '/uploads/vnspo-cache/' : '';
		$ttl         = 86400;
		$useMobile   = false;
		$useWebp     = false;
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

		$configFile = defined('WP_CONTENT_DIR') ? rtrim(WP_CONTENT_DIR, '/\\') . '/vnspo-config/advanced-cache-config.php' : '';
		if ('' !== $configFile && is_readable($configFile)) {
			$cfg = include $configFile;
			if (is_array($cfg)) {
				if (! empty($cfg['cache_dir'])) {
					$cacheDir = rtrim((string) $cfg['cache_dir'], '/\\') . '/';
				}
				if (! empty($cfg['ttl'])) {
					$ttl = max(300, (int) $cfg['ttl']);
				}
				$useMobile = ! empty($cfg['cache_mobile']);
				$useWebp   = ! empty($cfg['cache_webp']);
				if (! empty($cfg['exclude_uris']) && is_array($cfg['exclude_uris'])) {
					$excludeUris = array_values(array_unique(array_merge($excludeUris, $cfg['exclude_uris'])));
				}
			}
		}

		$normalizedUriPath = '/' . ltrim(strtolower($uriPath), '/');
		foreach ($excludeUris as $exUri) {
			if (! is_string($exUri)) {
				continue;
			}
			$exPrefix = '/' . ltrim(strtolower(trim($exUri)), '/');
			if ('/' === $exPrefix) {
				continue;
			}
			if (0 === strpos($normalizedUriPath, $exPrefix)) {
				return;
			}
		}

		if ('' === $cacheDir || ! is_dir($cacheDir)) {
			return;
		}

		$ua = isset($_SERVER['HTTP_USER_AGENT']) ? strtolower((string) $_SERVER['HTTP_USER_AGENT']) : '';
		$mobileSuffix = ($useMobile && preg_match('/mobile|android|iphone|ipod|iemobile|windows phone/', $ua)) ? '-mobile' : '';
		$sslSuffix    = $isHttps ? '-https' : '';
		$accept       = isset($_SERVER['HTTP_ACCEPT']) ? (string) $_SERVER['HTTP_ACCEPT'] : '';
		$webpSuffix   = ($useWebp && false !== strpos($accept, 'image/webp')) ? '-webp' : '';

		$path = implode('/', $segments);
		$key  = $host . ('' !== $path ? '/' . $path : '') . '/index' . $sslSuffix . $webpSuffix . $mobileSuffix;
		$htmlFile = $cacheDir . $key . '.html';

		if (! is_file($htmlFile) || (time() - (int) @filemtime($htmlFile)) >= $ttl) {
			return;
		}

		$realCacheDir = realpath($cacheDir);
		$realFile     = realpath($htmlFile);
		if (! $realCacheDir || ! $realFile || 0 !== strpos($realFile, $realCacheDir)) {
			return;
		}
		if ((int) @filesize($realFile) < 64) {
			return;
		}

		$dropinMs = number_format((microtime(true) - $vnspoStart) * 1000, 2, '.', '');
		$etag     = '"' . md5_file($realFile) . '"';
		if (isset($_SERVER['HTTP_IF_NONE_MATCH']) && trim((string) $_SERVER['HTTP_IF_NONE_MATCH']) === $etag) {
			header('HTTP/1.1 304 Not Modified');
			header('Cache-Control: public, max-age=0, must-revalidate');
			header('X-VNSPO-Cache: HIT-DROPIN');
			header('X-VNSPO-Dropin-Ms: ' . $dropinMs);
			exit;
		}

		$acceptEncoding = isset($_SERVER['HTTP_ACCEPT_ENCODING']) ? strtolower((string) $_SERVER['HTTP_ACCEPT_ENCODING']) : '';
		$brFile         = $realFile . '.br';
		$gzFile         = $realFile . '.gz';

		header('Content-Type: text/html; charset=UTF-8');
		header('Cache-Control: public, max-age=0, must-revalidate');
		header('Vary: Accept-Encoding');
		header('ETag: ' . $etag);
		header('X-VNSPO-Cache: HIT-DROPIN');
		header('X-VNSPO-Dropin-Ms: ' . $dropinMs);

		if ($isHead) {
			exit;
		}

		if (false !== strpos($acceptEncoding, 'br') && is_file($brFile) && is_readable($brFile)) {
			header('Content-Encoding: br');
			/* phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile */ readfile($brFile);
			exit;
		}
		if (false !== strpos($acceptEncoding, 'gzip') && is_file($gzFile) && is_readable($gzFile)) {
			header('Content-Encoding: gzip');
			/* phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile */ readfile($gzFile);
			exit;
		}

		/* phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile */ readfile($realFile);
		exit;
	}
}

vnspo_serve_advanced_cache();
