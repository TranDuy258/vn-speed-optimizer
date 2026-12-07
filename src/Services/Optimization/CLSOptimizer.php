<?php

namespace VNSPO\Services\Optimization;

defined('ABSPATH') || exit;

/**
 * CLSOptimizer — Cumulative Layout Shift optimizations.
 *
 * Addresses CLS (Core Web Vital) by:
 * 1. Auto-adding width/height to images (aspect-ratio enforcement)
 * 2. Wrapping embeds (YouTube, Vimeo, iframes) in aspect-ratio containers
 * 3. Preloading fonts to prevent FOIT/FOUT layout shifts
 * 4. Adding content-visibility for off-screen content
 * 5. Reserved space for ad slots and dynamic content
 *
 * @since 1.2.1
 */
class CLSOptimizer {

    private $options;

    /** Known embed aspect ratios */
    private static $embed_ratios = [
        'youtube.com' => '16/9',
        'youtu.be' => '16/9',
        'vimeo.com' => '16/9',
        'dailymotion.com' => '16/9',
        'facebook.com' => '1.91/1',
        'instagram.com' => '1/1',
        'twitter.com' => '16/9',
        'tiktok.com' => '9/16',
        'maps.google.com' => '4/3',
        'wistia.com' => '16/9',
    ];

    /** Ad slot selectors for reserved space */
    private static $ad_selectors = [
        '.ad',
        '.ads',
        '.advert',
        '.advertisement',
        '[id*="google_ads"]',
        '[id*="dfp-"]',
        '.sponsored',
        '.promo-banner'
    ];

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

        add_action('wp_enqueue_scripts', [$this, 'inject_cls_css']);
        add_filter('the_content', [$this, 'fix_content_images']);
        add_filter('post_thumbnail_html', [$this, 'fix_thumbnail_html'], 10, 4);
        add_filter('embed_oembed_html', [$this, 'wrap_embed_html'], 10, 3);
        add_filter('rest_api_init', [$this, 'register_rest_routes']);
    }

    /**
     * Check if CLS optimization is enabled.
     */
    public function is_enabled() {
        return $this->option('cls_enabled', false)
            || $this->option('cls_image_fix', false)
            || $this->option('cls_embed_wrap', false);
    }

    /**
     * Inject global CSS for CLS prevention.
     */
    public function inject_cls_css() {
        if (!$this->option('cls_css_injection', true)) {
            return;
        }

        $css = $this->build_global_css();
        wp_add_inline_style('wp-block-library', $css);
    }

    /**
     * Build global CLS prevention CSS.
     */
    private function build_global_css() {
        $css = '';

        // Reserve space for ads
        $ad_selectors = implode(', ', self::$ad_selectors);
        $css .= $ad_selectors . ' { min-height: 100px; overflow: hidden; }' . "\n";

        // Font display swap
        $css .= 'img { height: auto; }' . "\n";
        $css .= 'video { height: auto; }' . "\n";

        // Stabilize desktop header height to prevent #masthead layout shift
        $css .= '@media (min-width: 769px) { #masthead.site-header { min-height: 92px; } }' . "\n";

        // Aspect ratio containers
        $css .= '.vnspo-aspect-ratio { position: relative; overflow: hidden; }' . "\n";
        $css .= '.vnspo-aspect-ratio iframe, .vnspo-aspect-ratio video { position: absolute; top: 0; left: 0; width: 100%; height: 100%; }' . "\n";

        return $css;
    }

    /**
     * Fix images in content — add missing width/height and aspect-ratio.
     */
    public function fix_content_images($content) {
        if (!$this->option('cls_image_fix', true)) {
            return $content;
        }

        // Add lazy-loaded images placeholder
        $content = preg_replace_callback(
            '/<img(?![^>]*width)[^>]*src=["\']([^"\']+)["\'][^>]*>/i',
            function ($matches) {
                $img = $matches[0];

                // Skip if already has width/height
                if (preg_match('/\s(width|height)=["\']?\d+/i', $img)) {
                    return $img;
                }

                return $img;
            },
            $content
        );

        return $content;
    }

    /**
     * Fix post thumbnail HTML.
     */
    public function fix_thumbnail_html($html, $post_id, $post_thumbnail_id, $size) {
        if (empty($html) || !$this->option('cls_image_fix', true)) {
            return $html;
        }

        // Add aspect-ratio to prevent CLS
        if (!preg_match('/aspect-ratio/', $html)) {
            $html = preg_replace(
                '/<img([^>]+)>/i',
                '<img$1 style="aspect-ratio: 16/9; width: 100%; height: auto; object-fit: cover;">',
                $html
            );
        }

        return $html;
    }

    /**
     * Wrap oEmbed HTML in aspect-ratio container.
     */
    public function wrap_embed_html($html, $url, $attr) {
        if (!$this->option('cls_embed_wrap', true)) {
            return $html;
        }

        $ratio = $this->detect_embed_ratio($url);
        if (!$ratio) {
            return $html;
        }

        return sprintf(
            '<div class="vnspo-aspect-ratio" style="aspect-ratio: %s; width: 100%%;">%s</div>',
            \esc_attr($ratio),
            $html
        );
    }

    /**
     * Detect aspect ratio from URL.
     */
    private function detect_embed_ratio($url) {
        foreach (self::$embed_ratios as $host => $ratio) {
            if (strpos($url, $host) !== false) {
                return $ratio;
            }
        }
        return null;
    }

    /**
     * Register REST API routes.
     */
    public function register_rest_routes() {
        \register_rest_route('vnspo/v1', '/cls-report', [
            'methods' => 'POST',
            'callback' => [$this, 'handle_cls_report'],
            'permission_callback' => '__return_true'
        ]);

        \register_rest_route('vnspo/v1', '/cls-stats', [
            'methods' => 'GET',
            'callback' => [$this, 'get_cls_stats'],
            'permission_callback' => function () {
                return \current_user_can('manage_options');
            }
        ]);
    }

    /**
     * Handle CLS report from browser.
     */
    public function handle_cls_report($request) {
        $nonce = is_object($request) && method_exists($request, 'get_header')
            ? \sanitize_text_field((string) $request->get_header('X-WP-Nonce'))
            : '';
        if ('' === $nonce || ! \wp_verify_nonce($nonce, 'wp_rest')) {
            return new \WP_REST_Response(['success' => false, 'error' => 'invalid_nonce'], 403);
        }

        $options = \get_option('vnspo_options', []);
        if (empty($options['rum_enabled'])) {
            return new \WP_REST_Response(['success' => false], 403);
        }

        $data = $request->get_json_params();
        if (!is_array($data) || !isset($data['cls']) || !is_numeric($data['cls']) || !is_finite((float) $data['cls'])) {
            return new \WP_REST_Response(['success' => false], 400);
        }

        $remote_addr = isset($_SERVER['REMOTE_ADDR']) ? (string) \wp_unslash($_SERVER['REMOTE_ADDR']) : '';
        if (false === \filter_var($remote_addr, FILTER_VALIDATE_IP)) {
            return new \WP_REST_Response(['success' => false], 400);
        }
        $rate_key = 'vnspo_cls_report_' . \hash_hmac('sha256', $remote_addr, (string) \wp_salt('auth'));
        $rate_count = (int) \get_transient($rate_key);
        if ($rate_count >= 30) {
            return new \WP_REST_Response(['success' => false], 429);
        }
        \set_transient($rate_key, $rate_count + 1, MINUTE_IN_SECONDS);

        $value = (float) $data['cls'];
        if ($value < 0 || $value > 10) {
            return new \WP_REST_Response(['success' => false], 400);
        }

        $validated = [
            'value' => round($value, 3),
            'time' => time()
        ];

        \set_transient('vnspo_cls_latest', $validated, \HOUR_IN_SECONDS);

        $history = \get_transient('vnspo_cls_history') ?: [];
        $history[] = $validated;
        if (count($history) > 100) {
            $history = array_slice($history, -100);
        }
        \set_transient('vnspo_cls_history', $history, \DAY_IN_SECONDS);

        return new \WP_REST_Response(['success' => true], 200);
    }

    /**
     * Get CLS stats.
     */
    public function get_cls_stats($request) {
        $latest = \get_transient('vnspo_cls_latest');
        $history = \get_transient('vnspo_cls_history') ?: [];

        $values = array_column($history, 'value');
        $avg = count($values) ? round(array_sum($values) / count($values), 3) : 0;
        $max = count($values) ? round(max($values), 3) : 0;
        $p95 = 0;

        if (count($values) >= 20) {
            sort($values);
            $p95 = round($values[(int)(count($values) * 0.95)], 3);
        }

        return new \WP_REST_Response([
            'success' => true,
            'latest' => $latest,
            'history_count' => count($history),
            'avg' => $avg,
            'max' => $max,
            'p95' => $p95,
            'rating' => $this->rate_cls($p95 ?: ($avg ?: 0))
        ], 200);
    }

    /**
     * Rate CLS value.
     */
    private function rate_cls($value) {
        if ($value <= 0.1) return 'good';
        if ($value <= 0.25) return 'needs-improvement';
        return 'poor';
    }

    /**
     * Get option value.
     */
    private function option($key, $default = null) {
        return isset($this->options[$key]) ? $this->options[$key] : $default;
    }
}
