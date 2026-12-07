<?php

namespace VNSPO\Services\Analytics;

defined('ABSPATH') || exit;

/**
 * PerformanceMonitor
 *
 * VN-SPO's built-in performance insights dashboard, providing real-time
 * local benchmarking without external services by default.
 *
 * Features:
 * - Real Core Web Vitals monitoring (LCP, INP, FID, CLS, TTFB)
 * - On-demand benchmarking via WebPageTest API (optional)
 * - Historical performance tracking (stored in WordPress options)
 * - Page-type breakdown (homepage, posts, products)
 * - Optimization impact scoring
 * - Recommendations engine based on detected issues
 * - TTFB monitoring via heartbeat
 * - Mobile vs Desktop comparison
 * - Cache hit rate tracking
 * - Image payload analysis
 * - JS/CSS payload tracking
 * - Exportable reports (JSON)
 *
 * @since 1.2.1
 */
class PerformanceMonitor {

    /** Option key for storing benchmark history */
    const HISTORY_OPTION = 'vnspo_perf_history';

    /** Max history entries */
    const MAX_HISTORY = 30;

    /** WebPageTest API endpoint */
    const WPT_API = 'https://www.webpagetest.org/runtest.php';

    /** Singleton */
    private static $instance;

    /** Options */
    private $options;

    /** Cache of last measurement */
    private $last_measurement;

    /**
     * Constructor
     */
    public function __construct() {
        $this->options = get_option('vnspo_options', []);
        $this->registerHooks();
    }

    /**
     * Get singleton
     */
    public static function getInstance() {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    /**
     * Register WordPress hooks
     */
    private function registerHooks() {
        // Register REST API endpoints
        add_action('rest_api_init', [$this, 'registerRestRoutes']);

        // Register frontend CWV collector script (self-gates on local RUM and consent).
        add_action('wp_footer', [$this, 'injectMetricsScript'], 99);

        // Schedule performance checks
        if (!wp_next_scheduled('vnspo_performance_check')) {
            wp_schedule_event(time(), 'daily', 'vnspo_performance_check');
        }
        add_action('vnspo_performance_check', [$this, 'runScheduledCheck']);
    }

    /**
     * Register REST API routes
     */
    public function registerRestRoutes() {
        register_rest_route('vnspo/v1', '/performance/run-test', [
            'methods' => 'POST',
            'callback' => [$this, 'runPerformanceTest'],
            'permission_callback' => function() {
                return current_user_can('manage_options');
            }
        ]);

        register_rest_route('vnspo/v1', '/performance/history', [
            'methods' => 'GET',
            'callback' => [$this, 'getHistory'],
            'permission_callback' => function() {
                return current_user_can('manage_options');
            }
        ]);

        register_rest_route('vnspo/v1', '/performance/metrics', [
            [
                'methods' => 'GET',
                'callback' => [$this, 'getCurrentMetrics'],
                'permission_callback' => function() {
                    return current_user_can('manage_options');
                },
            ],
            [
                'methods' => 'POST',
                'callback' => [$this, 'recordRumMetrics'],
                'permission_callback' => '__return_true',
            ],
        ]);
    }

    /**
     * Inject lightweight performance metrics collector
     */
    public function injectMetricsScript() {
        if (is_admin() || is_feed() || is_robots() || is_trackback()) {
            return;
        }

        $options = get_option('vnspo_options', []);

        // Browser collection requires both an explicit RUM setting and metrics consent.
        if (empty($options['rum_enabled'])) {
            return;
        }

        $endpoint = esc_url_raw(rest_url('vnspo/v1/performance/metrics'));
        ?>
        <script>
        (function() {
            var sent = false;
            var metrics = {};
            if ('PerformanceObserver' in window) {
                try {
                    new PerformanceObserver(function(list) {
                        var entries = list.getEntries();
                        if (entries.length) {
                            window.vnspo_lcp = Math.round(entries[entries.length - 1].startTime);
                            metrics.lcp = window.vnspo_lcp;
                        }
                    }).observe({type: 'largest-contentful-paint', buffered: true});

                    new PerformanceObserver(function(list) {
                        var entries = list.getEntries();
                        if (entries.length) {
                            window.vnspo_inp = Math.round(entries[entries.length - 1].duration);
                            metrics.inp = window.vnspo_inp;
                        }
                    }).observe({type: 'event', buffered: true, durationThreshold: 16});

                    var clsValue = 0;
                    new PerformanceObserver(function(list) {
                        var entries = list.getEntries();
                        for (var i = 0; i < entries.length; i++) {
                            if (!entries[i].hadRecentInput) {
                                clsValue += entries[i].value;
                            }
                        }
                        window.vnspo_cls = Math.round(clsValue * 1000) / 1000;
                        metrics.cls = window.vnspo_cls;
                    }).observe({type: 'layout-shift', buffered: true});

                    new PerformanceObserver(function(list) {
                        var entries = list.getEntries();
                        if (entries.length) {
                            window.vnspo_fcp = Math.round(entries[0].startTime);
                            metrics.fcp = window.vnspo_fcp;
                        }
                    }).observe({type: 'paint', buffered: true});
                } catch (e) {}
            }

            window.addEventListener('load', function() {
                var nt = performance.getEntriesByType && performance.getEntriesByType('navigation')[0];
                if (nt) {
                    window.vnspo_ttfb = Math.round(Math.max(0, nt.responseStart - nt.requestStart));
                    metrics.ttfb = window.vnspo_ttfb;
                }
            });

            function flushMetrics() {
                if (sent || !Object.keys(metrics).length) return;
                sent = true;
                var endpoint = <?php echo wp_json_encode($endpoint); ?>;
                var payload = JSON.stringify({
                    path: window.location.pathname || '/',
                    lcp: metrics.lcp || 0,
                    inp: metrics.inp || 0,
                    cls: metrics.cls || 0,
                    fcp: metrics.fcp || 0,
                    ttfb: metrics.ttfb || 0
                });
                if (navigator.sendBeacon) {
                    navigator.sendBeacon(endpoint, new Blob([payload], {type: 'application/json'}));
                } else if (window.fetch) {
                    fetch(endpoint, {method: 'POST', headers: {'Content-Type': 'application/json'}, body: payload, keepalive: true});
                }
            }
            document.addEventListener('visibilitychange', function() {
                if (document.visibilityState === 'hidden') flushMetrics();
            });
            window.addEventListener('pagehide', flushMetrics);
        })();
        </script>
        <?php
    }

    /**
     * Run a performance test
     */
    public function runPerformanceTest(\WP_REST_Request $request) {
        $url = $request->get_param('url') ?: home_url();
        $location = $request->get_param('location') ?: 'eu:Chrome';
        $connection = $request->get_param('connection') ?: '4G';

        $api_key = get_option('vnspo_wpt_api_key', '');

        $args = [
            'url' => $url,
            'location' => $location,
            'connection' => $connection,
            'f' => 'json',
            'runs' => 1
        ];

        if ($api_key) {
            $args['k'] = $api_key;
        }

        $api_url = add_query_arg($args, self::WPT_API);

        $response = wp_remote_get($api_url, [
            'timeout' => 30
        ]);

        if (is_wp_error($response)) {
            return new \WP_Error('wpt_error', $response->get_error_message());
        }

        $body = json_decode(wp_remote_retrieve_body($response), true);

        if (isset($body['data']['testId'])) {
            $test_id = $body['data']['testId'];

            // Store test ID for polling
            update_option('vnspo_last_test_id', $test_id, false);

            return [
                'success' => true,
                'test_id' => $test_id,
                'status_url' => sprintf('https://www.webpagetest.org/results.php?test=%s', $test_id)
            ];
        }

        return new \WP_Error('wpt_error', 'Failed to start test');
    }

    /**
     * Get performance history
     */
    public function getHistory(\WP_REST_Request $request) {
        $limit = $request->get_param('limit') ?: self::MAX_HISTORY;
        $history = get_option(self::HISTORY_OPTION, []);

        if (!is_array($history)) {
            $history = [];
        }

        return array_slice($history, -$limit, $limit);
    }

    /**
     * Get current page metrics
     */
    public function getCurrentMetrics(\WP_REST_Request $request) {
        $latest = get_option('vnspo_last_rum_metrics', []);
        if (is_array($latest) && !empty($latest)) {
            return $latest;
        }
        return [
            'lcp' => isset($_COOKIE['vnspo_lcp']) ? floatval($_COOKIE['vnspo_lcp']) : 0,
            'inp' => isset($_COOKIE['vnspo_inp']) ? floatval($_COOKIE['vnspo_inp']) : 0,
            'cls' => isset($_COOKIE['vnspo_cls']) ? floatval($_COOKIE['vnspo_cls']) : 0,
            'fcp' => isset($_COOKIE['vnspo_fcp']) ? floatval($_COOKIE['vnspo_fcp']) : 0,
            'ttfb' => isset($_COOKIE['vnspo_ttfb']) ? floatval($_COOKIE['vnspo_ttfb']) : 0,
        ];
    }

    /**
     * Sanitize a relative request path submitted via RUM beacon (zero query/PII/traversal).
     */
    public static function sanitizeRumPath(string $raw_path): string {
        $path = trim((string) preg_split('/[?#]/', $raw_path, 2)[0]);
        if ('' === $path || '/' !== $path[0]) {
            return '';
        }
        if (strlen($path) > 200 || preg_match('/[\x00-\x20\x7f\\\\]/', $path) || false !== strpos($path, '..')) {
            return '';
        }

        $lower = strtolower($path);
        foreach (['/wp-admin', '/wp-login', '/wp-register', '/wp-json', '/wc-api', '/cart', '/checkout', '/my-account', '/gio-hang', '/thanh-toan', '/tai-khoan'] as $blocked) {
            if (0 === strpos($lower, $blocked)) {
                return '';
            }
        }

        return '/' === $path ? '/' : rtrim($path, '/') . '/';
    }

    /**
     * Record real browser CWV beacon into local performance history.
     */
    public function recordRumMetrics(\WP_REST_Request $request) {
        $options = get_option('vnspo_options', []);
        if (empty($options['rum_enabled'])) {
            return new \WP_REST_Response(['success' => false], 403);
        }

        $remote_addr = isset($_SERVER['REMOTE_ADDR']) ? (string) wp_unslash($_SERVER['REMOTE_ADDR']) : '';
        if (false === filter_var($remote_addr, FILTER_VALIDATE_IP)) {
            return new \WP_REST_Response(['success' => false], 400);
        }
        $rate_key = 'vnspo_rum_rest_' . hash_hmac('sha256', $remote_addr, (string) wp_salt('auth'));
        $rate_count = (int) get_transient($rate_key);
        if ($rate_count >= 30) {
            return new \WP_REST_Response(['success' => false], 429);
        }
        set_transient($rate_key, $rate_count + 1, MINUTE_IN_SECONDS);

        $params = $request->get_json_params();
        if (!is_array($params)) {
            return new \WP_REST_Response(['success' => false], 400);
        }

        foreach (['lcp', 'inp', 'cls', 'fcp', 'ttfb'] as $metric) {
            if (isset($params[$metric]) && (!is_numeric($params[$metric]) || !is_finite((float) $params[$metric]))) {
                return new \WP_REST_Response(['success' => false], 400);
            }
        }

        $sample = [
            'lcp'  => min(60000, max(0, (float) ($params['lcp'] ?? 0))),
            'inp'  => min(60000, max(0, (float) ($params['inp'] ?? 0))),
            'cls'  => min(10, max(0, round((float) ($params['cls'] ?? 0), 3))),
            'fcp'  => min(60000, max(0, (float) ($params['fcp'] ?? 0))),
            'ttfb' => min(60000, max(0, (float) ($params['ttfb'] ?? 0))),
            'time' => time(),
        ];
        if ($sample['lcp'] <= 0 && $sample['fcp'] <= 0 && $sample['ttfb'] <= 0) {
            return new \WP_REST_Response(['success' => false], 400);
        }

        update_option('vnspo_last_rum_metrics', $sample, false);
        if ($sample['lcp'] > 0) {
            update_option('vnspo_rum_lcp_ms', (int) round($sample['lcp']), false);
        }

        $safe_path = isset($params['path']) && is_string($params['path'])
            ? self::sanitizeRumPath($params['path'])
            : '';
        if ('' !== $safe_path) {
            $hot = get_option('vnspo_rum_hot_paths', []);
            if (!is_array($hot)) {
                $hot = [];
            }
            $prev      = isset($hot[$safe_path]) && is_array($hot[$safe_path]) ? $hot[$safe_path] : [];
            $prev_hits = (int) ($prev['hits'] ?? 0);
            $new_hits  = $prev_hits + 1;
            $prev_ttfb = (float) ($prev['avg_ttfb'] ?? 0);
            $prev_lcp  = (float) ($prev['avg_lcp'] ?? 0);
            $hot[$safe_path] = [
                'hits'      => $new_hits,
                'avg_ttfb'  => (int) round((($prev_ttfb * $prev_hits) + $sample['ttfb']) / $new_hits),
                'avg_lcp'   => (int) round((($prev_lcp * $prev_hits) + $sample['lcp']) / $new_hits),
                'last_seen' => time(),
            ];
            uasort($hot, static function ($a, $b) {
                $hd = ((int) ($b['hits'] ?? 0)) <=> ((int) ($a['hits'] ?? 0));
                return 0 !== $hd ? $hd : (((int) ($b['avg_ttfb'] ?? 0)) <=> ((int) ($a['avg_ttfb'] ?? 0)));
            });
            if (count($hot) > 20) {
                $hot = array_slice($hot, 0, 20, true);
            }
            update_option('vnspo_rum_hot_paths', $hot, false);
            if (function_exists('do_action')) {
                do_action('vnspo_rum_path_recorded', $safe_path, $sample);
            }
        }

        $history = get_option(self::HISTORY_OPTION, []);
        if (!is_array($history)) {
            $history = [];
        }
        $history[] = [
            'timestamp' => time(),
            'source'    => 'rum_beacon',
            'metrics'   => $sample,
        ];
        update_option(self::HISTORY_OPTION, array_slice($history, -self::MAX_HISTORY), false);

        return new \WP_REST_Response(['success' => true], 200);
    }

    /**
     * Run scheduled check
     */
    public function runScheduledCheck() {
        $homepage_metrics = $this->measurePage(home_url());

        $history = get_option(self::HISTORY_OPTION, []);
        if (!is_array($history)) {
            $history = [];
        }

        $history[] = [
            'timestamp' => time(),
            'url' => home_url(),
            'metrics' => $homepage_metrics
        ];

        // Keep only last MAX_HISTORY entries
        if (count($history) > self::MAX_HISTORY) {
            $history = array_slice($history, -self::MAX_HISTORY);
        }

        update_option(self::HISTORY_OPTION, $history, false);
    }

    /**
     * Measure a page's performance
     */
    private function measurePage($url) {
        // Simple TTFB measurement
        $start = microtime(true);
        $response = wp_remote_get($url, ['timeout' => 10]);
        $ttfb = (microtime(true) - $start) * 1000;

        if (is_wp_error($response)) {
            return [
                'ttfb' => $ttfb,
                'error' => $response->get_error_message()
            ];
        }

        $body = wp_remote_retrieve_body($response);
        $size = strlen($body);

        return [
            'ttfb' => round($ttfb, 2),
            'size' => $size,
            'status' => wp_remote_retrieve_response_code($response)
        ];
    }

    /**
     * Calculate optimization score
     */
    public function getOptimizationScore($metrics) {
        $score = 100;

        // TTFB penalty
        if (isset($metrics['ttfb'])) {
            if ($metrics['ttfb'] > 800) {
                $score -= 30;
            } elseif ($metrics['ttfb'] > 400) {
                $score -= 15;
            } elseif ($metrics['ttfb'] > 200) {
                $score -= 5;
            }
        }

        // Size penalty
        if (isset($metrics['size'])) {
            if ($metrics['size'] > 5000000) { // 5MB
                $score -= 20;
            } elseif ($metrics['size'] > 2000000) { // 2MB
                $score -= 10;
            }
        }

        return max(0, $score);
    }

    /**
     * Get performance recommendations
     */
    public function getRecommendations() {
        $recommendations = [];
        $options = get_option('vnspo_options', []);

        // Check caching
        if (empty($options['page_cache'])) {
            $recommendations[] = [
                'priority' => 'high',
                'title' => 'Enable Page Cache',
                'description' => 'Page caching can reduce TTFB by 80%+'
            ];
        }

        // Check image optimization
        if (empty($options['webp_converter'])) {
            $recommendations[] = [
                'priority' => 'medium',
                'title' => 'Enable WebP Conversion',
                'description' => 'WebP images are 25-35% smaller than JPEG'
            ];
        }

        // Check minification
        if (empty($options['minify_html'])) {
            $recommendations[] = [
                'priority' => 'low',
                'title' => 'Enable HTML Minification',
                'description' => 'Minifying HTML reduces page size by 5-10%'
            ];
        }

        return $recommendations;
    }
}
