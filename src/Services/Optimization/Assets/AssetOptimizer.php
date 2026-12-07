<?php

namespace VNSPO\Services\Optimization\Assets;

if (! defined('ABSPATH')) {
	exit;
}

class AssetOptimizer
{


	private $exclude_css = array('flatsome', 'flatsome-style', 'style'); // Prevent FOUC on main theme
	private $exclude_js  = array(
		'admin-bar',
		'jquery',
		'jquery-core',
		'jquery-migrate',
		'wp-api-fetch',
		'wp-blocks',
		'wp-components',
		'wp-data',
		'wp-dom-ready',
		'wp-element',
		'wp-hooks',
		'wp-i18n',
		'wp-polyfill',
		'wp-url',
		'wp-embed',
	);

	/**
	 * @var \VNSPO\Services\ConfigService
	 */
	private $config;

	public function __construct($config)
	{
		$this->config = $config;

		if (is_admin()) {
			return;
		}

		// 1. Critical CSS (Inline)
		if ($this->config->isEnabled('critical_css')) {
			\add_action('wp_enqueue_scripts', array($this, 'inlineCriticalCSS'), 20);
		}

		// 3. Defer JS (Non-blocking JS)
		if ($this->config->isEnabled('enable_defer_js')) {
			\add_filter('script_loader_tag', array($this, 'deferJS'), 10, 3);
		}

		// 4. Preload Resources (LCP + Fonts)
		if ($this->config->isEnabled('preload_lcp')) {
			\add_action('wp_head', array($this, 'preloadResources'), 1);

			// LCP Monitor (Debug for Admins)
			\add_action('wp_footer', array($this, 'injectLCPMonitor'));
		}

		// 5. Font Optimization
		\add_filter('wp_resource_hints', array($this, 'optimizeFonts'), 10, 2);

		// 6. Non-blocking load for known below-the-fold plugin CSS (preserves theme CSS & CLS = 0)
		if ($this->config->isEnabled('enable_defer_js') || $this->config->isEnabled('interaction_delay_v2')) {
			\add_filter('style_loader_tag', array($this, 'deferBelowFoldPluginCss'), 20, 4);
		}

	}

	/**
	 * Load non-critical third-party plugin stylesheets asynchronously so they do not block LCP.
	 */
	public function deferBelowFoldPluginCss($tag, $handle, $href, $media)
	{
		if (\is_admin() || \apply_filters('vnspo_async_css_active', false)) {
			return $tag;
		}
		if (false !== strpos($tag, 'onload=') || false !== strpos($tag, 'media="print"') || false !== strpos($tag, "media='print'")) {
			return $tag;
		}
		$non_critical_patterns = array(
			'/plugins/wp-social/',
			'/plugins/wp-ultimate-review/',
			'/plugins/wp-consent-api/',
		);
		$matched = false;
		foreach ($non_critical_patterns as $pattern) {
			if (false !== strpos((string) $href, $pattern)) {
				$matched = true;
				break;
			}
		}
		if (! $matched) {
			return $tag;
		}
		$target_media = ($media && 'all' !== $media) ? $media : 'all';
		$async_tag    = preg_replace(
			'/media=(["\'])[^"\']*\1/i',
			'media="print" onload="this.onload=null;this.media=\'' . \esc_attr($target_media) . '\'"',
			$tag,
			1,
			$count
		);
		if (empty($count)) {
			$async_tag = str_replace('<link ', '<link media="print" onload="this.onload=null;this.media=\'' . \esc_attr($target_media) . '\'" ', $tag);
		}
		return $async_tag . '<noscript>' . $tag . '</noscript>';
	}

	/**
	 * Defer JS: Add 'defer' attribute
	 */
	public function deferJS($tag, $handle, $src)
	{
		if (\is_admin()) {
			return $tag;
		}

		foreach ($this->exclude_js as $exclude) {
			if (strpos($handle, $exclude) !== false || strpos($src, $exclude) !== false || strpos($tag, $exclude . '-js') !== false) {
				return $tag;
			}
		}

		if (strpos($src, '/wp-includes/js/dist/') !== false || strpos($src, '/wp-includes/js/') !== false) {
			return $tag;
		}

		if (strpos($tag, ' id="wp-') !== false || strpos($tag, " id='wp-") !== false) {
			return $tag;
		}

		return str_replace(' src', ' defer src', $tag);
	}

	/**
	 * Inline Critical CSS
	 */
	public function inlineCriticalCSS()
	{
		$critical_css = '';
		$css_data     = $this->config->get('critical_css_data');

		// 1. Custom Critical CSS (User Provided)
		if (! empty($css_data)) {
			$critical_css = \base64_decode($css_data);

			// ✅ SECURITY FIX: Validate decoded CSS for XSS/Malicious content
			if ($critical_css && $this->containsMaliciousContent($critical_css)) {
				$critical_css = ''; // Discard malicious content
				if (defined('WP_DEBUG') && WP_DEBUG && defined('WP_DEBUG_LOG') && WP_DEBUG_LOG) {
					// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
					error_log('VNSPO Security: Blocked malicious Critical CSS injection');
				}
			}
		}

		// 2. Fallback Default (If empty)
		if (empty($critical_css)) {
			$critical_css = "
            *{box-sizing:border-box}
            body{margin:0;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Oxygen,Ubuntu,Cantarell,sans-serif;line-height:1.6;color:#333;background:#fff}
            img{max-width:100%;height:auto;display:block}
            a{text-decoration:none}
            .site-header{position:relative;z-index:999;background:#fff}
            .main-navigation{display:block}
            .site-content{padding:1rem}
            .wp-block-image,.blocks-gallery-item{position:relative}
            .wp-block-image img{width:100%;height:auto}
            ";
		}

		\wp_register_style('vnspo-critical', false, array(), defined('VNSPO_VERSION') ? VNSPO_VERSION : '1.2.2');
		\wp_enqueue_style('vnspo-critical');

		// FIXED: Late escaping - strip tags to ensure no HTML/Scripts are injected
		$safe_css = \wp_strip_all_tags($this->minifyCSS($critical_css));
		\wp_add_inline_style('vnspo-critical', $safe_css);
	}

	/**
	 * Preload Resources (Manual + Auto LCP)
	 */
	public function preloadResources()
	{
		$preloaded_urls = array();

		// 1. Auto-Preload Featured Image (Smart LCP)
		if ($this->config->isEnabled('preload_lcp') && is_single() && has_post_thumbnail()) {
			$image_id  = get_post_thumbnail_id();
			$image_src = wp_get_attachment_image_src($image_id, 'full');

			if ($image_src && isset($image_src[0])) {
				$url = $this->normalizePreloadUrl($image_src[0]);
				if (! $url) {
					return;
				}

				// If Smart Images is active, use the CDN URL
				if (class_exists('VNSPO\Services\SmartImages') && $this->config->isEnabled('smart_images')) {
					$url = \VNSPO\Services\SmartImages::get_cdn_url_static($url, $this->config->all());
					$url = $this->normalizePreloadUrl($url);
					if (! $url) {
						return;
					}
				}

				printf('<link rel="preload" href="%s" as="image" fetchpriority="high">' . "\n", \esc_url($url));
				$preloaded_urls[] = $url;
			}
		}

		// 2. Manual Resources
		$manual_urls = $this->config->get('preload_lcp_url');
		if (! empty($manual_urls)) {
			$urls = explode(',', $manual_urls);

			foreach ($urls as $url) {
				$url = $this->normalizePreloadUrl($url);
				if (empty($url) || in_array($url, $preloaded_urls)) {
					continue;
				}

				if (preg_match('/\.(woff2?|ttf|otf)$/i', $url)) {
					printf('<link rel="preload" href="%s" as="font" crossorigin>' . "\n", \esc_url($url));
				} elseif (preg_match('/\.(css)$/i', $url)) {
					printf('<link rel="preload" href="%s" as="style">' . "\n", \esc_url($url));
				} elseif (preg_match('/\.(js)$/i', $url)) {
					printf('<link rel="preload" href="%s" as="script">' . "\n", \esc_url($url));
				} else {
					printf('<link rel="preload" href="%s" as="image" fetchpriority="high">' . "\n", \esc_url($url));
				}
			}
		}
	}

	public function optimizeFonts($urls, $relation_type)
	{
		if ('preconnect' === $relation_type) {
			$urls[] = 'https://fonts.gstatic.com';
			$urls[] = 'https://fonts.googleapis.com';
		}
		return $urls;
	}

	private function minifyCSS($css)
	{
		$css = preg_replace('/\s+/', ' ', $css);
		return str_replace(array(' {', '{ ', ' }', '; ', ': '), array('{', '{', '}', ';', ':'), trim($css));
	}

	/**
	 * Normalize and validate preload URLs before printing resource hints.
	 *
	 * @param string $url Resource URL.
	 * @return string
	 */
	private function normalizePreloadUrl($url)
	{
		$url = trim((string) $url);
		if ($url === '') {
			return '';
		}

		if (strpos($url, '//') === 0) {
			$url = \is_ssl() ? 'https:' . $url : 'http:' . $url;
		} elseif (strpos($url, '/') === 0) {
			$url = \home_url($url);
		}

		$parts = wp_parse_url($url);
		if (empty($parts['scheme']) || empty($parts['host']) || ! in_array(strtolower($parts['scheme']), array('http', 'https'), true)) {
			return '';
		}

		$host = strtolower($parts['host']);
		if ($host === 'localhost' || $host === '0.0.0.0' || $host === '0.0.0.1' || ctype_digit($host)) {
			return '';
		}

		if (filter_var($host, FILTER_VALIDATE_IP) && ! filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
			return '';
		}

		return \esc_url_raw($url);
	}

	/**
	 * Check for malicious content in CSS/JS
	 *
	 * @param string $content
	 * @return bool
	 */
	private function containsMaliciousContent($content)
	{
		$blacklist = array(
			'</style>',
			'<script',
			'javascript:',
			'expression(',
			'vbscript:',
			'onload=',
			'onerror=',
		);

		foreach ($blacklist as $term) {
			if (stripos($content, $term) !== false) {
				return true;
			}
		}

		return false;
	}
	public function injectLCPMonitor()
	{
		if (! current_user_can('manage_options')) {
			return;
		}
?>
		<script>
			// VNSPO LCP Monitor
			new PerformanceObserver((entryList) => {
				for (const entry of entryList.getEntries()) {
					console.log('🚀 [VNSPO] LCP Candidate:', entry.startTime, entry);
				}
			}).observe({
				type: 'largest-contentful-paint',
				buffered: true
			});
		</script>
<?php
	}
}
