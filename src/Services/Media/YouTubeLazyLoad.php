<?php

namespace VNSPO\Services\Media;

defined('ABSPATH') || exit;

/**
 * YouTubeLazyLoad — YouTube iframe lazy loading via thumbnail replacement.
 *
 * Replaces YouTube iframes with a lightweight thumbnail image that only
 * loads the actual iframe when the user clicks play. This eliminates
 * the heavy YouTube embed JS (~500KB) from initial page load.
 *
 * Mirrors: SpeedyCache Pro/main/lazyload.php + LiteSpeed media.cls.php
 *
 * Features:
 * - Thumbnail quality selection (hq/mq)
 * - Click-to-load with privacy-enhanced URL (youtube-nocookie.com)
 * - Custom play button SVG
 * - Responsive aspect ratio preservation
 * - Fallback for no-JS environments
 *
 * @since Tier 1 Upgrade
 */
class YouTubeLazyLoad
{

	/**
	 * YouTube URL patterns to match.
	 *
	 * @var array
	 */
	private $patterns = array(
		'/<iframe[^>]+src=["\'](?:https?:\/\/)?(?:www\.)?(?:youtube\.com\/watch\?v=|youtu\.be\/)([a-zA-Z0-9_-]{11})[^"\']*["\'][^>]*><\/iframe>/i',
		'/<iframe[^>]+src=["\'](?:https?:\/\/)?(?:www\.)?youtube\.com\/embed\/([a-zA-Z0-9_-]{11})[^"\']*["\'][^>]*><\/iframe>/i',
		'/<iframe[^>]+src=["\'](?:https?:\/\/)?(?:www\.)?youtube\.com\/v\/([a-zA-Z0-9_-]{11})[^"\']*["\'][^>]*><\/iframe>/i',
	);

	/**
	 * Thumbnail quality: hq, mq, sd.
	 *
	 * @var string
	 */
	private $quality = 'hq';

	/**
	 * Whether a YouTube embed was replaced on this request.
	 *
	 * @var bool
	 */
	private $has_replaced = false;

	/**
	 * Constructor.
	 */
	public function __construct()
	{
		$options = \get_option('vnspo_options', array());

		if (empty($options['youtube_lazy'])) {
			return;
		}

		$this->quality = isset($options['youtube_thumb_quality']) ? $options['youtube_thumb_quality'] : 'hq';
		$this->registerHooks();
	}

	/**
	 * Register WordPress hooks.
	 */
	private function registerHooks()
	{
		if (\is_admin() && ! \wp_doing_ajax()) {
			return;
		}

		// Use the_content filter with high priority to catch all embeds
		\add_filter('the_content', array($this, 'processContent'), 20);
		\add_filter('widget_text', array($this, 'processContent'), 20);
		\add_filter('embed_oembed_html', array($this, 'processOembedHtml'), 20, 3);
		\add_action('wp_footer', array($this, 'enqueueAssets'), 5);
	}

	/**
	 * Load CSS only when a YouTube embed was actually replaced on the page.
	 */
	public function enqueueAssets()
	{
		if (! $this->has_replaced) {
			return;
		}
		$options = \get_option('vnspo_options', array());

		if (! empty($options['youtube_lazy'])) {
			$plugin_url  = \defined('VNSPO_PLUGIN_URL') ? VNSPO_PLUGIN_URL : (\defined('VNSPEED_PLUGIN_URL') ? VNSPEED_PLUGIN_URL : '');
			$plugin_path = \defined('VNSPO_PATH') ? \VNSPO_PATH : (\defined('VNSPEED_PATH') ? \VNSPEED_PATH : dirname(__DIR__, 3) . '/');
			$version     = \defined('VNSPO_VERSION') ? VNSPO_VERSION : (\defined('VNSPEED_VERSION') ? VNSPEED_VERSION : '1.2.2');
			\wp_enqueue_style(
				'vnspo-youtube-lazy',
				$plugin_url . 'assets/css/youtube-lazy.css',
				array(),
				$version
			);

			// Inline the JS if not already present from existing youtube-lazy.js
			$script_path = $plugin_path . 'assets/js/youtube-lazy.js';
			if (file_exists($script_path)) {
				\wp_enqueue_script(
					'vnspo-youtube-lazy',
					$plugin_url . 'assets/js/youtube-lazy.js',
					array(),
					$version,
					true
				);
			}
		}
	}

	/**
	 * Process oEmbed HTML (YouTube short URLs, etc.).
	 *
	 * @param string $html  oEmbed HTML.
	 * @param string $url   oEmbed URL.
	 * @param array  $args  oEmbed arguments.
	 * @return string
	 */
	public function processOembedHtml($html, $url, $args)
	{
		if (empty($html) || empty($url)) {
			return $html;
		}

		// Only process YouTube URLs
		if (! $this->isYouTubeUrl($url)) {
			return $html;
		}

		$video_id = $this->extractVideoId($url);
		if (! $video_id) {
			return $html;
		}

		$this->has_replaced = true;
		return $this->buildThumbnailWrapper($video_id, $html);
	}

	/**
	 * Process post content for YouTube embeds.
	 *
	 * @param string $content Post content HTML.
	 * @return string
	 */
	public function processContent($content)
	{
		if (empty($content) || \is_feed() || \is_admin()) {
			return $content;
		}

		// Check if YouTube is already wrapped
		if (strpos($content, 'vnspo-yt-lazy') !== false) {
			return $content;
		}

		foreach ($this->patterns as $pattern) {
			$content = preg_replace_callback(
				$pattern,
				function ($matches) {
					$this->has_replaced = true;
					$video_id = $matches[1];
					return $this->buildThumbnailWrapper($video_id, $matches[0]);
				},
				$content
			);
		}

		return $content;
	}

	/**
	 * Check if URL is a YouTube URL.
	 *
	 * @param string $url URL to check.
	 * @return bool
	 */
	private function isYouTubeUrl($url)
	{
		return (bool) preg_match(
			'/(youtube\.com|youtu\.be|youtube-nocookie\.com)/i',
			$url
		);
	}

	/**
	 * Extract video ID from YouTube URL.
	 *
	 * @param string $url YouTube URL.
	 * @return string|false
	 */
	private function extractVideoId($url)
	{
		// youtube.com/watch?v=ID
		if (preg_match('/[?&]v=([a-zA-Z0-9_-]{11})/', $url, $m)) {
			return $m[1];
		}
		// youtu.be/ID
		if (preg_match('/youtu\.be\/([a-zA-Z0-9_-]{11})/', $url, $m)) {
			return $m[1];
		}
		// youtube.com/embed/ID
		if (preg_match('/youtube\.com\/embed\/([a-zA-Z0-9_-]{11})/', $url, $m)) {
			return $m[1];
		}
		// youtube.com/v/ID (old embed)
		if (preg_match('/youtube\.com\/v\/([a-zA-Z0-9_-]{11})/', $url, $m)) {
			return $m[1];
		}
		return false;
	}

	/**
	 * Build the thumbnail wrapper HTML.
	 *
	 * @param string $video_id YouTube video ID.
	 * @param string $original Original iframe HTML.
	 * @return string
	 */
	private function buildThumbnailWrapper($video_id, $original = '')
	{
		$thumbnail_url = $this->getThumbnailUrl($video_id);
		$privacy_url   = $this->getPrivacyThumbnailUrl($video_id);
		$embed_url    = $this->getEmbedUrl($video_id);

		// Use privacy-enhanced thumbnail if site uses SSL
		$img_url = is_ssl() ? $privacy_url : $thumbnail_url;

		$html = sprintf(
			'<div class="vnspo-yt-lazy" data-vid="%s" data-embed="%s" style="position:relative;width:100%%;height:0;padding-bottom:56.25%%;background-color:#000;border-radius:8px;overflow:hidden;">' . "\n" .
			'  <img src="%s" alt="YouTube video" loading="lazy" decoding="async" style="position:absolute;top:0;left:0;width:100%%;height:100%%;object-fit:cover;opacity:0.85;transition:opacity 0.3s;" />' . "\n" .
			'  <button class="vnspo-yt-play" aria-label="Play video" style="position:absolute;top:50%%;left:50%%;transform:translate(-50%%,-50%%);width:68px;height:48px;background:transparent;border:none;padding:0;cursor:pointer;z-index:2;">' . "\n" .
			'    <svg viewBox="0 0 68 48" xmlns="http://www.w3.org/2000/svg" style="width:100%%;height:100%%;fill:#ff0000;transition:fill 0.2s;">' . "\n" .
			'      <rect width="68" height="48" rx="4" fill="#ff0000"/>' . "\n" .
			'      <path d="M28 18l18 6-18 6V18z"/>' . "\n" .
			'    </svg>' . "\n" .
			'  </button>' . "\n" .
			'  <noscript>%s</noscript>' . "\n" .
			'</div>',
			esc_attr($video_id),
			esc_url($embed_url),
			esc_url($img_url),
			$original // Already escaped by WordPress
		);

		return $html;
	}

	/**
	 * Get standard YouTube thumbnail URL.
	 *
	 * @param string $video_id Video ID.
	 * @return string
	 */
	private function getThumbnailUrl($video_id)
	{
		$quality_map = array(
			'max' => 'maxresdefault',
			'hq'  => 'hqdefault',
			'mq'  => 'mqdefault',
			'sd'  => 'sddefault',
		);
		$quality = isset($quality_map[$this->quality]) ? $quality_map[$this->quality] : 'hqdefault';

		return "https://img.youtube.com/vi/{$video_id}/{$quality}.jpg";
	}

	/**
	 * Get privacy-enhanced thumbnail URL (img.youtube-nocookie.com).
	 *
	 * @param string $video_id Video ID.
	 * @return string
	 */
	private function getPrivacyThumbnailUrl($video_id)
	{
		$quality_map = array(
			'max' => 'maxresdefault',
			'hq'  => 'hqdefault',
			'mq'  => 'mqdefault',
			'sd'  => 'sddefault',
		);
		$quality = isset($quality_map[$this->quality]) ? $quality_map[$this->quality] : 'hqdefault';

		return "https://img.youtube-nocookie.com/vi/{$video_id}/{$quality}.jpg";
	}

	/**
	 * Get privacy-enhanced embed URL.
	 *
	 * @param string $video_id Video ID.
	 * @return string
	 */
	private function getEmbedUrl($video_id)
	{
		// Use privacy-enhanced domain
		return "https://www.youtube-nocookie.com/embed/{$video_id}?autoplay=1&rel=0";
	}
}
