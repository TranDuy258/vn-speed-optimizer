<?php

namespace VNSPO\Services\Optimization\Assets;

if (! defined('ABSPATH')) {
	exit;
}

class AssetOptimizer
{


	private $exclude_css = array('flatsome', 'flatsome-style', 'style'); // Prevent FOUC on main theme
	private $exclude_js  = array('wp-embed', 'admin-bar'); // Aggressive Mode: Defer Everything (User Requested)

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

		// 6. Community Network Monitor (Beta)
		if ($this->config->isEnabled('community_cdn')) {
			\add_action('wp_enqueue_scripts', array($this, 'loadNetworkMonitor'), 20);
		}
	}

	/**
	 * Load Network Performance Monitor Script
	 */
	public function loadNetworkMonitor()
	{
		\wp_enqueue_script(
			'vnspo-monitor',
			VNSPO_URL . 'assets/js/vnspo-network-monitor.js',
			array(),
			VNSPO_VERSION,
			true
		);

		\wp_localize_script(
			'vnspo-monitor',
			'vnspo_monitor_config',
			array(
				'enabled'    => true,
				'worker_url' => 'https://edge.vn-nexus.com', // Default Edge Node
				'nonce'      => \wp_create_nonce('vnspo_monitor'),
			)
		);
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
			if (strpos($handle, $exclude) !== false) {
				return $tag;
			}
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
				error_log('VNSPO Security: Blocked malicious Critical CSS injection');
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

		\wp_register_style('vnspo-critical', false);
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
				$url = $image_src[0];

				// If Smart Images is active, use the CDN URL
				if (class_exists('VNSPO\Services\SmartImages') && $this->config->isEnabled('smart_images')) {
					$url = \VNSPO\Services\SmartImages::get_cdn_url_static($url, $this->config->all());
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
				$url = trim($url);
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
