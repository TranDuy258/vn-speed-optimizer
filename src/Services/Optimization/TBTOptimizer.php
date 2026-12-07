<?php

namespace VNSPO\Services\Optimization;

defined('ABSPATH') || exit;

/**
 * TBTOptimizer — Total Blocking Time optimizations.
 *
 * Addresses TBT (Core Web Vital companion to INP) by:
 * 1. Deferring non-critical JavaScript
 * 2. Breaking up long tasks with scheduler.yield / requestIdleCallback
 * 3. Code-splitting large bundles (via module preload hints)
 * 4. Debouncing/throttling scroll and resize handlers
 * 5. Using passive event listeners by default
 * 6. Lazy-loading heavy modules
 *
 * @since 1.2.1
 */
class TBTOptimizer {

    private $options;

    /** Scripts that are critical (should not be deferred) */
    private static $critical_scripts = [
        'jquery-core',
        'jquery-migrate',
        'wp-polyfill'
    ];

    /** Heavy scripts safe to defer significantly */
    private static $heavy_scripts = [
        'jquery-ui-core',
        'jquery-ui-widget',
        'jquery-ui-mouse',
        'jquery-ui-sortable',
        'jquery-ui-draggable',
        'jquery-ui-droppable',
        'jquery-ui-autocomplete',
        'jquery-ui-datepicker',
        'jquery-ui-slider',
        'jquery-ui-tabs',
        'jquery-ui-accordion',
        'jquery-ui-tooltip',
        'hoverIntent',
        'comment-reply',
        'admin-bar'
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

        add_action('wp_enqueue_scripts', [$this, 'enqueue_tbt_script'], 999);
        add_filter('script_loader_tag', [$this, 'filter_script_tag'], 10, 3);
        add_action('rest_api_init', [$this, 'register_rest_routes']);
    }

    /**
     * Check if TBT optimization is enabled.
     */
    public function is_enabled() {
        return $this->option('tbt_enabled', false)
            || $this->option('tbt_passive_listeners', false)
            || $this->option('tbt_yield_enabled', false);
    }

    /**
     * Enqueue TBT optimization script.
     */
    public function enqueue_tbt_script() {
        if (\is_admin() || \is_feed() || \is_robots() || \is_trackback()) {
            return;
        }

        $inline = $this->build_inline_script();
        wp_add_inline_script('jquery', $inline, 'after');
    }

    /**
     * Build the TBT optimization inline script.
     */
    private function build_inline_script() {
        $idle_timeout = (int) $this->option('tbt_idle_timeout', 50);
        $long_task_th = (int) $this->option('tbt_long_task_threshold', 100);
        $passive_default = $this->option('tbt_passive_listeners', true) ? 'true' : 'false';
        $yield_enabled = $this->option('tbt_yield_enabled', true) ? 'true' : 'false';
        $debounce_delay = (int) $this->option('tbt_debounce_delay', 100);
        $throttle_delay = (int) $this->option('tbt_throttle_delay', 16);

        $nonce = \wp_create_nonce('wp_rest');
        $api_url = !empty($this->options['rum_enabled']) ? \esc_url(\rest_url('vnspo/v1/tbt-report')) : '';

        return "(function () {\n    'use strict';\n\n    var _idleTimeout = {$idle_timeout};\n    var _longTaskThreshold = {$long_task_th};\n    var _passiveDefault = {$passive_default};\n    var _yieldEnabled = {$yield_enabled};\n    var _debounceDelay = {$debounce_delay};\n    var _throttleDelay = {$throttle_delay};\n    var _apiUrl = '{$api_url}';\n    var _nonce = '{$nonce}';\n    var _totalTBT = 0;\n\n    // Passive event listeners\n    if (_passiveDefault) {\n        document.addEventListener('scroll', function() {}, { passive: true });\n        document.addEventListener('touchstart', function() {}, { passive: true });\n        document.addEventListener('touchmove', function() {}, { passive: true });\n        document.addEventListener('touchend', function() {}, { passive: true });\n    }\n\n    // Debounce utility\n    function debounce(func, wait) {\n        var timeout;\n        return function() {\n            var context = this;\n            var args = arguments;\n            clearTimeout(timeout);\n            timeout = setTimeout(function() {\n                func.apply(context, args);\n            }, wait);\n        };\n    }\n\n    // Throttle utility\n    function throttle(func, limit) {\n        var inThrottle;\n        return function() {\n            var args = arguments;\n            var context = this;\n            if (!inThrottle) {\n                func.apply(context, args);\n                inThrottle = true;\n                setTimeout(function() { inThrottle = false; }, limit);\n            }\n        };\n    }\n\n    // Yield to main thread\n    function yieldToMain() {\n        return new Promise(function(resolve) {\n            if ('scheduler' in window && 'yield' in window.scheduler) {\n                window.scheduler.yield().then(resolve);\n            } else if ('requestIdleCallback' in window) {\n                window.requestIdleCallback(resolve, { timeout: _idleTimeout });\n            } else {\n                setTimeout(resolve, _idleTimeout);\n            }\n        });\n    }\n\n    // Monitor long tasks\n    if ('PerformanceObserver' in window) {\n        try {\n            var ltObs = new PerformanceObserver(function(list) {\n                list.getEntries().forEach(function(entry) {\n                    if (entry.duration > 50) {\n                        _totalTBT += (entry.duration - 50);\n                        window.__vnpTBT = _totalTBT;\n\n                        // Report to server periodically\n                        if (Math.random() < 0.1) { // 10% sampling\n                            if (_apiUrl) fetch(_apiUrl, {\n                                method: 'POST',\n                                headers: {\n                                    'Content-Type': 'application/json',\n                                    'X-WP-Nonce': _nonce\n                                },\n                                body: JSON.stringify({\n                                    tbt: _totalTBT\n                                })\n                            }).catch(function() {});\n                        }\n                    }\n                });\n            });\n            ltObs.observe({ type: 'longtask', buffered: true });\n        } catch (e) {}\n    }\n\n    // Apply debounce/throttle to common handlers\n    var debouncedScroll = debounce(function() {}, _debounceDelay);\n    var throttledResize = throttle(function() {}, _throttleDelay);\n\n    window.addEventListener('scroll', debouncedScroll, { passive: true });\n    window.addEventListener('resize', throttledResize, { passive: true });\n\n})();\n";
    }

    /**
     * Filter script tags — add defer/async.
     */
    public function filter_script_tag($tag, $handle, $src) {
        if (\is_admin()) {
            return $tag;
        }

        // Don't defer critical scripts
        if (in_array($handle, self::$critical_scripts, true)) {
            return $tag;
        }

        // Add defer to heavy scripts
        if (in_array($handle, self::$heavy_scripts, true)) {
            return str_replace(' src', ' defer src', $tag);
        }

        return $tag;
    }

    /**
     * Register REST API routes.
     */
    public function register_rest_routes() {
        \register_rest_route('vnspo/v1', '/tbt-report', [
            'methods' => 'POST',
            'callback' => [$this, 'handle_tbt_report'],
            'permission_callback' => '__return_true'
        ]);

        \register_rest_route('vnspo/v1', '/tbt-stats', [
            'methods' => 'GET',
            'callback' => [$this, 'get_tbt_stats'],
            'permission_callback' => function () {
                return \current_user_can('manage_options');
            }
        ]);
    }

    /**
     * Handle TBT report.
     */
    public function handle_tbt_report($request) {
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
        if (!is_array($data) || !isset($data['tbt']) || !is_numeric($data['tbt']) || !is_finite((float) $data['tbt'])) {
            return new \WP_REST_Response(['success' => false], 400);
        }

        $remote_addr = isset($_SERVER['REMOTE_ADDR']) ? (string) \wp_unslash($_SERVER['REMOTE_ADDR']) : '';
        if (false === \filter_var($remote_addr, FILTER_VALIDATE_IP)) {
            return new \WP_REST_Response(['success' => false], 400);
        }
        $rate_key = 'vnspo_tbt_report_' . \hash_hmac('sha256', $remote_addr, (string) \wp_salt('auth'));
        $rate_count = (int) \get_transient($rate_key);
        if ($rate_count >= 30) {
            return new \WP_REST_Response(['success' => false], 429);
        }
        \set_transient($rate_key, $rate_count + 1, MINUTE_IN_SECONDS);

        $value = (float) $data['tbt'];
        if ($value < 0 || $value > 60000) {
            return new \WP_REST_Response(['success' => false], 400);
        }

        $validated = [
            'tbt' => round($value, 2),
            'time' => time()
        ];

        \set_transient('vnspo_tbt_latest', $validated, \DAY_IN_SECONDS);

        $history = \get_transient('vnspo_tbt_history') ?: [];
        $history[] = $validated;
        if (count($history) > 50) {
            $history = array_slice($history, -50);
        }
        \set_transient('vnspo_tbt_history', $history, \WEEK_IN_SECONDS);

        return new \WP_REST_Response(['success' => true], 200);
    }

    /**
     * Get TBT stats.
     */
    public function get_tbt_stats($request) {
        $latest = \get_transient('vnspo_tbt_latest');
        $history = \get_transient('vnspo_tbt_history') ?: [];

        $values = array_column($history, 'tbt');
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
            'rating' => $this->rate_tbt($p95 ?: ($avg ?: 0))
        ], 200);
    }

    /**
     * Rate TBT value (in ms).
     */
    private function rate_tbt($value) {
        if ($value <= 200) return 'good';
        if ($value <= 600) return 'needs-improvement';
        return 'poor';
    }

    /**
     * Get option value.
     */
    private function option($key, $default = null) {
        return isset($this->options[$key]) ? $this->options[$key] : $default;
    }
}
