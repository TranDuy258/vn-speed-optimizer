<?php

namespace VNSPO\Services\Core;

if (! defined('ABSPATH')) {
	exit;
}

/**
 * OptionsRegistry — Single Source of Truth for all plugin options.
 *
 * Every option key, its default value, type, risk level, and admin tab
 * are defined HERE. All other classes (ConfigService, AdminPage, Providers)
 * reference this registry instead of hardcoding option names.
 *
 * Naming convention: plain keys only (e.g., "page_cache", NOT "enable_page_cache").
 * The "enable_" prefix is only used internally as a ConfigService convention.
 *
 * @since 1.2.1
 */
class OptionsRegistry
{

	/**
	 * All registered options.
	 *
	 * Format: 'key' => [
	 *   'default'   => mixed,
	 *   'type'      => 'bool' | 'string' | 'int' | 'array',
	 *   'risk'      => 'safe' | 'caution' | 'expert',
	 *   'tab'       => 'performance' | 'media' | 'cleanup' | 'cache'
	 *                | 'database' | 'security' | 'seo' | 'cloud' | 'ai' | 'tools',
	 *   'label'     => string,
	 *   'desc'      => string,
	 * ]
	 *
	 * @var array
	 */
	private static $options = array(
		// ─────────────────────────────────────────────────────────────
		// PERFORMANCE TAB
		// ─────────────────────────────────────────────────────────────

		'page_cache' => array(
			'default' => true,
			'type'    => 'bool',
			'risk'    => 'safe',
			'tab'     => 'performance',
			'label'   => 'Static Page Cache',
			'desc'    => 'Cache HTML pages to disk for instant delivery.',
		),
		'browser_cache' => array(
			'default' => true,
			'type'    => 'bool',
			'risk'    => 'safe',
			'tab'     => 'performance',
			'label'   => 'Browser Cache',
			'desc'    => 'Set Cache-Control headers for static assets (TTL 1 year).',
		),
		'critical_css' => array(
			'default' => false,
			'type'    => 'bool',
			'risk'    => 'caution',
			'tab'     => 'performance',
			'label'   => 'Inline Critical CSS',
			'desc'    => 'Eliminate render-blocking CSS for faster First Contentful Paint.',
		),
		'critical_css_data' => array(
			'default' => '',
			'type'    => 'string',
			'risk'    => 'safe',
			'tab'     => 'performance',
			'label'   => 'Custom Critical CSS',
			'desc'    => 'Paste your custom critical CSS here.',
		),
		'defer_js' => array(
			'default' => false,
			'type'    => 'bool',
			'risk'    => 'caution',
			'tab'     => 'performance',
			'label'   => 'Defer JavaScript',
			'desc'    => 'Move JS to end of document to unblock rendering.',
		),
		'minify_html' => array(
			'default' => false,
			'type'    => 'bool',
			'risk'    => 'caution',
			'tab'     => 'performance',
			'label'   => 'Minify HTML',
			'desc'    => 'Remove whitespace and comments from HTML output.',
		),
		'interaction_delay' => array(
			'default' => false,
			'type'    => 'bool',
			'risk'    => 'caution',
			'tab'     => 'performance',
			'label'   => 'Interaction Delay (JS)',
			'desc'    => 'Delay non-critical JS until first user interaction (mousemove, scroll, touchstart).',
		),
		'lazy_render' => array(
			'default' => true,
			'type'    => 'bool',
			'risk'    => 'safe',
			'tab'     => 'performance',
			'label'   => 'Native Lazy Render',
			'desc'    => 'Use CSS content-visibility:auto to skip off-screen rendering.',
		),
		'lazy_render_selectors' => array(
			'default' => "#comments\n#footer\n#secondary\n.sidebar",
			'type'    => 'string',
			'risk'    => 'safe',
			'tab'     => 'performance',
			'label'   => 'Lazy Render Selectors',
			'desc'    => 'CSS selectors for elements to lazy-render (one per line).',
		),
		'preconnect' => array(
			'default' => true,
			'type'    => 'bool',
			'risk'    => 'safe',
			'tab'     => 'performance',
			'label'   => 'Preconnect Hints',
			'desc'    => 'Preconnect to Google Fonts, Analytics, and other third parties.',
		),
		'dns_prefetch' => array(
			'default' => true,
			'type'    => 'bool',
			'risk'    => 'safe',
			'tab'     => 'performance',
			'label'   => 'DNS Prefetch',
			'desc'    => 'Prefetch DNS for external domains.',
		),
		'speculation_rules' => array(
			'default' => false,
			'type'    => 'bool',
			'risk'    => 'caution',
			'tab'     => 'performance',
			'label'   => 'Speculation Rules (Instant Navigation)',
			'desc'    => 'Use Speculation Rules API for near-zero latency navigation on hover.',
		),
		'preloader_enabled' => array(
			'default' => false,
			'type'    => 'bool',
			'risk'    => 'safe',
			'tab'     => 'performance',
			'label'   => 'Cache Preloader',
			'desc'    => 'Warm up page cache by crawling the XML sitemap.',
		),
		'instant_touch' => array(
			'default' => true,
			'type'    => 'bool',
			'risk'    => 'safe',
			'tab'     => 'performance',
			'label'   => 'Instant Touch (Preload on Hover)',
			'desc'    => 'Prefetch pages on hover/touch for near-instant navigation.',
		),

		// ─────────────────────────────────────────────────────────────
		// MEDIA TAB
		// ─────────────────────────────────────────────────────────────

		'lazy_load' => array(
			'default' => true,
			'type'    => 'bool',
			'risk'    => 'safe',
			'tab'     => 'media',
			'label'   => 'Lazy Load Images',
			'desc'    => 'Load images only when they scroll into view.',
		),
		'smart_images' => array(
			'default' => false,
			'type'    => 'bool',
			'risk'    => 'safe',
			'tab'     => 'media',
			'label'   => 'Smart Image Priority & Local WebP',
			'desc'    => 'Prioritize hero image (fetchpriority=high) and serve local .webp files when available on disk.',
		),
		'webp_converter' => array(
			'default' => false,
			'type'    => 'bool',
			'risk'    => 'safe',
			'tab'     => 'media',
			'label'   => 'WebP Converter',
			'desc'    => 'Convert uploaded images to WebP format automatically.',
		),
		'local_gravatar' => array(
			'default' => false,
			'type'    => 'bool',
			'risk'    => 'safe',
			'tab'     => 'media',
			'label'   => 'Local Gravatar Cache',
			'desc'    => 'Cache Gravatar images locally to eliminate external requests.',
		),
		'auto_image_caption' => array(
			'default' => false,
			'type'    => 'bool',
			'risk'    => 'safe',
			'tab'     => 'media',
			'label'   => 'Fallback Image Caption (Filename)',
			'desc'    => 'Fill empty attachment captions from cleaned filenames.',
		),
		'upload_max_width' => array(
			'default' => 2560,
			'type'    => 'int',
			'risk'    => 'safe',
			'tab'     => 'media',
			'label'   => 'Max Upload Width (px)',
			'desc'    => 'Images larger than this will be resized on upload.',
		),

		// ─────────────────────────────────────────────────────────────
		// CLEANUP TAB (Bloat Control)
		// ─────────────────────────────────────────────────────────────

		'disable_emojis' => array(
			'default' => false,
			'type'    => 'bool',
			'risk'    => 'safe',
			'tab'     => 'cleanup',
			'label'   => 'Disable Emojis',
			'desc'    => 'Remove emoji CSS/JS from frontend.',
		),
		'disable_embeds' => array(
			'default' => false,
			'type'    => 'bool',
			'risk'    => 'safe',
			'tab'     => 'cleanup',
			'label'   => 'Disable Embeds',
			'desc'    => 'Remove oEmbed JavaScript from frontend.',
		),
		'disable_dashicons' => array(
			'default' => false,
			'type'    => 'bool',
			'risk'    => 'safe',
			'tab'     => 'cleanup',
			'label'   => 'Disable Dashicons',
			'desc'    => 'Remove dashicons CSS from frontend for non-logged-in users.',
		),
		'fast_llms_txt' => array(
			'default' => true,
			'type'    => 'bool',
			'risk'    => 'safe',
			'tab'     => 'performance',
			'label'   => 'Fast /llms.txt (Agentic Ready)',
			'desc'    => 'Serve a lightweight cached /llms.txt compliant with llmstxt.org without SEO-plugin timeouts',
		),
		'disable_jquery_migrate' => array(
			'default' => false,
			'type'    => 'bool',
			'risk'    => 'caution',
			'tab'     => 'cleanup',
			'label'   => 'Disable jQuery Migrate',
			'desc'    => 'Remove jQuery Migrate script. Only disable if no theme/plugin requires it.',
		),
		'disable_xmlrpc' => array(
			'default' => false,
			'type'    => 'bool',
			'risk'    => 'safe',
			'tab'     => 'cleanup',
			'label'   => 'Disable XML-RPC',
			'desc'    => 'Disable XML-RPC API (used for pingbacks and remote posting).',
		),
		'disable_block_css' => array(
			'default' => false,
			'type'    => 'bool',
			'risk'    => 'safe',
			'tab'     => 'cleanup',
			'label'   => 'Disable Block Library CSS',
			'desc'    => 'Remove WP block library CSS from frontend.',
		),
		'disable_rss_feeds' => array(
			'default' => false,
			'type'    => 'bool',
			'risk'    => 'safe',
			'tab'     => 'cleanup',
			'label'   => 'Disable RSS Feeds',
			'desc'    => 'Disable all RSS/Atom feeds on the site.',
		),
		'heartbeat_control' => array(
			'default' => 'default',
			'type'    => 'string',
			'risk'    => 'safe',
			'tab'     => 'cleanup',
			'label'   => 'Heartbeat Control',
			'desc'    => 'Limit WordPress Heartbeat API frequency to save server resources.',
		),
		'smart_cleanup_head' => array(
			'default' => true,
			'type'    => 'bool',
			'risk'    => 'safe',
			'tab'     => 'cleanup',
			'label'   => 'Smart Head Cleanup',
			'desc'    => 'Remove RSD link, WLW manifest, and generator tag from <head>.',
		),
		'woo_optimize' => array(
			'default' => true,
			'type'    => 'bool',
			'risk'    => 'safe',
			'tab'     => 'cleanup',
			'label'   => 'WooCommerce Optimizer',
			'desc'    => 'Unload WooCommerce scripts and styles on non-shop pages.',
		),

		// ─────────────────────────────────────────────────────────────
		// CACHE TAB
		// ─────────────────────────────────────────────────────────────

		'community_cdn' => array(
			'default' => false,
			'type'    => 'bool',
			'risk'    => 'safe',
			'tab'     => 'cache',
			'label'   => 'Edge Asset Policy',
			'desc'    => 'Use optional managed Edge rules for supported static asset delivery.',
		),
		'rum_enabled' => array(
			'default' => false,
			'type'    => 'bool',
			'risk'    => 'safe',
			'tab'     => 'cache',
			'label'   => 'Local RUM collection',
			'desc'    => 'Collect performance samples on this site only. Sharing an aggregate with Edge requires separate consent.',
		),
		'community_acceleration' => array(
			'default' => false,
			'type'    => 'bool',
			'risk'    => 'safe',
			'tab'     => 'cache',
			'label'   => 'Community Asset Sharing',
			'desc'    => 'After pairing and consent, share selected public assets with VN-Nexus Edge. Visitor browsers are not used to transfer assets.',
		),
		'cache_exclusions' => array(
			'default' => '',
			'type'    => 'string',
			'risk'    => 'safe',
			'tab'     => 'cache',
			'label'   => 'Cache Exclusions',
			'desc'    => 'URL patterns to exclude from page cache (one per line).',
		),

		// ─────────────────────────────────────────────────────────────
		// DATABASE TAB
		// ─────────────────────────────────────────────────────────────

		'query_optimizer' => array(
			'default' => false,
			'type'    => 'bool',
			'risk'    => 'caution',
			'tab'     => 'database',
			'label'   => 'Query Optimizer',
			'desc'    => 'Enable persistent database connections and query caching.',
		),

		// ─────────────────────────────────────────────────────────────
		// SECURITY TAB
		// ─────────────────────────────────────────────────────────────

		'smart_security_headers' => array(
			'default' => true,
			'type'    => 'bool',
			'risk'    => 'safe',
			'tab'     => 'security',
			'label'   => 'Security Headers',
			'desc'    => 'Add X-Content-Type-Options, X-Frame-Options, and HSTS headers.',
		),

		// ─────────────────────────────────────────────────────────────
		// SEO TAB
		// ─────────────────────────────────────────────────────────────

		'auto_meta_desc' => array(
			'default' => false,
			'type'    => 'bool',
			'risk'    => 'safe',
			'tab'     => 'seo',
			'label'   => 'Fallback Meta Description & Image Alt',
			'desc'    => 'Fill missing meta descriptions and empty image alt attributes using post title fallback.',
		),
		'fix_img_dimensions' => array(
			'default' => true,
			'type'    => 'bool',
			'risk'    => 'safe',
			'tab'     => 'seo',
			'label'   => 'Fix Missing Image Dimensions',
			'desc'    => 'Add width/height attributes to images to prevent CLS.',
		),
		'fix_touch_targets' => array(
			'default' => true,
			'type'    => 'bool',
			'risk'    => 'safe',
			'tab'     => 'seo',
			'label'   => 'Fix Small Touch Targets',
			'desc'    => 'Ensure interactive elements are at least 44x44px for mobile.',
		),
		'fix_empty_links' => array(
			'default' => true,
			'type'    => 'bool',
			'risk'    => 'safe',
			'tab'     => 'seo',
			'label'   => 'Fix Empty Links',
			'desc'    => 'Hide broken placeholder links (e.g., Flatsome social icons).',
		),
		'smart_maps' => array(
			'default' => true,
			'type'    => 'bool',
			'risk'    => 'safe',
			'tab'     => 'seo',
			'label'   => 'Smart Maps (Click-to-Load)',
			'desc'    => 'Replace Google Maps with a click-to-load placeholder.',
		),
		'smart_embeds' => array(
			'default' => false,
			'type'    => 'bool',
			'risk'    => 'safe',
			'tab'     => 'media',
			'label'   => 'Smart Embeds',
			'desc'    => 'Optimize embedded content (videos, maps, social posts).',
		),
		'youtube_lazy' => array(
			'default' => true,
			'type'    => 'bool',
			'risk'    => 'safe',
			'tab'     => 'seo',
			'label'   => 'YouTube Lazy Load',
			'desc'    => 'Replace YouTube embeds with lightweight thumbnail images.',
		),
		'google_verify' => array(
			'default' => '',
			'type'    => 'string',
			'risk'    => 'safe',
			'tab'     => 'seo',
			'label'   => 'Google Site Verification',
			'desc'    => 'Enter your Google site verification meta tag content.',
		),
		'bing_verify' => array(
			'default' => '',
			'type'    => 'string',
			'risk'    => 'safe',
			'tab'     => 'seo',
			'label'   => 'Bing Site Verification',
			'desc'    => 'Enter your Bing site verification meta tag content.',
		),
		'enable_404_monitor' => array(
			'default' => false,
			'type'    => 'bool',
			'risk'    => 'safe',
			'tab'     => 'seo',
			'label'   => '404 Monitor',
			'desc'    => 'Log 404 errors and broken links for fixing.',
		),

		// AEO (Answer Engine Optimization)
		'aeo_engine' => array(
			'default' => false,
			'type'    => 'bool',
			'risk'    => 'safe',
			'tab'     => 'seo',
			'label'   => 'AEO Engine',
			'desc'    => 'Generate FAQ Schema and Speakable markup for AI search engines.',
		),
		'aeo_speakable' => array(
			'default' => false,
			'type'    => 'bool',
			'risk'    => 'safe',
			'tab'     => 'seo',
			'label'   => 'Speakable Content',
			'desc'    => 'Mark key content as speakable for voice search.',
		),

		// ─────────────────────────────────────────────────────────────
		// FONTS TAB
		// ─────────────────────────────────────────────────────────────

		'font_display_swap' => array(
			'default' => false,
			'type'    => 'bool',
			'risk'    => 'safe',
			'tab'     => 'fonts',
			'label'   => 'Font Display Swap',
			'desc'    => 'Add font-display:swap to prevent FOIT (Flash of Invisible Text).',
		),
		'smart_fonts' => array(
			'default' => false,
			'type'    => 'bool',
			'risk'    => 'safe',
			'tab'     => 'fonts',
			'label'   => 'Smart Fonts (Local Google Fonts)',
			'desc'    => 'Download and serve Google Fonts locally to eliminate external requests.',
		),
		'smart_fonts_name' => array(
			'default' => '',
			'type'    => 'string',
			'risk'    => 'safe',
			'tab'     => 'fonts',
			'label'   => 'Fonts to Localize',
			'desc'    => 'Font names to localize, e.g. "Roboto, Open Sans" (comma-separated).',
		),
		'smart_fonts_local' => array(
			'default' => false,
			'type'    => 'bool',
			'risk'    => 'safe',
			'tab'     => 'fonts',
			'label'   => 'Font CLS Fix',
			'desc'    => 'Fix Cumulative Layout Shift from font loading.',
		),

		// ─────────────────────────────────────────────────────────────
		// MANAGED EDGE TAB
		// ─────────────────────────────────────────────────────────────


		// ─────────────────────────────────────────────────────────────
		// AI TAB
		// ─────────────────────────────────────────────────────────────

		'vnspo_smart_eyes_enabled' => array(
			'default' => false,
			'type'    => 'bool',
			'risk'    => 'safe',
			'tab'     => 'ai',
			'label'   => 'Smart Eyes (Computer Vision)',
			'desc'    => 'Use AI to auto-generate alt text for images.',
			'standalone' => true,
		),
		'vnspo_neural_core_enabled' => array(
			'default' => false,
			'type'    => 'bool',
			'risk'    => 'safe',
			'tab'     => 'ai',
			'label'   => 'Neural Core (Self-Healing)',
			'desc'    => 'AI-powered self-healing and predictive performance optimization.',
			'standalone' => true,
		),

		// ─────────────────────────────────────────────────────────────
		// CACHE TAB — Advanced (WP Rocket Parity)
		// ─────────────────────────────────────────────────────────────

		'htaccess_gzip' => array(
			'default' => true,
			'type'    => 'bool',
			'risk'    => 'expert',
			'tab'     => 'cache',
			'label'   => 'Gzip Compression (.htaccess)',
			'desc'    => 'Enable mod_deflate compression for text, HTML, JS, CSS in Apache.',
		),
		'htaccess_expires' => array(
			'default' => true,
			'type'    => 'bool',
			'risk'    => 'expert',
			'tab'     => 'cache',
			'label'   => 'Browser Cache (.htaccess)',
			'desc'    => 'Set Expires headers for static assets via .htaccess.',
		),
		'htaccess_etag' => array(
			'default' => true,
			'type'    => 'bool',
			'risk'    => 'expert',
			'tab'     => 'cache',
			'label'   => 'Remove ETags (.htaccess)',
			'desc'    => 'Remove ETags to force browser caching via Last-Modified.',
		),
		'htaccess_webp' => array(
			'default' => false,
			'type'    => 'bool',
			'risk'    => 'caution',
			'tab'     => 'cache',
			'label'   => 'WebP .htaccess Rewrite',
			'desc'    => 'Serve WebP versions automatically when browser supports it.',
		),
		'htaccess_mobile' => array(
			'default' => false,
			'type'    => 'bool',
			'risk'    => 'caution',
			'tab'     => 'cache',
			'label'   => 'Mobile .htaccess Rewrite',
			'desc'    => 'Rewrite rules for separate mobile cache files.',
		),
		'htaccess_cors' => array(
			'default' => false,
			'type'    => 'bool',
			'risk'    => 'safe',
			'tab'     => 'cache',
			'label'   => 'Web Font CORS (.htaccess)',
			'desc'    => 'Add Access-Control-Allow-Origin header for web fonts.',
		),
		'cache_mobile' => array(
			'default' => false,
			'type'    => 'bool',
			'risk'    => 'caution',
			'tab'     => 'cache',
			'label'   => 'Separate Mobile Cache',
			'desc'    => 'Create separate cached versions for mobile devices.',
		),
		'cache_webp' => array(
			'default' => false,
			'type'    => 'bool',
			'risk'    => 'safe',
			'tab'     => 'cache',
			'label'   => 'WebP Caching',
			'desc'    => 'Cache WebP versions alongside original images.',
		),
		'cache_ssl' => array(
			'default' => true,
			'type'    => 'bool',
			'risk'    => 'safe',
			'tab'     => 'cache',
			'label'   => 'SSL Cache',
			'desc'    => 'Cache HTTPS and HTTP versions separately.',
		),
		'cache_common_logged_users' => array(
			'default' => false,
			'type'    => 'bool',
			'risk'    => 'caution',
			'tab'     => 'cache',
			'label'   => 'Common Cache for Logged-in Users',
			'desc'    => 'Serve a shared cached page to all logged-in users (not personalized).',
		),
		'cache_lifespan' => array(
			'default' => 86400,
			'type'    => 'int',
			'risk'    => 'safe',
			'tab'     => 'cache',
			'label'   => 'Cache Lifespan (seconds)',
			'desc'    => 'How long to keep cached pages before regenerating. Default: 86400 (24 hours).',
		),
		'varnish_purge' => array(
			'default' => false,
			'type'    => 'bool',
			'risk'    => 'caution',
			'tab'     => 'cache',
			'label'   => 'Varnish Cache Purge',
			'desc'    => 'Send PURGE requests to Varnish when cache is cleared.',
		),
		'varnish_ip' => array(
			'default' => '',
			'type'    => 'string',
			'risk'    => 'expert',
			'tab'     => 'cache',
			'label'   => 'Varnish Server IP',
			'desc'    => 'IP address of your Varnish server (e.g., 127.0.0.1).',
		),

		// ─────────────────────────────────────────────────────────────
		// PRELOAD TAB
		// ─────────────────────────────────────────────────────────────

		'preload_sitemap_url' => array(
			'default' => '',
			'type'    => 'string',
			'risk'    => 'safe',
			'tab'     => 'cache',
			'label'   => 'Sitemap URL for Preload',
			'desc'    => 'Custom sitemap URL. Leave empty to auto-detect sitemap_index.xml.',
		),
		'preload_excluded_uri' => array(
			'default' => '',
			'type'    => 'string',
			'risk'    => 'safe',
			'tab'     => 'cache',
			'label'   => 'Preload Excluded URIs',
			'desc'    => 'URL patterns to exclude from preload (one per line).',
		),
		'preload_mobile' => array(
			'default' => false,
			'type'    => 'bool',
			'risk'    => 'safe',
			'tab'     => 'cache',
			'label'   => 'Preload Mobile Pages',
			'desc'    => 'Also preload the mobile version of pages.',
		),
		'preload_priority' => array(
			'default' => false,
			'type'    => 'bool',
			'risk'    => 'safe',
			'tab'     => 'cache',
			'label'   => 'Priority Homepage Preload',
			'desc'    => 'Always preload homepage first before other pages.',
		),

		// ─────────────────────────────────────────────────────────────
		// DATABASE TAB — Advanced
		// ─────────────────────────────────────────────────────────────

		'db_auto_revisions' => array(
			'default' => false,
			'type'    => 'bool',
			'risk'    => 'caution',
			'tab'     => 'database',
			'label'   => 'Auto-clean Revisions',
			'desc'    => 'Automatically delete old post revisions on a schedule.',
		),
		'db_auto_drafts' => array(
			'default' => false,
			'type'    => 'bool',
			'risk'    => 'caution',
			'tab'     => 'database',
			'label'   => 'Auto-clean Auto-drafts',
			'desc'    => 'Automatically delete abandoned auto-drafts.',
		),
		'db_auto_trash' => array(
			'default' => false,
			'type'    => 'bool',
			'risk'    => 'caution',
			'tab'     => 'database',
			'label'   => 'Auto-clean Trash',
			'desc'    => 'Automatically delete trashed posts older than 30 days.',
		),
		'db_auto_spam' => array(
			'default' => false,
			'type'    => 'bool',
			'risk'    => 'caution',
			'tab'     => 'database',
			'label'   => 'Auto-clean Spam Comments',
			'desc'    => 'Automatically delete comments marked as spam.',
		),
		'db_auto_transients' => array(
			'default' => false,
			'type'    => 'bool',
			'risk'    => 'safe',
			'tab'     => 'database',
			'label'   => 'Auto-clean Transients',
			'desc'    => 'Automatically delete expired transients.',
		),
		'db_schedule_frequency' => array(
			'default' => 'daily',
			'type'    => 'string',
			'risk'    => 'safe',
			'tab'     => 'database',
			'label'   => 'DB Cleanup Frequency',
			'desc'    => 'How often to run automatic database cleanup.',
		),

		// ─────────────────────────────────────────────────────────────
		// SECURITY TAB — Advanced Headers
		// ─────────────────────────────────────────────────────────────

		'security_headers_enabled' => array(
			'default' => false,
			'type'    => 'bool',
			'risk'    => 'caution',
			'tab'     => 'security',
			'label'   => 'Security Headers',
			'desc'    => 'Enable comprehensive HTTP security headers.',
		),
		'security_hsts' => array(
			'default' => false,
			'type'    => 'bool',
			'risk'    => 'expert',
			'tab'     => 'security',
			'label'   => 'HSTS (Strict Transport Security)',
			'desc'    => 'Force browsers to only connect via HTTPS. Requires SSL.',
		),
		'security_hsts_max_age' => array(
			'default' => 31536000,
			'type'    => 'int',
			'risk'    => 'expert',
			'tab'     => 'security',
			'label'   => 'HSTS Max-Age (seconds)',
			'desc'    => 'How long browsers should remember HSTS. 31536000 = 1 year recommended.',
		),
		'security_hsts_subdomains' => array(
			'default' => false,
			'type'    => 'bool',
			'risk'    => 'expert',
			'tab'     => 'security',
			'label'   => 'HSTS Include Subdomains',
			'desc'    => 'Apply HSTS to all subdomains.',
		),
		'security_xframe' => array(
			'default' => 'sameorigin',
			'type'    => 'string',
			'risk'    => 'safe',
			'tab'     => 'security',
			'label'   => 'X-Frame-Options',
			'desc'    => 'Prevent clickjacking by controlling iframe embedding.',
		),
		'security_x_content_type' => array(
			'default' => true,
			'type'    => 'bool',
			'risk'    => 'safe',
			'tab'     => 'security',
			'label'   => 'X-Content-Type-Options',
			'desc'    => 'Prevent MIME-type sniffing.',
		),
		'security_referrer_policy' => array(
			'default' => 'no-referrer-when-downgrade',
			'type'    => 'string',
			'risk'    => 'safe',
			'tab'     => 'security',
			'label'   => 'Referrer-Policy',
			'desc'    => 'Control information sent in the Referer header.',
		),
		'security_permissions_policy' => array(
			'default' => false,
			'type'    => 'bool',
			'risk'    => 'caution',
			'tab'     => 'security',
			'label'   => 'Permissions-Policy',
			'desc'    => 'Control browser features (camera, mic, geolocation).',
		),
		'security_csp' => array(
			'default' => false,
			'type'    => 'bool',
			'risk'    => 'expert',
			'tab'     => 'security',
			'label'   => 'Content-Security-Policy',
			'desc'    => 'Control which resources can load on your site. Advanced only.',
		),
		'security_hide_powered_by' => array(
			'default' => true,
			'type'    => 'bool',
			'risk'    => 'safe',
			'tab'     => 'security',
			'label'   => 'Hide X-Powered-By',
			'desc'    => 'Remove server signature from HTTP headers.',
		),

		// ─────────────────────────────────────────────────────────────
		// CDN TAB
		// ─────────────────────────────────────────────────────────────

		'cdn_enabled' => array(
			'default' => false,
			'type'    => 'bool',
			'risk'    => 'caution',
			'tab'     => 'cloudflare',
			'label'   => 'CDN Rewrite',
			'desc'    => 'Rewrite asset URLs to use CDN domains.',
		),
		'cdn_cnames' => array(
			'default' => '',
			'type'    => 'string',
			'risk'    => 'caution',
			'tab'     => 'cloudflare',
			'label'   => 'CDN CNAMEs',
			'desc'    => 'CDN domain aliases (one per line, e.g., cdn.example.com).',
		),
		'cdn_excludes' => array(
			'default' => '',
			'type'    => 'string',
			'risk'    => 'safe',
			'tab'     => 'cloudflare',
			'label'   => 'CDN Exclusions',
			'desc'    => 'File patterns to exclude from CDN rewrite (one per line).',
		),
		'cdn_https_only' => array(
			'default' => false,
			'type'    => 'bool',
			'risk'    => 'safe',
			'tab'     => 'cloudflare',
			'label'   => 'HTTPS Only CDN',
			'desc'    => 'Only serve CDN assets over HTTPS.',
		),

		// ─────────────────────────────────────────────────────────────
		// ADVANCED PERFORMANCE TAB
		// ─────────────────────────────────────────────────────────────

		'minify_css' => array(
			'default' => false,
			'type'    => 'bool',
			'risk'    => 'caution',
			'tab'     => 'performance',
			'label'   => 'Minify CSS',
			'desc'    => 'Remove whitespace from CSS files.',
		),
		'minify_js' => array(
			'default' => false,
			'type'    => 'bool',
			'risk'    => 'caution',
			'tab'     => 'performance',
			'label'   => 'Minify JavaScript',
			'desc'    => 'Remove whitespace from JavaScript files.',
		),
		'combine_css' => array(
			'default' => false,
			'type'    => 'bool',
			'risk'    => 'expert',
			'tab'     => 'performance',
			'label'   => 'Combine CSS',
			'desc'    => 'Merge multiple CSS files into one. May break some themes.',
		),
		'combine_js' => array(
			'default' => false,
			'type'    => 'bool',
			'risk'    => 'expert',
			'tab'     => 'performance',
			'label'   => 'Combine JavaScript',
			'desc'    => 'Merge multiple JS files into one. May break some themes.',
		),
		'remove_query_strings' => array(
			'default' => false,
			'type'    => 'bool',
			'risk'    => 'safe',
			'tab'     => 'performance',
			'label'   => 'Remove Query Strings',
			'desc'    => 'Remove version numbers from static asset URLs for better caching.',
		),
		'delay_js_exclusions' => array(
			'default' => '',
			'type'    => 'string',
			'risk'    => 'safe',
			'tab'     => 'performance',
			'label'   => 'Delay JS Exclusions',
			'desc'    => 'Additional scripts to exclude from delay (one per line).',
		),
		'async_css' => array(
			'default' => false,
			'type'    => 'bool',
			'risk'    => 'caution',
			'tab'     => 'performance',
			'label'   => 'Async CSS Loading',
			'desc'    => 'Load CSS asynchronously to prevent render-blocking.',
		),
		'critical_css_mobile' => array(
			'default' => false,
			'type'    => 'bool',
			'risk'    => 'caution',
			'tab'     => 'performance',
			'label'   => 'Mobile CPCSS',
			'desc'    => 'Generate separate Critical CSS for mobile devices.',
		),
		'cpcss_api_key' => array(
			'default' => '',
			'type'    => 'string',
			'risk'    => 'safe',
			'tab'     => 'performance',
			'label'   => 'CPCSS API Key',
			'desc'    => 'API key for external Critical CSS generation service.',
		),

		// ─────────────────────────────────────────────────────────────
		// TIER 1 UPGRADE: MEDIA v2
		// ─────────────────────────────────────────────────────────────

		'lazy_load_v2' => array(
			'default' => false,
			'type'    => 'bool',
			'risk'    => 'safe',
			'tab'     => 'media',
			'label'   => 'Enhanced Lazy Load (IntersectionObserver)',
			'desc'    => 'Full-featured lazy loading with MutationObserver for dynamic content, background images, and VPI priority.',
		),
		'lazy_images' => array(
			'default' => true,
			'type'    => 'bool',
			'risk'    => 'safe',
			'tab'     => 'media',
			'label'   => 'Lazy Load Images',
			'desc'    => 'Load images only when they scroll into viewport.',
		),
		'lazy_iframes' => array(
			'default' => true,
			'type'    => 'bool',
			'risk'    => 'safe',
			'tab'     => 'media',
			'label'   => 'Lazy Load Iframes',
			'desc'    => 'Load iframes (YouTube, Google Maps, etc.) only when scrolled into view.',
		),
		'lazy_backgrounds' => array(
			'default' => true,
			'type'    => 'bool',
			'risk'    => 'safe',
			'tab'     => 'media',
			'label'   => 'Lazy Load Background Images',
			'desc'    => 'Lazy load CSS background-image properties.',
		),
		'lazy_vpi' => array(
			'default' => true,
			'type'    => 'bool',
			'risk'    => 'safe',
			'tab'     => 'media',
			'label'   => 'VPI — Viewport Images Priority',
			'desc'    => 'First 3 images load immediately (eager). Remaining images are lazy loaded. Improves LCP.',
		),
		'lazy_threshold' => array(
			'default' => 200,
			'type'    => 'int',
			'risk'    => 'safe',
			'tab'     => 'media',
			'label'   => 'Lazy Load Threshold (px)',
			'desc'    => 'Distance below the viewport to start loading images (in pixels).',
		),
		'lazy_root_margin' => array(
			'default' => '200px 0px',
			'type'    => 'string',
			'risk'    => 'safe',
			'tab'     => 'media',
			'label'   => 'Lazy Load Root Margin',
			'desc'    => 'CSS rootMargin for IntersectionObserver. Controls preload distance.',
		),
		'lazy_bg_selector' => array(
			'default' => '.lazy-bg',
			'type'    => 'string',
			'risk'    => 'safe',
			'tab'     => 'media',
			'label'   => 'Background Lazy Selector',
			'desc'    => 'CSS selector for elements with background-image to lazy load.',
		),
		'lazy_excludes' => array(
			'default' => "avatar\ngravatar\nwp-content/uploads/avatars\ndata:image",
			'type'    => 'string',
			'risk'    => 'safe',
			'tab'     => 'media',
			'label'   => 'Lazy Load Exclusions',
			'desc'    => 'URL patterns to exclude from lazy loading (one per line).',
		),
		'youtube_thumb_quality' => array(
			'default' => 'hq',
			'type'    => 'string',
			'risk'    => 'safe',
			'tab'     => 'media',
			'label'   => 'YouTube Thumbnail Quality',
			'desc'    => 'Quality of YouTube thumbnail preview (hq=480p, mq=320p, sd=120p).',
		),

		// ─────────────────────────────────────────────────────────────
		// TIER 1 UPGRADE: LQIP
		// ─────────────────────────────────────────────────────────────

		'lqip_placeholder' => array(
			'default' => false,
			'type'    => 'bool',
			'risk'    => 'safe',
			'tab'     => 'media',
			'label'   => 'LQIP Placeholders (CLS Fix)',
			'desc'    => 'Show lightweight SVG placeholders while images load to prevent layout shift.',
		),
		'lqip_color' => array(
			'default' => '#f0f0f0',
			'type'    => 'string',
			'risk'    => 'safe',
			'tab'     => 'media',
			'label'   => 'LQIP Background Color',
			'desc'    => 'Hex color for SVG placeholder background (e.g. #f0f0f0).',
		),

		// ─────────────────────────────────────────────────────────────
		// TIER 1 UPGRADE: JS DELAY v2
		// ─────────────────────────────────────────────────────────────

		'interaction_delay_v2' => array(
			'default' => false,
			'type'    => 'bool',
			'risk'    => 'caution',
			'tab'     => 'performance',
			'label'   => 'Enhanced Delay JS (v2)',
			'desc'    => 'Delay non-critical JS until user interaction. Includes 10s timeout and module script protection.',
		),
		'delay_js_timeout' => array(
			'default' => 10000,
			'type'    => 'int',
			'risk'    => 'safe',
			'tab'     => 'performance',
			'label'   => 'Delay JS Timeout (ms)',
			'desc'    => 'Max milliseconds to wait before auto-loading delayed scripts. Default: 10000 (10s).',
		),

		// ─────────────────────────────────────────────────────────────
		// TIER 1 UPGRADE: ASYNC CSS
		// ─────────────────────────────────────────────────────────────

		'async_css' => array(
			'default' => false,
			'type'    => 'bool',
			'risk'    => 'caution',
			'tab'     => 'performance',
			'label'   => 'Async CSS Loading (preload+onload)',
			'desc'    => 'Load CSS asynchronously using preload+onload pattern to eliminate render-blocking.',
		),

		// ─────────────────────────────────────────────────────────────
		// TIER 1 UPGRADE: LCP
		// ─────────────────────────────────────────────────────────────

		'lcp_preload_url' => array(
			'default' => '',
			'type'    => 'string',
			'risk'    => 'safe',
			'tab'     => 'performance',
			'label'   => 'LCP Image URL',
			'desc'    => 'URL of the Largest Contentful Paint image to preload in <head>.',
		),

		// ─────────────────────────────────────────────────────────────
		// TIER 2 UPGRADE: PERSISTENT PRELOAD QUEUE
		// ─────────────────────────────────────────────────────────────

		'preload_queue_enabled' => array(
			'default' => false,
			'type'    => 'bool',
			'risk'    => 'safe',
			'tab'     => 'performance',
			'label'   => 'Persistent Preload Queue',
			'desc'    => 'Full-featured database-backed preload queue. Crawls sitemap, prioritizes URLs, handles failures with exponential backoff.',
		),
		'preload_queue_concurrent' => array(
			'default' => 3,
			'type'    => 'int',
			'risk'    => 'safe',
			'tab'     => 'performance',
			'label'   => 'Preload Concurrency',
			'desc'    => 'Max simultaneous preload requests per batch. Default: 3.',
		),
		'preload_queue_batch_size' => array(
			'default' => 20,
			'type'    => 'int',
			'risk'    => 'safe',
			'tab'     => 'performance',
			'label'   => 'Preload Batch Size',
			'desc'    => 'URLs to preload per cron run. Default: 20.',
		),

		// ─────────────────────────────────────────────────────────────
		// TIER 2 UPGRADE: WEBP / AVIF OPTIMIZATION
		// ─────────────────────────────────────────────────────────────

		'webp_auto_convert' => array(
			'default' => false,
			'type'    => 'bool',
			'risk'    => 'safe',
			'tab'     => 'media',
			'label'   => 'Auto WebP Conversion',
			'desc'    => 'Automatically convert uploaded JPEG/PNG images to WebP format.',
		),
		'webp_quality' => array(
			'default' => 82,
			'type'    => 'int',
			'risk'    => 'safe',
			'tab'     => 'media',
			'label'   => 'WebP Quality (1-100)',
			'desc'    => 'Compression quality for WebP conversion. Higher = better quality but larger files. Default: 82.',
		),
		'webp_avif' => array(
			'default' => false,
			'type'    => 'bool',
			'risk'    => 'safe',
			'tab'     => 'media',
			'label'   => 'AVIF Conversion',
			'desc'    => 'Also generate AVIF versions (smaller than WebP, requires Imagick with AVIF support).',
		),
		'webp_backup' => array(
			'default' => false,
			'type'    => 'bool',
			'risk'    => 'caution',
			'tab'     => 'media',
			'label'   => 'Backup Original Images',
			'desc'    => 'Keep original images as backup. Disable to save storage.',
		),
		'webp_method' => array(
			'default' => 'auto',
			'type'    => 'string',
			'risk'    => 'safe',
			'tab'     => 'media',
			'label'   => 'WebP Conversion Method',
			'desc'    => 'auto = binary (cwebp) > Imagick > GD. Force a specific method if needed.',
		),

		// ─────────────────────────────────────────────────────────────
		// TIER 2 UPGRADE: RUCSS (Remove Unused CSS)
		// ─────────────────────────────────────────────────────────────

		'rucss_enabled' => array(
			'default' => false,
			'type'    => 'bool',
			'risk'    => 'caution',
			'tab'     => 'performance',
			'label'   => 'Remove Unused CSS (RUCSS)',
			'desc'    => 'Analyze and remove CSS rules not used on the current page. Dramatically reduces CSS payload.',
		),
		'rucss_provider' => array(
			'default' => 'auto',
			'type'    => 'string',
			'risk'    => 'caution',
			'tab'     => 'performance',
			'label'   => 'RUCSS Provider',
			'desc'    => 'auto = use VN-Nexus cloud if available, fallback to local analysis.',
		),
		'rucss_whitelist' => array(
			'default' => '',
			'type'    => 'string',
			'risk'    => 'safe',
			'tab'     => 'performance',
			'label'   => 'RUCSS Whitelist (Selectors)',
			'desc'    => 'CSS selectors to NEVER remove from RUCSS processing (one per line).',
		),
		'rucss_excluded_handles' => array(
			'default' => '',
			'type'    => 'string',
			'risk'    => 'safe',
			'tab'     => 'performance',
			'label'   => 'RUCSS Excluded Handles',
			'desc'    => 'Style handles to exclude from RUCSS processing (one per line, supports * wildcards).',
		),

		// ─────────────────────────────────────────────────────────────
		// TIER 2 UPGRADE: CPCSS API (QUIC.cloud / Self-hosted)
		// ─────────────────────────────────────────────────────────────

		'cpcss_enabled' => array(
			'default' => false,
			'type'    => 'bool',
			'risk'    => 'caution',
			'tab'     => 'performance',
			'label'   => 'Critical CSS API',
			'desc'    => 'Generate Critical CSS via QUIC.cloud or self-hosted service for maximum FCP improvement.',
		),
		'cpcss_provider' => array(
			'default' => 'nexus',
			'type'    => 'string',
			'risk'    => 'caution',
			'tab'     => 'performance',
			'label'   => 'CPCSS Provider',
			'desc'    => 'nexus = VN-Nexus Cloud, quic = QUIC.cloud, selfhosted = your own service.',
		),
		'cpcss_quic_uid' => array(
			'default' => '',
			'type'    => 'string',
			'risk'    => 'safe',
			'tab'     => 'performance',
			'label'   => 'QUIC.cloud UID',
			'desc'    => 'Your QUIC.cloud User ID (from quic.cloud dashboard).',
		),
		'cpcss_quic_key' => array(
			'default' => '',
			'type'    => 'string',
			'risk'    => 'safe',
			'tab'     => 'performance',
			'label'   => 'QUIC.cloud API Key',
			'desc'    => 'Your QUIC.cloud API Key.',
		),
		'cpcss_selfhosted_url' => array(
			'default' => '',
			'type'    => 'string',
			'risk'    => 'safe',
			'tab'     => 'performance',
			'label'   => 'Self-hosted CPCSS Service URL',
			'desc'    => 'URL of your self-hosted Critical CSS service (e.g., Puppeteer-based). Leave empty for heuristic fallback.',
		),

		// ─────────────────────────────────────────────────────────────
		// HEARTBEAT TAB
		// ─────────────────────────────────────────────────────────────

		'heartbeat_interval_frontend' => array(
			'default' => 60,
			'type'    => 'int',
			'risk'    => 'safe',
			'tab'     => 'cleanup',
			'label'   => 'Frontend Heartbeat Interval',
			'desc'    => 'Heartbeat interval on frontend (seconds). 0 = disable.',
		),
		'heartbeat_interval_editor' => array(
			'default' => 30,
			'type'    => 'int',
			'risk'    => 'safe',
			'tab'     => 'cleanup',
			'label'   => 'Post Editor Heartbeat Interval',
			'desc'    => 'Heartbeat interval in post editor (seconds). 0 = disable.',
		),
		'heartbeat_interval_dashboard' => array(
			'default' => 60,
			'type'    => 'int',
			'risk'    => 'safe',
			'tab'     => 'cleanup',
			'label'   => 'Dashboard Heartbeat Interval',
			'desc'    => 'Heartbeat interval on admin dashboard (seconds). 0 = disable.',
		),

		// ─────────────────────────────────────────────────────────────
		// TIER 3 UPGRADE: ASSET COMBINATION
		// ─────────────────────────────────────────────────────────────

		'asset_combination' => array(
			'default' => false,
			'type'    => 'bool',
			'risk'    => 'expert',
			'tab'     => 'performance',
			'label'   => 'Asset Combination',
			'desc'    => 'Combine multiple CSS/JS files into single requests to reduce HTTP requests (HTTP/1.x).',
		),
		'combine_exclusions' => array(
			'default' => '',
			'type'    => 'string',
			'risk'    => 'safe',
			'tab'     => 'performance',
			'label'   => 'Combination Exclusions',
			'desc'    => 'Asset handles or URLs to exclude from combination (one per line, supports @css:handle and @js:handle prefixes).',
		),
		'inline_threshold' => array(
			'default' => 500,
			'type'    => 'int',
			'risk'    => 'safe',
			'tab'     => 'performance',
			'label'   => 'Inline Threshold (bytes)',
			'desc'    => 'Inline CSS/JS smaller than this threshold instead of separate file. Default: 500 bytes.',
		),

		// ─────────────────────────────────────────────────────────────
		// TIER 3 UPGRADE: LOCAL CDN
		// ─────────────────────────────────────────────────────────────

		'local_cdn_enabled' => array(
			'default' => false,
			'type'    => 'bool',
			'risk'    => 'safe',
			'tab'     => 'performance',
			'label'   => 'Local CDN (Self-Host Assets)',
			'desc'    => 'Download and serve Google Fonts, Font Awesome, and CDN assets locally.',
		),
		'local_cdn_google_fonts' => array(
			'default' => true,
			'type'    => 'bool',
			'risk'    => 'safe',
			'tab'     => 'performance',
			'label'   => 'Local Google Fonts',
			'desc'    => 'Download and serve Google Fonts locally instead of from Google servers.',
		),
		'local_cdn_fontawesome' => array(
			'default' => false,
			'type'    => 'bool',
			'risk'    => 'safe',
			'tab'     => 'performance',
			'label'   => 'Local Font Awesome',
			'desc'    => 'Download and serve Font Awesome locally instead of from CDN.',
		),
		'local_cdn_jsdelivr' => array(
			'default' => false,
			'type'    => 'bool',
			'risk'    => 'safe',
			'tab'     => 'performance',
			'label'   => 'Local jsDelivr',
			'desc'    => 'Mirror jsDelivr CDN assets locally.',
		),
		'local_cdn_cdnjs' => array(
			'default' => false,
			'type'    => 'bool',
			'risk'    => 'safe',
			'tab'     => 'performance',
			'label'   => 'Local cdnjs',
			// phpcs:ignore PluginCheck.CodeAnalysis.Offloading.OffloadedContent -- URL pattern used for localizing/preconnect/blocking, not offloading.
			'desc'    => 'Mirror cdnjs.cloudflare.com assets locally.',
		),

		// ─────────────────────────────────────────────────────────────
		// TIER 3 UPGRADE: ASSET ORGANIZER
		// ─────────────────────────────────────────────────────────────

		'asset_organizer' => array(
			'default' => false,
			'type'    => 'bool',
			'risk'    => 'caution',
			'tab'     => 'performance',
			'label'   => 'Asset Organizer',
			'desc'    => 'Intelligently reorder and group CSS/JS by plugin category (analytics, chat, ecommerce) for optimal loading priority.',
		),
		'asset_organizer_group' => array(
			'default' => true,
			'type'    => 'bool',
			'risk'    => 'safe',
			'tab'     => 'performance',
			'label'   => 'Group Third-Party Scripts',
			'desc'    => 'Group third-party scripts (analytics, ads, chat) separately from first-party scripts.',
		),
		'asset_organizer_woo' => array(
			'default' => true,
			'type'    => 'bool',
			'risk'    => 'safe',
			'tab'     => 'performance',
			'label'   => 'WooCommerce Script Optimization',
			'desc'    => 'Optimize WooCommerce script loading (remove on non-shop pages, prioritize on checkout).',
		),

		// ─────────────────────────────────────────────────────────────
		// TIER 3 UPGRADE: SMART PREFETCH
		// ─────────────────────────────────────────────────────────────

		'smart_prefetch' => array(
			'default' => false,
			'type'    => 'bool',
			'risk'    => 'safe',
			'tab'     => 'performance',
			'label'   => 'Smart Prefetch',
			'desc'    => 'Intelligently prefetch pages likely to be visited next based on hover and viewport detection.',
		),
		'prefetch_method' => array(
			'default' => 'speculation',
			'type'    => 'string',
			'risk'    => 'safe',
			'tab'     => 'performance',
			'label'   => 'Prefetch Method',
			'desc'    => 'speculation = Chrome Speculation Rules API (best), hover = on mouse hover, viewport = links above fold.',
		),
		'prefetch_hover_delay' => array(
			'default' => 150,
			'type'    => 'int',
			'risk'    => 'safe',
			'tab'     => 'performance',
			'label'   => 'Prefetch Hover Delay (ms)',
			'desc'    => 'Milliseconds to wait after mouse hover before prefetching. Default: 150ms.',
		),
		'prefetch_viewport' => array(
			'default' => true,
			'type'    => 'bool',
			'risk'    => 'safe',
			'tab'     => 'performance',
			'label'   => 'Viewport Prefetch',
			'desc'    => 'Prefetch links already visible above the fold.',
		),
		'prefetch_prerender' => array(
			'default' => false,
			'type'    => 'bool',
			'risk'    => 'caution',
			'tab'     => 'performance',
			'label'   => 'Prerender High-Confidence Pages',
			'desc'    => 'Fully render predicted pages in background (CPU/bandwidth intensive). Use with caution.',
		),
		'prefetch_eagerness' => array(
			'default' => 'moderate',
			'type'    => 'string',
			'risk'    => 'safe',
			'tab'     => 'performance',
			'label'   => 'Speculation Eagerness',
			'desc'    => 'conservative = on hover only, moderate = hover or 200ms dwell, eager = all links.',
		),
		'prefetch_data_saver' => array(
			'default' => true,
			'type'    => 'bool',
			'risk'    => 'safe',
			'tab'     => 'performance',
			'label'   => 'Data Saver Aware',
			'desc'    => 'Skip prefetch when user has Data Saver mode enabled.',
		),
		'prefetch_exclude' => array(
			'default' => '',
			'type'    => 'string',
			'risk'    => 'safe',
			'tab'     => 'performance',
			'label'   => 'Prefetch Exclusions',
			'desc'    => 'URL patterns to exclude from prefetch (one per line, glob patterns supported).',
		),

		// ─────────────────────────────────────────────────────────────
		// TIER 3 UPGRADE: DNS PREFETCH ENHANCER
		// ─────────────────────────────────────────────────────────────

		'dns_prefetch_enhancer' => array(
			'default' => false,
			'type'    => 'bool',
			'risk'    => 'safe',
			'tab'     => 'performance',
			'label'   => 'Enhanced DNS Prefetch',
			'desc'    => 'Auto-detect and preconnect/prefetch to 50+ third-party domains (analytics, chat, payments, CDNs).',
		),
		'auto_prefetch_thirdparty' => array(
			'default' => true,
			'type'    => 'bool',
			'risk'    => 'safe',
			'tab'     => 'performance',
			'label'   => 'Auto Third-Party Detection',
			'desc'    => 'Automatically detect and prefetch third-party domains found on the page.',
		),
		'auto_prefetch_analytics' => array(
			'default' => true,
			'type'    => 'bool',
			'risk'    => 'safe',
			'tab'     => 'performance',
			'label'   => 'Auto Analytics Preconnect',
			'desc'    => 'Auto-preconnect to Google Analytics and Tag Manager.',
		),
		'prefetch_custom_domains' => array(
			'default' => '',
			'type'    => 'string',
			'risk'    => 'safe',
			'tab'     => 'performance',
			'label'   => 'Custom Prefetch Domains',
			'desc'    => 'Additional domains to prefetch (one per line, with or without https://).',
		),

		// ─────────────────────────────────────────────────────────────
		// TIER 4 UPGRADE: OBJECT CACHE
		// ─────────────────────────────────────────────────────────────

		'object_cache_enabled' => array(
			'default' => false,
			'type'    => 'bool',
			'risk'    => 'caution',
			'tab'     => 'cache',
			'label'   => 'Redis Object Cache',
			'desc'    => 'Enable Redis-backed object cache. Requires Redis server and PHP Redis extension.',
		),
		'object_cache_redis_host' => array(
			'default' => '127.0.0.1',
			'type'    => 'string',
			'risk'    => 'safe',
			'tab'     => 'cache',
			'label'   => 'Redis Host',
			'desc'    => 'Redis server hostname or IP address.',
		),
		'object_cache_redis_port' => array(
			'default' => 6379,
			'type'    => 'int',
			'risk'    => 'safe',
			'tab'     => 'cache',
			'label'   => 'Redis Port',
			'desc'    => 'Redis server port.',
		),
		'object_cache_redis_password' => array(
			'default' => '',
			'type'    => 'string',
			'risk'    => 'safe',
			'tab'     => 'cache',
			'label'   => 'Redis Password',
			'desc'    => 'Redis password (leave blank if no auth).',
		),
		'object_cache_redis_database' => array(
			'default' => 0,
			'type'    => 'int',
			'risk'    => 'safe',
			'tab'     => 'cache',
			'label'   => 'Redis Database ID',
			'desc'    => 'Redis database number (0-15). Use different IDs for different sites.',
		),
		'object_cache_redis_prefix' => array(
			'default' => '',
			'type'    => 'string',
			'risk'    => 'safe',
			'tab'     => 'cache',
			'label'   => 'Redis Key Prefix',
			'desc'    => 'Prefix for all cache keys to avoid collisions.',
		),

		// ─────────────────────────────────────────────────────────────
		// TIER 4 UPGRADE: MANAGED EDGE INTEGRATION
		// ─────────────────────────────────────────────────────────────


		// ─────────────────────────────────────────────────────────────
		// TIER 4 UPGRADE: VARNISH INTEGRATION
		// ─────────────────────────────────────────────────────────────

		'varnish_auto_purge' => array(
			'default' => false,
			'type'    => 'bool',
			'risk'    => 'caution',
			'tab'     => 'cache',
			'label'   => 'Varnish Auto-Purge',
			'desc'    => 'Automatically purge Varnish cache when content is updated.',
		),
		'varnish_purge_method' => array(
			'default' => 'default',
			'type'    => 'string',
			'risk'    => 'safe',
			'tab'     => 'cache',
			'label'   => 'Varnish Purge Method',
			'desc'    => 'default = purge matching URLs, regex = use regex pattern matching.',
		),
		'varnish_scheme' => array(
			'default' => 'http',
			'type'    => 'string',
			'risk'    => 'safe',
			'tab'     => 'cache',
			'label'   => 'Varnish Scheme',
			'desc'    => 'http or https for purge requests.',
		),

		// ─────────────────────────────────────────────────────────────
		// TIER 4 UPGRADE: BROWSER CACHE ENHANCEMENTS
		// ─────────────────────────────────────────────────────────────

		'browser_cache_aggressive' => array(
			'default' => false,
			'type'    => 'bool',
			'risk'    => 'caution',
			'tab'     => 'cache',
			'label'   => 'Aggressive Browser Cache',
			'desc'    => 'Set 1-year cache for all static assets including CSS and JS with query strings removed.',
		),
		'browser_cache_immutable' => array(
			'default' => false,
			'type'    => 'bool',
			'risk'    => 'safe',
			'tab'     => 'cache',
			'label'   => 'Immutable Cache Headers',
			'desc'    => 'Add Cache-Control: immutable to static assets with content-hashed filenames.',
		),
		'browser_cache_stale_while_revalidate' => array(
			'default' => false,
			'type'    => 'bool',
			'risk'    => 'safe',
			'tab'     => 'cache',
			'label'   => 'Stale-While-Revalidate',
			'desc'    => 'Serve stale content while revalidating in background (faster perceived load).',
		),
		'disable_xmlrpc' => array(
			'default' => false,
			'type'    => 'bool',
			'risk'    => 'safe',
			'tab'     => 'cleanup',
			'label'   => 'Disable XML-RPC',
			'desc'    => 'Block XML-RPC pingbacks and trackbacks for security.',
		),
		'google_maps_lazy' => array(
			'default' => false,
			'type'    => 'bool',
			'risk'    => 'safe',
			'tab'     => 'media',
			'label'   => 'Smart Maps (Click-to-Load)',
			'desc'    => 'Replace Google Maps embeds with clickable preview.',
		),
		'html_cache_headers' => array(
			'default' => false,
			'type'    => 'bool',
			'risk'    => 'safe',
			'tab'     => 'cloud',
			'label'   => 'Edge Cache Headers',
			'desc'    => 'Send cache-friendly headers for static HTML and edge accelerators.',
		),
		'vnspeed_edge_metrics_consent' => array(
			'default'    => false,
			'type'       => 'bool',
			'risk'       => 'safe',
			'tab'        => 'community',
			'standalone' => true,
			'label'      => 'Speed Radar (Opt-in)',
			'desc'       => 'Opt in to fetch aggregate Edge PoP metrics.',
		),
		'community_threat_shield_enabled' => array(
			'default'    => false,
			'type'       => 'bool',
			'risk'       => 'safe',
			'tab'        => 'community',
			'standalone' => true,
			'label'      => 'Community Threat Shield',
			'desc'       => 'Opt in to receive community-verified malicious IP blocklist updates.',
		),
	);

	/**
	 * Get the default value for an option key.
	 *
	 * @param string $key Option key
	 * @param mixed  $default Fallback if not registered
	 * @return mixed
	 */
	public static function getDefault($key, $default = null)
	{
		if (isset(self::$options[$key])) {
			return self::$options[$key]['default'];
		}
		return $default;
	}

	/**
	 * Get all option definitions.
	 *
	 * @return array
	 */
	public static function all()
	{
		return self::$options;
	}

	/**
	 * Get all option keys (non-standalone).
	 *
	 * @return array
	 */
	public static function keys()
	{
		return array_keys(array_filter(
			self::$options,
			function ($opt) {
				return empty($opt['standalone']);
			}
		));
	}

	/**
	 * Get option metadata.
	 *
	 * @param string $key Option key
	 * @return array|null
	 */
	public static function get($key)
	{
		return isset(self::$options[$key]) ? self::$options[$key] : null;
	}

	/**
	 * Get all keys for a specific admin tab.
	 *
	 * @param string $tab Tab name
	 * @return array
	 */
	public static function byTab($tab)
	{
		return array_filter(
			self::$options,
			function ($opt) use ($tab) {
				return isset($opt['tab']) && $opt['tab'] === $tab;
			}
		);
	}

	/**
	 * Get all registered tabs.
	 *
	 * @return array
	 */
	public static function tabs()
	{
		$tabs = array();
		foreach (self::$options as $opt) {
			if (! empty($opt['tab'])) {
				$tabs[$opt['tab']] = true;
			}
		}
		return array_keys($tabs);
	}

	/**
	 * Get the current value of an option from DB, with default fallback.
	 *
	 * @param string $key Option key
	 * @param bool   $bool Return as boolean
	 * @return mixed
	 */
	public static function value($key, $bool = false)
	{
		$options = \get_option('vnspo_options', array());
		$value   = isset($options[$key]) ? $options[$key] : self::getDefault($key);
		return $bool ? (bool) $value : $value;
	}

	/**
	 * Check if an option is enabled.
	 *
	 * @param string $key Option key
	 * @return bool
	 */
	public static function isEnabled($key)
	{
		return (bool) self::value($key);
	}
}
