<?php

namespace VNSPO\Admin;

use VNSPO\Services\PageCache;
use VNSPO\Services\Cloud\CloudflareService;
use VNSPO\Services\Optimization\Network\CachePreloader;
use VNSPO\Services\Optimization\Cache\CacheQueryPolicy;

defined('ABSPATH') || exit;

/**
 * AdminBarWidget — Interactive speed control and 1-click cache purge in WordPress Admin Bar.
 *
 * Features:
 * - 1-Click Purge Cache for current page (frontend)
 * - 1-Click Purge All Page Cache (HTML, Gzip, Brotli)
 * - 1-Click Purge Cloudflare Edge Cache
 * - 1-Click Trigger Cache Warmup / Preloader
 * - Toast notification with real-time feedback without page reload
 *
 * @package VNSPO\Admin
 * @since 1.2.2
 */
class AdminBarWidget
{
    public function __construct()
    {
        \add_action('admin_bar_menu', [$this, 'add_menu_nodes'], 999);
        \add_action('wp_enqueue_scripts', [$this, 'enqueue_assets']);
        \add_action('admin_enqueue_scripts', [$this, 'enqueue_assets']);

        // AJAX handlers
        \add_action('wp_ajax_vnspo_ab_purge_url', [$this, 'ajax_purge_url']);
        \add_action('wp_ajax_vnspo_ab_purge_all', [$this, 'ajax_purge_all']);
        \add_action('wp_ajax_vnspo_ab_purge_cf', [$this, 'ajax_purge_cf']);
        \add_action('wp_ajax_vnspo_ab_preload_now', [$this, 'ajax_preload_now']);
        \add_action('wp_ajax_vnspo_ab_inspect_cache', [$this, 'ajax_inspect_cache']);
    }

    /**
     * Add VN Speed dropdown menu in WordPress Admin Bar.
     *
     * @param \WP_Admin_Bar $wp_admin_bar
     */
    public function add_menu_nodes($wp_admin_bar): void
    {
        if (!\current_user_can('manage_options')) {
            return;
        }

        $options      = \get_option('vnspo_options', []);
        $cache_active = !empty($options['page_cache']);
        $cf_active    = \class_exists(CloudflareService::class) && CloudflareService::is_cloudflare_detected();
        $dot_color    = $cache_active ? '#16a34a' : ($cf_active ? '#2563eb' : '#f59e0b');
        $title_label  = sprintf(
            '<span class="vnspo-ab-root"><span class="vnspo-ab-dot" style="background:%s"></span> ⚡ VN Speed</span>',
            esc_attr($dot_color)
        );

        // 1. Root Menu Item
        $wp_admin_bar->add_node([
            'id'    => 'vnspo-menu',
            'title' => $title_label,
            'href'  => \admin_url('admin.php?page=vn-speed-optimizer'),
            'meta'  => ['class' => 'vnspo-ab-menu-item'],
        ]);

        $wp_admin_bar->add_node([
            'id'     => 'vnspo-cache-inspector',
            'parent' => 'vnspo-menu',
            'title'  => '<span id="vnspo-cache-inspector-status">' . \esc_html__('Cache: checking…', 'vn-speed-optimizer') . '</span>',
            'href'   => \admin_url('admin.php?page=vn-speed-optimizer&tab=cache'),
            'meta'   => ['title' => \__('Verifies header from an anonymous request; never guesses from PHP cache.', 'vn-speed-optimizer')],
        ]);

        // 2. Sub-node: Purge Current URL (Frontend only)
        if (!\is_admin()) {
            global $wp;
            $current_url = \home_url(\add_query_arg([], $wp->request));
            $wp_admin_bar->add_node([
                'id'     => 'vnspo-purge-this-page',
                'parent' => 'vnspo-menu',
                'title'  => '🧹 ' . \esc_html__('Purge This Page Cache', 'vn-speed-optimizer'),
                'href'   => '#',
                'meta'   => [
                    'class'   => 'vnspo-ab-action',
                    'onclick' => sprintf("vnspoAbAction('vnspo_ab_purge_url', '%s'); return false;", esc_js($current_url)),
                ],
            ]);
        }

        // 3. Sub-node: Purge Entire Page Cache
        $wp_admin_bar->add_node([
            'id'     => 'vnspo-purge-all',
            'parent' => 'vnspo-menu',
            'title'  => '🗑️ ' . \esc_html__('Purge All Page Cache', 'vn-speed-optimizer'),
            'href'   => '#',
            'meta'   => [
                'class'   => 'vnspo-ab-action',
                'onclick' => "vnspoAbAction('vnspo_ab_purge_all', ''); return false;",
            ],
        ]);

        // 4. Sub-node: Purge Global Edge Cache
        $wp_admin_bar->add_node([
            'id'     => 'vnspo-purge-cf',
            'parent' => 'vnspo-menu',
            'title'  => '☁️ ' . \esc_html__('Purge Global Edge Cache', 'vn-speed-optimizer'),
            'href'   => '#',
            'meta'   => [
                'class'   => 'vnspo-ab-action',
                'onclick' => "vnspoAbAction('vnspo_ab_purge_cf', ''); return false;",
            ],
        ]);

        // 5. Sub-node: Preload / Warmup Cache Now
        $wp_admin_bar->add_node([
            'id'     => 'vnspo-preload-now',
            'parent' => 'vnspo-menu',
            'title'  => '🔥 ' . \esc_html__('Warmup Cache Now', 'vn-speed-optimizer'),
            'href'   => '#',
            'meta'   => [
                'class'   => 'vnspo-ab-action',
                'onclick' => "vnspoAbAction('vnspo_ab_preload_now', ''); return false;",
            ],
        ]);

        // 6. Sub-node: Script Manager (Visual Bloat Control)
        $wp_admin_bar->add_node([
            'id'     => 'vnspo-script-manager',
            'parent' => 'vnspo-menu',
            'title'  => '📦 ' . \esc_html__('Script & CSS Manager', 'vn-speed-optimizer'),
            'href'   => \admin_url('admin.php?page=vn-speed-optimizer&tab=advanced'),
        ]);

        // 7. Sub-node: Go to Settings
        $wp_admin_bar->add_node([
            'id'     => 'vnspo-settings',
            'parent' => 'vnspo-menu',
            'title'  => '⚙️ ' . \esc_html__('Optimizer Dashboard', 'vn-speed-optimizer'),
            'href'   => \admin_url('admin.php?page=vn-speed-optimizer'),
        ]);
    }

    /**
     * Enqueue styles and toast notification script for Admin Bar.
     */
    public function enqueue_assets(): void
    {
        if (!\is_admin_bar_showing() || !\current_user_can('manage_options')) {
            return;
        }

        $nonce = \wp_create_nonce('vnspo_ab_nonce');
        $ajax_url = \admin_url('admin-ajax.php');

        $css = "
        #wpadminbar .vnspo-ab-root { display: inline-flex; align-items: center; gap: 6px; font-weight: 600; }
        #wpadminbar .vnspo-ab-dot { width: 8px; height: 8px; border-radius: 50%; display: inline-block; box-shadow: 0 0 6px currentColor; }
        #vnspo-toast-container { position: fixed; top: 40px; right: 20px; z-index: 999999; display: flex; flex-direction: column; gap: 8px; pointer-events: none; }
        .vnspo-toast { background: #1e293b; color: #fff; padding: 10px 16px; border-radius: 6px; box-shadow: 0 4px 12px rgba(0,0,0,0.25); font-size: 13px; font-family: -apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,sans-serif; display: flex; align-items: center; gap: 8px; opacity: 0; transform: translateY(-10px); transition: all 0.25s ease; border-left: 4px solid #2563eb; }
        .vnspo-toast.show { opacity: 1; transform: translateY(0); }
        .vnspo-toast.error { border-left-color: #ef4444; }
        #wpadminbar #vnspo-cache-inspector-status { color: #dbeafe; }
        ";

        $js = sprintf("
        (function() {
            var ajaxUrl = '%s';
            var nonce = '%s';
            var cacheInspectorUrl = window.location.origin + window.location.pathname + window.location.search;

            window.vnspoToast = function(msg, isError) {
                var c = document.getElementById('vnspo-toast-container');
                if (!c) {
                    c = document.createElement('div');
                    c.id = 'vnspo-toast-container';
                    document.body.appendChild(c);
                }
                var t = document.createElement('div');
                t.className = 'vnspo-toast' + (isError ? ' error' : '');
                t.textContent = msg;
                c.appendChild(t);
                setTimeout(function() { t.classList.add('show'); }, 10);
                setTimeout(function() {
                    t.classList.remove('show');
                    setTimeout(function() { t.remove(); }, 300);
                }, 3000);
            };

            window.vnspoAbAction = function(action, targetUrl) {
                window.vnspoToast('⏳ Đang xử lý yêu cầu...');
                var fd = new FormData();
                fd.append('action', action);
                fd.append('nonce', nonce);
                if (targetUrl) fd.append('url', targetUrl);

                fetch(ajaxUrl, { method: 'POST', body: fd })
                    .then(function(res) { return res.json(); })
                    .then(function(data) {
                        if (data && data.success) {
                            window.vnspoToast(data.data.message || 'Thành công!');
                        } else {
                            window.vnspoToast((data && data.data && data.data.message) || 'Thao tác thất bại!', true);
                        }
                    })
                    .catch(function(err) {
                        window.vnspoToast('Lỗi kết nối máy chủ!', true);
                    });
            };

            var cacheStatus = document.getElementById('vnspo-cache-inspector-status');
            if (cacheStatus) {
                var inspectData = new FormData();
                inspectData.append('action', 'vnspo_ab_inspect_cache');
                inspectData.append('nonce', nonce);
                inspectData.append('url', cacheInspectorUrl);
                fetch(ajaxUrl, { method: 'POST', body: inspectData, credentials: 'same-origin' })
                    .then(function(res) { return res.json(); })
                    .then(function(data) {
                        if (!data || !data.success || !data.data) throw new Error('inspect_failed');
                        cacheStatus.textContent = data.data.label;
                        cacheStatus.title = data.data.reason || '';
                    })
                    .catch(function() {
                        cacheStatus.textContent = 'Cache: chưa xác minh';
                        cacheStatus.title = 'Không đọc được response header từ request kiểm tra.';
                    });
            }
        })();
        ", esc_js($ajax_url), esc_js($nonce));

        \wp_add_inline_style('admin-bar', $css);
        \wp_add_inline_script('admin-bar', $js);
    }

    /** Probe a public URL anonymously so logged-in PHP responses are not called cache hits. */
    public function ajax_inspect_cache(): void
    {
        \check_ajax_referer('vnspo_ab_nonce', 'nonce');
        if (!\current_user_can('manage_options')) {
            \wp_send_json_error(['message' => 'Unauthorized'], 403);
        }

        $target = isset($_POST['url']) && \is_string($_POST['url'])
            ? \esc_url_raw(\wp_unslash($_POST['url']))
            : '';
        $site = \wp_parse_url(\home_url('/'));
        $requested = \wp_parse_url($target);
        if (!\is_array($site) || !\is_array($requested)
            || \strtolower((string) ($site['scheme'] ?? '')) !== \strtolower((string) ($requested['scheme'] ?? ''))
            || \strtolower((string) ($site['host'] ?? '')) !== \strtolower((string) ($requested['host'] ?? ''))
            || (int) ($site['port'] ?? 0) !== (int) ($requested['port'] ?? 0)) {
            \wp_send_json_success(['label' => \__('Cache: unverified', 'vn-speed-optimizer'), 'reason' => \__('Inspected URL does not share the site origin.', 'vn-speed-optimizer')]);
        }

        $path = isset($requested['path']) && \is_string($requested['path']) ? $requested['path'] : '/';
        $path = '/' . \ltrim($path, '/');
        $query = isset($requested['query']) && \is_string($requested['query']) ? $requested['query'] : '';
        $normalizedPath = \strtolower($path);
        $sensitivePath = (bool) \preg_match('#(?:^|/)(?:wp-admin(?:/|$)|wp-login\.php$|cart(?:/|$)|checkout(?:/|$)|my-account(?:/|$)|wc-api(?:/|$)|order-received(?:/|$))#', $normalizedPath);
        if ($sensitivePath) {
            \wp_send_json_success(['label' => \__('BYPASS: personalized path', 'vn-speed-optimizer'), 'reason' => \__('Admin, login, or WooCommerce checkout paths are never cached.', 'vn-speed-optimizer')]);
        }
        if (!CacheQueryPolicy::isCacheSafe($query)) {
            \wp_send_json_success(['label' => \__('BYPASS: query string', 'vn-speed-optimizer'), 'reason' => \__('Query string is not in the normalized tracking allowlist.', 'vn-speed-optimizer')]);
        }

        $cookieNames = \array_map('strtolower', \array_keys(isset($_COOKIE) && \is_array($_COOKIE) ? $_COOKIE : []));
        $cookieReason = '';
        foreach ($cookieNames as $cookieName) {
            if (false !== \strpos($cookieName, 'wordpress_logged_in_') || false !== \strpos($cookieName, 'wp-postpass_')) {
                $cookieReason = \__('Admin request has login cookie; probe below runs anonymously.', 'vn-speed-optimizer');
                break;
            }
            if (false !== \strpos($cookieName, 'woocommerce_items_in_cart') || false !== \strpos($cookieName, 'woocommerce_cart_hash') || false !== \strpos($cookieName, 'comment_author_')) {
                $cookieReason = \__('Personalized cookie bypasses cache; probe below sends no cookies.', 'vn-speed-optimizer');
                break;
            }
        }

        // The tracking query is intentionally omitted from the anonymous HEAD probe.
        $response = \wp_safe_remote_head(\home_url($path), [
            'timeout' => 3,
            'redirection' => 1,
            'headers' => ['Accept' => 'text/html'],
        ]);
        if (\is_wp_error($response)) {
            \wp_send_json_success(['label' => \__('Cache: unverified', 'vn-speed-optimizer'), 'reason' => \__('Anonymous HEAD probe could not reach the public URL.', 'vn-speed-optimizer')]);
        }

        $cacheHeader = \strtoupper((string) \wp_remote_retrieve_header($response, 'x-vnspo-cache'));
        $knownStates = ['HIT-SERVER', 'HIT-PHP', 'MISS-PHP', 'BYPASS'];
        if (!\in_array($cacheHeader, $knownStates, true)) {
            \wp_send_json_success(['label' => \__('Cache: unverified', 'vn-speed-optimizer'), 'reason' => \__('Origin did not return a recognized X-VNSPO-Cache header.', 'vn-speed-optimizer')]);
        }
        $reason = $cookieReason;
        if ('' === $reason && '' !== $query) {
            $reason = \__('Tracking query was stripped from probe; status reflects canonical URL.', 'vn-speed-optimizer');
        }
        \wp_send_json_success([
            'label' => $cacheHeader . ('' !== $reason ? ' · ' . $reason : ''),
            'reason' => '' !== $reason ? $reason : \__('Read X-VNSPO-Cache from anonymous HEAD response.', 'vn-speed-optimizer'),
        ]);
    }

    /**
     * AJAX: Purge single page cache file.
     */
    public function ajax_purge_url(): void
    {
        \check_ajax_referer('vnspo_ab_nonce', 'nonce');
        if (!\current_user_can('manage_options')) {
            \wp_send_json_error(['message' => 'Unauthorized']);
        }

        $url = isset($_POST['url']) ? \esc_url_raw(\wp_unslash((string) $_POST['url'])) : '';
        if (empty($url)) {
            \wp_send_json_error(['message' => \__('Invalid URL', 'vn-speed-optimizer')]);
        }

        $path = \wp_parse_url($url, PHP_URL_PATH) ?: '/';
        $key  = md5($path);

        $upload_dir = \wp_upload_dir();
        $cache_dir  = $upload_dir['basedir'] . '/vnspo-cache/';

        $files = [
            $cache_dir . $key . '.html',
            $cache_dir . $key . '.html.gz',
            $cache_dir . $key . '.html.br',
        ];

        foreach ($files as $file) {
            if (file_exists($file)) {
                @\wp_delete_file($file);
            }
        }

        // Purge Cloudflare if configured
        if (\class_exists(CloudflareService::class)) {
            $cf = new CloudflareService();
            $cf->purgeUrls([$url]);
        }

        \wp_send_json_success(['message' => '✅ Đã xóa sạch cache trang này!']);
    }

    /**
     * AJAX: Purge all page cache.
     */
    public function ajax_purge_all(): void
    {
        \check_ajax_referer('vnspo_ab_nonce', 'nonce');
        if (!\current_user_can('manage_options')) {
            \wp_send_json_error(['message' => 'Unauthorized']);
        }

        if (\class_exists(PageCache::class)) {
            $pc = new PageCache();
            $pc->clearCache();
        }

        \wp_send_json_success(['message' => '⚡ Toàn bộ Page Cache tĩnh đã được dọn sạch!']);
    }

    /**
     * AJAX: Purge Cloudflare edge cache.
     */
    public function ajax_purge_cf(): void
    {
        \check_ajax_referer('vnspo_ab_nonce', 'nonce');
        if (!\current_user_can('manage_options')) {
            \wp_send_json_error(['message' => 'Unauthorized']);
        }

        if (\class_exists(CloudflareService::class)) {
            $cf = new CloudflareService();
            $res = $cf->purge_cache();
            if (!empty($res['success'])) {
                \wp_send_json_success(['message' => '☁️ ' . \esc_html__('Global Edge Cache purged!', 'vn-speed-optimizer')]);
            } else {
                \wp_send_json_error(['message' => $res['message'] ?? \esc_html__('Failed to purge Edge Cache', 'vn-speed-optimizer')]);
            }
        }

        \wp_send_json_error(['message' => \esc_html__('Global Edge service is not active yet', 'vn-speed-optimizer')]);
    }

    /**
     * AJAX: Trigger cache warmup immediately.
     */
    public function ajax_preload_now(): void
    {
        \check_ajax_referer('vnspo_ab_nonce', 'nonce');
        if (!\current_user_can('manage_options')) {
            \wp_send_json_error(['message' => 'Unauthorized']);
        }

        if (\class_exists(CachePreloader::class)) {
            $preloader = new CachePreloader();
            $count = $preloader->run_preload_batch();
            \wp_send_json_success(['message' => sprintf('🔥 Đã bắt đầu cào làm ấm %d trang trong nền!', (int) $count)]);
        }

        \wp_send_json_error(['message' => 'Preloader service không khả dụng']);
    }
}
