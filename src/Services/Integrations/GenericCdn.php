<?php

namespace VNSPO\Services\Integrations;

use VNSPO\Services\BaseService;

if (! defined('ABSPATH')) {
	exit;
}

/**
 * Class GenericCdn
 *
 * Rewrites static asset URLs (CSS, JS, Images) to use a Generic CDN URL (Pull Zone).
 */
class GenericCdn extends BaseService
{


	private $cdn_hostname;
	private $included_extensions = array('css', 'js', 'jpg', 'jpeg', 'png', 'gif', 'webp', 'svg', 'woff', 'woff2');

	public function __construct()
	{
		parent::__construct('generic_cdn');
	}

	protected function init()
	{
		$options = get_option('vnspo_options', array());

		if (empty($options['generic_cdn_enabled']) || empty($options['generic_cdn_hostname'])) {
			return;
		}

		$this->cdn_hostname = rtrim($options['generic_cdn_hostname'], '/');

		// Hook into asset loader
		add_filter('style_loader_src', array($this, 'rewrite_url'), 99);
		add_filter('script_loader_src', array($this, 'rewrite_url'), 99);

		// Hook into content images (if SmartImages is disabled, or to catch misc generic assets)
		// Usually SmartImages handles content, so we focus on Assets here.
		// But for completeness, we hook into attachment url too.
		add_filter('wp_get_attachment_url', array($this, 'rewrite_url'), 99);
	}

	/**
	 * Rewrite URL to CDN
	 *
	 * @param string $url
	 * @return string
	 */
	public function rewrite_url($url)
	{
		// Verify local domain
		$site_url  = home_url();
		$site_host = \wp_parse_url($site_url, PHP_URL_HOST);

		// Extract host from URL
		$url_host = \wp_parse_url($url, PHP_URL_HOST);

		// Only rewrite if it's hosted locally
		if ($url_host !== $site_host) {
			return $url;
		}

		// Check extension
		$path = \wp_parse_url($url, PHP_URL_PATH);
		$ext  = pathinfo($path, PATHINFO_EXTENSION);

		if (! in_array(strtolower($ext), $this->included_extensions)) {
			return $url;
		}

		// Replace Host
		return str_replace($site_url, $this->cdn_hostname, $url);
	}
}
