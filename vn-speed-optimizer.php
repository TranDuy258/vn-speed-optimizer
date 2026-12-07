<?php
/**
 * Plugin Name: VN Speed Optimizer
 * Plugin URI: https://vn-nexus.com/vnspo-pro
 * Description: Local-first WordPress performance tools for page cache, asset optimization, lazy loading, and technical diagnostics.
 * Version: 1.2.2
 * Author: TranDuy258
 * Author URI: https://profiles.wordpress.org/tranduy258
 * License: GPL v2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: vn-speed-optimizer
 * Domain Path: /languages
 * Requires at least: 6.0
 * Requires PHP: 8.0
 *
 * @package VNSPO
 */

// ============================================================================
// GLOBAL NAMESPACE BLOCK — defines constants and URL helper
// ============================================================================
namespace {
    if (! defined('ABSPATH')) {
        exit;
    }

    // Plugin version
    if (! defined('VNSPO_VERSION')) {
        define('VNSPO_VERSION', '1.2.2');
    }

    // Edge API URL (configurable)
    if (! defined('VNSPO_EDGE_API_URL')) {
        define('VNSPO_EDGE_API_URL', 'https://edge.vn-nexus.com');
    }

    // Plugin paths
    if (! defined('VNSPO_PLUGIN_FILE')) {
        define('VNSPO_PLUGIN_FILE', __FILE__);
    }
    if (! defined('VNSPO_PATH')) {
        define('VNSPO_PATH', plugin_dir_path(__FILE__));
    }

    // Plugin URL with fallback for 0.0.0.1 site_url
    $vnspo_purl = plugin_dir_url(__FILE__);
    if (preg_match('/^https?:\/\/0\.0\.0\.1(?::\d+)?/', $vnspo_purl)) {
        $vnspo_home = home_url();
        if (! preg_match('/^https?:\/\/0\.0\.0\.1(?::\d+)?/', $vnspo_home)) {
            $vnspo_purl = rtrim($vnspo_home, '/') . '/wp-content/plugins/vn-speed-optimizer/';
        }
    }
    if (! defined('VNSPO_PLUGIN_URL')) {
        define('VNSPO_PLUGIN_URL', $vnspo_purl);
    }
    unset($vnspo_purl);

    // Fix 0.0.0.1 site URLs
    $vnspo_fix = function ($url) {
        if (! preg_match('/^https?:\/\/0\.0\.0\.1(?::\d+)?/', (string) $url)) {
            return $url;
        }
        if (preg_match('/https?:\/\/([a-z0-9][a-z0-9.-]*[a-z]{2,})/i', (string) $url, $m)) {
            return 'https://' . $m[1];
        }
        return $url;
    };
    add_filter('option_siteurl', $vnspo_fix, 1);
    add_filter('option_home', $vnspo_fix, 1);
    unset($vnspo_fix);

    /**
     * Get plugin URL
     */
    function vnspo_url($path = '')
    {
        if (empty($path)) {
            return VNSPO_PLUGIN_URL;
        }
        return rtrim(VNSPO_PLUGIN_URL, '/') . '/' . ltrim($path, '/');
    }
}

// ============================================================================
// PLUGIN NAMESPACE
// ============================================================================
namespace VNSPO {
    use VNSPO\Core\Application;
    use VNSPO\Providers\AppServiceProvider;
    use VNSPO\Providers\OptimizationServiceProvider;

    // Autoloader
    spl_autoload_register(function ($class) {
        $prefix = 'VNSPO\\';
        $base_dir = VNSPO_PATH . 'src/';
        $len = strlen($prefix);

        if (strncmp($prefix, $class, $len) !== 0) {
            return;
        }

        $relative_class = substr($class, $len);
        $file = $base_dir . str_replace('\\', '/', $relative_class) . '.php';

        if (file_exists($file)) {
            require $file;
        }
    });

    // A signed, administrator-only proposal preview is an in-memory option overlay.
    // It is registered before provider boot so optimization services see it on their first read.
    \add_filter('option_vnspo_options', static function ($options) {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only in-memory option overlay restricted strictly to logged-in administrators with manage_options capability.
        if (! isset($_GET['vnspo_preview']) || ! is_string($_GET['vnspo_preview'])
            || '1' !== \sanitize_key(\wp_unslash($_GET['vnspo_preview']))
            || ! \current_user_can('manage_options')) {
            return $options;
        }
        return (new \VNSPO\Services\AI\ReviewQueue())->previewOptions($options);
    }, 999);

    \add_action('send_headers', static function () {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Header flag to prevent caching for preview mode by authorized administrators.
        if (isset($_GET['vnspo_preview']) && is_string($_GET['vnspo_preview'])
            && '1' === \sanitize_key(\wp_unslash($_GET['vnspo_preview']))
            && \current_user_can('manage_options')) {
            if (! defined('DONOTCACHEPAGE')) {
                define('DONOTCACHEPAGE', true);
            }
            \nocache_headers();
        }
    }, 0);

    \add_action('plugins_loaded', static function () {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Bootstrapping script inventory for admin or preview requests.
        $is_preview = isset($_GET['vnspo_preview']) && is_string($_GET['vnspo_preview']) && '1' === \sanitize_key(\wp_unslash($_GET['vnspo_preview']));
        if (\is_admin() || $is_preview) {
            (new \VNSPO\Services\Optimization\Assets\ScriptDependencyInventory())->boot();
        }
        if (class_exists(\VNSPO\Services\Optimization\AutoHealService::class)) {
            (new \VNSPO\Services\Optimization\AutoHealService())->vnspo_register();
        }
        if (class_exists(\VNSPO\Services\Optimization\PriorityElementsService::class)) {
            (new \VNSPO\Services\Optimization\PriorityElementsService())->vnspo_register();
        }
    }, 0);

    // Initialize application
    $vnspo_app = Application::getInstance();

    // Register service providers
    $vnspo_app->register(AppServiceProvider::class);
    $vnspo_app->register(OptimizationServiceProvider::class);
    $vnspo_app->register(\VNSPO\Providers\AdminServiceProvider::class);
    $vnspo_app->register(\VNSPO\Providers\MainServiceProvider::class);
    $vnspo_app->register(\VNSPO\Providers\SecurityServiceProvider::class);
    $vnspo_app->register(\VNSPO\Providers\AIServiceProvider::class);
    $vnspo_app->register(\VNSPO\Providers\BackupServiceProvider::class);
    $vnspo_app->register(\VNSPO\Providers\MonitoringServiceProvider::class);
    if (defined('VNSPO_ALLOW_CUSTOM_CLOUDFLARE') && VNSPO_ALLOW_CUSTOM_CLOUDFLARE && class_exists('\\VNSPO\\Providers\\CloudflareServiceProvider')) {
        $vnspo_app->register(\VNSPO\Providers\CloudflareServiceProvider::class);
    }
    if (defined('VNSPO_ALLOW_MANAGED_ASSET_CDN') && VNSPO_ALLOW_MANAGED_ASSET_CDN && class_exists('\\VNSPO\\Providers\\AssetCDNServiceProvider')) {
        $vnspo_app->register(\VNSPO\Providers\AssetCDNServiceProvider::class);
    }
    $vnspo_app->register(\VNSPO\Providers\PageSpeedOptimizationProvider::class);

    // Boot application
    add_action('plugins_loaded', function () use ($vnspo_app) {
        if (method_exists($vnspo_app, 'boot')) {
            $vnspo_app->boot();
        }
        if (\is_admin()) {
            \do_action('vnspo_admin_init');
        }
    });

    // Helper function
    if (! function_exists('vnspo')) {
        function vnspo($service_name = null)
        {
            $app = Application::getInstance();
            if (is_null($service_name)) {
                return $app;
            }
            return $app->make($service_name);
        }
    }

    // REST API routes
    add_action('rest_api_init', function () {
        register_rest_route('vnspo/v1', '/activate-pagespeed', [
            'methods' => 'POST',
            'permission_callback' => function () {
                return current_user_can('manage_options');
            },
            'callback' => function (\WP_REST_Request $request) {
                if (! current_user_can('manage_options')) {
                    return new \WP_REST_Response(['success' => false, 'error' => 'Unauthorized'], 403);
                }

                $feature = \sanitize_key((string) $request->get_param('feature'));
                $options = get_option('vnspo_options', []);

                $map = [
                    'html_cache_headers' => 'html_cache_headers',
                    'security_headers' => 'smart_security_headers',
                    'asset_cdn' => 'asset_cdn_enabled',
                    'auto_optimization' => 'auto_optimization',
                    'preconnect' => 'preconnect',
                    'smart_images' => 'smart_images',
                ];

                if ($feature === 'all') {
                    $to_activate = $map;
                } elseif (isset($map[$feature])) {
                    $to_activate = [$feature => $map[$feature]];
                } else {
                    $to_activate = [];
                }
                $activated = [];

                foreach ($to_activate as $key => $opt_key) {
                    if (empty($options[$opt_key])) {
                        $options[$opt_key] = 1;
                        if ($key === 'html_cache_headers') {
                            $options['html_cache_headers_swr'] = 1;
                        }
                        $activated[] = $key;
                    }
                }

                if (! empty($activated)) {
                    update_option('vnspo_options', $options, false);
                    update_option('vnspo_pagespeed_activated_at', time(), false);
                }

                $current = get_option('vnspo_options', []);

                return new \WP_REST_Response([
                    'success' => true,
                    'activated' => $activated,
                    'status' => [
                        'html_cache_headers' => ! empty($current['html_cache_headers']),
                        'security_headers' => ! empty($current['smart_security_headers']),
                        'asset_cdn' => ! empty($current['asset_cdn_enabled']),
                        'auto_optimization' => ! empty($current['auto_optimization']),
                        'preconnect' => ! empty($current['preconnect']),
                        'smart_images' => ! empty($current['smart_images']),
                        'edge_registered' => (bool) get_option('vnspo_asset_cdn_registered_at', 0),
                    ],
                    'message' => empty($activated) ? 'Features were already active.' : 'PageSpeed features activated.',
                ], 200);
            },
        ]);
    });

    // Edge status check
    function vnspo_check_edge_status()
    {
        $cached = \get_transient('vnspo_edge_health_cache');
        if (false !== $cached) {
            return (bool) $cached;
        }

        $worker_url = \get_option('vnspo_edge_worker_url', '');
        if (empty($worker_url)) {
            \set_transient('vnspo_edge_health_cache', 0, 5 * MINUTE_IN_SECONDS);
            \update_option('vnspo_edge_mode_active', false);
            return false;
        }

        $probe = \trailingslashit($worker_url) . '.well-known/vnspo/health';
        $response = \wp_remote_get($probe, [
            'timeout' => 3,
            'redirection' => 0,
            'sslverify' => true,
            'user-agent' => 'VN-Speed-Optimizer/' . VNSPO_VERSION,
        ]);

        $is_active = ! \is_wp_error($response) && 200 === \wp_remote_retrieve_response_code($response);
        \set_transient('vnspo_edge_health_cache', $is_active ? 1 : 0, 5 * MINUTE_IN_SECONDS);
        \update_option('vnspo_edge_mode_active', $is_active);

        return $is_active;
    }

    function vnspo_get_edge_mode()
    {
        static $cached = null;
        if (null === $cached) {
            $cached = function_exists('get_option') ? get_option('vnspo_edge_mode_active', false) : false;
        }
        return $cached;
    }
}

// ============================================================================
// GLOBAL HOOKS
// ============================================================================
namespace {
    // Admin notices - Edge disabled
    add_action('admin_notices', function () {
        if (! \current_user_can('manage_options')) {
            return;
        }
        if (! \get_option('vnspo_edge_auto_disabled_notice')) {
            return;
        }
        ?>
        <div class="notice notice-error is-dismissible">
            <p><strong><?php echo \esc_html__('VN Speed Optimizer — Edge network paused', 'vn-speed-optimizer'); ?></strong></p>
            <p><?php echo \esc_html__('The server did not respond after 3 attempts. Image rewriting was paused automatically to protect the site.', 'vn-speed-optimizer'); ?></p>
        </div>
        <?php
    });

    // Admin notices - Safe Preset Migration (with backup & restore, never silent on init)
    add_action('admin_notices', function () {
        if (! \current_user_can('manage_options')) {
            return;
        }

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only notice code checking; does not modify state.
        if (isset($_GET['vnspo_preset_msg'])) {
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended
            $m = \sanitize_key(\wp_unslash($_GET['vnspo_preset_msg']));
            if ('applied' === $m) {
                echo '<div class="notice notice-success is-dismissible"><p>' . \esc_html__('VN Speed Optimizer: Safe high-speed preset applied (previous settings backed up). Cache cleared.', 'vn-speed-optimizer') . '</p></div>';
            } elseif ('restored' === $m) {
                echo '<div class="notice notice-info is-dismissible"><p>' . \esc_html__('VN Speed Optimizer: Previous settings restored from backup.', 'vn-speed-optimizer') . '</p></div>';
            }
        }

        $applied   = (bool) \get_option('vnspo_preset_v16_applied', false);
        $dismissed = (bool) \get_option('vnspo_preset_v16_dismissed', false);
        $backup    = \get_option('vnspo_options_backup_pre_v16', false);

        if (! $applied && ! $dismissed) {
            $apply_url   = \wp_nonce_url(\admin_url('admin.php?page=vn-speed-optimizer&vnspo_preset_action=apply_safe_preset'), 'vnspo_preset_action');
            $dismiss_url = \wp_nonce_url(\add_query_arg('vnspo_preset_action', 'dismiss_preset_notice'), 'vnspo_preset_action');
            ?>
            <div class="notice notice-warning">
                <p><strong><?php echo \esc_html__('VN Speed Optimizer — Recommended Safe Preset Available', 'vn-speed-optimizer'); ?></strong></p>
                <p><?php echo \esc_html__('Click below to back up your current configuration, disable known conflicting options (such as LQIP SVG swap, Async CSS, or Asset Organizer), enable Redis Object Cache if available, sync .htaccess, and clear cached HTML.', 'vn-speed-optimizer'); ?></p>
                <p>
                    <a href="<?php echo \esc_url($apply_url); ?>" class="button button-primary"><?php echo \esc_html__('Backup & Apply Safe Preset', 'vn-speed-optimizer'); ?></a>
                    <a href="<?php echo \esc_url($dismiss_url); ?>" class="button"><?php echo \esc_html__('Keep Current Settings', 'vn-speed-optimizer'); ?></a>
                </p>
            </div>
            <?php
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Checking page parameter to render contextual restore notice.
        } elseif ($applied && is_array($backup) && isset($_GET['page']) && 'vn-speed-optimizer' === \sanitize_key(\wp_unslash($_GET['page']))) {
            $restore_url = \wp_nonce_url(\admin_url('admin.php?page=vn-speed-optimizer&vnspo_preset_action=restore_backup'), 'vnspo_preset_action');
            ?>
            <div class="notice notice-info is-dismissible">
                <p>
                    <?php echo \esc_html__('A backup of your previous settings before applying the v1.2.0 safe preset is saved.', 'vn-speed-optimizer'); ?>
                    <a href="<?php echo \esc_url($restore_url); ?>" class="button button-secondary" style="margin-left:8px;"><?php echo \esc_html__('Restore Previous Settings', 'vn-speed-optimizer'); ?></a>
                </p>
            </div>
            <?php
        }
    });

    // Admin init - Wizard redirect, explicit preset migration + backup restore, and telemetry
    add_action('admin_init', function () {
        if (isset($_GET['vnspo_preset_action'], $_GET['_wpnonce'])
            && \current_user_can('manage_options')
            && \wp_verify_nonce(\sanitize_text_field(\wp_unslash($_GET['_wpnonce'])), 'vnspo_preset_action')) {
            $action = \sanitize_key(\wp_unslash($_GET['vnspo_preset_action']));
            if ('apply_safe_preset' === $action) {
                $options = \get_option('vnspo_options', []);
                if (! is_array($options)) {
                    $options = [];
                }
                \update_option('vnspo_options_backup_pre_v16', $options, false);
                $disable_keys = [
                    'cls_enabled',
                    'lcp_optimizer',
                    'lqip_placeholder',
                    'lazy_load_v2',
                    'async_css',
                    'local_cdn_enabled',
                    'smart_fonts',
                    'disable_block_css',
                    'asset_organizer',
                    'combine_css',
                    'combine_js',
                ];
                foreach ($disable_keys as $k) {
                    $options[$k] = 0;
                }
                $options['page_cache']           = 1;
                $options['browser_cache']        = 1;
                $options['interaction_delay_v2'] = 1;
                $options['fast_llms_txt']        = 1;
                $options['htaccess_gzip']        = 1;
                $options['htaccess_expires']     = 1;
                $options['htaccess_etag']        = 1;

                if (class_exists('\VNSPO\Services\Database\ObjectCache')
                    && \VNSPO\Services\Database\ObjectCache::detect_and_probe_redis() !== null) {
                    $oc = new \VNSPO\Services\Database\ObjectCache();
                    if ($oc->enable()) {
                        $options['object_cache_enabled'] = 1;
                    }
                }
                \update_option('vnspo_options', $options, false);
                if (class_exists('\VNSPO\Services\Optimization\System\HtaccessManager')) {
                    \VNSPO\Services\Optimization\System\HtaccessManager::getInstance()->syncRules();
                }
                \delete_transient('vnspo_fast_ai_catalog_v1');
                \delete_transient('vnspo_fast_ai_catalog_v2');
                \update_option('vnspo_preset_v16_applied', 1, false);
                \do_action('vnspo_flush_cache');
                \wp_safe_redirect(\admin_url('admin.php?page=vn-speed-optimizer&vnspo_preset_msg=applied'));
                exit;
            } elseif ('restore_backup' === $action) {
                $backup = \get_option('vnspo_options_backup_pre_v16', false);
                if (is_array($backup)) {
                    \update_option('vnspo_options', $backup, false);
                    \delete_option('vnspo_preset_v16_applied');
                    if (class_exists('\VNSPO\Services\Optimization\System\HtaccessManager')) {
                        \VNSPO\Services\Optimization\System\HtaccessManager::getInstance()->syncRules();
                    }
                    \do_action('vnspo_flush_cache');
                }
                \wp_safe_redirect(\admin_url('admin.php?page=vn-speed-optimizer&vnspo_preset_msg=restored'));
                exit;
            } elseif ('dismiss_preset_notice' === $action) {
                \update_option('vnspo_preset_v16_dismissed', 1, false);
                \wp_safe_redirect(\remove_query_arg(['vnspo_preset_action', '_wpnonce']));
                exit;
            }
        }
        // v1.8.1: Wizard redirect on first activation
        if (\get_transient('vnspo_should_redirect_to_wizard')) {
            \delete_transient('vnspo_should_redirect_to_wizard');
            if (\current_user_can('manage_options')) {
                $options = \get_option('vnspo_options', []);
                if (empty($options['wizard_completed'])) {
                    \wp_safe_redirect(\admin_url('admin.php?page=vnspo-setup-wizard'));
                    exit;
                }
            }
        }

        // Revoke legacy telemetry consent because its former description did
        // not match the data used by the current, separate Edge controls.
        if (! \get_option('vnspo_legacy_telemetry_reset_v120', false)) {
            foreach (['vnspo_telemetry_choice', 'vnspo_telemetry_consent', 'vnspo_telemetry_enabled', 'vnspo_telemetry_pending_registered', 'vnspo_dashboard_api_key', 'vnspo_dashboard_site_id', 'vnspo_dashboard_url'] as $legacy_option) {
                \delete_option($legacy_option);
            }
            \update_option('vnspo_legacy_telemetry_reset_v120', 1, false);
        }

    });

    // Activation hook
    register_activation_hook(__FILE__, function () {
        $activation_ob_level = \ob_get_level();
        \ob_start();

        // Secret key
        if (! \get_option('vnspo_secret_key')) {
            \update_option('vnspo_secret_key', \wp_generate_password(64, true, true));
        }

        // Default safe local-first options (all remote/opt-in features remain OFF by default)
        $safe_defaults = [
            'upload_max_width'       => 2560,
            'page_cache'             => 1,
            'browser_cache'          => 1,
            'minify_html'            => 0,
            'font_display_swap'      => 1,
            'lazy_load'              => 1,
            'lazy_iframes'           => 1,
            'youtube_lazy'           => 1,
            'google_maps_lazy'       => 1,
            'disable_emojis'         => 1,
            'disable_embeds'         => 1,
            'smart_cleanup_head'     => 1,
            'disable_dashicons'      => 1,
            'disable_jquery_migrate' => 1,
            'defer_js'               => 1,
            'interaction_delay_v2'   => 1,
            'fast_llms_txt'          => 1,
            'htaccess_gzip'          => 1,
            'htaccess_expires'       => 1,
            'htaccess_etag'          => 1,
        ];
        $existing_opts = \get_option('vnspo_options', false);
        if (! is_array($existing_opts)) {
            if (class_exists('\VNSPO\Services\Database\ObjectCache')
                && \VNSPO\Services\Database\ObjectCache::detect_and_probe_redis() !== null) {
                $oc = new \VNSPO\Services\Database\ObjectCache();
                if ($oc->enable()) {
                    $safe_defaults['object_cache_enabled'] = 1;
                }
            }
            \update_option('vnspo_options', $safe_defaults, false);
            \update_option('vnspo_preset_v14_applied', 1, false);
            \update_option('vnspo_preset_v15_applied', 1, false);
            \update_option('vnspo_preset_v16_applied', 1, false);
        } elseif (! \get_option('vnspo_preset_v16_applied')) {
            if (false === \get_option('vnspo_options_backup_pre_v16', false)) {
                \update_option('vnspo_options_backup_pre_v16', $existing_opts, false);
            }
            $merged = array_merge($safe_defaults, $existing_opts);
            $merged['cls_enabled'] = 0;
            $merged['lcp_optimizer'] = 0;
            $merged['lqip_placeholder'] = 0;
            $merged['lazy_load_v2'] = 0;
            $merged['async_css'] = 0;
            $merged['local_cdn_enabled'] = 0;
            $merged['smart_fonts'] = 0;
            $merged['disable_block_css'] = 0;
            $merged['asset_organizer'] = 0;
            $merged['combine_css'] = 0;
            $merged['combine_js'] = 0;
            if (class_exists('\VNSPO\Services\Database\ObjectCache')
                && \VNSPO\Services\Database\ObjectCache::detect_and_probe_redis() !== null) {
                $oc = new \VNSPO\Services\Database\ObjectCache();
                if ($oc->enable()) {
                    $merged['object_cache_enabled'] = 1;
                }
            }
            \update_option('vnspo_options', $merged, false);
            \update_option('vnspo_preset_v14_applied', 1, false);
            \update_option('vnspo_preset_v15_applied', 1, false);
            \update_option('vnspo_preset_v16_applied', 1, false);
        }


        \VNSPO\Providers\AIServiceProvider::ensureDefaultAiFlags();

        // Cache directory
        $upload_dir = \wp_upload_dir();
        $cache_base = isset($upload_dir['basedir']) ? (string) $upload_dir['basedir'] : '';
        if ('' !== $cache_base) {
            $cache_dir = $cache_base . '/vnspo-cache';
        } else {
            $cache_dir = '';
        }
        if ('' !== $cache_dir) {
            if (! file_exists($cache_dir)) {
                \wp_mkdir_p($cache_dir);
            }
            if (! file_exists($cache_dir . '/index.php')) {
                \file_put_contents($cache_dir . '/index.php', '<?php // Silence is golden');
            }
            // Do NOT write "deny from all" here: Apache/LiteSpeed internal RewriteRule
            // to cached HTML files inside vnspo-cache/ reads this .htaccess and returns 403.
            $cache_htaccess = $cache_dir . '/.htaccess';
            if (file_exists($cache_htaccess) && stripos((string) @file_get_contents($cache_htaccess), 'deny from all') !== false) {
                @\wp_delete_file($cache_htaccess);
            }
        }

        // Scheduled maintenance
        if (! \wp_next_scheduled('vnspo_daily_maintenance')) {
            \wp_schedule_event(time(), 'daily', 'vnspo_daily_maintenance');
        }

        // Activation date
        if (! \get_option('vnspo_activation_date')) {
            \update_option('vnspo_activation_date', time());
        }

        // v1.8.1: Wizard redirect flag
        \set_transient('vnspo_should_redirect_to_wizard', true, 60);

        // Telemetry flag (pending consent)
        \update_option('vnspo_telemetry_pending_registered', true, false);

        \flush_rewrite_rules();

        // Warm homepage cache non-blocking on activation so PageSpeed hits warm HTML immediately
        if (function_exists('wp_remote_get')) {
            \wp_remote_get(\home_url('/'), ['timeout' => 2, 'blocking' => false]);
        }

        // Install the server-level cache rewrite immediately. The versioned
        // admin_init reconciliation also covers already-active upgrades.
        $htaccess_manager = new \VNSPO\Services\Optimization\System\HtaccessManager();
        $htaccess_manager->syncRules();

        // WordPress flags any activation-time output as a plugin problem.
        // Keep activation silent even when third-party notices are displayed.
        while (\ob_get_level() > $activation_ob_level) {
            \ob_end_clean();
        }
        if (\ob_get_level() > 0 && \ob_get_length()) {
            \ob_clean();
        }
    });

    // Deactivation hook
    register_deactivation_hook(__FILE__, function () {
        \update_option('vnspo_plugin_active', 0, false);
        (new \VNSPO\Services\Optimization\System\HtaccessManager())->removeRules();
        \flush_rewrite_rules();

        foreach (['vnspo_daily_maintenance', 'vnspo_hourly_event', 'vnspo_hive_mind_daily_tune'] as $hook) {
            \wp_clear_scheduled_hook($hook);
        }
    });

    // Handle plugin-level EN/VI/DE/FR/ES/JA switcher and load bundled .mo translation fallback for direct ZIP installs.
    add_action('init', function () {
        $lang_map = array(
            'en' => array('locale' => 'en_US', 'mo' => ''),
            'vi' => array('locale' => 'vi',    'mo' => 'vn-speed-optimizer-vi.mo'),
            'de' => array('locale' => 'de_DE', 'mo' => 'vn-speed-optimizer-de_DE.mo'),
            'fr' => array('locale' => 'fr_FR', 'mo' => 'vn-speed-optimizer-fr_FR.mo'),
            'es' => array('locale' => 'es_ES', 'mo' => 'vn-speed-optimizer-es_ES.mo'),
            'ja' => array('locale' => 'ja',    'mo' => 'vn-speed-optimizer-ja.mo'),
        );

        if (\is_admin() && isset($_GET['vnspo_lang'], $_GET['_wpnonce']) && \current_user_can('manage_options')) {
            $nonce = \sanitize_text_field(\wp_unslash($_GET['_wpnonce']));
            $req_lang = \sanitize_key(\wp_unslash($_GET['vnspo_lang']));
            if (\wp_verify_nonce($nonce, 'vnspo_switch_lang') && isset($lang_map[$req_lang])) {
                \update_user_meta(\get_current_user_id(), 'vnspo_admin_lang', $req_lang);
                $redirect_url = \remove_query_arg(array('vnspo_lang', '_wpnonce'));
                \wp_safe_redirect($redirect_url ? $redirect_url : \admin_url('admin.php?page=vn-speed-optimizer'));
                exit;
            }
        }

        $forced_lang = (\is_admin() && \function_exists('get_current_user_id') && \get_current_user_id() > 0)
            ? (string) \get_user_meta(\get_current_user_id(), 'vnspo_admin_lang', true)
            : '';

        $active_wp_locale = \function_exists('determine_locale') ? (string) \determine_locale() : (string) \get_locale();

        if ('en' === $forced_lang) {
            \unload_textdomain('vn-speed-optimizer');
            return;
        }

        if (isset($lang_map[$forced_lang]) && '' !== $lang_map[$forced_lang]['mo']) {
            $forced_mo = VNSPO_PATH . 'languages/' . $lang_map[$forced_lang]['mo'];
            if (\is_file($forced_mo)) {
                \unload_textdomain('vn-speed-optimizer');
                \load_textdomain('vn-speed-optimizer', $forced_mo, $active_wp_locale);
                return;
            }
        }

        $locale = \function_exists('determine_locale') ? \determine_locale() : \get_locale();
        $wp_lang_mo = \defined('WP_LANG_DIR')
            ? WP_LANG_DIR . '/plugins/vn-speed-optimizer-' . \sanitize_file_name((string) $locale) . '.mo'
            : '';
        if ($wp_lang_mo && \is_file($wp_lang_mo)) {
            return;
        }
        $mo_file = VNSPO_PATH . 'languages/vn-speed-optimizer-' . \sanitize_file_name((string) $locale) . '.mo';
        if (!\is_file($mo_file)) {
            $short = substr((string) $locale, 0, 2);
            if (isset($lang_map[$short]) && '' !== $lang_map[$short]['mo']) {
                $mo_file = VNSPO_PATH . 'languages/' . $lang_map[$short]['mo'];
            }
        }
        if (\is_file($mo_file)) {
            \load_textdomain('vn-speed-optimizer', $mo_file, (string) $locale);
        }
    }, 1);

    // Daily maintenance
    add_action('vnspo_daily_maintenance', function () {
        if (function_exists('VNSPO\\vnspo_check_edge_status')) {
        \VNSPO\vnspo_check_edge_status();
        }
    });

    // Cache purge on version change
    add_action('admin_init', function () {
        $cache_ver_key = 'vnspo_combined_cache_ver';
        if (\get_option($cache_ver_key) !== VNSPO_VERSION) {
            $upload = \wp_upload_dir();
            $dir = $upload['basedir'] . '/vnspo/min/';
            if (is_dir($dir)) {
                $files = glob($dir . '*.{css,js,css.gz,js.gz}', GLOB_BRACE);
                if ($files) {
                    foreach ($files as $f) {
                        if (is_file($f)) {
                            \wp_delete_file($f);
                        }
                    }
                }
            }
            \update_option($cache_ver_key, VNSPO_VERSION, false);
        }
    });

}
