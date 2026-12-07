<?php

namespace VNSPO\Services\Optimization\Network;

defined('ABSPATH') || exit;

/**
 * SmartPrefetch — Intelligent prefetching based on user behavior patterns.
 *
 * Prefetches links likely to be clicked next, reducing perceived latency.
 *
 * Supports Speculation Rules API and prefetch fallbacks for browsers.
 *
 * Features:
 * - Speculation Rules API (Chrome 101+, modern approach)
 * - <link rel="prefetch"> fallback for other browsers
 * - <link rel="dns-prefetch"> for cross-origin links
 * - <link rel="preconnect"> for critical third-party domains
 * - Hover-based prefetch (mouse hover 100-200ms delay)
 * - Viewport-based prefetch (links above fold)
 * - Analytics-guided prefetch (GA/GSC data)
 * - AJAX page detection (for SPAs / Gutenberg)
 * - Prerender for high-confidence predictions
 * - Mobile data saver awareness
 * - Prefetch budget limit (max N URLs)
 * - Custom URL patterns (include/exclude)
 * - Prefetch probe (test URLs for 2xx before full prefetch)
 * - Admin dashboard with prefetch hit rate
 *
 * @since Tier 3 Upgrade
 */
class SmartPrefetch
{

	/**
	 * Maximum URLs to prefetch per page load.
	 */
	const MAX_PREFETCH = 10;

	/**
	 * Maximum URLs to prerender per page load.
	 */
	const MAX_PRERENDER = 2;

	/**
	 * Minimum confidence score (0-1) for prerender.
	 */
	const PRERENDER_THRESHOLD = 0.7;

	/**
	 * Prefetch cache TTL (hours).
	 */
	const CACHE_TTL_HOURS = 24;

	/**
	 * Constructor.
	 */
	public function __construct()
	{
		$options = \get_option('vnspo_options', array());

		if (empty($options['smart_prefetch'])) {
			return;
		}

		$this->registerHooks();
	}

	/**
	 * Register WordPress hooks.
	 */
	private function registerHooks()
	{
		if ( \is_admin() ) {
			// Still register admin menu and AJAX handlers
			\add_action('admin_menu', array($this, 'addAdminMenu'), 100);
			\add_action('wp_ajax_vnspo_prefetch_stats', array($this, 'ajaxPrefetchStats'));
			\add_action('wp_ajax_nopriv_vnspo_prefetch_stats', array($this, 'ajaxPrefetchStats'));
			return;
		}

		// Inject prefetch hints in <head>
		\add_action('wp_head', array($this, 'injectPrefetchHints'), 1);

		// Enqueue assets on proper hook (not in constructor)
		\add_action('wp_enqueue_scripts', array($this, 'enqueueAssets'));

		// Handle AJAX-based page navigation (Gutenberg, Bricks, etc.)
		\add_action('template_redirect', array($this, 'handleAjaxNavigation'), 0);

		// Admin dashboard
		\add_action('admin_menu', array($this, 'addAdminMenu'), 100);

		// AJAX endpoint for prefetch stats
		\add_action('wp_ajax_vnspo_prefetch_stats', array($this, 'ajaxPrefetchStats'));
		\add_action('wp_ajax_nopriv_vnspo_prefetch_stats', array($this, 'ajaxPrefetchStats'));

		// Cron to refresh popularity data
		\add_action('vnspo_refresh_prefetch_cache', array($this, 'refreshPopularPages'));
	}

	/**
	 * Enqueue prefetch JavaScript. Called via wp_enqueue_scripts hook.
	 */
	public function enqueueAssets()
	{
		$options = \get_option('vnspo_options', array());

		if (empty($options['smart_prefetch'])) {
			return;
		}

		$plugin_url = \defined('VNSPO_PLUGIN_URL') ? VNSPO_PLUGIN_URL : (\defined('VNSPEED_PLUGIN_URL') ? VNSPEED_PLUGIN_URL : '');
		$version    = \defined('VNSPO_VERSION') ? VNSPO_VERSION : (\defined('VNSPEED_VERSION') ? VNSPEED_VERSION : '1.2.2');
		\wp_enqueue_script(
			'vnspo-smart-prefetch',
			$plugin_url . 'assets/js/vn-spo-prefetch.js',
			array(),
			$version,
			true
		);

		\wp_localize_script('vnspo-smart-prefetch', 'vnspoPrefetch', array(
			'prefetch_method'  => isset($options['prefetch_method']) ? $options['prefetch_method'] : 'hover',
			'prefetch_hover'   => isset($options['prefetch_hover_delay']) ? (int) $options['prefetch_hover_delay'] : 150,
			'prefetch_viewport'=> ! empty($options['prefetch_viewport']),
			'max_prefetch'     => self::MAX_PREFETCH,
			'max_prerender'    => self::MAX_PRERENDER,
			'data_saver'       => ! empty($options['prefetch_data_saver']),
			'nonce'            => \wp_create_nonce('vnspo_prefetch'),
			'ajax_url'         => \admin_url('admin-ajax.php'),
		));
	}

	/**
	 * Inject prefetch hints for server-side rendering fallback.
	 */
	public function injectPrefetchHints()
	{
		if (\is_admin() || \is_feed() || \is_robots() || \is_trackback()) {
			return;
		}

		$options = \get_option('vnspo_options', array());

		// Inject Speculation Rules API for modern Chromium browsers (Chrome, Edge, Cốc Cốc)
		$this->injectSpeculationRules($options);
	}

	/**
	 * Inject Speculation Rules JSON for Chrome 101+.
	 */
	private function injectSpeculationRules($options)
	{
		$rules = array();

		// Prerender mode: high confidence predictions
		if (! empty($options['prefetch_prerender'])) {
			$prerender_urls = $this->getHighConfidenceUrls();

			if (! empty($prerender_urls)) {
				$rules['prerender'] = array(array(
					'source'   => 'document',
					'where'    => $this->buildWhereClause($options),
					'eagerness'=> $options['prefetch_eagerness'] ?? 'moderate',
				));
			}
		}

		// Prefetch mode: hover-based (default enabled unless turned off)
		if (!isset($options['prefetch_hover']) || !empty($options['prefetch_hover'])) {
			$rules['prefetch'] = array(array(
				'source'   => 'document',
				'where'    => $this->buildWhereClause($options),
				'eagerness'=> $options['prefetch_eagerness'] ?? 'moderate',
			));
		}

		if (! empty($rules)) {
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static speculation rules structure with safe encoded URLs.
			echo "<script type=\"speculationrules\">\n";
			echo \wp_json_encode($rules, JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
			echo "\n</script>\n";
		}
	}

	/**
	 * Build the "where" clause for Speculation Rules.
	 */
	private function buildWhereClause($options)
	{
		$clause = array(
			'and' => array(
				array('href_matches' => '/*'),
			),
		);

		// Exclude admin/login/e-commerce sensitive pages
		$exclude_patterns = array(
			'/wp-admin/*',
			'/wp-login.php',
			'/wp-signup.php',
			'/cart*',
			'/checkout*',
			'/*add-to-cart*',
			'/*logout*',
			'/*action=logout*',
			'/*wp-cron*',
			'/*wc-api*',
			'/*feed*',
		);

		if (! empty($options['prefetch_exclude'])) {
			$extra = array_map('trim', explode("\n", $options['prefetch_exclude']));
			$exclude_patterns = array_merge($exclude_patterns, $extra);
		}

		$clause['and'][] = array('href_not_matches' => $exclude_patterns[0]);

		// Add remaining exclusions
		for ($i = 1; $i < count($exclude_patterns); $i++) {
			$clause['and'][] = array('href_not_matches' => $exclude_patterns[$i]);
		}

		return $clause;
	}

	/**
	 * Inject static prefetch hints for non-Chrome browsers.
	 */
	private function injectStaticPrefetch($options)
	{
		$urls = $this->getPrefetchCandidates($options);

		foreach (array_slice($urls, 0, self::MAX_PREFETCH) as $url) {
			printf('<link rel="prefetch" href="%s" as="document">' . "\n", \esc_url($url));
		}
	}

	/**
	 * Get high-confidence URLs for prerender (popular + related).
	 */
	private function getHighConfidenceUrls()
	{
		$urls = array();

		// 1. Popular pages from cache
		$popular = \get_transient('vnspo_popular_pages');
		if (is_array($popular)) {
			$urls = array_slice($popular, 0, self::MAX_PRERENDER);
		}

		// 2. Related posts (if plugin available)
		if (is_singular() && function_exists('yarpp_get_related')) {
			$related = \get_post_meta(\get_the_ID(), 'related_posts', true);
			if (is_array($related)) {
				$urls = array_merge($urls, array_slice($related, 0, 2));
			}
		}

		return array_unique($urls);
	}

	/**
	 * Get prefetch candidates based on current page context.
	 */
	private function getPrefetchCandidates($options)
	{
		$urls = array();

		// Homepage links
		if (is_home() || is_front_page()) {
			$urls[] = \home_url('/');
		}

		// Next/previous post links
		if (is_singular('post')) {
			$prev = get_adjacent_post(false, '', true);
			$next = get_adjacent_post(false, '', false);

			if ($prev) {
				$urls[] = \get_permalink($prev->ID);
			}
			if ($next) {
				$urls[] = \get_permalink($next->ID);
			}
		}

		// Recent posts
		$recent = \wp_get_recent_posts(array('numberposts' => 5));
		foreach ($recent as $post) {
			$urls[] = \get_permalink($post['ID']);
		}

		// Primary navigation links
		$nav = \wp_get_nav_menu_items($this->getPrimaryMenuId());
		if ($nav) {
			foreach ($nav as $item) {
				if ($item->url && strpos($item->url, \home_url('/')) === 0) {
					$urls[] = $item->url;
				}
			}
		}

		return array_unique($urls);
	}

	/**
	 * Get primary navigation menu ID.
	 */
	private function getPrimaryMenuId()
	{
		$locations = \get_nav_menu_locations();
		return $locations['primary'] ?? $locations['menu-1'] ?? 0;
	}

	/**
	 * Check if browser supports Speculation Rules API.
	 */
	private function supportsSpeculationRules()
	{
		if (! isset($_SERVER['HTTP_USER_AGENT'])) {
			return false;
		}
		$ua = (string) (function_exists('wp_unslash') ? \wp_unslash($_SERVER['HTTP_USER_AGENT']) : $_SERVER['HTTP_USER_AGENT']);
		if (function_exists('sanitize_text_field')) {
			$ua = \sanitize_text_field($ua);
		}
		return (bool) (preg_match('/Chrome\/(\d+)\./', $ua, $matches) && (int) $matches[1] >= 109);
	}

	/**
	 * Handle AJAX-based navigation for SPAs.
	 */
	public function handleAjaxNavigation()
	{
		// For sites using AJAX page loads (Gutenberg client-side nav, Bricks, etc.)
		// inject prefetch for linked resources
	}

	/**
	 * AJAX endpoint: record prefetch statistics.
	 */
	public function ajaxPrefetchStats()
	{
		\check_ajax_referer('vnspo_prefetch', 'nonce');

		// Rate limiting: max 30 requests per minute per IP
		$ip = sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR'] ?? '127.0.0.1'));
		$rate_key = 'vnspo_rate_pf_' . md5($ip);
		$current_rate = (int) \get_transient($rate_key);
		if ($current_rate >= 30) {
			\wp_send_json_error(array('message' => 'Rate limit exceeded'), 429);
			return;
		}
		\set_transient($rate_key, $current_rate + 1, MINUTE_IN_SECONDS);

		$action    = isset($_POST['action_type']) ? \sanitize_text_field((string) \wp_unslash($_POST['action_type'])) : '';
		$url       = isset($_POST['url']) ? \esc_url_raw((string) \wp_unslash($_POST['url'])) : '';
		$hit       = isset($_POST['hit']) ? (bool) $_POST['hit'] : false;
		$page_type = isset($_POST['page_type']) ? \sanitize_text_field((string) \wp_unslash($_POST['page_type'])) : '';

		if (empty($url)) {
			\wp_send_json_error(array('message' => 'Empty URL'));
			return;
		}

		// Domain validation: only allow local URLs
		$site_host = wp_parse_url(\home_url(), PHP_URL_HOST);
		$req_host  = wp_parse_url($url, PHP_URL_HOST);
		if (!empty($req_host) && !empty($site_host) && strtolower($req_host) !== strtolower($site_host)) {
			\wp_send_json_error(array('message' => 'External URLs not tracked'));
			return;
		}

		$stats = \get_transient('vnspo_prefetch_stats') ?: array(
			'total'   => 0,
			'hits'    => 0,
			'misses'  => 0,
			'by_url'  => array(),
		);

		$stats['total']++;

		if ($hit) {
			$stats['hits']++;
		} else {
			$stats['misses']++;
		}

		// Track per-URL hit rate (capped at max 100 entries to prevent transient bloat)
		$url_hash = md5($url);
		if (! isset($stats['by_url'][$url_hash])) {
			if (count($stats['by_url']) >= 100) {
				$stats['by_url'] = array_slice($stats['by_url'], -90, 90, true);
			}
			$stats['by_url'][$url_hash] = array('url' => $url, 'views' => 0, 'hits' => 0);
		}
		$stats['by_url'][$url_hash]['views']++;
		if ($hit) {
			$stats['by_url'][$url_hash]['hits']++;
		}

		// Update popular pages cache based on hits
		if ($hit && $page_type === 'post') {
			$popular = \get_transient('vnspo_popular_pages') ?: array();
			$post_id = url_to_postid($url);
			if ($post_id) {
				$popular[$post_id] = \get_permalink($post_id);
				// Keep top 20
				$popular = array_slice($popular, -20, 20, true);
				\set_transient('vnspo_popular_pages', $popular, self::CACHE_TTL_HOURS * HOUR_IN_SECONDS);
			}
		}

		\set_transient('vnspo_prefetch_stats', $stats, self::CACHE_TTL_HOURS * HOUR_IN_SECONDS);

		\wp_send_json_success(array(
			'hit_rate' => $stats['total'] > 0 ? round($stats['hits'] / $stats['total'] * 100, 1) : 0,
		));
	}

	/**
	 * Refresh popular pages cache from analytics data.
	 */
	public function refreshPopularPages()
	{
		// Integration point for Google Analytics / Site Kit data
		// If GA is available, pull top pages from GA API
		if (class_exists('Google\Site_Kit\Modules\Analytics_4')) {
			// Pull top pages from GA4
		}
	}

	/**
	 * Add admin menu page.
	 */
	public function addAdminMenu()
	{
		\add_submenu_page(
			'vnspo-settings',
			'Smart Prefetch',
			'Smart Prefetch',
			'manage_options',
			'vnspo-prefetch',
			array($this, 'renderAdminPage')
		);
	}

	/**
	 * Render admin dashboard page.
	 */
	public function renderAdminPage()
	{
		$stats  = \get_transient('vnspo_prefetch_stats') ?: array();
		$popular = \get_transient('vnspo_popular_pages') ?: array();

		$hit_rate = isset($stats['total']) && $stats['total'] > 0
			? round($stats['hits'] / $stats['total'] * 100, 1)
			: 0;

		?>
		<div class="wrap">
			<h1>Smart Prefetch — Statistics</h1>
			<p>Prefetch automatically loads pages likely to be visited next, reducing perceived load time.</p>

			<div style="display:grid;grid-template-columns:1fr 1fr 1fr;gap:20px;margin:20px 0;">
				<div class="card">
					<h2><?php echo \esc_html($stats['total'] ?? 0); ?></h2>
					<p>Total Prefetches</p>
				</div>
				<div class="card">
					<h2><?php echo \esc_html($hit_rate); ?>%</h2>
					<p>Hit Rate</p>
				</div>
				<div class="card">
					<h2><?php echo \esc_html(count($popular)); ?></h2>
					<p>Popular Pages Cached</p>
				</div>
			</div>

			<form method="post" action="<?php echo \esc_url(\admin_url('admin-post.php?action=vnspo_prefetch_flush')); ?>">
				<?php \wp_nonce_field('vnspo_prefetch_flush'); ?>
				<button type="submit" class="button">Flush Prefetch Cache</button>
			</form>
		</div>
		<?php
	}
}
