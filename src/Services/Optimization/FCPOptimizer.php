<?php

namespace VNSPO\Services\Optimization;

defined('ABSPATH') || exit;

/**
 * FCPOptimizer — First Contentful Paint optimizations.
 *
 * Addresses FCP (Core Web Vital) by:
 * 1. Inlining critical CSS above the fold
 * 2. Preconnecting to third-party origins
 * 3. Preloading hero image and critical fonts
 * 4. Removing render-blocking resources
 * 5. Optimizing font loading with font-display:swap
 * 6. Injecting resource hints (preload, prefetch, preconnect)
 *
 * @since 1.2.1
 */
class FCPOptimizer {

    private $options;

    /** Cached critical CSS */
    private static $critical_css_cache = null;

    public function __construct() {
        $this->options = \get_option('vnspo_options', []);
    }

    /**
     * Boot the optimizer.
     */
    public function boot() {
        if (!$this->is_enabled()) {
            return;
        }

        add_action('wp_head', [$this, 'inject_fcp_hints'], 1);
    }

    /**
     * Check if FCP optimization is enabled.
     */
    public function is_enabled() {
        return $this->option('fcp_enabled', false)
            || $this->option('fcp_critical_css', false)
            || $this->option('fcp_preload_fonts', false);
    }

    /**
     * Inject FCP resource hints (preconnect, prefetch).
     */
    public function inject_fcp_hints() {
        // Inject critical CSS
        $this->inject_critical_css();

        // Inject font loading optimizations
        $this->inject_font_hints();

        // Inject preconnect hints
        $this->render_preconnect_hints();

        // Inject preload hints
        $this->render_preload_hints();
    }

    /**
     * Render preconnect hints.
     */
    private function render_preconnect_hints() {
        $origins = $this->get_preconnect_origins();
        foreach ($origins as $origin) {
            printf(
                '<link rel="preconnect" href="%s" crossorigin>' . "\n",
                \esc_attr($origin)
            );
        }
    }

    /**
     * Get origins for preconnect.
     */
    private function get_preconnect_origins() {
        $origins = [];

        // Google Fonts
        $origins[] = 'https://fonts.googleapis.com';
        $origins[] = 'https://fonts.gstatic.com';

        // Common CDNs
        // phpcs:ignore PluginCheck.CodeAnalysis.Offloading.OffloadedContent -- URL pattern used for localizing/preconnect/blocking, not offloading.
        $origins[] = 'https://cdn.jsdelivr.net';
        // phpcs:ignore PluginCheck.CodeAnalysis.Offloading.OffloadedContent -- URL pattern used for localizing/preconnect/blocking, not offloading.
        $origins[] = 'https://cdnjs.cloudflare.com';

        // Custom origins from settings
        $custom = $this->option('fcp_preconnect_origins', '');
        if (!empty($custom)) {
            $lines = explode("\n", $custom);
            foreach ($lines as $line) {
                $line = trim($line);
                if (!empty($line)) {
                    $origins[] = $line;
                }
            }
        }

        return array_unique($origins);
    }

    /**
     * Render preload hints.
     */
    private function render_preload_hints() {
        $hints = $this->get_preload_hints();
        foreach ($hints as $hint) {
            printf(
                '<link rel="preload" href="%s" as="%s"%s>' . "\n",
                \esc_url($hint['href']),
                \esc_attr($hint['as']),
                isset($hint['crossorigin']) ? ' crossorigin' : ''
            );
        }
    }

    /**
     * Get preload hints from settings.
     */
    private function get_preload_hints() {
        $hints = [];

        // Hero image
        $hero_image = $this->option('fcp_hero_image', '');
        if (!empty($hero_image)) {
            $hints[] = [
                'href' => $hero_image,
                'as' => 'image',
                'fetchpriority' => 'high'
            ];
        }

        // Critical fonts
        $fonts = $this->get_critical_fonts();
        foreach ($fonts as $font) {
            $hints[] = [
                'href' => $font,
                'as' => 'font',
                'crossorigin' => true
            ];
        }

        return $hints;
    }

    /**
     * Inject critical CSS inline.
     */
    public function inject_critical_css() {
        if (!$this->option('fcp_critical_css', false)) {
            return;
        }

        $css = $this->get_critical_css();
        if (empty($css)) {
            return;
        }

        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Sanitized via wp_strip_all_tags for inline CSS.
        echo '<style id="vnspo-critical-css">' . wp_strip_all_tags($css) . '</style>' . "\n";
    }

    /**
     * Get critical CSS from settings or cache.
     */
    private function get_critical_css() {
        if (self::$critical_css_cache !== null) {
            return self::$critical_css_cache;
        }

        $cached = \get_transient('vnspo_critical_css');
        if ($cached !== false) {
            self::$critical_css_cache = $cached;
            return $cached;
        }

        // Fallback to manual entry
        $manual = $this->option('fcp_critical_css_manual', '');
        self::$critical_css_cache = $manual;
        return $manual;
    }

    /**
     * Inject font loading optimizations.
     */
    public function inject_font_hints() {
        if (!$this->option('fcp_font_display_swap', true)) {
            return;
        }
        ?>
        <style>
        @font-face {
            font-display: swap;
        }
        </style>
        <?php
    }

    /**
     * Get critical fonts from settings.
     */
    private function get_critical_fonts() {
        $font_urls = $this->option('fcp_critical_fonts', '');
        if (empty($font_urls)) {
            return [];
        }

        $urls = explode("\n", $font_urls);
        return array_filter(array_map('trim', $urls));
    }

    /**
     * Detect resource type for as= attribute.
     */
    private function detect_resource_type($url) {
        if ($this->is_font_url($url)) {
            return 'font';
        }
        if (preg_match('/\.(jpe?g|png|webp|avif|gif|svg)$/i', $url)) {
            return 'image';
        }
        if (preg_match('/\.(mp4|webm|ogv)$/i', $url)) {
            return 'video';
        }
        if (preg_match('/\.(css)$/i', $url)) {
            return 'style';
        }
        if (preg_match('/\.(js|mjs)$/i', $url)) {
            return 'script';
        }
        return 'fetch';
    }

    /**
     * Check if URL is a font file.
     */
    private function is_font_url($url) {
        return (bool) preg_match('/\.(woff2?|ttf|otf|eot)$/i', $url);
    }

    /**
     * Get option value.
     */
    private function option($key, $default = null) {
        return isset($this->options[$key]) ? $this->options[$key] : $default;
    }
}
