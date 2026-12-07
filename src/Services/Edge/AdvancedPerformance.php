<?php

/**
 * Advanced Performance Optimization Service
 * 
 * Implements techniques from:
 * - Performance Optimization Tier 1
 * - Web Performance Fundamentals
 * - Web Performance Optimization
 * 
 * @package VNSPO\Services\Performance
 */

namespace VNSPO\Services\Edge;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class AdvancedPerformance
{
    private $is_mobile = false;

    public function __construct()
    {
        // Device detection
        $this->is_mobile = $this->detect_mobile();

        // Phase 1: Quick Wins
        add_action('wp_head', [$this, 'inject_speculation_rules'], 1);
        add_action('wp_head', [$this, 'inject_enhanced_preconnect'], 2);

        // Phase 1: Inject Critical CSS (ASAP)
        add_action('wp_head', [$this, 'inject_critical_css'], 1);
        add_action('wp_head', [$this, 'inject_resource_hints'], 2);

        // External Assets Auto-Update (Daily at 3 AM)
        if (!wp_next_scheduled('vnspo_update_external_assets')) {
            wp_schedule_event(time(), 'daily', 'vnspo_update_external_assets');
        }
        add_action('vnspo_update_external_assets', [$this, 'update_external_assets']);
    }

    /**
     * PHASE 1: Speculation Rules API
     * Enables instant navigation via prerendering
     */
    public function inject_speculation_rules()
    {
        // From: Performance Tier 1 + Web Performance Fundamentals
?>
        <script type="speculationrules">
            {
		  "prerender": [
		    {
		      "source": "document",
		      "where": {
		        "and": [
		          { "href_matches": "/*" },
		          { "not": { "href_matches": "/wp-admin/*" } },
		          { "not": { "href_matches": "/wp-login.php*" } },
		          { "not": { "href_matches": "/cart/*" } },
		          { "not": { "href_matches": "/checkout/*" } }
		        ]
		      },
		      "eagerness": "moderate"
		    }
		  ]
		}
		</script>
        <!-- VNSPO: Speculation Rules enabled (instant navigation) -->
    <?php
    }

    /**
     * PHASE 1: Enhanced Preconnect
     * DNS prefetch + Preconnect for external domains
     */
    public function inject_enhanced_preconnect()
    {
        // From: Web Performance Fundamentals (Resource Hints)
        // v1.3: Removed Weserv.nl (now using Cloudflare Images - same origin)
        $domains = [
            'https://fonts.googleapis.com',  // Google Fonts CSS
            'https://fonts.gstatic.com',     // Google Fonts files
        ];
        
        $domains = apply_filters('vnspo_preconnect_domains', $domains);

        foreach ($domains as $domain) {
            $safe_url = esc_url($domain);
            // DNS prefetch (fallback for old browsers)
            // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Safe internal HTML/asset output.
            echo "<link rel='dns-prefetch' href='{$safe_url}'>\n";

            // Preconnect (modern browsers) - full connection setup
            $crossorigin = (strpos($domain, 'fonts.gstatic') !== false) ? ' crossorigin' : '';
            // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Safe internal HTML/asset output.
            echo "<link rel='preconnect' href='{$safe_url}'{$crossorigin}>\n";
        }

        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Safe internal HTML/asset output.
        echo "<!-- VNSPO: Enhanced Preconnect enabled -->\n";
    }

    /**
     * PHASE 2: Lazy Rendering (content-visibility)
     * Skips rendering off-screen sections
     */
    public function inject_lazy_rendering()
    {
        // From: Performance Tier 1 (HTML Lazy Load)
    ?>
        <script>
            (function() {
                'use strict';

                document.addEventListener('DOMContentLoaded', function() {
                    // Target heavy sections
                    const targets = [
                        '#comments',
                        '#footer',
                        'footer',
                        '.sidebar',
                        '.related-posts',
                        '.elementor-widget-reviews',
                        '.elementor-widget-testimonial',
                        '#secondary', // Common sidebar ID
                        '.widget-area'
                    ];

                    targets.forEach(function(selector) {
                        const el = document.querySelector(selector);
                        if (el) {
                            // Apply content-visibility: auto
                            el.style.contentVisibility = 'auto';
                            // Prevent scrollbar jumping (CLS)
                            el.style.containIntrinsicSize = 'auto 1000px';
                        }
                    });

                    console.log('VNSPO: Lazy Rendering applied');
                });
            })();
        </script>
<?php
    }

    /**
     * PHASE 2: Resource Hints (Preload critical assets)
     * Optimizes LCP image, fonts, and prefetch next pages
     */
    public function inject_resource_hints()
    {
        global $wp;

        // 1. Preload LCP image (logo) with mobile-aware dimensions
        if (is_front_page() || is_home()) {
            $custom_logo_id = get_theme_mod('custom_logo');
            $logo_url = $custom_logo_id ? wp_get_attachment_url($custom_logo_id) : '';

            if ($logo_url) {
                // Optimize via Weserv.nl (consistent with ImageCDNRace)
                // Mobile-aware: 300px mobile, 600px desktop
                $width = $this->is_mobile ? 300 : 600;
                $optimized_logo = $this->get_weserv_url($logo_url, $width);
                echo "<link rel='preload' href='" . esc_url($optimized_logo) . "' as='image' fetchpriority='high'>\n";
            }
        }

        // 2. Preload critical fonts (prevent CLS from font loading)
        $theme_url = get_stylesheet_directory_uri();

        // BeVietnamPro fonts (primary Vietnamese font - 9 variants)
        $bevietnampro_fonts = [
            'bevietnampro-qdvmstaylfyeg_idwvojmves_htoiw81rb0.woff2', // Regular
            'bevietnampro-qdvmstaylfyeg_idwvojmves_htejm81rb0.woff2', // Italic
            'bevietnampro-qdvpstaylfyeg_idwvojmves_hw3bxo.woff2',     // Bold
        ];

        foreach ($bevietnampro_fonts as $font) {
            echo "<link rel='preload' href='" . esc_url($theme_url . "/assets/fonts/" . $font) . "' as='font' type='font/woff2' crossorigin>\n";
        }

        // Roboto fonts (secondary - 3 critical variants)
        $roboto_fonts = [
            'roboto-kfo7cnqeu92fr1me7ksn66agldtyluama3kubgee.woff2', // Bold
            'roboto-kfo5cnqeu92fr1mu53zec9_vu3r1gihoszmkbnka.woff2', // Regular
        ];

        foreach ($roboto_fonts as $font) {
            echo "<link rel='preload' href='" . esc_url($theme_url . "/assets/fonts/" . $font) . "' as='font' type='font/woff2' crossorigin>\n";
        }

        // Icon fonts
        echo "<link rel='preload' href='" . esc_url($theme_url . "/css/icons/fl-icons.woff2") . "' as='font' type='font/woff2' crossorigin>\n";
        echo "<link rel='preload' href='" . esc_url($theme_url . "/assets/fonts/archivo-k3kpo8udi-1m0wlsv9xaw6lqkqwy8q82slydoxi.woff2") . "' as='font' type='font/woff2' crossorigin>\n";

        // ElementsKit icon font
        $plugin_url = home_url('/wp-content/plugins/elementskit-lite');
        echo "<link rel='preload' href='" . esc_url($plugin_url . "/assets/fonts/elementskit.woff?itek3h") . "' as='font' type='font/woff' crossorigin>\n";

        // FontAwesome (if theme uses it)
        echo "<link rel='preload' href='" . esc_url($theme_url . "/assets/webfonts/fa-solid-900.woff2") . "' as='font' type='font/woff2' crossorigin>\n";
        echo "<link rel='preload' href='" . esc_url($theme_url . "/assets/webfonts/fa-regular-400.woff2") . "' as='font' type='font/woff2' crossorigin>\n";

        // 3. Prefetch next likely pages (Based on user journey)
        if (is_single() && !is_attachment()) {
            // On single post: Prefetch category archive
            $categories = get_the_category();
            if ($categories) {
                $category_link = get_category_link($categories[0]->term_id);
                echo "<link rel='prefetch' href='" . esc_url($category_link) . "'>\n";
            }
        } elseif (is_category() || is_archive()) {
            // On archive: Prefetch homepage
            echo "<link rel='prefetch' href='" . esc_url(home_url()) . "'>\n";
        }

        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Safe internal HTML/asset output.
        echo "<!-- VNSPO: Resource Hints enabled -->\n";
    }

    /**
     * PHASE 3: Critical CSS Inline
     * Inlines above-the-fold CSS to eliminate render-blocking
     */
    public function inject_critical_css()
    {
        // From: Web Performance Fundamentals (Critical Path)
        $page_id = get_queried_object_id();
        $critical_css = get_transient('vnspo_critical_css_' . $page_id);

        if (!$critical_css) {
            // Generate basic critical CSS (can be enhanced with automation)
            $critical_css = $this->generate_critical_css();
            set_transient('vnspo_critical_css_' . $page_id, $critical_css, WEEK_IN_SECONDS);
        }

        if ($critical_css) {
            // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Safe internal HTML/asset output.
            echo "<style id='vnspo-critical-css'>\n{$critical_css}\n</style>\n";
            echo "<!-- VNSPO: Critical CSS inlined -->\n";
        }
    }

    /**
     * PHASE 3: Defer Non-Critical CSS
     * Converts CSS link tags to preload + async load
     */
    public function defer_non_critical_css($tag, $handle)
    {
        // Skip critical handles (keep blocking for essential styles)
        $critical_handles = [
            'vnspo-critical',
            'wp-block-library', // Gutenberg blocks
        ];

        if (in_array($handle, $critical_handles)) {
            return $tag;
        }

        // Convert to preload + async pattern
        // From: Web Performance Optimization (CSS defer pattern)
        $tag = str_replace(
            "rel='stylesheet'",
            "rel='preload' as='style' onload=\"this.onload=null;this.rel='stylesheet'\"",
            $tag
        );

        // Add noscript fallback
        $noscript = str_replace(' onload="this.onload=null;this.rel=\'stylesheet\'"', '', $tag);
        $noscript = "<noscript>{$noscript}</noscript>";

        return $tag . $noscript;
    }

    /**
     * PHASE 3: Update External Assets (Cron Job)
     * Self-host Google Analytics/GTM for better caching
     */
    public function update_external_assets()
    {
        // From: Performance Tier 1 (Self-hosted external assets)
        $cache_dir = WP_CONTENT_DIR . '/uploads/vnspo/cache/';

        // Ensure directory exists
        if (!file_exists($cache_dir)) {
            wp_mkdir_p($cache_dir);
        }

        // Assets to cache
        $assets = [
            'gtag' => 'https://www.googletagmanager.com/gtag/js',
            // Add more as needed
        ];

        foreach ($assets as $key => $url) {
            $response = wp_remote_get($url, ['timeout' => 30]);

            if (!is_wp_error($response) && wp_remote_retrieve_response_code($response) === 200) {
                $content = wp_remote_retrieve_body($response);
                file_put_contents($cache_dir . "{$key}.js", $content);
            }
        }
    }

    /**
     * Helper: Generate Critical CSS
     * Enhanced with CLS prevention (FIXED heights for stability)
     */
    private function generate_critical_css()
    {
        // From: Web Performance Fundamentals + CLS Fix
        // Using FIXED heights to prevent CLS (mobile-responsive caused regression)

        return "/* Critical CSS - Above the fold + CLS Prevention + FINAL FIX v3 */\nbody { \n	margin: 0; \n	font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;\n	overflow-x: hidden;\n}\n\n/* CLS Fix: Use HEIGHT instead of min-height to force exact dimensions */\nhtml, body {\n	overflow-x: hidden;\n}\n\n/* CLS Fix: #content container */\n#content, .site-content, #main, .site-main {\n	display: block;\n	position: relative;\n}\n\n/* CLS Fix: Prevent #wrapper collapse */\n#wrapper {\n	min-height: 100vh;\n	display: block;\n}\n\n/* Flatsome Header Fix */\nheader, .site-header, .header-wrapper {\n	min-height: 80px; /* Use min-height instead of fixed height */\n	display: block;\n}\n\n/* CLS Fix: Prevent font swap shift */\n.header-nav, .top-bar-nav {\n	font-display: swap;\n	min-height: 40px;\n}\n\n/* CLS Fix: Elementor containers - BALANCED min-heights */\n.elementor-top-section {\n	position: relative;\n	min-height: 400px !important; /* Only for top sections */\n}\n\n.elementor-widget-wrap {\n	min-height: 200px !important; /* Reduced from 500px */\n}\n\n.elementor-element-populated {\n	min-height: 150px !important; /* Reduced from 450px */\n}\n\n/* DO NOT set min-height on .elementor-section (causes huge gaps!) */\n\n\n\n/* CLS Fix: All images with width/height attributes */\nimg[width][height]:not([style*=\"aspect-ratio\"]) {\n	aspect-ratio: attr(width) / attr(height);\n}\n\n/* Smart Layout Stability (No Distortion) */\nimg {\n    max-width: 100%;\n    height: auto;\n    display: block;\n}\n\n/* Flatsome Logo - Auto Width/Height Relationship */\n.header-logo img, \n.header-logo-dark,\nimg.attachment-2048x2048,\nimg[src*=\"logo\"] {\n    width: auto; /* Allow width to adjust based on height */\n    height: auto; /* Allow height to adjust based on width */\n    max-height: 100px; /* Reasonable cap for logos */\n    object-fit: contain; /* Ensure no cropping */\n}\n\n/* Font loading optimization - CRITICAL */\n@font-face {\n	font-display: swap;\n}\n\n* {\n	font-display: swap !important;\n}\n\n/* CLS Fix: Reserve space for background images */\nsection[data-settings*=\"background_background\"],\n.elementor-section[data-settings] {\n	background-color: #f8f8f8; /* Light placeholder */\n	min-height: 400px;\n}\n\n/* Prevent any shifts from WooCommerce */\n.woocommerce-Price-currencySymbol {\n	display: inline-block;\n	width: 1em;\n}\n";
    }

    /**
     * Helper: Get Weserv.nl URL
     */
    private function get_weserv_url($url, $width = 1200)
    {
        $clean_url = preg_replace('#^https?://#', '', $url);
        return sprintf(
            'https://images.weserv.nl/?url=%s&w=%d&output=webp&q=85',
            urlencode($clean_url),
            $width
        );
    }

    /**
     * Helper: Detect Mobile
     */
    private function detect_mobile()
    {
        // Client Hints (modern browsers)
        if (isset($_SERVER['HTTP_SEC_CH_UA_MOBILE'])) {
            $ch_mobile = (string) (function_exists('wp_unslash') ? wp_unslash($_SERVER['HTTP_SEC_CH_UA_MOBILE']) : $_SERVER['HTTP_SEC_CH_UA_MOBILE']);
            if (function_exists('sanitize_text_field')) {
                $ch_mobile = sanitize_text_field($ch_mobile);
            }
            return $ch_mobile === '?1';
        }

        // Fallback: User-Agent
        if (!isset($_SERVER['HTTP_USER_AGENT'])) {
            return false;
        }

        $user_agent = (string) (function_exists('wp_unslash') ? wp_unslash($_SERVER['HTTP_USER_AGENT']) : $_SERVER['HTTP_USER_AGENT']);
        if (function_exists('sanitize_text_field')) {
            $user_agent = sanitize_text_field($user_agent);
        }
        $mobile_regex = '/(android|webos|iphone|ipad|ipod|blackberry|iemobile|opera mini)/i';

        return (bool) preg_match($mobile_regex, $user_agent);
    }
}
