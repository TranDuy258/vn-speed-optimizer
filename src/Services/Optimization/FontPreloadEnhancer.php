<?php

namespace VNSPO\Services\Optimization;

defined('ABSPATH') || exit;

/**
 * FontPreloadEnhancer — Auto-detect Google Fonts and create preload hints.
 *
 * Scans page for Google Fonts, extracts font files, and adds:
 * 1. Preload hints for critical WOFF2 font files
 * 2. Preconnect to font origins
 * 3. font-display: swap rules
 * 4. 30-day Transient caching to prevent blocking HTTP requests on page render
 *
 * @since 1.2.1
 */
class FontPreloadEnhancer
{
    private array $options;

    public function __construct()
    {
        $this->options = \get_option('vnspo_options', array());
    }

    public function boot(): void
    {
        if (! $this->is_enabled()) {
            return;
        }

        \add_action('wp_head', array($this, 'inject_font_preloads'), 3);
        \add_filter('style_loader_tag', array($this, 'add_font_display_swap'), 10, 4);
    }

    public function is_enabled(): bool
    {
        return (bool) $this->option('font_preload_enabled', false);
    }

    /**
     * Inject preconnect and preload hints for detected fonts.
     */
    public function inject_font_preloads(): void
    {
        $fonts = $this->get_detected_fonts();
        if (empty($fonts)) {
            return;
        }

        // 1. Output Preconnect hints once
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Safe internal HTML/asset output.
        echo "<link rel=\"preconnect\" href=\"https://fonts.googleapis.com\" crossorigin>\n";
        echo "<link rel=\"preconnect\" href=\"https://fonts.gstatic.com\" crossorigin>\n";

        // 2. Preload detected WOFF2 font files
        foreach ($fonts as $font) {
            if (! empty($font['url'])) {
                printf(
                    "<link rel=\"preload\" href=\"%s\" as=\"font\" type=\"font/woff2\" crossorigin>\n",
                    \esc_url($font['url'])
                );
            }
        }
    }

    /**
     * Add font-display:swap to Google Fonts stylesheets.
     */
    public function add_font_display_swap($tag, $handle, $href, $media)
    {
        if (! $this->option('font_preload_swap', true)) {
            return $tag;
        }

        // Only modify Google Fonts
        if (stripos($href, 'fonts.googleapis.com') === false && stripos($href, 'fonts.gstatic.com') === false) {
            return $tag;
        }

        // Already has display=
        if (stripos($href, 'display=') !== false) {
            return $tag;
        }

        // Add display=swap to URL
        $separator = (stripos($href, '?') !== false) ? '&' : '?';
        return preg_replace('/href=["\']([^"\']+)["\']/', 'href="$1' . $separator . 'display=swap"', $tag, 1);
    }

    /**
     * Get detected fonts from page/styles.
     */
    private function get_detected_fonts(): array
    {
        $fonts = array();
        $custom_fonts = $this->option('font_preload_custom', '');

        if (! empty($custom_fonts)) {
            $lines = explode("\n", $custom_fonts);
            foreach ($lines as $line) {
                $line = trim($line);
                if (empty($line) || 0 === strpos($line, '#')) {
                    continue;
                }
                $fonts[] = array('name' => basename($line), 'url' => $line);
            }
            return $fonts;
        }

        return $this->detect_from_registered_styles();
    }

    /**
     * Detect fonts from registered styles.
     */
    private function detect_from_registered_styles(): array
    {
        global $wp_styles;
        $fonts = array();

        if (! $wp_styles || empty($wp_styles->registered)) {
            return $fonts;
        }

        foreach ($wp_styles->registered as $handle => $style) {
            if (empty($style->src)) {
                continue;
            }

            $src = $style->src;
            if (stripos($src, 'fonts.googleapis.com') !== false || stripos($src, 'fonts.gstatic.com') !== false) {
                if (preg_match('/family=([^&:]+)/', $src, $fam_m)) {
                    $family = rawurldecode($fam_m[1]);
                    $woff2_url = $this->get_woff2_url($family);
                    if ($woff2_url) {
                        $fonts[$family] = array('name' => $family, 'url' => $woff2_url);
                    }
                }
            }
        }

        return array_values($fonts);
    }

    /**
     * Build and cache WOFF2 URL for a font family with 30-day transient.
     */
    private function get_woff2_url(string $family): string
    {
        $cache_key = 'vnspo_fwoff2_' . md5($family);
        $cached = \get_transient($cache_key);

        if (false !== $cached) {
            return (string) $cached;
        }

        // Query Google Fonts CSS to parse actual WOFF2 binary URL
        $api_url = 'https://fonts.googleapis.com/css2?family=' . rawurlencode($family) . ':wght@400;700&subset=latin&display=swap';
        $response = \wp_remote_get($api_url, array(
            'timeout'    => 5,
            'user-agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36',
        ));

        if (\is_wp_error($response)) {
            // Negative cache for 6 hours to avoid blocking subsequent page views
            \set_transient($cache_key, '', 6 * HOUR_IN_SECONDS);
            return '';
        }

        $css = \wp_remote_retrieve_body($response);
        if (empty($css)) {
            \set_transient($cache_key, '', 6 * HOUR_IN_SECONDS);
            return '';
        }

        // Find first WOFF2 URL
        if (preg_match('/url\(([^)]+\.woff2[^)]*)\)/i', $css, $m)) {
            $woff2_url = trim($m[1], '"\'');
            \set_transient($cache_key, $woff2_url, 30 * DAY_IN_SECONDS);
            return $woff2_url;
        }

        \set_transient($cache_key, '', 6 * HOUR_IN_SECONDS);
        return '';
    }

    /**
     * Inject custom font-display:swap CSS if configured.
     */
    public static function inject_font_swap_style(): void
    {
        $custom = \get_option('vnspo_options', array());
        if (empty($custom['font_preload_swap_css'])) {
            return;
        }

        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Sanitized via wp_strip_all_tags for inline CSS.
        echo '<style id="vnspo-font-display" type="text/css">' . \wp_strip_all_tags($custom['font_preload_swap_css']) . "</style>\n";
    }

    private function option(string $key, $default = null)
    {
        return isset($this->options[$key]) ? $this->options[$key] : $default;
    }
}
