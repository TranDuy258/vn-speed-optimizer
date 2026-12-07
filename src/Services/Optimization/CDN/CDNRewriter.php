<?php

namespace VNSPO\Services\Optimization\CDN;

if (! defined('ABSPATH')) {
	exit;
}

/**
 * CDNRewriter
 *
 * Full CDN rewrite engine mirroring WP Rocket's CDN subsystem.
 * Rewrites URLs for:
 * - Scripts (.js)
 * - Styles (.css)
 * - Images (jpg, png, gif, webp, svg, etc.)
 * - Media files (video, audio, fonts)
 *
 * Features:
 * - Multiple CDN domains (cnames)
 * - Content-type based CDN assignment
 * - Path exclusion patterns
 * - Protocol-relative URL support
 * - Quoted and unquoted URL rewriting
 * - srcset attribute rewriting
 * - Style attribute rewriting
 *
 * @since 1.3.0
 */
class CDNRewriter {

	/**
	 * CDN configuration
	 */
	private $cdn_options = [];

	/**
	 * CDN hosts
	 */
	private $cdn_hosts = [];

	/**
	 * Constructor
	 */
	public function __construct() {
		$this->loadOptions();
		$this->registerHooks();
	}

	/**
	 * Load CDN options
	 */
	private function loadOptions() {
		$options = get_option('vnspo_options', []);

		$this->cdn_options = [
			'enabled'  => ! empty($options['cdn_enabled']),
			'cnames'   => $this->parseCnames($options['cdn_cnames'] ?? ''),
			'excludes' => $this->parseExcludes($options['cdn_excludes'] ?? ''),
			'protocol' => ! empty($options['cdn_http_only']) ? 'http' : 'auto',
		];

		// Build CDN hosts list
		$this->cdn_hosts = [];
		if (! empty($this->cdn_options['cnames'])) {
			foreach ($this->cdn_options['cnames'] as $cname) {
				$this->cdn_hosts[] = $this->ensureProtocol($cname);
			}
		}

		// Also add the base CDN URL if set
		$base_url = $options['cdn_url'] ?? '';
		if ($base_url && ! in_array($base_url, $this->cdn_hosts, true)) {
			$this->cdn_hosts[] = $this->ensureProtocol($base_url);
		}
	}

	/**
	 * Parse cnames from option (comma or newline separated)
	 */
	private function parseCnames($input) {
		if (empty($input)) {
			return [];
		}

		if (is_array($input)) {
			return array_filter($input);
		}

		$cnames = preg_split('/[,\n\r]+/', $input);
		return array_filter(array_map('trim', $cnames));
	}

	/**
	 * Parse exclusion patterns
	 */
	private function parseExcludes($input) {
		if (empty($input)) {
			return [];
		}

		if (is_array($input)) {
			return array_filter($input);
		}

		$excludes = preg_split('/[,\n\r]+/', $input);
		return array_filter(array_map('trim', $excludes));
	}

	/**
	 * Ensure protocol prefix
	 */
	private function ensureProtocol($url) {
		if (strpos($url, '//') === 0) {
			$scheme = is_ssl() ? 'https:' : 'http:';
			return $scheme . $url;
		}
		if (strpos($url, 'http') !== 0) {
			$scheme = is_ssl() ? 'https://' : 'http://';
			return $scheme . $url;
		}
		return $url;
	}

	/**
	 * Register WordPress hooks
	 */
	private function registerHooks() {
		if (! $this->cdn_options['enabled'] || empty($this->cdn_hosts)) {
			return;
		}

		// Frontend only
		if ( is_admin() ) {
			return;
		}

		// HTML buffer rewriting (main entry point)
		add_filter('vnspo_buffer', [$this, 'rewriteBuffer']);

		// WordPress native srcset
		add_filter('wp_calculate_image_srcset', [$this, 'rewriteSrcset'], PHP_INT_MAX);

		// Individual image tags
		add_filter('wp_get_attachment_url', [$this, 'rewriteAttachmentUrl']);

		// Stylesheet links
		add_filter('style_loader_src', [$this, 'rewriteUrl'], PHP_INT_MAX);

		// Script sources
		add_filter('script_loader_src', [$this, 'rewriteUrl'], PHP_INT_MAX);
	}

	/**
	 * Rewrite HTML buffer (main rewriting entry point)
	 *
	 * @param string $buffer HTML content
	 * @return string
	 */
	public function rewriteBuffer($buffer) {
		if (! $this->cdn_options['enabled'] || empty($this->cdn_hosts)) {
			return $buffer;
		}

		if (! $this->shouldRewrite()) {
			return $buffer;
		}

		// Get the CDN host for this request (round-robin or hash-based)
		$cdn_host = $this->getCdnHost();

		// Rewrite <link> tags (stylesheets)
		$buffer = $this->rewriteLinkTags($buffer, $cdn_host);

		// Rewrite <script> tags
		$buffer = $this->rewriteScriptTags($buffer, $cdn_host);

		// Rewrite <img> and other tags
		$buffer = $this->rewriteImgTags($buffer, $cdn_host);

		// Rewrite inline styles
		$buffer = $this->rewriteInlineStyles($buffer, $cdn_host);

		// Rewrite background images in style attributes
		$buffer = $this->rewriteBackgroundImages($buffer, $cdn_host);

		return $buffer;
	}

	/**
	 * Rewrite <link> tags (CSS files)
	 */
	private function rewriteLinkTags($buffer, $cdn_host) {
		// Pattern for <link rel="stylesheet" href="...">
		$pattern = '/(<link[^>]*href\s*=\s*)(["\'])([^"\']+)\2([^>]*>)/i';

		$buffer = preg_replace_callback($pattern, function ($matches) use ($cdn_host) {
			$tag    = $matches[1];
			$quote  = $matches[2];
			$url    = $matches[3];
			$rest   = $matches[4];

			if ($this->shouldExclude($url, ['css'])) {
				return $matches[0];
			}

			$new_url = $this->getCdnUrl($url, $cdn_host);
			return $tag . $quote . $new_url . $quote . $rest;
		}, $buffer);

		// Also rewrite preloaded stylesheets
		$pattern2 = '/(<link[^>]*rel\s*=\s*(["\'])preload(["\'])[^>]*href\s*=\s*)(["\'])([^"\']+)\4([^>]*as\s*=\s*(["\'])style(["\'])[^>]*>)/i';

		$buffer = preg_replace_callback($pattern2, function ($matches) use ($cdn_host) {
			$url = $matches[5];
			if ($this->shouldExclude($url, ['css'])) {
				return $matches[0];
			}
			$new_url = $this->getCdnUrl($url, $cdn_host);
			return $matches[1] . $matches[4] . $new_url . $matches[4] . $matches[6];
		}, $buffer);

		return $buffer;
	}

	/**
	 * Rewrite <script> tags
	 */
	private function rewriteScriptTags($buffer, $cdn_host) {
		$pattern = '/(<script[^>]*src\s*=\s*)(["\'])([^"\']+)\2([^>]*>)/i';

		$buffer = preg_replace_callback($pattern, function ($matches) use ($cdn_host) {
			$tag   = $matches[1];
			$quote = $matches[2];
			$url   = $matches[3];
			$rest  = $matches[4];

			if ($this->shouldExclude($url, ['js'])) {
				return $matches[0];
			}

			$new_url = $this->getCdnUrl($url, $cdn_host);
			return $tag . $quote . $new_url . $quote . $rest;
		}, $buffer);

		return $buffer;
	}

	/**
	 * Rewrite <img> and related tags
	 */
	private function rewriteImgTags($buffer, $cdn_host) {
		// <img src="...">
		$pattern = '/(<img[^>]*src\s*=\s*)(["\'])([^"\']+)\2([^>]*>)/i';

		$buffer = preg_replace_callback($pattern, function ($matches) use ($cdn_host) {
			$url = $matches[3];

			if ($this->shouldExclude($url, ['images'])) {
				return $matches[0];
			}

			$new_url = $this->getCdnUrl($url, $cdn_host);
			return $matches[1] . $matches[2] . $new_url . $matches[2] . $matches[4];
		}, $buffer);

		// <source src="...">
		$pattern2 = '/(<source[^>]*src\s*=\s*)(["\'])([^"\']+)\2/i';

		$buffer = preg_replace_callback($pattern2, function ($matches) use ($cdn_host) {
			$url = $matches[3];

			if ($this->shouldExclude($url, ['images', 'video', 'audio'])) {
				return $matches[0];
			}

			$new_url = $this->getCdnUrl($url, $cdn_host);
			return $matches[1] . $matches[2] . $new_url . $matches[2];
		}, $buffer);

		// <video poster="...">
		$pattern3 = '/(<video[^>]*poster\s*=\s*)(["\'])([^"\']+)\2/i';

		$buffer = preg_replace_callback($pattern3, function ($matches) use ($cdn_host) {
			$url = $matches[3];

			if ($this->shouldExclude($url, ['images'])) {
				return $matches[0];
			}

			$new_url = $this->getCdnUrl($url, $cdn_host);
			return $matches[1] . $matches[2] . $new_url . $matches[2];
		}, $buffer);

		return $buffer;
	}

	/**
	 * Rewrite inline style content (CSS blocks)
	 */
	private function rewriteInlineStyles($buffer, $cdn_host) {
		$pattern = '/(<style[^>]*>.*?url\s*\()(["\']?)([^"\')\s]+)\2/i';

		$buffer = preg_replace_callback($pattern, function ($matches) use ($cdn_host) {
			$url = $matches[3];

			if ($this->shouldExclude($url, ['images', 'fonts'])) {
				return $matches[0];
			}

			$new_url = $this->getCdnUrl($url, $cdn_host);
			return str_replace($url, $new_url, $matches[0]);
		}, $buffer);

		return $buffer;
	}

	/**
	 * Rewrite background-image in style attributes
	 */
	private function rewriteBackgroundImages($buffer, $cdn_host) {
		$pattern = '/(style\s*=\s*["\'][^"\']*url\s*\()(["\']?)([^"\')\s]+)\2/i';

		$buffer = preg_replace_callback($pattern, function ($matches) use ($cdn_host) {
			$url = $matches[3];

			if ($this->shouldExclude($url, ['images'])) {
				return $matches[0];
			}

			$new_url = $this->getCdnUrl($url, $cdn_host);
			return str_replace($url, $new_url, $matches[0]);
		}, $buffer);

		return $buffer;
	}

	/**
	 * Rewrite wp_calculate_image_srcset (srcset attribute)
	 */
	public function rewriteSrcset($sources) {
		if (! $this->cdn_options['enabled'] || empty($this->cdn_hosts)) {
			return $sources;
		}

		$cdn_host = $this->getCdnHost();

		foreach ($sources as $i => $source) {
			if ($this->shouldExclude($source['url'], ['images'])) {
				continue;
			}

			$sources[$i]['url'] = $this->getCdnUrl($source['url'], $cdn_host);
		}

		return $sources;
	}

	/**
	 * Rewrite attachment URL
	 */
	public function rewriteAttachmentUrl($url) {
		if (! $this->cdn_options['enabled'] || empty($this->cdn_hosts)) {
			return $url;
		}

		if ($this->shouldExclude($url, ['images', 'media'])) {
			return $url;
		}

		return $this->getCdnUrl($url, $this->getCdnHost());
	}

	/**
	 * Rewrite individual URL (used by filters)
	 */
	public function rewriteUrl($url) {
		if (! $this->cdn_options['enabled'] || empty($this->cdn_hosts)) {
			return $url;
		}

		$ext = pathinfo(\wp_parse_url($url, PHP_URL_PATH), PATHINFO_EXTENSION);

		$type = $this->getTypeByExtension($ext);

		if ($this->shouldExclude($url, [$type])) {
			return $url;
		}

		return $this->getCdnUrl($url, $this->getCdnHost());
	}

	/**
	 * Get CDN URL for a local URL
	 */
	private function getCdnUrl($url, $cdn_host) {
		// Already on CDN
		foreach ($this->cdn_hosts as $host) {
			if (strpos($url, $host) === 0) {
				return $url;
			}
		}

		// Parse original URL
		$parsed = wp_parse_url($url);

		// Build CDN URL
		$cdn_url  = $cdn_host;
		$cdn_url .= isset($parsed['path']) ? $parsed['path'] : '/';
		if (isset($parsed['query'])) {
			$cdn_url .= '?' . $parsed['query'];
		}

		return $cdn_url;
	}

	/**
	 * Get CDN host (round-robin based on URL hash)
	 */
	private function getCdnHost() {
		if (empty($this->cdn_hosts)) {
			return $this->getSafeHomeUrl();
		}

		if (count($this->cdn_hosts) === 1) {
			return $this->cdn_hosts[0];
		}

		// Simple hash-based distribution
		$hash = crc32($this->getSafeHomeUrl());
		$index = $hash % count($this->cdn_hosts);

		return $this->cdn_hosts[$index];
	}

	/**
	 * Determine content type by file extension
	 */
	private function getTypeByExtension($ext) {
		$ext = strtolower($ext);

		$map = [
			'css' => 'css',
			'js'  => 'js',
			'jpg' => 'images', 'jpeg' => 'images', 'png' => 'images',
			'gif' => 'images', 'webp' => 'images', 'svg' => 'images',
			'ico' => 'images', 'avif' => 'images', 'avifs' => 'images',
			'mp4' => 'video', 'webm' => 'video', 'ogv' => 'video',
			'mp3' => 'audio', 'ogg' => 'audio', 'wav' => 'audio',
			'woff' => 'fonts', 'woff2' => 'fonts', 'ttf' => 'fonts',
			'otf' => 'fonts', 'eot' => 'fonts',
		];

		return $map[$ext] ?? 'all';
	}

	/**
	 * Check if URL should be excluded from CDN
	 */
	private function shouldExclude($url, $types) {
		// Empty URL
		if (empty($url)) {
			return true;
		}

		// External URL
		$url_host = wp_parse_url($url, PHP_URL_HOST);
		$home_host = wp_parse_url($this->getSafeHomeUrl(), PHP_URL_HOST);
		if ($url_host && $url_host !== $home_host) {
			return true;
		}

		// Already CDN URL
		foreach ($this->cdn_hosts as $host) {
			$cdn_host_parsed = wp_parse_url($host, PHP_URL_HOST);
			if ($url_host === $cdn_host_parsed) {
				return true;
			}
		}

		// Check exclusion patterns
		foreach ($this->cdn_options['excludes'] as $pattern) {
			if (fnmatch($pattern, basename($url))) {
				return true;
			}
		}

		// Check type-based exclusion
		$path = wp_parse_url($url, PHP_URL_PATH);
		$ext = pathinfo($path, PATHINFO_EXTENSION);
		$type = $this->getTypeByExtension($ext);

		// If types is ['all'], skip type check
		if (! in_array('all', $types, true) && ! in_array($type, $types, true) && ! in_array('images', $types, true)) {
			return true;
		}

		return false;
	}

	/**
	 * Check if rewriting should run (avoid admin/ajax/cron)
	 */
	private function shouldRewrite() {
		if (is_admin() && ! wp_doing_ajax()) {
			return false;
		}
		if (wp_doing_cron()) {
			return false;
		}
		if (wp_doing_rest()) {
			return false;
		}
		return true;
	}

	/**
	 * Get CDN status info
	 */
	public function getStatus() {
		return [
			'enabled'  => $this->cdn_options['enabled'],
			'hosts'    => $this->cdn_hosts,
			'excludes' => $this->cdn_options['excludes'],
			'count'    => count($this->cdn_hosts),
		];
	}

	/**
	 * Get home URL with fallback validation.
	 * Prevents returning 0.0.0.1 when WordPress home option is misconfigured.
	 *
	 * @return string
	 */
	private function getSafeHomeUrl()
	{
		$home_url = home_url();

		// If home_url returns a placeholder IP, try site_url as fallback
		if (preg_match('/^https?:\/\/0\.0\.0\.1(?::\d+)?/', $home_url)) {
			$site_url = site_url();
			if (! preg_match('/^https?:\/\/0\.0\.0\.1(?::\d+)?/', $site_url)) {
				return rtrim($site_url, '/');
			}
		}

		return rtrim($home_url, '/');
	}
}
