<?php

namespace VNSPO\Services\AI;

defined('ABSPATH') || exit;

/** Local, bounded proposals. Model text and remote prefetch payloads are never stored here. */
class ReviewQueue
{
    private const KEY = 'vnspeed_ai_review_queue';
    private const LOCK = 'vnspeed_ai_review_queue_lock';
    private const TTL = 604800;
    private const LIMIT = 30;
    private const PREVIEW_EXCLUDES_TTL = 3600;
    private const VERIFY_HOOK = 'vnspeed_ai_review_verify';
    private const VERIFY_AFTER = 86400;
    private const MIN_VERIFICATION_SAMPLES = 10;
    private const CATALOG = [
        'page_cache' => 'Review public page caching',
        'browser_cache' => 'Review browser cache headers',
        'gzip' => 'Review server compression',
        'lazyload' => 'Review image lazy loading',
        'image_optimization' => 'Review image delivery',
        'critical_css' => 'Critical CSS',
        'defer_js' => 'Defer JavaScript',
        'database_cleanup' => 'Review database maintenance',
        'cdn' => 'Review static asset delivery',
        'object_cache' => 'Review persistent object caching',
        'prefetch_review' => 'Review predictive prefetch behavior',
        'script_exclusions' => 'Review JavaScript dependency exclusions',
    ];

    public function boot(): void
    {
        \add_action('wp_ajax_vnspeed_ai_review', [$this, 'ajaxReview']);
        \add_action(self::VERIFY_HOOK, [$this, 'verifyAppliedItems']);
        if (function_exists('wp_next_scheduled') && function_exists('wp_schedule_event')
            && !\wp_next_scheduled(self::VERIFY_HOOK)) {
            \wp_schedule_event(time() + 3600, 'hourly', self::VERIFY_HOOK);
        }
        \add_action('wp_ajax_vnspeed_preview_errors', [$this, 'ajaxPreviewErrors']);
        \add_action('wp_enqueue_scripts', [$this, 'enqueuePreviewAssets'], 0);
        \add_action('wp_head', [$this, 'renderPreviewMonitor'], 0);
        \add_action('wp_footer', [$this, 'renderPreviewBanner'], 999);
    }

    /** Overlay one pending, allowlisted recommendation for an authenticated admin preview only. */
    public function previewOptions($options)
    {
        $item = $this->activePreviewItem();
        if (!$item || !is_array($options)) return $options;
        $options[$item['option']] = $item['value'];
        return $options;
    }

    /** Return the pending proposal only when the front-end preview URL is capability- and nonce-bound. */
    public function activePreviewItem(): ?array
    {
        if (\is_admin() || !\current_user_can('manage_options')
            || !isset($_GET['vnspo_preview'], $_GET['vnspo_preview_id'], $_GET['_wpnonce'])
            || !is_string($_GET['vnspo_preview']) || '1' !== \sanitize_key(\wp_unslash($_GET['vnspo_preview']))) return null;

        $id = is_string($_GET['vnspo_preview_id']) ? \sanitize_key(\wp_unslash($_GET['vnspo_preview_id'])) : '';
        $nonce = is_string($_GET['_wpnonce']) ? \sanitize_text_field(\wp_unslash($_GET['_wpnonce'])) : '';
        if (!preg_match('/^[a-f0-9]{64}$/D', $id)
            || !\wp_verify_nonce($nonce, 'vnspeed_ai_preview:' . $id)) return null;

        $item = $this->items()[$id] ?? null;
        return is_array($item) && $item['status'] === 'pending' && $item['actionable'] ? $item : null;
    }

    /** Per-admin temporary exclusions are used only after a signed preview reports a failing script. */
    public function temporaryPreviewExclusions(): array
    {
        if (!\current_user_can('manage_options') || !function_exists('get_current_user_id')) return [];
        $handles = \get_transient('vnspo_preview_excludes_' . (int) \get_current_user_id());
        if (!is_array($handles)) return [];
        return array_values(array_filter($handles, [$this, 'isPreviewExcludableHandle']));
    }

    public function recordTemporaryPreviewExclusions(array $handles): array
    {
        if (!\current_user_can('manage_options') || !function_exists('set_transient') || !function_exists('get_current_user_id')) return [];
        $reported = array_values(array_filter($handles, 'is_string'));
        $combined = array_unique(array_merge($this->temporaryPreviewExclusions(), $reported));
        $safe = array_slice(array_values(array_filter($combined, [$this, 'isPreviewExcludableHandle'])), 0, 10);
        \set_transient('vnspo_preview_excludes_' . (int) \get_current_user_id(), $safe, self::PREVIEW_EXCLUDES_TTL);
        return $safe;
    }

    private function isPreviewExcludableHandle($handle): bool
    {
        return is_string($handle) && preg_match('/^[a-z0-9_-]{1,64}$/D', $handle)
            && !in_array($handle, ['jquery', 'jquery-core', 'jquery-migrate', 'wp-i18n', 'wp-hooks', 'wp-element', 'react', 'react-dom'], true)
            && 0 !== strpos($handle, 'wp-');
    }

    public function ajaxPreviewErrors(): void
    {
        if (!\current_user_can('manage_options')) { \wp_send_json_error(['message' => 'Administrator access required.'], 403); return; }
        $nonce = isset($_POST['nonce']) && is_string($_POST['nonce']) ? \sanitize_text_field(\wp_unslash($_POST['nonce'])) : '';
        if (!\wp_verify_nonce($nonce, 'vnspeed_preview_errors')) { \wp_send_json_error(['message' => 'Invalid preview request.'], 403); return; }
        $raw = isset($_POST['handles']) && is_string($_POST['handles']) ? json_decode(\wp_unslash($_POST['handles']), true) : null;
        if (!is_array($raw)) { \wp_send_json_error(['message' => 'Invalid script list.'], 400); return; }
        \wp_send_json_success(['handles' => $this->recordTemporaryPreviewExclusions(array_slice($raw, 0, 20))]);
    }

    public function renderPreviewBanner(): void
    {
        $item = $this->activePreviewItem();
        if (!$item) return;
        echo '<aside id="vnspeed-safe-preview" role="status" style="position:fixed;z-index:999999;bottom:12px;left:12px;max-width:420px;padding:12px 16px;background:#10233f;color:#fff;border-radius:8px;box-shadow:0 2px 12px #0004">';
        echo '<strong>' . \esc_html(self::CATALOG[$item['option']]) . ' — ' . \esc_html__('temporary preview', 'vn-speed-optimizer') . '</strong><p>' . \esc_html__('Preview only. No settings have been saved.', 'vn-speed-optimizer') . '</p><p id="vnspeed-safe-preview-status">' . \esc_html__('Checking JavaScript errors…', 'vn-speed-optimizer') . '</p><button id="vnspeed-safe-preview-reload" type="button" hidden>' . \esc_html__('Reload preview', 'vn-speed-optimizer') . '</button></aside>';
    }

    public function enqueuePreviewAssets(): void
    {
        if (!$this->activePreviewItem()) return;
        $version    = defined('VNSPO_VERSION') ? VNSPO_VERSION : (defined('VNSPEED_VERSION') ? VNSPEED_VERSION : '1.2.2');
        $plugin_url = defined('VNSPO_PLUGIN_URL') ? VNSPO_PLUGIN_URL : (defined('VNSPEED_PLUGIN_URL') ? VNSPEED_PLUGIN_URL : '');
        \wp_enqueue_script('vnspeed-safe-preview', $plugin_url . 'assets/js/safe-preview.js', [], $version, true);
        \wp_localize_script('vnspeed-safe-preview', 'vnspoSafePreview', [
            'ajaxUrl' => \admin_url('admin-ajax.php'),
            'nonce' => \wp_create_nonce('vnspeed_preview_errors'),
            'clear' => \__('No script errors detected during this preview.', 'vn-speed-optimizer'),
            'errors' => \__('Failing scripts are excluded from this administrator preview only. Reload to check the result.', 'vn-speed-optimizer'),
            'failed' => \__('Could not record preview errors. The site settings were not changed.', 'vn-speed-optimizer'),
        ]);
    }

    /** Capture same-origin script failures before head assets execute; only signed previews print this monitor. */
    public function renderPreviewMonitor(): void
    {
        if (!$this->activePreviewItem()) return;
        echo '<script>window.__vnspeedPreviewErrors=[];window.addEventListener("error",function(e){if(e&&e.filename)window.__vnspeedPreviewErrors.push(e.filename)})</script>';
    }

    public function fromAutopilot($recommendations): void
    {
        if (!is_array($recommendations)) return;
        $items = [];
        $mapping = ['critical_css_enabled' => 'critical_css', 'defer_non_critical' => 'defer_js'];
        foreach (array_slice($recommendations, 0, 12) as $rec) {
            if (!is_array($rec) || !is_string($rec['fix'] ?? null) || !isset($mapping[$rec['fix']]) || !is_bool($rec['value'] ?? null)) continue;
            $items[] = ['option' => $mapping[$rec['fix']], 'value' => $rec['value'], 'actionable' => true];
        }
        $this->enqueue($items, 'autopilot');
    }

    public function fromNeuralCore(array $recommendations): void
    {
        $items = [];
        if (is_array($recommendations['ai_rules'] ?? null)) {
            foreach (array_slice($recommendations['ai_rules'], 0, 12) as $rec) {
                if (!is_array($rec) || !is_string($rec['option'] ?? null) || !isset(self::CATALOG[$rec['option']])) continue;
                $items[] = ['option' => $rec['option'], 'value' => null, 'actionable' => false];
            }
        }
        if (is_array($recommendations['prefetch_rules'] ?? null) && !empty($recommendations['prefetch_rules'])) {
            $items[] = ['option' => 'prefetch_review', 'value' => null, 'actionable' => false];
        }
        $scriptExclusions = $this->sanitizeScriptExclusions($recommendations['script_exclusions'] ?? []);
        if ($scriptExclusions) {
            $items[] = ['option' => 'script_exclusions', 'value' => null, 'actionable' => false, 'details' => $scriptExclusions];
        }
        $this->enqueue($items, 'neural_core');
    }

    private function sanitizeScriptExclusions($exclusions): array
    {
        if (!is_array($exclusions)) return [];
        $clean = [];
        foreach (array_slice($exclusions, 0, 20) as $item) {
            if (!is_array($item) || !is_string($item['handle'] ?? null)
                || !preg_match('/^[a-z0-9_-]{1,64}$/D', $item['handle'])) continue;
            $clean[$item['handle']] = [
                'handle' => $item['handle'],
                'reason' => \sanitize_text_field(substr((string) ($item['reason'] ?? ''), 0, 240)),
            ];
        }
        return array_values($clean);
    }

    private function enqueue(array $proposals, string $source): void
    {
        if (!$proposals || !\add_option(self::LOCK, time(), '', false)) return;
        try {
            $items = $this->items();
            $options = \get_option('vnspo_options', []);
            if (!is_array($options)) return;
            foreach ($proposals as $proposal) {
                $option = $proposal['option'];
                $id = hash('sha256', $source . ':' . $option . ':' . json_encode($proposal['value']));
                if (isset($items[$id])) continue; // Rejected/applied proposals also stay deduplicated for seven days.
                $before = $this->snapshot($options, $option);
                if ($proposal['actionable'] && (null === $before || ($before['exists'] && (bool) $before['value'] === $proposal['value']))) continue;
                $items[$id] = [
                    'id' => $id, 'option' => $option, 'value' => $proposal['value'],
                    'actionable' => $proposal['actionable'], 'source' => $source,
                    'before' => $proposal['actionable'] ? $before : null,
                    'status' => 'pending', 'created_at' => time(), 'expires_at' => time() + self::TTL,
                ];
                if ($option === 'script_exclusions' && isset($proposal['details'])) {
                    $items[$id]['details'] = $this->sanitizeScriptExclusions($proposal['details']);
                }
            }
            \update_option(self::KEY, ['schema_version' => 1, 'items' => array_slice($items, -self::LIMIT, null, true)], false);
        } finally {
            \delete_option(self::LOCK);
        }
    }

    /** Revalidate persisted data before rendering or acting; never trust stored option/value names. */
    public function items(): array
    {
        $queue = \get_option(self::KEY, []);
        if (!is_array($queue) || ($queue['schema_version'] ?? null) !== 1 || !is_array($queue['items'] ?? null)) return [];
        $clean = [];
        foreach (array_slice($queue['items'], -self::LIMIT, null, true) as $id => $item) {
            if (!is_string($id) || !preg_match('/^[a-f0-9]{64}$/D', $id) || !is_array($item)
                || ($item['id'] ?? null) !== $id || !is_string($item['option'] ?? null) || !isset(self::CATALOG[$item['option']])
                || !in_array($item['source'] ?? null, ['autopilot', 'neural_core'], true)
                || !array_key_exists('value', $item) || $id !== hash('sha256', $item['source'] . ':' . $item['option'] . ':' . json_encode($item['value']))
                || !in_array($item['status'] ?? null, ['pending', 'rejected', 'applying', 'applied', 'verified', 'rolling_back', 'rolled_back', 'stale', 'failed'], true)
                || !is_int($item['created_at'] ?? null) || !is_int($item['expires_at'] ?? null)
                || $item['created_at'] > time() || $item['expires_at'] <= time() || $item['expires_at'] > $item['created_at'] + self::TTL) continue;
            $actionable = ($item['actionable'] ?? null) === true && $item['source'] === 'autopilot'
                && in_array($item['option'], ['critical_css', 'defer_js'], true) && is_bool($item['value'] ?? null)
                && $this->validSnapshot($item['before'] ?? null);
            if (($item['actionable'] ?? null) !== $actionable || (!$actionable && ($item['value'] ?? null) !== null)) continue;
            $details = [];
            if ($item['option'] === 'script_exclusions') {
                if ($actionable || $item['source'] !== 'neural_core' || !is_array($item['details'] ?? null)) continue;
                $details = $this->sanitizeScriptExclusions($item['details']);
                if (!$details) continue;
            }
            $clean[$id] = [
                'id' => $id, 'option' => $item['option'], 'value' => $item['value'], 'actionable' => $actionable,
                'source' => $item['source'], 'before' => $actionable ? $item['before'] : null,
                'details' => $details,
                'status' => $item['status'], 'created_at' => $item['created_at'], 'expires_at' => $item['expires_at'],
            ];
            if (isset($item['approved_at']) && is_int($item['approved_at']) && $item['approved_at'] >= $item['created_at']) {
                $clean[$id]['approved_at'] = $item['approved_at'];
            }
            if (isset($item['baseline_metrics'])) {
                $baseline = $this->sanitizeBaselineMetrics($item['baseline_metrics']);
                if (null !== $baseline) $clean[$id]['baseline_metrics'] = $baseline;
            }
            if (isset($item['verified_at']) && is_int($item['verified_at']) && $item['verified_at'] >= ($item['approved_at'] ?? PHP_INT_MAX)) {
                $clean[$id]['verified_at'] = $item['verified_at'];
            }
            if (in_array($item['auto_rollback_reason'] ?? null, ['metric_regression', 'script_error_regression'], true)) {
                $clean[$id]['auto_rollback_reason'] = $item['auto_rollback_reason'];
            }
            if (isset($item['verification_sample_count']) && is_int($item['verification_sample_count'])
                && $item['verification_sample_count'] >= 0 && $item['verification_sample_count'] <= 60) {
                $clean[$id]['verification_sample_count'] = $item['verification_sample_count'];
            }
        }
        return $clean;
    }

    private function snapshot(array $options, string $key): ?array
    {
        $exists = array_key_exists($key, $options);
        $value = $exists ? $options[$key] : null;
        if ($exists && !in_array($value, [false, true, 0, 1, '0', '1'], true)) return null;
        return ['exists' => $exists, 'value' => $value];
    }

    private function validSnapshot($snapshot): bool
    {
        return is_array($snapshot) && count($snapshot) === 2 && is_bool($snapshot['exists'] ?? null)
            && array_key_exists('value', $snapshot)
            && ($snapshot['exists'] ? in_array($snapshot['value'], [false, true, 0, 1, '0', '1'], true) : null === $snapshot['value']);
    }

    public function ajaxReview(): void
    {
        if (!\current_user_can('manage_options')) { \wp_send_json_error(['message' => 'Administrator access required.'], 403); return; }
        $id = isset($_POST['proposal_id']) && is_string($_POST['proposal_id']) ? \sanitize_key(\wp_unslash($_POST['proposal_id'])) : '';
        $decision = isset($_POST['decision']) && is_string($_POST['decision']) ? \sanitize_key(\wp_unslash($_POST['decision'])) : '';
        $nonce = isset($_POST['nonce']) && is_string($_POST['nonce']) ? \sanitize_text_field(\wp_unslash($_POST['nonce'])) : '';
        if (!preg_match('/^[a-f0-9]{64}$/D', $id) || !in_array($decision, ['approve', 'reject', 'rollback'], true)
            || !\wp_verify_nonce($nonce, 'vnspeed_ai_review:' . $id . ':' . $decision)) {
            \wp_send_json_error(['message' => 'Invalid review request.'], 403); return;
        }
        if (!\add_option(self::LOCK, time(), '', false)) { \wp_send_json_error(['message' => 'Another review is being saved. Please retry.'], 409); return; }
        $result = false;
        try { $result = $this->decide($id, $decision); }
        finally { \delete_option(self::LOCK); }
        if ($result) \wp_send_json_success(['message' => 'Review saved. Reload to see current status.']);
        else \wp_send_json_error(['message' => 'This proposal is unavailable, has changed, or could not be saved. Reload before reviewing again.'], 409);
    }

    private function decide(string $id, string $decision): bool
    {
        $items = $this->items();
        if (!isset($items[$id])) return false;
        $item = $items[$id];
        if ($decision === 'reject' && $item['status'] === 'pending') {
            $items[$id]['status'] = 'rejected';
            return $this->save($items);
        }
        if (!$item['actionable'] || ($decision === 'approve' && $item['status'] !== 'pending')
            || ($decision === 'rollback' && !in_array($item['status'], ['applied', 'verified'], true))) return false;
        $options = \get_option('vnspo_options', []);
        if (!is_array($options)) return false;
        $expected = $decision === 'approve' ? $item['before'] : ['exists' => true, 'value' => $item['value']];
        if ($this->snapshot($options, $item['option']) !== $expected) {
            $items[$id]['status'] = 'stale';
            $this->save($items);
            return false;
        }
        $next = $options;
        if ($decision === 'approve') {
            $next[$item['option']] = $item['value'];
            $items[$id]['approved_at'] = time();
            $items[$id]['baseline_metrics'] = $this->captureBaselineMetrics();
        }
        elseif ($item['before']['exists']) $next[$item['option']] = $item['before']['value'];
        else unset($next[$item['option']]);
        // Persist recovery evidence before touching settings; an interrupted operation stays visibly blocked.
        $items[$id]['status'] = $decision === 'approve' ? 'applying' : 'rolling_back';
        if (!$this->save($items)) return false;
        $changed = $this->compareAndSwapOptions($options, $next);
        $items[$id]['status'] = $changed ? ($decision === 'approve' ? 'applied' : 'rolled_back') : 'failed';
        return $this->save($items) && $changed;
    }

    /** Verify only against bounded numeric history; URLs, query strings and visitor identifiers are never persisted. */
    private function captureBaselineMetrics(): array
    {
        $samples = $this->readMetricSamples(null);
        return [
            'captured_at' => time(),
            'sample_count' => count($samples),
            'by_route' => $this->summarizeMetricSamples($samples),
        ];
    }

    private function readMetricSamples(?int $after): array
    {
        $history = \get_option('vnspo_perf_history', []);
        if (!is_array($history)) return [];
        $samples = [];
        foreach (array_slice($history, -60) as $entry) {
            if (!is_array($entry)) continue;
            if (($entry['source'] ?? null) !== 'admin_lcp_diagnostic') continue;
            $rawMetrics = is_array($entry['metrics'] ?? null) ? $entry['metrics'] : $entry;
            $timestamp = $entry['timestamp'] ?? $rawMetrics['timestamp'] ?? $rawMetrics['time'] ?? null;
            if (!is_numeric($timestamp)) continue;
            $timestamp = (int) $timestamp;
            if ($timestamp <= 0 || (null !== $after && $timestamp <= $after)) continue;
            $route = $this->metricRoute($entry['route_id'] ?? null);
            if (null === $route) continue;
            $aliases = [
                'lcp' => ['lcp', 'lcp_ms'], 'cls' => ['cls'], 'inp' => ['inp', 'inp_ms', 'inp_candidate_ms'],
                'tbt' => ['tbt', 'tbt_ms', 'long_task_blocking_ms'], 'js_errors' => ['js_errors', 'js_error_count'],
            ];
            $metrics = [];
            foreach ($aliases as $name => $keys) {
                foreach ($keys as $key) {
                    if (!isset($rawMetrics[$key]) || !is_numeric($rawMetrics[$key])) continue;
                    $value = (float) $rawMetrics[$key];
                    if (!is_finite($value) || $value < 0 || $value > 100000000) continue;
                    $metrics[$name] = $value;
                    break;
                }
            }
            if ($metrics) $samples[] = ['timestamp' => $timestamp, 'route' => $route, 'metrics' => $metrics];
        }
        return $samples;
    }

    private function metricRoute($url): ?string
    {
        return is_string($url) && preg_match('/^hmac-sha256:[a-f0-9]{64}$/D', $url) ? $url : null;
    }

    private function summarizeMetricSamples(array $samples): array
    {
        $summary = [];
        foreach ($samples as $sample) {
            $route = $sample['route'];
            if (!isset($summary[$route])) $summary[$route] = ['sample_count' => 0, 'metrics' => []];
            $summary[$route]['sample_count']++;
            foreach ($sample['metrics'] as $name => $value) {
                if (!isset($summary[$route]['metrics'][$name])) {
                    $summary[$route]['metrics'][$name] = ['count' => 0, 'sum' => 0.0, 'max' => $value];
                }
                $summary[$route]['metrics'][$name]['count']++;
                $summary[$route]['metrics'][$name]['sum'] += $value;
                $summary[$route]['metrics'][$name]['max'] = max($summary[$route]['metrics'][$name]['max'], $value);
            }
        }
        foreach ($summary as &$routeSummary) {
            foreach ($routeSummary['metrics'] as &$metric) {
                $metric['average'] = $metric['sum'] / max(1, $metric['count']);
                unset($metric['sum']);
            }
            unset($metric);
        }
        unset($routeSummary);
        return $summary;
    }

    private function sanitizeBaselineMetrics($value): ?array
    {
        if (!is_array($value) || !is_int($value['captured_at'] ?? null)
            || !is_int($value['sample_count'] ?? null) || $value['sample_count'] < 0 || $value['sample_count'] > 60
            || !is_array($value['by_route'] ?? null) || count($value['by_route']) > 30) return null;
        $routes = [];
        foreach ($value['by_route'] as $path => $route) {
            if (!is_string($path) || null === $this->metricRoute($path) || !is_array($route)
                || !is_int($route['sample_count'] ?? null) || $route['sample_count'] < 1 || $route['sample_count'] > 60
                || !is_array($route['metrics'] ?? null)) continue;
            $metrics = [];
            foreach ($route['metrics'] as $name => $metric) {
                if (!in_array($name, ['lcp', 'cls', 'inp', 'tbt', 'js_errors'], true) || !is_array($metric)
                    || !is_int($metric['count'] ?? null) || $metric['count'] < 1 || $metric['count'] > 60
                    || !is_numeric($metric['average'] ?? null) || !is_numeric($metric['max'] ?? null)) continue;
                $average = (float) $metric['average'];
                $max = (float) $metric['max'];
                if (!is_finite($average) || !is_finite($max) || $average < 0 || $max < 0 || $average > 100000000 || $max > 100000000) continue;
                $metrics[$name] = ['count' => $metric['count'], 'average' => $average, 'max' => $max];
            }
            if ($metrics) $routes[$path] = ['sample_count' => $route['sample_count'], 'metrics' => $metrics];
        }
        return ['captured_at' => $value['captured_at'], 'sample_count' => $value['sample_count'], 'by_route' => $routes];
    }

    /** Hourly verifier: insufficient evidence leaves the setting applied and rollback available. */
    public function verifyAppliedItems(): void
    {
        if (!\add_option(self::LOCK, time(), '', false)) return;
        try {
            $items = $this->items();
            $options = \get_option('vnspo_options', []);
            if (!$items || !is_array($options)) return;
            foreach ($items as $id => $item) {
                if ($item['status'] !== 'applied' || !isset($item['approved_at'], $item['baseline_metrics'])
                    || $item['approved_at'] > time() - self::VERIFY_AFTER) continue;
                $required = $item['option'] === 'critical_css' ? ['lcp', 'cls'] : ['inp', 'tbt', 'js_errors'];
                $baseline = $this->sanitizeBaselineMetrics($item['baseline_metrics']);
                if (null === $baseline) continue;
                $afterSamples = $this->readMetricSamples($item['approved_at']);
                $after = $this->summarizeMetricSamples($afterSamples);
                $assessment = $this->assessRegression($baseline, $after, $required);
                if (!$assessment['sufficient']) continue;

                if (!$assessment['regressed']) {
                    $items[$id]['status'] = 'verified';
                    $items[$id]['verified_at'] = time();
                    $items[$id]['verification_sample_count'] = $assessment['sample_count'];
                    $this->save($items);
                    continue;
                }

                $expected = ['exists' => true, 'value' => $item['value']];
                if ($this->snapshot($options, $item['option']) !== $expected) {
                    $items[$id]['status'] = 'stale';
                    $this->save($items);
                    continue;
                }
                $items[$id]['status'] = 'rolling_back';
                if (!$this->save($items)) continue;
                $next = $options;
                if ($item['before']['exists']) $next[$item['option']] = $item['before']['value'];
                else unset($next[$item['option']]);
                $changed = $this->compareAndSwapOptions($options, $next);
                $items[$id]['status'] = $changed ? 'rolled_back' : 'stale';
                if ($changed) {
                    $items[$id]['auto_rollback_reason'] = $assessment['reason'];
                    $items[$id]['verification_sample_count'] = $assessment['sample_count'];
                    $options = $next;
                }
                $this->save($items);
            }
        } finally {
            \delete_option(self::LOCK);
        }
    }

    private function assessRegression(array $baseline, array $after, array $required): array
    {
        $sufficient = false;
        $regressed = false;
        $reason = 'metric_regression';
        $sampleCount = 0;
        foreach ($baseline['by_route'] as $path => $beforeRoute) {
            $afterRoute = $after[$path] ?? null;
            if ($beforeRoute['sample_count'] < self::MIN_VERIFICATION_SAMPLES || !is_array($afterRoute)
                || $afterRoute['sample_count'] < self::MIN_VERIFICATION_SAMPLES) continue;
            $routeSufficient = true;
            foreach ($required as $name) {
                $beforeMetric = $beforeRoute['metrics'][$name] ?? null;
                $afterMetric = $afterRoute['metrics'][$name] ?? null;
                if (!is_array($beforeMetric) || !is_array($afterMetric)
                    || $beforeMetric['count'] < self::MIN_VERIFICATION_SAMPLES
                    || $afterMetric['count'] < self::MIN_VERIFICATION_SAMPLES) {
                    $routeSufficient = false;
                    break;
                }
            }
            if (!$routeSufficient) continue;
            $sufficient = true;
            $sampleCount += $afterRoute['sample_count'];
            foreach ($required as $name) {
                $beforeMetric = $beforeRoute['metrics'][$name];
                $afterMetric = $afterRoute['metrics'][$name];
                if ($name === 'js_errors') {
                    if ($afterMetric['max'] > $beforeMetric['max']) {
                        $regressed = true;
                        $reason = 'script_error_regression';
                    }
                    continue;
                }
                $threshold = $name === 'cls'
                    ? $beforeMetric['average'] + max(0.05, abs($beforeMetric['average']) * 0.05)
                    : ($beforeMetric['average'] > 0 ? $beforeMetric['average'] * 1.05 : 0);
                if ($afterMetric['average'] > $threshold) $regressed = true;
            }
        }
        return ['sufficient' => $sufficient, 'regressed' => $regressed, 'reason' => $reason, 'sample_count' => $sampleCount];
    }

    private function save(array $items): bool
    {
        $queue = ['schema_version' => 1, 'items' => $items];
        \update_option(self::KEY, $queue, false);
        return \get_option(self::KEY, []) === $queue;
    }

    /** SQL compare-and-swap preserves settings saved concurrently by any other WordPress handler. */
    private function compareAndSwapOptions(array $before, array $after): bool
    {
        if ($before === $after) return true;
        // Honor WordPress option filters, but never apply extra changes that were not previewed.
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Emulating Core WordPress options lifecycle hook
        $filtered = \apply_filters('pre_update_option_vnspo_options', $after, $before, 'vnspo_options');
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Emulating Core WordPress options lifecycle hook
        $filtered = \apply_filters('pre_update_option', $filtered, 'vnspo_options', $before);
        if ($filtered !== $after) return false;
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Atomic compare-and-swap on options table
        $changed = $wpdb->query($wpdb->prepare(
            "UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND BINARY option_value = BINARY %s",
            \maybe_serialize($after), 'vnspo_options', \maybe_serialize($before)
        ));
        if (1 !== $changed) return false;
        \wp_cache_delete('vnspo_options', 'options');
        \wp_cache_delete('alloptions', 'options');
        \wp_cache_delete('notoptions', 'options');
        // Preserve the normal option-updated invalidation hooks after the successful conditional write.
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Emulating Core WordPress options lifecycle hook
        \do_action('update_option_vnspo_options', $before, $after, 'vnspo_options');
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Emulating Core WordPress options lifecycle hook
        \do_action('updated_option', 'vnspo_options', $before, $after);
        return true;
    }

    public function render(): string
    {
        if (!\current_user_can('manage_options')) return '';
        $plugin_url = defined('VNSPO_PLUGIN_URL') ? VNSPO_PLUGIN_URL : (defined('VNSPEED_PLUGIN_URL') ? VNSPEED_PLUGIN_URL : '');
        $version    = defined('VNSPO_VERSION') ? VNSPO_VERSION : (defined('VNSPEED_VERSION') ? VNSPEED_VERSION : '1.2.2');
        \wp_enqueue_script('vnspeed-ai-review', $plugin_url . 'assets/js/ai-review-queue.js', [], $version, true);
        $html = '<section class="vnspeed-ai-review" data-endpoint="' . \esc_url(\admin_url('admin-ajax.php')) . '"><h3>' . \esc_html__('AI proposals awaiting review', 'vn-speed-optimizer') . '</h3>';
        $html .= '<p>' . \esc_html__('Background analysis only creates proposals. Review the current and proposed values before approving. Approved changes are checked after 24 hours only when at least 10 comparable administrator diagnostic samples exist for the required signals; otherwise they remain Applied. Verified means stable in those administrator checks, not a guarantee across visitor traffic. Rollback is available for seven days unless the setting changes again. Informational findings require manual investigation.', 'vn-speed-optimizer') . '</p><p role="status" aria-live="polite" class="vnspeed-review-status"></p>';
        $items = $this->items();
        if (!$items) return $html . '<p>' . \esc_html__('No current proposals.', 'vn-speed-optimizer') . '</p></section>';
        $html .= '<table class="widefat striped"><thead><tr><th>' . \esc_html__('Proposal', 'vn-speed-optimizer') . '</th><th>' . \esc_html__('Preview', 'vn-speed-optimizer') . '</th><th>' . \esc_html__('Status / action', 'vn-speed-optimizer') . '</th></tr></thead><tbody>';
        foreach ($items as $item) {
            $preview = $item['actionable'] ? (($item['before']['exists'] && (bool) $item['before']['value'] ? 'On' : 'Off / unset') . ' → ' . ($item['value'] ? 'On' : 'Off')) : 'Informational only; no settings are applied.';
            $previewHtml = \esc_html($preview);
            if ($item['details']) {
                $previewHtml .= '<ul>';
                foreach ($item['details'] as $detail) {
                    $previewHtml .= '<li><code>' . \esc_html($detail['handle']) . '</code>: ' . \esc_html($detail['reason']) . '</li>';
                }
                $previewHtml .= '</ul>';
            }
            $html .= '<tr><td>' . \esc_html(self::CATALOG[$item['option']]) . '</td><td>' . $previewHtml . '</td><td>' . \esc_html($item['status']) . ' ';
            if ($item['status'] === 'pending' && $item['actionable']) {
                $url = \add_query_arg(['vnspo_preview' => '1', 'vnspo_preview_id' => $item['id']], \home_url('/'));
                $url = \wp_nonce_url($url, 'vnspeed_ai_preview:' . $item['id']);
                $html .= '<a class="button" target="_blank" rel="noopener noreferrer" href="' . \esc_url($url) . '">' . \esc_html__('Preview on site', 'vn-speed-optimizer') . '</a> ';
            }
            $decisions = $item['status'] === 'pending' ? ($item['actionable'] ? ['approve', 'reject'] : ['reject']) : (in_array($item['status'], ['applied', 'verified'], true) ? ['rollback'] : []);
            foreach ($decisions as $decision) {
                $html .= '<button type="button" class="button" data-proposal="' . \esc_attr($item['id']) . '" data-decision="' . \esc_attr($decision) . '" data-nonce="' . \esc_attr(\wp_create_nonce('vnspeed_ai_review:' . $item['id'] . ':' . $decision)) . '">' . \esc_html(ucfirst($decision)) . '</button> ';
            }
            $html .= '</td></tr>';
        }
        return $html . '</tbody></table></section>';
    }
}
