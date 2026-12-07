<?php

declare(strict_types=1);

namespace VNSPO\Services\Optimization;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Tự động phát hiện lỗi JS phía trình duyệt (window.onerror) khi bật Delay JS / RUCSS,
 * tự động khôi phục cấu hình an toàn (Auto-Rollback) và gửi tín hiệu ẩn danh (Opt-in).
 */
class AutoHealService
{
    public function vnspo_register(): void
    {
        add_action('rest_api_init', [$this, 'vnspo_register_rest_route']);
        add_action('wp_footer', [$this, 'vnspo_render_error_guard'], 99);
    }

    public function vnspo_register_rest_route(): void
    {
        register_rest_route('vnspo/v1', '/auto-heal', [
            'methods'             => 'POST',
            'callback'            => [$this, 'vnspo_handle_auto_heal'],
            'permission_callback' => '__return_true',
        ]);
    }

    private function vnspo_is_delay_js_enabled(array $options): bool
    {
        foreach (['interaction_delay_v2', 'enable_interaction_delay', 'delay_js_config'] as $key) {
            if (!empty($options[$key])) {
                return true;
            }
        }
        return false;
    }

    public function vnspo_render_error_guard(): void
    {
        if (is_admin()) {
            return;
        }
        if (apply_filters('vnspo_enhanced_delay_js_active', false)) {
            return;
        }
        $options = get_option('vnspo_options', []);
        if (!is_array($options) || !$this->vnspo_is_delay_js_enabled($options)) {
            return;
        }
        $endpoint = esc_url_raw(rest_url('vnspo/v1/auto-heal'));
        $nonce    = wp_create_nonce('vnspo_auto_heal');
        ?>
        <script id="vnspo-auto-heal-guard">
        (function(){
          var sent = false;
          window.addEventListener('error', function(ev){
            if (sent || !ev || !ev.message) return;
            var msg = String(ev.message);
            if (!/ReferenceError|TypeError|jQuery|wc_|woocommerce/i.test(msg)) return;
            sent = true;
            var payload = JSON.stringify({
              nonce: <?php echo wp_json_encode($nonce); ?>,
              script_handle: String(ev.filename || 'inline').slice(0, 120),
              error_message: msg.slice(0, 180)
            });
            if (navigator.sendBeacon) {
              navigator.sendBeacon(<?php echo wp_json_encode($endpoint); ?>, new Blob([payload], {type: 'application/json'}));
            }
          });
        })();
        </script>
        <?php
    }

    private function vnspo_normalize_script_identifier(string $raw): string
    {
        $raw = trim($raw);
        if ('' === $raw) {
            return '';
        }

        if (false !== strpos($raw, '://') || 0 === strpos($raw, '/')) {
            $parsed = wp_parse_url($raw, PHP_URL_PATH);
            $raw    = is_string($parsed) && '' !== $parsed ? basename($parsed) : '';
        }

        $raw   = explode('?', $raw)[0];
        $raw   = explode('#', $raw)[0];
        $clean = preg_replace('/[^a-zA-Z0-9._-]/', '', $raw);
        $clean = substr((string) $clean, 0, 80);

        if ('' === $clean || in_array(strtolower($clean), ['inline', 'unknown', 'index.php', 'anonymous', 'eval'], true)) {
            return '';
        }

        return $clean;
    }

    public function vnspo_handle_auto_heal(\WP_REST_Request $request): \WP_REST_Response
    {
        $params = $request->get_json_params();
        $nonce  = isset($params['nonce']) ? sanitize_text_field((string) $params['nonce']) : '';
        if (!wp_verify_nonce($nonce, 'vnspo_auto_heal')) {
            return new \WP_REST_Response(['ok' => false, 'code' => 'invalid_nonce'], 403);
        }

        $client_ip = isset($_SERVER['REMOTE_ADDR']) ? sanitize_text_field((string) wp_unslash($_SERVER['REMOTE_ADDR'])) : 'unknown';
        $ip_key    = 'vnspo_ah_ip_' . md5($client_ip);
        $ip_hits   = (int) get_transient($ip_key);
        if ($ip_hits >= 10) {
            return new \WP_REST_Response(['ok' => false, 'code' => 'rate_limited'], 429);
        }
        set_transient($ip_key, $ip_hits + 1, 60);

        $script_handle = isset($params['script_handle']) ? sanitize_text_field((string) $params['script_handle']) : 'unknown';
        $normalized    = $this->vnspo_normalize_script_identifier($script_handle);
        $fail_key      = 'vnspo_ah_fail_' . md5('' !== $normalized ? $normalized : 'global');
        $fail_count    = (int) get_transient($fail_key) + 1;
        set_transient($fail_key, $fail_count, 300);

        if ($fail_count < 2) {
            return new \WP_REST_Response([
                'ok'              => true,
                'fail_count'      => $fail_count,
                'action'          => 'recorded',
                'excluded_script' => null,
                'rolled_back'     => false,
            ], 200);
        }

        $options = get_option('vnspo_options', []);
        $options = is_array($options) ? $options : [];

        $auto_exclusions = get_option('vnspo_auto_heal_exclusions', []);
        $auto_exclusions = is_array($auto_exclusions) ? $auto_exclusions : [];

        if ('' !== $normalized && count($auto_exclusions) < 3 && !in_array($normalized, $auto_exclusions, true)) {
            if (class_exists(\VNSPO\Services\Admin\SafePreviewRollback::class)) {
                \VNSPO\Services\Admin\SafePreviewRollback::saveCheckpoint($options, 'auto_heal_exclude_' . $normalized);
            }

            $auto_exclusions[] = $normalized;
            update_option('vnspo_auto_heal_exclusions', array_slice($auto_exclusions, -20), false);
            delete_transient($fail_key);

            do_action('vnspo_flush_cache');
            if (function_exists('wp_cache_flush')) {
                wp_cache_flush();
            }

            $logs   = get_option('vnspo_auto_heal_log', []);
            $logs   = is_array($logs) ? $logs : [];
            $logs[] = [
                'script_handle' => $normalized,
                'action'        => 'excluded_script',
                'rolled_back'   => false,
                'time'          => gmdate('c'),
            ];
            update_option('vnspo_auto_heal_log', array_slice($logs, -5), false);

            return new \WP_REST_Response([
                'ok'              => true,
                'fail_count'      => $fail_count,
                'action'          => 'excluded_script',
                'excluded_script' => $normalized,
                'rolled_back'     => false,
            ], 200);
        }

        if (class_exists(\VNSPO\Services\Admin\SafePreviewRollback::class)) {
            \VNSPO\Services\Admin\SafePreviewRollback::saveCheckpoint($options, 'auto_heal_delay_js');
        }

        foreach (['interaction_delay_v2', 'enable_interaction_delay', 'delay_js_config'] as $key) {
            $options[$key] = false;
        }
        update_option('vnspo_options', $options, false);
        delete_transient($fail_key);

        do_action('vnspo_flush_cache');
        if (function_exists('wp_cache_flush')) {
            wp_cache_flush();
        }

        $logs   = get_option('vnspo_auto_heal_log', []);
        $logs   = is_array($logs) ? $logs : [];
        $logs[] = [
            'script_handle' => '' !== $normalized ? $normalized : $script_handle,
            'action'        => 'full_rollback',
            'rolled_back'   => true,
            'time'          => gmdate('c'),
        ];
        update_option('vnspo_auto_heal_log', array_slice($logs, -5), false);

        return new \WP_REST_Response([
            'ok'              => true,
            'fail_count'      => $fail_count,
            'action'          => 'full_rollback',
            'excluded_script' => null,
            'rolled_back'     => true,
        ], 200);
    }
}
