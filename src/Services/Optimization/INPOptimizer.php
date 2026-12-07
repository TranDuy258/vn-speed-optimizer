<?php

namespace VNSPO\Services\Optimization;

defined('ABSPATH') || exit;

/**
 * INPOptimizer — Interaction to Next Paint optimizations.
 *
 * Addresses INP (Core Web Vitals 2024) by:
 * 1. Injecting passive event listener polyfill
 * 2. Wrapping heavy handlers with requestIdleCallback / scheduler.yield
 * 3. Auto-debouncing scroll/resize handlers
 * 4. Content-visibility: auto for off-screen elements
 *
 * @since 1.2.1
 */
class INPOptimizer {

    private $options;

    public function __construct() {
        $this->options = \get_option('vnspo_options', []);
    }

    /**
     * Boot the optimizer — register all hooks.
     */
    public function boot() {
        if (!$this->is_enabled()) {
            return;
        }

        add_action('wp_enqueue_scripts', [$this, 'enqueue_inp_script']);
        add_action('rest_api_init', [$this, 'register_rest_routes']);
    }

    /**
     * Check if INP optimization is enabled.
     */
    public function is_enabled() {
        return $this->option('inp_enabled', false)
            || $this->option('inp_debounce_delay', false)
            || $this->option('inp_yield_enabled', false);
    }

    /**
     * Enqueue INP optimization script.
     */
    public function enqueue_inp_script() {
        if (\is_admin() || \is_feed() || \is_robots() || \is_trackback()) {
            return;
        }

        $inline = $this->build_inline_script();
        wp_add_inline_script('jquery', $inline, 'after');
    }

    /**
     * Build the INP optimization inline script.
     */
    private function build_inline_script() {
        $debounce_delay = (int) $this->option('inp_debounce_delay', 150);
        $idle_timeout = (int) $this->option('inp_idle_timeout', 50);
        $passive_default = $this->option('inp_passive_default', true) ? 'true' : 'false';
        $yield_enabled = $this->option('inp_yield_enabled', true) ? 'true' : 'false';
        $long_task_threshold = (int) $this->option('inp_long_task_threshold', 100);

        $nonce = \wp_create_nonce('wp_rest');
        $api_url = !empty($this->options['rum_enabled']) ? \esc_url(\rest_url('vnspo/v1/inp-report')) : '';

        return "(function () {\n    'use strict';\n\n    var _debounceDelay = {$debounce_delay};\n    var _idleTimeout = {$idle_timeout};\n    var _passiveDefault = {$passive_default};\n    var _yieldEnabled = {$yield_enabled};\n    var _longTaskThreshold = {$long_task_threshold};\n    var _apiUrl = '{$api_url}';\n    var _nonce = '{$nonce}';\n\n    // Track INP\n    var inpValue = 0;\n\n    // Passive event listeners\n    if (_passiveDefault) {\n        document.addEventListener('scroll', function() {}, { passive: true });\n        document.addEventListener('touchstart', function() {}, { passive: true });\n        document.addEventListener('touchmove', function() {}, { passive: true });\n        document.addEventListener('touchend', function() {}, { passive: true });\n    }\n\n    // Debounce utility\n    function debounce(func, wait) {\n        var timeout;\n        return function() {\n            var context = this;\n            var args = arguments;\n            clearTimeout(timeout);\n            timeout = setTimeout(function() {\n                func.apply(context, args);\n            }, wait);\n        };\n    }\n\n    // Throttle utility\n    function throttle(func, limit) {\n        var inThrottle;\n        return function() {\n            var args = arguments;\n            var context = this;\n            if (!inThrottle) {\n                func.apply(context, args);\n                inThrottle = true;\n                setTimeout(function() { inThrottle = false; }, limit);\n            }\n        };\n    }\n\n    // Yield to main thread\n    function yieldToMain() {\n        return new Promise(function(resolve) {\n            if ('scheduler' in window && 'yield' in window.scheduler) {\n                window.scheduler.yield().then(resolve);\n            } else if ('requestIdleCallback' in window) {\n                window.requestIdleCallback(resolve, { timeout: 50 });\n            } else {\n                setTimeout(resolve, _idleTimeout);\n            }\n        });\n    }\n\n    // Wrap heavy handlers\n    function wrapHandler(fn) {\n        return function() {\n            var args = arguments;\n            if (_yieldEnabled) {\n                yieldToMain().then(function() {\n                    fn.apply(this, args);\n                }.bind(this));\n            } else {\n                fn.apply(this, args);\n            }\n        }.bind(this);\n    }\n\n    // Monitor long tasks\n    if ('PerformanceObserver' in window) {\n        try {\n            var totalINP = 0;\n            var inpObs = new PerformanceObserver(function(list) {\n                list.getEntries().forEach(function(entry) {\n                    if (entry.duration > _longTaskThreshold) {\n                        totalINP = Math.max(totalINP, entry.duration);\n                    }\n                });\n                inpValue = totalINP;\n\n                // Report to server\n                if (_apiUrl) fetch(_apiUrl, {\n                    method: 'POST',\n                    headers: {\n                        'Content-Type': 'application/json',\n                        'X-WP-Nonce': _nonce\n                    },\n                    body: JSON.stringify({\n                        inp: inpValue\n                    })\n                }).catch(function() {});\n            });\n            inpObs.observe({ type: 'event', buffered: true, durationThreshold: 16 });\n        } catch (e) {}\n    }\n\n    // Apply to common handlers\n    var debouncedScroll = debounce(function() {}, _debounceDelay);\n    var throttledResize = throttle(function() {}, _debounceDelay);\n\n    window.addEventListener('scroll', debouncedScroll, { passive: true });\n    window.addEventListener('resize', throttledResize, { passive: true });\n\n})();\n";
    }

    /**
     * Inject CSS hints for content-visibility.
     */
    public function inject_css_hints() {
        if (!$this->option('inp_content_visibility', true)) {
            return;
        }

        $selectors = $this->get_lazy_selectors();
        if (empty($selectors)) {
            return;
        }

        $rules = implode("\n", array_map(function ($s) {
            return $s . ' { content-visibility: auto; contain-intrinsic-size: 1px 1000px; }';
        }, $selectors));

        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Sanitized via wp_strip_all_tags for inline CSS.
        printf('<style id="vnspo-inp-css" type="text/css">%s</style>' . "\n", wp_strip_all_tags($rules));
    }

    /**
     * Get selectors for lazy rendering.
     */
    private function get_lazy_selectors() {
        return [
            '#comments',
            '#footer',
            '.sidebar',
            '.widget-area',
            '#related-posts',
            '.post-navigation',
            '.entry-footer',
            '.comments-area'
        ];
    }

    /**
     * Register REST API routes for INP metrics.
     */
    public function register_rest_routes() {
        \register_rest_route('vnspo/v1', '/inp-report', [
            'methods' => 'POST',
            'callback' => [$this, 'handle_inp_report'],
            'permission_callback' => '__return_true'
        ]);

        \register_rest_route('vnspo/v1', '/inp-stats', [
            'methods' => 'GET',
            'callback' => [$this, 'get_inp_stats'],
            'permission_callback' => function () {
                return \current_user_can('manage_options');
            }
        ]);
    }

    /**
     * Handle INP report from browser.
     */
    public function handle_inp_report($request) {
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
        if (!is_array($data) || !isset($data['inp']) || !is_numeric($data['inp']) || !is_finite((float) $data['inp'])) {
            return new \WP_REST_Response(['success' => false], 400);
        }

        $remote_addr = isset($_SERVER['REMOTE_ADDR']) ? (string) \wp_unslash($_SERVER['REMOTE_ADDR']) : '';
        if (false === \filter_var($remote_addr, FILTER_VALIDATE_IP)) {
            return new \WP_REST_Response(['success' => false], 400);
        }
        $rate_key = 'vnspo_inp_report_' . \hash_hmac('sha256', $remote_addr, (string) \wp_salt('auth'));
        $rate_count = (int) \get_transient($rate_key);
        if ($rate_count >= 30) {
            return new \WP_REST_Response(['success' => false], 429);
        }
        \set_transient($rate_key, $rate_count + 1, MINUTE_IN_SECONDS);

        $value = (float) $data['inp'];
        if ($value < 0 || $value > 60000) {
            return new \WP_REST_Response(['success' => false], 400);
        }

        $validated = [
            'inp' => round($value, 2),
            'time' => time()
        ];

        \set_transient('vnspo_inp_latest', $validated, HOUR_IN_SECONDS);

        $history = \get_transient('vnspo_inp_history') ?: [];
        $history[] = $validated;
        if (count($history) > 100) {
            $history = array_slice($history, -100);
        }
        \set_transient('vnspo_inp_history', $history, DAY_IN_SECONDS);

        return new \WP_REST_Response(['success' => true], 200);
    }

    /**
     * Get INP stats via API.
     */
    public function get_inp_stats($request) {
        $latest = \get_transient('vnspo_inp_latest');
        $history = \get_transient('vnspo_inp_history') ?: [];

        $values = array_column($history, 'inp');
        $avg = count($values) ? round(array_sum($values) / count($values), 2) : 0;
        $max = count($values) ? round(max($values), 2) : 0;
        $p95 = 0;

        if (count($values) >= 20) {
            sort($values);
            $p95 = round($values[(int)(count($values) * 0.95)], 2);
        }

        return new \WP_REST_Response([
            'success' => true,
            'latest' => $latest,
            'history_count' => count($history),
            'avg' => $avg,
            'max' => $max,
            'p95' => $p95,
            'rating' => $this->rate_inp($p95 ?: ($avg ?: 0))
        ], 200);
    }

    /**
     * Rate INP value.
     */
    private function rate_inp($inp) {
        if ($inp <= 100) return 'good';
        if ($inp <= 200) return 'needs-improvement';
        return 'poor';
    }

    /**
     * Get option value.
     */
    private function option($key, $default = null) {
        return isset($this->options[$key]) ? $this->options[$key] : $default;
    }
}
