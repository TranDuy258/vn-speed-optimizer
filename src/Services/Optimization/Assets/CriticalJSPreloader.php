<?php

namespace VNSPO\Services\Optimization\Assets;

defined('ABSPATH') || exit;

/**
 * CriticalJSPreloader — Preload critical JavaScript at high priority.
 *
 * Identifies critical JS (analytics, chat, A/B testing) and:
 * 1. Preloads them at high priority
 * 2. Adds crossorigin attribute
 * 3. Sets fetchpriority="high" for above-fold scripts
 * 4. Supports module script detection
 *
 * @since 1.2.1
 */
class CriticalJSPreloader {

    private $options;

    /** Known critical script patterns */
    private static $critical_patterns = [
        'analytics' => ['google-analytics', 'gtag', 'ga-', 'analytics.js', 'gtm.js', 'googletagmanager'],
        'chat' => ['intercom', 'zendesk', 'drift', 'crisp', 'tidio', 'messenger', 'livechat', 'drift'],
        'ab_test' => ['optimizely', 'visual_website_optimizer', 'vwo', 'crazy-egg', 'hotjar'],
        'consent' => ['cookiebot', 'cookie-law', 'consent', 'gdpr', 'onetrust', 'trustarc'],
        'payment' => ['stripe', 'paypal', 'braintree', 'razorpay'],
        'social' => ['facebook', 'twitter', 'linkedin', 'addthis', 'sharethis']
    ];

    public function __construct() {
        $this->options = \get_option('vnspo_options', []);
    }

    /**
     * Boot the preloader.
     */
    public function boot() {
        if (!$this->is_enabled()) {
            return;
        }

        \add_action('wp_head', [$this, 'inject_critical_preloads'], 1);
        \add_filter('script_loader_tag', [$this, 'enhance_critical_scripts'], 10, 3);
    }

    /**
     * Check if enabled.
     */
    public function is_enabled() {
        return $this->option('critical_js_preload_enabled', false);
    }

    /**
     * Inject preload hints for critical JS files.
     */
    public function inject_critical_preloads() {
        global $wp_scripts;
        if (!$wp_scripts) {
            return;
        }

        $critical_urls = $this->get_critical_urls();
        $injected = [];

        foreach ($critical_urls as $url) {
            if (isset($injected[$url])) {
                continue;
            }

            $is_module = (bool) preg_match('/\.mjs$/', $url);
            $type = $is_module ? 'module' : 'script';

            printf(
                '<link rel="preload" href="%s" as="%s" crossorigin fetchpriority="high">' . "\n",
                \esc_url($url),
                \esc_attr($type)
            );

            $injected[$url] = true;
        }
    }

    /**
     * Enhance critical script tags with optimal attributes.
     */
    public function enhance_critical_scripts($tag, $handle, $src) {
        if (\is_admin()) {
            return $tag;
        }

        $is_critical = $this->is_critical_script($handle, $src);
        if (!$is_critical) {
            return $tag;
        }

        // Add fetchpriority="high" for critical scripts
        if (stripos($tag, 'fetchpriority') === false) {
            $tag = str_replace(' src=', ' fetchpriority="high" src=', $tag);
        }

        // Add crossorigin if missing
        if (stripos($tag, 'crossorigin') === false && $this->needs_crossorigin($src)) {
            $tag = str_replace(' src=', ' crossorigin src=', $tag);
        }

        return $tag;
    }

    /**
     * Get URLs of critical scripts.
     */
    private function get_critical_urls() {
        global $wp_scripts;
        $urls = [];

        if (!$wp_scripts) {
            return $urls;
        }

        // Check registered scripts
        foreach ($wp_scripts->registered as $handle => $script) {
            if ($this->is_critical_script($handle, $script->src)) {
                $src = $this->get_full_url($script->src);
                if ($src) {
                    $urls[] = $src;
                }
            }
        }

        // Check queued scripts
        foreach ($wp_scripts->queue as $handle) {
            if (isset($wp_scripts->registered[$handle])) {
                $script = $wp_scripts->registered[$handle];
                if ($this->is_critical_script($handle, $script->src)) {
                    $src = $this->get_full_url($script->src);
                    if ($src && !in_array($src, $urls, true)) {
                        $urls[] = $src;
                    }
                }
            }
        }

        return $urls;
    }

    /**
     * Check if script is critical.
     */
    private function is_critical_script($handle, $src) {
        $handle = strtolower($handle);
        $src = strtolower($src);

        foreach (self::$critical_patterns as $patterns) {
            foreach ($patterns as $pattern) {
                if (strpos($handle, $pattern) !== false || strpos($src, $pattern) !== false) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * Check if script needs crossorigin.
     */
    private function needs_crossorigin($src) {
        $crossorigin_hosts = [
            'google-analytics.com',
            'googletagmanager.com',
            'facebook.net',
            'facebook.com',
            'stripe.com',
            'paypal.com',
            'analytics.twitter.com'
        ];

        foreach ($crossorigin_hosts as $host) {
            if (strpos($src, $host) !== false) {
                return true;
            }
        }

        return false;
    }

    /**
     * Get full URL from src.
     */
    private function get_full_url($src) {
        if (empty($src)) {
            return null;
        }

        // Already absolute URL
        if (strpos($src, 'http') === 0) {
            return $src;
        }

        // Protocol-relative
        if (strpos($src, '//') === 0) {
            return 'https:' . $src;
        }

        // Relative URL
        return home_url($src);
    }

    /**
     * Get option value.
     */
    private function option($key, $default = null) {
        return isset($this->options[$key]) ? $this->options[$key] : $default;
    }
}
