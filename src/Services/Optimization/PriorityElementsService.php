<?php

declare(strict_types=1);

namespace VNSPO\Services\Optimization;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Local RUM Auto-Priority Elements Engine.
 * Learns per-template hero LCP & Above-the-Fold images locally (no external Cloud)
 * and injects head preload, fetchpriority="high", and loading="eager" automatically.
 */
class PriorityElementsService
{
    public const OPTION_KEY  = 'vnspo_priority_elements';
    public const MAX_BUCKETS = 50;
    public const FRESH_TTL   = 604800;

    public function vnspo_register(): void
    {
        add_action('rest_api_init', [$this, 'vnspo_register_rest_route']);
        add_action('wp_head', [$this, 'vnspo_inject_lcp_preload'], 2);
        add_filter('wp_get_attachment_image_attributes', [$this, 'vnspo_prioritize_attachment_img'], 99, 3);
        add_filter('the_content', [$this, 'vnspo_prioritize_content_images'], 99);
        add_action('wp_footer', [$this, 'vnspo_render_collector_script'], 98);
    }

    public function vnspo_register_rest_route(): void
    {
        register_rest_route('vnspo/v1', '/priority-elements', [
            'methods'             => 'POST',
            'callback'            => [$this, 'vnspo_handle_beacon'],
            'permission_callback' => '__return_true',
        ]);
    }

    public function vnspo_is_active(): bool
    {
        if (is_admin() || is_feed() || (function_exists('wp_doing_ajax') && wp_doing_ajax())) {
            return false;
        }
        $options = get_option('vnspo_options', []);
        if (!is_array($options)) {
            return false;
        }
        foreach (['page_cache', 'lcp_optimizer', 'lazy_load', 'interaction_delay_v2'] as $key) {
            if (!empty($options[$key])) {
                return true;
            }
        }
        return false;
    }

    public function vnspo_get_current_template_key(): string
    {
        if (is_front_page() || is_home()) {
            return 'home';
        }
        if (function_exists('is_product') && is_product()) {
            return 'product';
        }
        if (is_singular('post')) {
            return 'singular_post';
        }
        if (is_singular('page')) {
            return 'singular_page';
        }
        if (is_archive()) {
            return 'archive';
        }
        return 'other';
    }

    public function vnspo_sanitize_media_url(string $raw): string
    {
        $raw = trim($raw);
        if ('' === $raw || strlen($raw) > 500) {
            return '';
        }
        if (0 !== stripos($raw, 'http://') && 0 !== stripos($raw, 'https://')) {
            return '';
        }
        $clean = esc_url_raw($raw, ['http', 'https']);
        if ('' === $clean || strlen($clean) > 500) {
            return '';
        }
        if (preg_match('/^(?:data|javascript):/i', $clean)) {
            return '';
        }
        return $clean;
    }

    public function vnspo_handle_beacon(\WP_REST_Request $request): \WP_REST_Response
    {
        $params = $request->get_json_params();
        if (!is_array($params)) {
            $params = [];
        }

        $nonce = isset($params['nonce']) ? sanitize_text_field((string) $params['nonce']) : '';
        if (!wp_verify_nonce($nonce, 'vnspo_priority_elements')) {
            return new \WP_REST_Response(['ok' => false, 'code' => 'invalid_nonce'], 403);
        }

        $client_ip = isset($_SERVER['REMOTE_ADDR']) ? sanitize_text_field((string) wp_unslash($_SERVER['REMOTE_ADDR'])) : 'unknown';
        $ip_key    = 'vnspo_pe_ip_' . md5($client_ip);
        $ip_hits   = (int) get_transient($ip_key);
        if ($ip_hits >= 15) {
            return new \WP_REST_Response(['ok' => false, 'code' => 'rate_limited'], 429);
        }
        set_transient($ip_key, $ip_hits + 1, 60);

        $allowed_templates = ['home', 'singular_post', 'singular_page', 'product', 'archive', 'other'];
        $template_key      = isset($params['template_key']) ? sanitize_key((string) $params['template_key']) : '';
        if (!in_array($template_key, $allowed_templates, true)) {
            return new \WP_REST_Response(['ok' => false, 'code' => 'invalid_template'], 400);
        }

        $lcp_url = isset($params['lcp_url']) && is_string($params['lcp_url'])
            ? $this->vnspo_sanitize_media_url($params['lcp_url'])
            : '';
        if ('' === $lcp_url) {
            return new \WP_REST_Response(['ok' => false, 'code' => 'invalid_lcp_url'], 400);
        }

        $atf_urls = [];
        if (isset($params['atf_urls']) && is_array($params['atf_urls'])) {
            foreach ($params['atf_urls'] as $candidate) {
                if (!is_string($candidate)) {
                    continue;
                }
                $clean = $this->vnspo_sanitize_media_url($candidate);
                if ('' !== $clean && !in_array($clean, $atf_urls, true)) {
                    $atf_urls[] = $clean;
                    if (count($atf_urls) >= 4) {
                        break;
                    }
                }
            }
        }

        $options = get_option('vnspo_options', []);
        $lcp_ms  = isset($params['lcp_ms']) ? (int) $params['lcp_ms'] : 0;
        if ($lcp_ms >= 50 && $lcp_ms <= 60000 && is_array($options) && !empty($options['rum_enabled'])) {
            if (class_exists(\VNSPO\Services\Admin\SafePreviewRollback::class)) {
                \VNSPO\Services\Admin\SafePreviewRollback::recordCwvSample($lcp_ms);
            }
        }

        $store = get_option(self::OPTION_KEY, []);
        $store = is_array($store) ? $store : [];

        $prev_lcp = isset($store[$template_key]['lcp_url']) ? (string) $store[$template_key]['lcp_url'] : '';
        $changed  = ($prev_lcp !== $lcp_url);

        $store[$template_key] = [
            'lcp_url'    => $lcp_url,
            'atf_urls'   => $atf_urls,
            'updated_at' => time(),
        ];

        if (count($store) > self::MAX_BUCKETS) {
            uasort($store, static function ($a, $b) {
                return (int) ($b['updated_at'] ?? 0) <=> (int) ($a['updated_at'] ?? 0);
            });
            $store = array_slice($store, 0, self::MAX_BUCKETS, true);
        }

        update_option(self::OPTION_KEY, $store, false);

        if ($changed) {
            do_action('vnspo_flush_cache');
            if (function_exists('wp_cache_flush')) {
                wp_cache_flush();
            }
        }

        return new \WP_REST_Response([
            'ok'           => true,
            'template_key' => $template_key,
            'lcp_url'      => $lcp_url,
            'atf_count'    => count($atf_urls),
            'changed'      => $changed,
        ], 200);
    }

    public function vnspo_inject_lcp_preload(): void
    {
        if (!$this->vnspo_is_active()) {
            return;
        }
        $entry = $this->vnspo_get_current_bucket();
        if (empty($entry['lcp_url'])) {
            return;
        }
        echo '<link rel="preload" as="image" href="' . esc_url((string) $entry['lcp_url']) . '" fetchpriority="high" data-vnspo-priority="rum">' . "\n";
    }

    /**
     * Prioritize WP attachment images matching learned LCP or ATF URLs.
     *
     * @param array<string, mixed> $attr
     * @param mixed                $attachment
     * @param mixed                $size
     * @return array<string, mixed>
     */
    public function vnspo_prioritize_attachment_img(array $attr, $attachment = null, $size = null): array
    {
        if (!$this->vnspo_is_active() || empty($attr['src']) || !is_string($attr['src'])) {
            return $attr;
        }
        $entry = $this->vnspo_get_current_bucket();
        if (empty($entry)) {
            return $attr;
        }

        $src = $attr['src'];
        if (!empty($entry['lcp_url']) && $this->vnspo_urls_match($src, (string) $entry['lcp_url'])) {
            $attr['fetchpriority'] = 'high';
            $attr['loading']       = 'eager';
            $attr['decoding']      = 'sync';
            return $attr;
        }

        if (!empty($entry['atf_urls']) && is_array($entry['atf_urls'])) {
            foreach ($entry['atf_urls'] as $atf_url) {
                if ($this->vnspo_urls_match($src, (string) $atf_url)) {
                    $attr['loading'] = 'eager';
                    break;
                }
            }
        }

        return $attr;
    }

    public function vnspo_prioritize_content_images(string $content): string
    {
        if (!$this->vnspo_is_active() || '' === $content || false === stripos($content, '<img')) {
            return $content;
        }
        $entry = $this->vnspo_get_current_bucket();
        if (empty($entry['lcp_url']) && empty($entry['atf_urls'])) {
            return $content;
        }

        $lcp_url  = isset($entry['lcp_url']) ? (string) $entry['lcp_url'] : '';
        $atf_urls = isset($entry['atf_urls']) && is_array($entry['atf_urls']) ? $entry['atf_urls'] : [];

        return (string) preg_replace_callback('/<img\b[^>]*>/i', function ($matches) use ($lcp_url, $atf_urls) {
            $tag = $matches[0];
            if (!preg_match('/\bsrc=["\']([^"\']+)["\']/i', $tag, $src_match)) {
                return $tag;
            }
            $src    = $src_match[1];
            $is_lcp = '' !== $lcp_url && $this->vnspo_urls_match($src, $lcp_url);
            $is_atf = false;
            if (!$is_lcp) {
                foreach ($atf_urls as $atf) {
                    if ($this->vnspo_urls_match($src, (string) $atf)) {
                        $is_atf = true;
                        break;
                    }
                }
            }
            if (!$is_lcp && !$is_atf) {
                return $tag;
            }

            $tag = (string) preg_replace('/\s+loading=["\']lazy["\']/i', '', $tag);
            if (!preg_match('/\bloading=/i', $tag)) {
                $tag = (string) preg_replace('/<img\b/i', '<img loading="eager"', $tag, 1);
            }
            if ($is_lcp && !preg_match('/\bfetchpriority=/i', $tag)) {
                $tag = (string) preg_replace('/<img\b/i', '<img fetchpriority="high"', $tag, 1);
            }
            return $tag;
        }, $content);
    }

    public function vnspo_render_collector_script(): void
    {
        if (!$this->vnspo_is_active()) {
            return;
        }
        $template_key = $this->vnspo_get_current_template_key();
        $store        = get_option(self::OPTION_KEY, []);
        if (is_array($store) && isset($store[$template_key]['updated_at'])) {
            if ((time() - (int) $store[$template_key]['updated_at']) < self::FRESH_TTL) {
                return;
            }
        }

        $endpoint = esc_url_raw(rest_url('vnspo/v1/priority-elements'));
        $nonce    = wp_create_nonce('vnspo_priority_elements');
        ?>
        <script id="vnspo-priority-collector">
        (function(){
          if (!('PerformanceObserver' in window)) return;
          var lcpUrl = '', lcpMs = 0, sent = false;
          try {
            var po = new PerformanceObserver(function(list){
              var entries = list.getEntries();
              for (var i = 0; i < entries.length; i++) {
                var e = entries[i];
                lcpMs = Math.round(e.startTime || 0);
                if (e.url) {
                  lcpUrl = String(e.url);
                } else if (e.element && e.element.tagName === 'IMG') {
                  lcpUrl = String(e.element.currentSrc || e.element.src || '');
                }
              }
            });
            po.observe({type: 'largest-contentful-paint', buffered: true});
          } catch (err) { return; }
          function send(){
            if (sent || !lcpUrl || lcpUrl.indexOf('http') !== 0) return;
            sent = true;
            var atf = [];
            var imgs = document.querySelectorAll('img');
            for (var j = 0; j < imgs.length && atf.length < 4; j++) {
              var r = imgs[j].getBoundingClientRect();
              var s = imgs[j].currentSrc || imgs[j].src || '';
              if (s && s.indexOf('http') === 0 && r.width >= 40 && r.height >= 40 && r.top >= 0 && r.top < window.innerHeight) {
                if (atf.indexOf(s) === -1) atf.push(s);
              }
            }
            var payload = JSON.stringify({
              nonce: <?php echo wp_json_encode($nonce); ?>,
              template_key: <?php echo wp_json_encode($template_key); ?>,
              lcp_url: lcpUrl.slice(0, 500),
              atf_urls: atf,
              lcp_ms: lcpMs
            });
            if (navigator.sendBeacon) {
              navigator.sendBeacon(<?php echo wp_json_encode($endpoint); ?>, new Blob([payload], {type: 'application/json'}));
            }
          }
          document.addEventListener('visibilitychange', function(){ if (document.visibilityState === 'hidden') send(); });
          window.addEventListener('pagehide', send);
          setTimeout(send, 3500);
        })();
        </script>
        <?php
    }

    /**
     * Summary of learned priority buckets for the Admin Dashboard.
     *
     * @return array{count:int,items:array<string,array<string,mixed>>}
     */
    public static function vnspo_get_summary(): array
    {
        $store = get_option(self::OPTION_KEY, []);
        if (!is_array($store)) {
            return ['count' => 0, 'items' => []];
        }
        return [
            'count' => count($store),
            'items' => $store,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function vnspo_get_current_bucket(): array
    {
        $store = get_option(self::OPTION_KEY, []);
        if (!is_array($store)) {
            return [];
        }
        $key = $this->vnspo_get_current_template_key();
        return isset($store[$key]) && is_array($store[$key]) ? $store[$key] : [];
    }

    private function vnspo_urls_match(string $a, string $b): bool
    {
        $normA = strtok(trim($a), '?#');
        $normB = strtok(trim($b), '?#');
        return '' !== $normA && $normA === $normB;
    }
}
