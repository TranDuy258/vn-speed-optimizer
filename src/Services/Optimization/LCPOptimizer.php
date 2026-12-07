<?php

namespace VNSPO\Services\Optimization;

defined('ABSPATH') || exit;

/**
 * LCPOptimizer — Auto-detect and optimize Largest Contentful Paint element.
 *
 * Pipeline:
 * 1. Static analysis: parse <img>, <video>, background-image from HTML
 * 2. LCP hint injection: preload + preconnect + fetchpriority="high"
 * 3. Font LCP: preload critical fonts + font-display:swap
 * 4. JS-based detection: PerformanceObserver fallback for dynamic content
 *
 * @since 1.2.1
 */
class LCPOptimizer {

    private $options;

    /** @var array|null Cached LCP element data */
    private static $lcp_data = null;

    /** @var array Detected third-party domains for preconnect */
    private static $third_party_hosts = null;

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

        add_action('wp_head', [$this, 'inject_lcp_hints'], 1);
        add_filter('wp_get_attachment_image_attributes', [$this, 'filter_attachment_image'], 10, 3);
        add_filter('the_content', [$this, 'optimize_content_lcp_image'], 999);
        add_action('rest_api_init', [$this, 'register_rest_routes']);
        // The detector must be registered explicitly; otherwise the protected
        // admin endpoint exists but no browser ever submits diagnostics to it.
        add_action('wp_footer', [$this, 'inject_detector_script'], 99);
    }

    /**
     * Check if any LCP optimization is enabled.
     */
    public function is_enabled() {
        return $this->option('lcp_enabled', false)
            || $this->option('lcp_preload_enabled', false)
            || $this->option('lcp_font_enabled', false)
            || $this->option('lcp_preconnect_enabled', false)
            || $this->option('lcp_js_detection', false);
    }

    /**
     * Main LCP hint injector — runs in <head>.
     */
    public function inject_lcp_hints() {
        if (!$this->option('lcp_preload_enabled', false)) {
            return;
        }

        $lcp_url = $this->get_lcp_url();
        if (empty($lcp_url)) {
            return;
        }

        $resource_type = $this->get_resource_type($lcp_url);
        $cdn_url = $this->get_cdn_url($lcp_url);

        // Preconnect to CDN/origin
        $parsed = \wp_parse_url($cdn_url);
        if (isset($parsed['host'])) {
            printf(
                '<link rel="preconnect" href="//%s" crossorigin>' . "\n",
                \esc_attr($parsed['host'])
            );
        }

        // Preload LCP resource
        printf(
            '<link rel="preload" href="%s" as="%s"%s>' . "\n",
            \esc_url($cdn_url),
            \esc_attr($resource_type),
            $resource_type === 'image' ? ' fetchpriority="high"' : ''
        );

        // Inject font preloads
        $this->inject_font_preloads();

        // Inject third-party hints
        $this->inject_third_party_hints();
    }

    /**
     * Remove lazy load and add fetchpriority=high to featured image.
     *
     * @param array $attr
     * @param \WP_Post $attachment
     * @param string|array $size
     * @return array
     */
    public function filter_attachment_image( $attr, $attachment, $size ) {
        if ( ! $this->option('lcp_enabled', false) && ! $this->option('lcp_preload_enabled', false) ) {
            return $attr;
        }

        // Check if this is the featured image on a singular post
        if ( \is_singular() && (int) \get_post_thumbnail_id() === (int) $attachment->ID ) {
            $attr['fetchpriority'] = 'high';
            unset( $attr['loading'] ); // Remove lazy loading for LCP hero image
        }

        return $attr;
    }

    /**
     * Auto-detect and remove lazy-load attribute on content LCP image.
     *
     * @param string $content
     * @return string
     */
    public function optimize_content_lcp_image( $content ) {
        if ( empty( $content ) || ( ! $this->option('lcp_enabled', false) && ! $this->option('lcp_preload_enabled', false) ) ) {
            return $content;
        }

        $lcp_url = $this->get_lcp_url();
        if ( empty( $lcp_url ) ) {
            return $content;
        }

        $escaped_lcp = preg_quote( $lcp_url, '/' );
        return preg_replace_callback(
            '/<img\b([^>]*src=["\']' . $escaped_lcp . '["\'][^>]*)>/i',
            function ( $matches ) {
                $attrs = $matches[1];
                // Remove loading="lazy"
                $attrs = preg_replace( '/\s*loading=["\']lazy["\']/i', '', $attrs );
                // Add fetchpriority="high" if not already present
                if ( stripos( $attrs, 'fetchpriority' ) === false ) {
                    $attrs .= ' fetchpriority="high"';
                }
                return '<img' . $attrs . '>';
            },
            $content,
            1
        );
    }

    /**
     * Inject font preloads — handles critical font LCP scenario.
     */
    public function inject_font_preloads() {
        if (!$this->option('lcp_font_enabled', false)) {
            return;
        }

        $critical_fonts = $this->get_critical_fonts();
        if (empty($critical_fonts)) {
            return;
        }

        foreach ($critical_fonts as $font_url) {
            printf(
                '<link rel="preload" href="%s" as="font" type="font/woff2" crossorigin>' . "\n",
                \esc_url($font_url)
            );
        }
    }

    /**
     * Auto-detect and inject third-party preconnects.
     */
    public function inject_third_party_hints() {
        if (!$this->option('lcp_preconnect_enabled', false)) {
            return;
        }

        $domains = $this->get_third_party_domains();
        if (empty($domains)) {
            return;
        }

        foreach ($domains as $domain => $type) {
            $scheme = 'https';
            printf(
                '<link rel="preconnect" href="%s://%s">' . "\n",
                \esc_attr($scheme),
                \esc_attr($domain)
            );

            if ($type === 'dns-prefetch') {
                printf(
                    '<link rel="dns-prefetch" href="//%s">' . "\n",
                    \esc_attr($domain)
                );
            }
        }
    }

    /**
     * Inject PerformanceObserver detector script for admins.
     */
    public function inject_detector_script() {
        if (!$this->option('lcp_js_detection', false)) {
            return;
        }

        // This detector is an administrator diagnostic, not visitor telemetry.
        if (!\current_user_can('manage_options')) {
            return;
        }

        $nonce = \wp_create_nonce('wp_rest');
        $api_url = \esc_url(\rest_url('vnspo/v1/lcp-detect'));
        ?>
        <script>
        (function () {
            if (window.__vnspoLCPRun) return;
            window.__vnspoLCPRun = true;
            var longTaskStats = { count: 0, max_ms: 0, total_ms: 0, blocking_ms: 0 };
            var vitals = { js_errors: 0 };
            var clsValue = 0;
            var clsWindow = { start: 0, last: 0, value: 0 };
            var observers = { cls: false, inp: false, tbt: false };
            var lastReportAt = 0;

            window.addEventListener('error', function (event) {
                if (event && event.filename) vitals.js_errors = Math.min(1000, vitals.js_errors + 1);
            });
            window.addEventListener('unhandledrejection', function () {
                vitals.js_errors = Math.min(1000, vitals.js_errors + 1);
            });

            function cacheSignals() {
                var categories = [];
                var cookies = document.cookie || '';
                if (/wordpress_logged_in|wp-postpass/i.test(cookies)) categories.push('wordpress_auth');
                if (/woocommerce_items_in_cart|woocommerce_cart_hash|wp_woocommerce_session_|edd_items_in_cart/i.test(cookies)) categories.push('commerce');
                if (/comment_author/i.test(cookies)) categories.push('comment');
                return { query_present: window.location.search.length > 0, cookie_categories: categories };
            }

            // Resource timing measures script fetch/load time, not JavaScript execution time.
            // Keep only WordPress handles and numeric measurements; never send resource URLs.
            function collectScriptLoads() {
                if (!window.performance || !performance.getEntriesByType) return [];
                var handlesByUrl = Object.create(null);
                Array.prototype.forEach.call(document.scripts || [], function (script) {
                    if (!script || !script.src || !script.id || !/-js$/.test(script.id)) return;
                    var handle = script.id.slice(0, -3);
                    if (!/^[a-z0-9_-]{1,64}$/.test(handle)) return;
                    try { handlesByUrl[new URL(script.src, window.location.href).href] = handle; } catch (e) {}
                });
                var byHandle = Object.create(null);
                performance.getEntriesByType('resource').forEach(function (entry) {
                    if (!entry || String(entry.initiatorType || '').toLowerCase() !== 'script') return;
                    var handle = handlesByUrl[entry.name];
                    if (!handle) return;
                    var load = {
                        handle: handle,
                        duration_ms: Math.max(0, Math.min(120000, Number(entry.duration) || 0)),
                        transfer_bytes: Math.max(0, Math.min(50000000, Number(entry.transferSize) || 0))
                    };
                    if (!byHandle[handle] || load.duration_ms > byHandle[handle].duration_ms) byHandle[handle] = load;
                });
                var loads = Object.keys(byHandle).map(function (handle) { return byHandle[handle]; });
                loads.sort(function (a, b) { return b.duration_ms - a.duration_ms; });
                return loads.slice(0, 12);
            }

            if ('PerformanceObserver' in window) {
                try {
                    new PerformanceObserver(function (list) {
                        list.getEntries().forEach(function (entry) {
                            longTaskStats.count = Math.min(1000, longTaskStats.count + 1);
                            longTaskStats.max_ms = Math.max(longTaskStats.max_ms, entry.duration || 0);
                            var duration = entry.duration || 0;
                            longTaskStats.total_ms = Math.min(60000, longTaskStats.total_ms + duration);
                            longTaskStats.blocking_ms = Math.min(60000, longTaskStats.blocking_ms + Math.max(0, duration - 50));
                        });
                    }).observe({ type: 'longtask', buffered: true });
                    observers.tbt = true;
                } catch (e) {}
            }

            if ('PerformanceObserver' in window) {
                try {
                    new PerformanceObserver(function (list) {
                        list.getEntries().forEach(function (entry) {
                            if (entry.hadRecentInput) return;
                            var start = entry.startTime;
                            if (!clsWindow.start || start - clsWindow.last > 1000 || start - clsWindow.start > 5000) {
                                clsWindow = { start: start, last: start, value: entry.value || 0 };
                            } else {
                                clsWindow.last = start;
                                clsWindow.value += entry.value || 0;
                            }
                            clsValue = Math.max(clsValue, clsWindow.value);
                        });
                    }).observe({ type: 'layout-shift', buffered: true });
                    observers.cls = true;
                } catch (e) {}

                try {
                    new PerformanceObserver(function (list) {
                        list.getEntries().forEach(function (entry) {
                            if (entry.interactionId && entry.duration) {
                                vitals.inp_candidate_ms = Math.max(vitals.inp_candidate_ms || 0, entry.duration);
                            }
                        });
                    }).observe({ type: 'event', buffered: true, durationThreshold: 16 });
                    observers.inp = true;
                } catch (e) {}
            }

            function finalizeVitals() {
                if (observers.cls) vitals.cls = clsValue;
                if (!window.__vnspoLastLcp) return;
                longTaskStats.supported = observers.tbt;
                var latest = window.__vnspoLastLcpDiagnostic || {};
                report({
                    url: window.location.origin + window.location.pathname,
                    lcp: window.__vnspoLastLcp || 0,
                    element: latest.element || 'UNKNOWN', size: latest.size || 0,
                    image: latest.image || {},
                    long_tasks: longTaskStats,
                    script_loads: collectScriptLoads(),
                    bypass_signals: cacheSignals(),
                    vitals: vitals
                });
            }
            window.addEventListener('pagehide', finalizeVitals, { once: true });

            function report(data) {
                fetch('<?php /* phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped */ echo $api_url; ?>', {
                    method: 'POST',
                    keepalive: true,
                    headers: {
                        'Content-Type': 'application/json',
                        'X-WP-Nonce': '<?php /* phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped */ echo $nonce; ?>'
                    },
                    body: JSON.stringify(data)
                }).catch(function () {});
            }

            if ('PerformanceObserver' in window) {
                try {
                    var po = new PerformanceObserver(function (list) {
                        var entries = list.getEntries();
                        if (entries.length > 0) {
                            var last = entries[entries.length - 1];
                            var now = Date.now();
                            if (now - lastReportAt < 2000) return;
                            lastReportAt = now;
                            var element = last.element;
                            var tag = element && element.tagName ? element.tagName.toUpperCase() : 'UNKNOWN';
                            var image = {
                                tag: tag,
                                width: element ? (element.naturalWidth || element.clientWidth || 0) : 0,
                                height: element ? (element.naturalHeight || element.clientHeight || 0) : 0,
                                loading: element && element.getAttribute ? (element.getAttribute('loading') || '') : '',
                                decoding: element && element.getAttribute ? (element.getAttribute('decoding') || '') : '',
                                fetchpriority: element && element.getAttribute ? (element.getAttribute('fetchpriority') || '') : ''
                            };
                            window.__vnspoLastLcpDiagnostic = { element: tag, size: last.size, image: image };
                            longTaskStats.supported = observers.tbt;
                            report({
                                url: window.location.origin + window.location.pathname,
                                lcp: last.startTime,
                                element: tag,
                                size: last.size,
                                image: image,
                                long_tasks: longTaskStats,
                                script_loads: collectScriptLoads(),
                                bypass_signals: cacheSignals()
                            });
                            window.__vnspoLastLcp = last.startTime;
                        }
                    });
                    po.observe({ type: 'largest-contentful-paint', buffered: true });
                } catch (e) {}
            }
        })();
        </script>
        <?php
    }

    /**
     * Register REST API routes.
     */
    public function register_rest_routes() {
        \register_rest_route('vnspo/v1', '/lcp-detect', [
            'methods' => 'POST',
            'callback' => [$this, 'handle_lcp_detect'],
            'permission_callback' => function ($request) {
                return \current_user_can('manage_options')
                    && \wp_verify_nonce((string) $request->get_header('X-WP-Nonce'), 'wp_rest');
            }
        ]);

        \register_rest_route('vnspo/v1', '/lcp-data', [
            'methods' => 'GET',
            'callback' => [$this, 'get_lcp_data_api'],
            'permission_callback' => function () {
                return \current_user_can('manage_options');
            }
        ]);

        \register_rest_route('vnspo/v1', '/lcp-rescan', [
            'methods' => 'POST',
            'callback' => [$this, 'handle_lcp_rescan'],
            'permission_callback' => function () {
                return \current_user_can('manage_options');
            }
        ]);
    }

    /**
     * Handle LCP detection report from browser.
     */
    public function handle_lcp_detect($request) {
        if (!is_object($request) || strlen((string) $request->get_body()) > 4096) {
            return new \WP_REST_Response(['success' => false, 'message' => 'Invalid data'], 413);
        }
        $data = $request->get_json_params();
        if (!is_array($data) || empty($data)) {
            return new \WP_REST_Response(['success' => false, 'message' => 'No data'], 400);
        }

        $allowed = ['url', 'lcp', 'element', 'size', 'image', 'long_tasks', 'script_loads', 'bypass_signals', 'vitals'];
        if (array_diff(array_keys($data), $allowed)) {
            return new \WP_REST_Response(['success' => false, 'message' => 'Invalid data'], 400);
        }
        $url = $this->normalizePageUrl(isset($data['url']) && is_string($data['url']) ? $data['url'] : '');
        $lcp = isset($data['lcp']) && is_numeric($data['lcp']) ? (float) $data['lcp'] : -1;
        if (false === $url || $lcp < 0 || $lcp > 120000) {
            return new \WP_REST_Response(['success' => false, 'message' => 'Invalid data'], 400);
        }

        $userId = (int) \get_current_user_id();
        $rateKey = 'vnspo_lcp_rate_' . $userId;
        $rate = (int) \get_transient($rateKey);
        if ($rate >= 30) {
            return new \WP_REST_Response(['success' => false, 'message' => 'Rate limit exceeded'], 429);
        }
        \set_transient($rateKey, $rate + 1, MINUTE_IN_SECONDS);

        $image = $this->sanitizeLcpImage($data['image'] ?? []);
        $longTasks = $this->sanitizeLongTasks($data['long_tasks'] ?? []);
        $scriptLoads = $this->sanitizeScriptLoads($data['script_loads'] ?? []);
        $bypassSignals = $this->sanitizeBypassSignals($data['bypass_signals'] ?? []);
        $vitals = $this->sanitizeVitals($data['vitals'] ?? []);
        $diagnostics = ['image' => $image, 'long_tasks' => $longTasks, 'script_loads' => $scriptLoads, 'bypass_signals' => $bypassSignals];
        $stored = [
            'lcp' => $lcp,
            'timestamp' => time(),
            'element' => in_array(strtoupper((string) ($data['element'] ?? '')), ['IMG', 'VIDEO', 'DIV', 'UNKNOWN'], true) ? strtoupper((string) $data['element']) : 'UNKNOWN',
            'size' => isset($data['size']) && is_numeric($data['size']) ? max(0, min(100000000, (int) $data['size'])) : 0,
            'diagnostics' => $diagnostics,
        ];
        // Store only a hash of origin + pathname. Query, fragment and URL text are discarded.
        \set_transient('vnspo_lcp_url_' . md5($url), $stored, DAY_IN_SECONDS);
        \set_transient('vnspeed_lcp_diagnostics', $diagnostics, DAY_IN_SECONDS);
        $this->appendAdminMetricSample($url, $lcp, $longTasks, $vitals);

        return new \WP_REST_Response(['success' => true], 200);
    }

    private function normalizePageUrl(string $url)
    {
        if ('' === $url || strlen($url) > 4096 || preg_match('/[\x00-\x20\x7f]/', $url)) return false;
        $parts = \wp_parse_url($url);
        $home = \wp_parse_url(\home_url('/'));
        if (!is_array($parts) || !is_array($home) || empty($parts['scheme']) || empty($parts['host'])
            || isset($parts['user']) || isset($parts['pass'])
            || strtolower($parts['scheme']) !== strtolower((string) ($home['scheme'] ?? ''))
            || strtolower($parts['host']) !== strtolower((string) ($home['host'] ?? ''))
            || (int) ($parts['port'] ?? 0) !== (int) ($home['port'] ?? 0)) return false;
        $path = isset($parts['path']) && '' !== $parts['path'] ? $parts['path'] : '/';
        return strtolower($parts['scheme']) . '://' . strtolower($parts['host']) . (isset($parts['port']) ? ':' . (int) $parts['port'] : '') . $path;
    }

    private function sanitizeLcpImage($image): array
    {
        if (!is_array($image)) return [];
        $tag = strtoupper((string) ($image['tag'] ?? 'UNKNOWN'));
        if (!in_array($tag, ['IMG', 'VIDEO', 'DIV', 'UNKNOWN'], true)) $tag = 'UNKNOWN';
        $clean = ['tag' => $tag];
        foreach (['width', 'height'] as $key) {
            $value = $image[$key] ?? 0;
            $clean[$key] = is_numeric($value) ? max(0, min(50000, (int) $value)) : 0;
        }
        foreach (['loading' => ['lazy', 'eager', ''], 'decoding' => ['async', 'sync', 'auto', ''], 'fetchpriority' => ['high', 'low', 'auto', '']] as $key => $allowed) {
            $value = strtolower((string) ($image[$key] ?? ''));
            $clean[$key] = in_array($value, $allowed, true) ? $value : '';
        }
        return $clean;
    }

    private function sanitizeLongTasks($tasks): array
    {
        if (!is_array($tasks)) return ['count' => 0, 'max_ms' => 0, 'total_ms' => 0, 'blocking_ms' => 0, 'supported' => false];
        $number = static function ($value): float { return is_numeric($value) ? max(0, min(60000, (float) $value)) : 0; };
        return [
            'count' => isset($tasks['count']) && is_numeric($tasks['count']) ? max(0, min(1000, (int) $tasks['count'])) : 0,
            'max_ms' => round($number($tasks['max_ms'] ?? 0), 2),
            'total_ms' => round($number($tasks['total_ms'] ?? 0), 2),
            'blocking_ms' => round($number($tasks['blocking_ms'] ?? 0), 2),
            'supported' => ($tasks['supported'] ?? false) === true,
        ];
    }

    private function sanitizeScriptLoads($loads): array
    {
        if (!is_array($loads)) return [];
        $clean = [];
        foreach (array_slice($loads, 0, 12) as $item) {
            if (!is_array($item) || array_diff(array_keys($item), ['handle', 'duration_ms', 'transfer_bytes'])) continue;
            $handle = $item['handle'] ?? '';
            $duration = $item['duration_ms'] ?? null;
            $bytes = $item['transfer_bytes'] ?? null;
            if (!is_string($handle) || !preg_match('/^[a-z0-9_-]{1,64}$/D', $handle)
                || !is_numeric($duration) || !is_finite((float) $duration) || $duration < 0 || $duration > 120000
                || !is_numeric($bytes) || !is_finite((float) $bytes) || $bytes < 0 || $bytes > 50000000) continue;
            $clean[$handle] = [
                'handle' => $handle,
                'duration_ms' => round((float) $duration, 2),
                'transfer_bytes' => (int) $bytes,
            ];
        }
        return array_values($clean);
    }

    private function sanitizeVitals($vitals): array
    {
        if (!is_array($vitals) || array_diff(array_keys($vitals), ['cls', 'inp_candidate_ms', 'js_errors'])) return [];
        $clean = [];
        foreach (['cls' => 10, 'inp_candidate_ms' => 120000, 'js_errors' => 1000] as $name => $max) {
            if (!isset($vitals[$name]) || !is_numeric($vitals[$name])) continue;
            $value = (float) $vitals[$name];
            if (!is_finite($value) || $value < 0 || $value > $max) continue;
            $clean[$name] = 'js_errors' === $name ? (int) $value : round($value, 3);
        }
        return $clean;
    }

    /** Store only admin-authorized numeric diagnostics and a same-site pathname. */
    private function appendAdminMetricSample(string $url, float $lcp, array $longTasks, array $vitals): void
    {
        if ($lcp <= 0 || !$vitals) return;
        $parts = \wp_parse_url($url);
        $path = is_array($parts) && is_string($parts['path'] ?? null) ? $parts['path'] : '/';
        $metrics = ['lcp' => round($lcp, 2)];
        if (isset($vitals['cls'])) $metrics['cls'] = $vitals['cls'];
        if (isset($vitals['inp_candidate_ms'])) $metrics['inp_candidate_ms'] = $vitals['inp_candidate_ms'];
        // This is an observed long-task blocking estimate, not lab TBT (FCP-to-TTI).
        if (($longTasks['supported'] ?? false) === true) $metrics['long_task_blocking_ms'] = $longTasks['blocking_ms'];
        if (isset($vitals['js_errors'])) $metrics['js_errors'] = $vitals['js_errors'];

        $history = \get_option('vnspo_perf_history', []);
        if (!is_array($history)) $history = [];
        $history[] = [
            'timestamp' => time(),
            'route_id' => 'hmac-sha256:' . hash_hmac('sha256', strtolower($path), \wp_salt('auth')),
            'source' => 'admin_lcp_diagnostic',
            'metrics' => $metrics,
        ];
        \update_option('vnspo_perf_history', array_slice($history, -60), false);
    }

    private function sanitizeBypassSignals($signals): array
    {
        if (!is_array($signals) || array_diff(array_keys($signals), ['query_present', 'cookie_categories'])) return ['query_present' => false, 'cookie_categories' => []];
        $categories = is_array($signals['cookie_categories'] ?? null) ? $signals['cookie_categories'] : [];
        $categories = array_values(array_unique(array_filter($categories, static function ($value) {
            return is_string($value) && in_array($value, ['wordpress_auth', 'commerce', 'comment'], true);
        })));
        return ['query_present' => ($signals['query_present'] ?? false) === true, 'cookie_categories' => $categories];
    }

    /**
     * Return current LCP data via API.
     */
    public function get_lcp_data_api($request) {
        $url = $request->get_param('url');
        $normalized = is_string($url) ? $this->normalizePageUrl($url) : false;
        if (false !== $normalized) {
            $data = \get_transient('vnspo_lcp_url_' . md5($normalized));
        } else {
            $data = $this->get_lcp_data();
        }

        return new \WP_REST_Response([
            'success' => true,
            'data' => $data ?: []
        ], 200);
    }

    /**
     * Handle re-scan request — clear cached LCP data.
     */
    public function handle_lcp_rescan($request) {
        $url = $request->get_json_params()['url'] ?? '';
        if (!empty($url)) {
            \delete_transient('vnspo_lcp_url_' . md5($url));
        }
        \delete_transient('vnspo_lcp_global');

        return new \WP_REST_Response([
            'success' => true,
            'message' => 'LCP data cleared. Rescan by visiting the page as admin.'
        ], 200);
    }

    /**
     * Get LCP URL — priority: manual > JS-detected > auto-detected.
     */
    public function get_lcp_url() {
        // 1. Manual override
        $manual = $this->option('lcp_manual_url', '');
        if (!empty($manual)) {
            return $manual;
        }

        // 2. JS-detected
        $js_detected = \get_transient('vnspo_lcp_url_' . md5(\home_url()));
        if (!empty($js_detected['url'])) {
            return $js_detected['url'];
        }

        // 3. Auto-detect
        return $this->auto_detect_lcp_from_html();
    }

    /**
     * Static HTML analysis: find LCP candidate.
     *
     * Heuristic priority:
     * 1. First <img> in hero/header area
     * 2. Largest <img> in first 256KB of content
     * 3. Largest background-image in CSS above fold
     */
    public function auto_detect_lcp_from_html() {
        if (!\is_singular() && !\is_front_page()) {
            return '';
        }

        // Try featured image first
        $featured = \get_the_post_thumbnail_url(\get_the_ID(), 'full');
        if (!empty($featured)) {
            return $featured;
        }

        // Inspect raw post content only. Running `the_content` here from wp_head
        // re-enters optimize_content_lcp_image(), which calls get_lcp_url() again.
        $html = $this->get_page_html();
        if (empty($html)) {
            return '';
        }

        // Try first content image
        return $this->find_first_content_image($html);
    }

    /**
     * Get current page HTML (for static analysis).
     */
    private function get_page_html() {
        if (\is_singular()) {
            global $post;
            if (!is_object($post) || !isset($post->post_content)) {
                return '';
            }

            return (string) $post->post_content;
        }

        if (\is_front_page()) {
            global $post;
            return is_object($post) && isset($post->post_content)
                ? (string) $post->post_content
                : '';
        }

        return '';
    }

    /**
     * Find first non-trivial image in content.
     */
    private function find_first_content_image($html) {
        if (preg_match_all('/<img[^>]+src=["\']([^"\']+)["\'][^>]*>/is', $html, $matches)) {
            foreach ($matches[1] as $src) {
                // Skip small/tracking images
                if (
                    stripos($src, 'avatar') !== false
                    || stripos($src, 'pixel') !== false
                    || stripos($src, 'data:') === 0
                    || stripos($src, 'icon') !== false
                    || stripos($src, 'logo') !== false
                    || stripos($src, 'spinner') !== false
                ) {
                    continue;
                }
                return \esc_url_raw($src);
            }
        }
        return '';
    }

    /**
     * Get cached LCP data from transient.
     */
    public function get_lcp_data() {
        if (self::$lcp_data !== null) {
            return self::$lcp_data;
        }

        self::$lcp_data = \get_transient('vnspo_lcp_global');
        return self::$lcp_data;
    }

    /**
     * Determine resource type for `as` attribute.
     */
    public function get_resource_type($url) {
        if ($this->is_font_url($url)) {
            return 'font';
        }
        if (preg_match('/\.(jpe?g|png|webp|avif|gif|svg|ico)$/i', $url)) {
            return 'image';
        }
        if (preg_match('/\.(mp4|webm|ogv)$/i', $url)) {
            return 'video';
        }
        if (preg_match('/\.(css|less|scss|sass)$/i', $url)) {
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
    public function is_font_url($url) {
        return (bool) preg_match('/\.(woff2?|ttf|otf|eot)$/i', $url);
    }

    /**
     * Rewrite URL through CDN if enabled.
     */
    public function get_cdn_url($url) {
        if (!$this->option('cdn_enabled', false)) {
            return $url;
        }

        $cnames = $this->option('cdn_cnames', '');
        if (empty($cnames)) {
            return $url;
        }

        $cname_list = explode("\n", $cnames);
        $cname = \trim($cname_list[0]);
        if (empty($cname)) {
            return $url;
        }

        $parsed = \wp_parse_url($url);
        $cdn_url = ($parsed['scheme'] ?? 'https') . '://' . $cname . ($parsed['path'] ?? '');

        if (!empty($parsed['query'])) {
            $cdn_url .= '?' . $parsed['query'];
        }

        return $cdn_url;
    }

    /**
     * Get list of critical fonts from settings.
     */
    public function get_critical_fonts() {
        $font_urls = $this->option('lcp_critical_fonts', '');
        if (empty($font_urls)) {
            return [];
        }

        $urls = explode("\n", $font_urls);
        return array_filter(array_map('trim', $urls));
    }

    /**
     * Detect third-party domains used on the page.
     */
    public function get_third_party_domains() {
        if (self::$third_party_hosts !== null) {
            return self::$third_party_hosts;
        }

        $domains = [];

        // Common third-party hosts
        $known_hosts = [
            'fonts.googleapis.com' => 'font',
            'fonts.gstatic.com' => 'font',
            // phpcs:ignore PluginCheck.CodeAnalysis.Offloading.OffloadedContent -- URL pattern used for localizing/preconnect/blocking, not offloading.
            'cdn.jsdelivr.net' => 'script',
            // phpcs:ignore PluginCheck.CodeAnalysis.Offloading.OffloadedContent -- URL pattern used for localizing/preconnect/blocking, not offloading.
            'cdnjs.cloudflare.com' => 'script',
            // phpcs:ignore PluginCheck.CodeAnalysis.Offloading.OffloadedContent -- URL pattern used for localizing/preconnect/blocking, not offloading.
            'unpkg.com' => 'script',
            'www.google-analytics.com' => 'script',
            'analytics.google.com' => 'script',
            'connect.facebook.net' => 'script',
            'platform.twitter.com' => 'script',
            'platform.instagram.com' => 'script',
            'maps.googleapis.com' => 'script',
            'www.youtube.com' => 'iframe',
            'player.vimeo.com' => 'iframe',
        ];

        self::$third_party_hosts = $known_hosts;
        return self::$third_party_hosts;
    }

    /**
     * Get option value with default.
     */
    private function option($key, $default = null) {
        return isset($this->options[$key]) ? $this->options[$key] : $default;
    }
}
