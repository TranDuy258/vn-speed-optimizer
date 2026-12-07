<?php

namespace VNSPO\Services\Admin;

use VNSPO\Services\Core\OptionsRegistry;

defined('ABSPATH') || exit;

use VNSPO\Services\Admin\Views\Cards\AdvancedCacheCard;
use VNSPO\Services\Admin\Views\Cards\AdvancedDatabaseCard;
use VNSPO\Services\Admin\Views\Cards\AdvancedSecurityCard;
use VNSPO\Services\Admin\Views\Cards\SmartCleanupCard;

class AdminPage
{
    use AdminPageTabsTrait;

    private $tabs = array(
        'dashboard'   => 'Dashboard',
        'performance'=> 'Performance',
        'cleanup'    => 'Cleanup',
        'media'      => 'Media',
        'images'     => 'Image Optimizer',
        'cache'      => 'Cache',
        'fonts'      => 'Fonts',
        'database'   => 'Database',
        'security'   => 'Security',
        'advanced'   => 'Advanced',
        'cloudflare' => 'Edge',
        'community'  => 'Community',
        'alonet'     => 'AloNet',
        'tools'      => 'Tools',
        'pro'        => 'Pro',
    );

    /**
     * Get all option keys from OptionsRegistry.
     * This replaces the static $all_options array.
     *
     * @return array
     */
    private function getAllOptions()
    {
        return OptionsRegistry::keys();
    }

    private function getScoreOptionKeys()
    {
        $whitelist = array(
            'page_cache',
            'browser_cache',
            'minify_html',
            'font_display_swap',
            'lazy_load',
            'lazy_iframes',
            'youtube_lazy',
            'disable_emojis',
            'disable_embeds',
            'smart_cleanup_head',
            'disable_dashicons',
            'disable_jquery_migrate',
            'defer_js',
            'interaction_delay_v2',
            'fast_llms_txt',
            'fix_img_dimensions',
            'fix_touch_targets',
            'fix_empty_links',
            'htaccess_gzip',
            'htaccess_expires',
            'htaccess_etag',
            'woo_optimize',
            'security_headers_enabled',
        );

        $registry = OptionsRegistry::all();
        $keys     = array();
        foreach ($whitelist as $key) {
            if (isset($registry[$key]) && empty($registry[$key]['standalone'])) {
                $keys[] = $key;
            }
        }

        return $keys;
    }

    /**
     * Count all boolean toggles exposed in the Free dashboard (for accurate X/Y active display).
     */
    private function getAllDashboardBoolOptionKeys()
    {
        $keys = array();
        foreach (OptionsRegistry::all() as $key => $def) {
            $type = ! empty($def['type']) ? $def['type'] : 'bool';
            if ($type !== 'bool' || ! empty($def['standalone'])) {
                continue;
            }
            if (strpos($key, 'cloudflare_') === 0 || strpos($key, 'varnish_') === 0 || $key === 'community_cdn') {
                continue;
            }
            $keys[] = $key;
        }
        return $keys;
    }

    public function boot()
    {
        \add_action('admin_menu', array($this, 'addAdminMenu'), 5);
        \add_action('admin_enqueue_scripts', array($this, 'enqueueAssets'));
        \add_action('admin_init', array($this, 'handleActions'));
        \add_action('wp_ajax_vnspo_save_toggle', array($this, 'ajaxSaveToggle'));
        \add_action('wp_ajax_vnspo_get_stats', array($this, 'ajaxGetStats'));
        \add_action('wp_ajax_vnspo_clear_cache', array($this, 'ajaxClearCache'));
        \add_action('wp_ajax_vnspo_db_action', array($this, 'ajaxDbAction'));
        \add_action('wp_ajax_vnspo_enable_all', array($this, 'ajaxEnableAll'));
        \add_action('wp_ajax_vnspo_measure_ttfb', array($this, 'ajaxMeasureTtfb'));
        \add_action('wp_ajax_vnspo_advanced_action', array($this, 'ajaxAdvancedAction'));
        \add_action('wp_ajax_vnspo_db_bulk', array($this, 'ajaxDbBulk'));
        \add_action('wp_ajax_vnspo_sync_ota_policy', array($this, 'ajaxSyncOtaPolicy'));
        \add_action('wp_ajax_vnspo_scan_oversized_images', array($this, 'ajaxScanOversizedImages'));
        \add_action('wp_ajax_vnspo_compress_single_image', array($this, 'ajaxCompressSingleImage'));
        \add_action('wp_ajax_vnspo_detect_import_sources', array($this, 'ajaxDetectImportSources'));
        \add_action('wp_ajax_vnspo_import_competitor_settings', array($this, 'ajaxImportCompetitorSettings'));
        \add_action('wp_ajax_vnspo_rum_beacon', array($this, 'ajaxRumBeacon'));
        \add_action('wp_ajax_nopriv_vnspo_rum_beacon', array($this, 'ajaxRumBeacon'));
        \add_action('wp_ajax_vnspo_rollback_latest', array($this, 'ajaxRollbackLatest'));
        \add_action('wp_ajax_vnspo_cwv_report', array($this, 'ajaxCwvReport'));
        \add_action('wp_ajax_vnspo_preview_url', array($this, 'ajaxPreviewUrl'));
        \add_action('wp_ajax_vnspo_apply_preset', array($this, 'ajaxApplyPreset'));
        \add_action('wp_ajax_vnspo_toggle_ui_mode', array($this, 'ajaxToggleUiMode'));
        \add_action('wp_ajax_vnspo_clear_auto_heal_exclusions', array($this, 'ajaxClearAutoHealExclusions'));
        \add_action('wp_ajax_vnspo_reset_priority_elements', array($this, 'ajaxResetPriorityElements'));
        \add_action('wp_footer', array($this, 'renderFrontendRumBeacon'), 99);
        \add_action('vnspo_ota_policy_cron', array($this, 'syncOtaPolicyFromEdge'));
        // Older releases scheduled this external request without an opt-in.
        // Keep policy refresh administrator-initiated and remove legacy events.
        \wp_clear_scheduled_hook('vnspo_ota_policy_cron');
        \add_action('admin_post_vnspo_save_settings', array($this, 'handleSettingsSave'));
    }

    public function addAdminMenu()
    {
        $menu_title = (string) \apply_filters('vnspo_menu_title', __('VN Speed Optimizer', 'vn-speed-optimizer'));
        \add_menu_page(
            $menu_title,
            $menu_title,
            'manage_options',
            'vn-speed-optimizer',
            array($this, 'renderPage'),
            'dashicons-performance',
            100
        );

        // Backward-compatible hidden aliases for older wizard/settings links.
        \add_submenu_page(
            null,
            __('VN Speed Optimizer', 'vn-speed-optimizer'),
            __('VN Speed Optimizer', 'vn-speed-optimizer'),
            'manage_options',
            'vnspo-dashboard',
            array($this, 'renderPage')
        );

        \add_submenu_page(
            null,
            __('VN Speed Optimizer Settings', 'vn-speed-optimizer'),
            __('VN Speed Optimizer Settings', 'vn-speed-optimizer'),
            'manage_options',
            'vnspo-settings',
            array($this, 'renderPage')
        );
    }

    public function handleActions()
    {
        // Enable All
        if (isset($_POST['vnspo_enable_all']) && '1' === $_POST['vnspo_enable_all']) {
            $nonce = isset($_POST['vnspo_enable_all_nonce']) ? \sanitize_text_field(\wp_unslash($_POST['vnspo_enable_all_nonce'])) : '';
            if (\wp_verify_nonce($nonce, 'vnspo_enable_all_action') && \current_user_can('manage_options')) {
                $registry     = \VNSPO\Services\Core\OptionsRegistry::all();
                $all_settings = \get_option('vnspo_options', array());
                $safe_keys    = \array_flip($this->getScoreOptionKeys());
                $preserve     = array('object_cache_enabled', 'vnspeed_edge_metrics_consent', 'vnspeed_edge_asset_consent');
                foreach ($registry as $key => $def) {
                    $type = !empty($def['type']) ? $def['type'] : 'bool';
                    if ('bool' === $type && empty($def['standalone']) && !in_array($key, $preserve, true)) {
                        $all_settings[$key] = isset($safe_keys[$key]) ? 1 : 0;
                    }
                }
                foreach ($this->getScoreOptionKeys() as $key) {
                    $all_settings[$key] = 1;
                }
                \update_option('vnspo_options', $all_settings);
                \do_action('vnspo_flush_cache');

                if (class_exists('VNSPO\\Services\\System\\Security\\ImmutableLog')) {
                    try {
                        $logger = new \VNSPO\Services\System\Security\ImmutableLog();
                        $logger->log('enable_all', '1-Click Optimization', \get_current_user_id());
                    } catch (\Throwable $e) {}
                }

                \wp_safe_redirect(\add_query_arg('vnspo-enabled', '1', \admin_url('admin.php?page=vn-speed-optimizer')));
                exit;
            }
        }

        // Clear Cache
        if (isset($_POST['vnspo_clear_cache']) && '1' === $_POST['vnspo_clear_cache']) {
            $nonce = isset($_POST['vnspo_clear_cache_nonce']) ? \sanitize_text_field(\wp_unslash($_POST['vnspo_clear_cache_nonce'])) : '';
            if (\wp_verify_nonce($nonce, 'vnspo_flush_cache') && \current_user_can('manage_options')) {
                \do_action('vnspo_flush_cache');

                if (class_exists('VNSPO\\Services\\System\\Security\\ImmutableLog')) {
                    try {
                        $logger = new \VNSPO\Services\System\Security\ImmutableLog();
                        $logger->log('clear_cache', 'Manual Cache Flush', \get_current_user_id());
                    } catch (\Throwable $e) {}
                }

                \wp_safe_redirect(\add_query_arg('vnspo-cleared', '1', \admin_url('admin.php?page=vn-speed-optimizer')));
                exit;
            }
        }
    }

    public function handleSettingsSave()
    {
        if (!\current_user_can('manage_options')) {
            \wp_die('Unauthorized');
        }

        $nonce = isset($_POST['vnspo_settings_nonce']) ? \sanitize_text_field(\wp_unslash($_POST['vnspo_settings_nonce'])) : '';
        if (!\wp_verify_nonce($nonce, 'vnspo_settings_action')) {
            \wp_die('Invalid nonce');
        }

        $options  = \get_option('vnspo_options', array());
        $registry = \VNSPO\Services\Core\OptionsRegistry::all();

        foreach ($registry as $key => $def) {
            if (! empty($def['standalone'])) {
                continue; // handled separately
            }

            $type = ! empty($def['type']) ? $def['type'] : 'bool';

            if ($type === 'bool') {
                $options[$key] = isset($_POST['vnspo_options'][$key]) ? 1 : 0;
            } elseif ($type === 'int') {
                $options[$key] = isset($_POST['vnspo_options'][$key])
                    ? intval($_POST['vnspo_options'][$key])
                    : (isset($def['default']) ? intval($def['default']) : 0);
            } else {
                // string — select, text, textarea
                $options[$key] = isset($_POST['vnspo_options'][$key])
                    ? \sanitize_text_field((string) \wp_unslash($_POST['vnspo_options'][$key]))
                    : (isset($def['default']) ? $def['default'] : '');
            }
        }

        \update_option('vnspo_options', $options);

        if (class_exists('VNSPO\\Services\\System\\Security\\ImmutableLog')) {
            try {
                $logger = new \VNSPO\Services\System\Security\ImmutableLog();
                $logger->log('settings_saved', 'Settings Saved', \get_current_user_id());
            } catch (\Throwable $e) {}
        }

        \wp_safe_redirect(\add_query_arg('settings-updated', '1', \admin_url('admin.php?page=vn-speed-optimizer')));
        exit;
    }

    public function ajaxSaveToggle()
    {
        \check_ajax_referer('vnspo_toggle', 'nonce');

        if (!\current_user_can('manage_options')) {
            \wp_send_json_error(array('message' => 'Unauthorized'));
        }

        $option_input = isset($_POST['option']) && is_scalar($_POST['option'])
            ? (string) \wp_unslash($_POST['option'])
            : '';
        $option = \sanitize_key($option_input);

        if (empty($option)) {
            \wp_send_json_error(array('message' => 'Missing option name'));
        }

        $registry = OptionsRegistry::all();
        if (!isset($registry[$option])) {
            \wp_send_json_error(array('message' => 'Unknown option'), 400);
            return;
        }
        $option_type = isset($registry[$option]['type']) ? (string) $registry[$option]['type'] : 'bool';
        if ('bool' !== $option_type) {
            \wp_send_json_error(array('message' => 'Unsupported option'));
        }
        $raw_value = isset($_POST['value']) && is_scalar($_POST['value']) ? (string) \wp_unslash($_POST['value']) : '';
        if ('url' === $option_type) {
            $value = \esc_url_raw(\trim($raw_value));
        } elseif ('string' === $option_type) {
            $value = \sanitize_text_field($raw_value);
        } else {
            $value = intval($raw_value) === 1 ? 1 : 0;
        }

        $consent_options = array('vnspeed_edge_metrics_consent', 'vnspeed_edge_asset_consent');
        $consent_sync_pending = false;
        if (in_array($option, $consent_options, true)) {
            $has_edge_cred = '' !== (string) \get_option('vnspeed_edge_site_credential', '');
            $is_opt_in = 1 === $value;

            // Asset sharing still requires Edge pairing; public metrics radar can be toggled independently.
            if ($is_opt_in && 'vnspeed_edge_asset_consent' === $option && !$has_edge_cred) {
                \wp_send_json_error(array('message' => __('Pair this site with Cloudflare Edge before enabling community asset sharing.', 'vn-speed-optimizer')));
            }

            if ('vnspeed_edge_metrics_consent' === $option) {
                $request_id = \function_exists('wp_generate_uuid4')
                    ? (string) \wp_generate_uuid4()
                    : \bin2hex(\random_bytes(16));
                $request_id = \str_replace('-', '', $request_id);
                \update_option('vnspeed_edge_metrics_request_id', $request_id, false);

                // Opt-out stops collection immediately; the remote revoke can be retried.
                if (!$is_opt_in) {
                    \update_option($option, false, false);
                    \update_option('vnspeed_edge_metrics_sync_pending', true, false);
                }
            } elseif (!$is_opt_in) {
                // Never keep public asset sharing enabled locally while revocation is pending.
                \update_option($option, false, false);
            }

            if ($has_edge_cred) {
                $brain_client = new \VNSPO\Services\Cloud\BrainClient();
                $consent_field = 'vnspeed_edge_metrics_consent' === $option ? 'metrics_consent' : 'assets_consent';
                $expected_request_id = 'vnspeed_edge_metrics_consent' === $option
                    ? (string) \get_option('vnspeed_edge_metrics_request_id', '')
                    : null;
                $consent_result = $brain_client->updateSharingConsent($consent_field, $is_opt_in, $expected_request_id);
                if (\is_wp_error($consent_result)) {
                    if ($is_opt_in) {
                        \wp_send_json_error(array('message' => $consent_result->get_error_message()));
                    }
                    $consent_sync_pending = true;
                } elseif ('vnspeed_edge_metrics_consent' === $option) {
                    \delete_option('vnspeed_edge_metrics_sync_pending');
                    \wp_clear_scheduled_hook('vnspeed_retry_metrics_revocation');
                }
            } elseif (!$is_opt_in) {
                // Keep a queued revoke for metrics if the site was unpaired during opt-out.
                $consent_sync_pending = 'vnspeed_edge_metrics_consent' === $option;
            }

            if ($consent_sync_pending && 'vnspeed_edge_metrics_consent' === $option
                && !\wp_next_scheduled('vnspeed_retry_metrics_revocation')) {
                \wp_schedule_single_event(\time() + 300, 'vnspeed_retry_metrics_revocation');
            }

            // Persist an opt-in only after the remote service returned a confirmed success.
            if ($is_opt_in) {
                \update_option($option, true, false);
            }
        }

        $allowed_options = array_fill_keys(
            array('vnspeed_edge_metrics_consent', 'vnspeed_edge_asset_consent', 'community_threat_shield_enabled'),
            true
        );
        foreach (OptionsRegistry::all() as $registered_option => $definition) {
            $type = ! empty($definition['type']) ? $definition['type'] : 'bool';
            if (in_array($type, array('bool', 'url', 'string'), true) && empty($definition['standalone'])) {
                $allowed_options[$registered_option] = true;
            }
        }

        if (! isset($allowed_options[$option])) {
            \wp_send_json_error(array('message' => 'Unsupported option'));
        }

        $options = \get_option('vnspo_options', array());
        if (\is_array($options) && 1 === (int) $value && \in_array($option, array('delay_js', 'rucss', 'minify_js', 'minify_css', 'defer_js'), true)) {
            SafePreviewRollback::saveCheckpoint($options, $option);
        }

        // Handle special options & keep community opt-in state mirrored cleanly
        $options[$option] = $value;
        if ('security_headers_enabled' === $option) {
            $options['smart_security_headers'] = $value;
        }
        \update_option('vnspo_options', $options);

        if (in_array($option, array('vnspeed_edge_metrics_consent', 'vnspeed_edge_asset_consent', 'community_acceleration', 'community_cdn'), true)) {
            \delete_transient('vnspo_community_mesh_status_v3');
        }

        if (class_exists('VNSPO\\Services\\System\\Security\\ImmutableLog')) {
            try {
                $logger = new \VNSPO\Services\System\Security\ImmutableLog();
                $logger->log('toggle_' . $option, $value ? 'Enabled' : 'Disabled', \get_current_user_id());
            } catch (\Throwable $e) {}
        }

        $score = $this->calculateScore($options);
        $this->recordActivity('setting_toggled', $option . ($value ? ': on' : ': off'));

        \wp_send_json_success(array(
            'option' => $option,
            'value' => $value,
            'consent_sync_pending' => $consent_sync_pending,
            'score' => $score,
            'total' => count($this->getAllOptions()),
        ));
    }

    public function ajaxGetStats()
    {
        \check_ajax_referer('vnspo_toggle', 'nonce');

        if (!\current_user_can('manage_options')) {
            \wp_send_json_error(array('message' => 'Unauthorized'));
        }

        $options = \get_option('vnspo_options', array());
        $score = $this->calculateScore($options);

        $upload_dir = \wp_upload_dir();
        $cache_dir = $upload_dir['basedir'] . '/vnspo-cache/';
        $cache_count = is_dir($cache_dir) ? count(glob($cache_dir . '*.html')) : 0;

        \wp_send_json_success(array(
            'score' => $score,
            'total' => count($this->getAllOptions()),
            'cache_count' => $cache_count,
        ));
    }

    public function ajaxClearCache()
    {
        \check_ajax_referer('vnspo_toggle', 'nonce');

        if (!\current_user_can('manage_options')) {
            \wp_send_json_error(array('message' => 'Unauthorized'));
        }

        \do_action('vnspo_flush_cache');
        \delete_transient('vnspo_community_mesh_status_v3');
        \delete_transient('vnspo_local_edge_pops_v1');

        \wp_send_json_success(array('message' => 'Cache cleared successfully'));
    }

    public function ajaxScanOversizedImages()
    {
        \check_ajax_referer('vnspo_toggle', 'nonce');

        if (!\current_user_can('manage_options')) {
            \wp_send_json_error(array('message' => 'Unauthorized'));
        }

        if (!class_exists('\VNSPO\Services\Media\ImageOptimizer')) {
            \wp_send_json_error(array('message' => 'ImageOptimizer service unavailable'));
        }

        $search = isset($_POST['search']) && is_scalar($_POST['search'])
            ? \sanitize_text_field((string) \wp_unslash($_POST['search']))
            : '';
        $scan = \VNSPO\Services\Media\ImageOptimizer::scanOversizedImages(81920, 30, $search);
        \wp_send_json_success($scan);
    }

    public function ajaxCompressSingleImage()
    {
        \check_ajax_referer('vnspo_toggle', 'nonce');

        if (!\current_user_can('manage_options')) {
            \wp_send_json_error(array('message' => 'Unauthorized'));
        }

        $rel_path = isset($_POST['rel_path']) && is_scalar($_POST['rel_path'])
            ? \sanitize_text_field((string) \wp_unslash($_POST['rel_path']))
            : '';
        if ('' === $rel_path) {
            \wp_send_json_error(array('message' => 'Missing file path'));
        }

        if (!class_exists('\VNSPO\Services\Media\ImageOptimizer')) {
            \wp_send_json_error(array('message' => 'ImageOptimizer service unavailable'));
        }

        $result = \VNSPO\Services\Media\ImageOptimizer::compressSingleUploadFile($rel_path, 75);
        if (\is_wp_error($result)) {
            \wp_send_json_error(array('message' => $result->get_error_message()));
        }

        \wp_send_json_success($result);
    }

    public function ajaxDetectImportSources()
    {
        \check_ajax_referer('vnspo_toggle', 'nonce');

        if (!\current_user_can('manage_options')) {
            \wp_send_json_error(array('message' => 'Unauthorized'));
        }

        if (!class_exists('\VNSPO\Services\System\SettingsImporter')) {
            \wp_send_json_error(array('message' => 'SettingsImporter unavailable'));
        }

        \wp_send_json_success(array(
            'sources' => \VNSPO\Services\System\SettingsImporter::detectSources(),
        ));
    }

    public function ajaxImportCompetitorSettings()
    {
        \check_ajax_referer('vnspo_toggle', 'nonce');

        if (!\current_user_can('manage_options')) {
            \wp_send_json_error(array('message' => 'Unauthorized'));
        }

        $source_id = isset($_POST['source_id']) && is_scalar($_POST['source_id'])
            ? \sanitize_key((string) \wp_unslash($_POST['source_id']))
            : '';
        $deactivate = !empty($_POST['deactivate']) && '1' === (string) $_POST['deactivate'];

        if ('' === $source_id) {
            \wp_send_json_error(array('message' => 'Missing competitor source ID'));
        }

        if (!class_exists('\VNSPO\Services\System\SettingsImporter')) {
            \wp_send_json_error(array('message' => 'SettingsImporter unavailable'));
        }

        $result = \VNSPO\Services\System\SettingsImporter::importFromSource($source_id, $deactivate);
        if (\is_wp_error($result)) {
            \wp_send_json_error(array('message' => $result->get_error_message()));
        }

        \wp_send_json_success($result);
    }

    public function ajaxDbAction()
    {
        \check_ajax_referer('vnspo_toggle', 'nonce');

        if (!\current_user_can('manage_options')) {
            \wp_send_json_error(array('message' => 'Unauthorized'));
        }

        $action = isset($_POST['db_action']) ? \sanitize_key($_POST['db_action']) : '';
        $result = array('message' => 'Unknown action');

        switch ($action) {
            case 'clean_revisions':
                global $wpdb;
                // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Static DELETE on core table, no user input.
                $count = $wpdb->query("DELETE FROM {$wpdb->posts} WHERE post_type = 'revision'");
                // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
                $wpdb->query("DELETE pm FROM {$wpdb->postmeta} pm LEFT JOIN {$wpdb->posts} wp ON wp.ID = pm.post_id WHERE wp.ID IS NULL");
                $result = array('message' => sprintf('Deleted %d revisions and cleaned orphaned postmeta', (int) $count));
                break;
            case 'clean_transients':
                global $wpdb;
                // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Static LIKE patterns, no user input.
                $count = $wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE '_transient_%' OR option_name LIKE '_site_transient_%'");
                $result = array('message' => sprintf('Deleted %d transients', (int) $count));
                break;
            case 'optimize_tables':
                global $wpdb;
                // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- OPTIMIZE TABLE trên bảng core WP, không có input.
                $wpdb->query("OPTIMIZE TABLE {$wpdb->posts}, {$wpdb->comments}, {$wpdb->options}, {$wpdb->postmeta}, {$wpdb->commentmeta}");
                $result = array('message' => 'Tables optimized');
                break;
        }

        \wp_send_json_success($result);
    }

    public function ajaxDbBulk()
    {
        \check_ajax_referer('vnspo_toggle', 'nonce');

        if (!\current_user_can('manage_options')) {
            \wp_send_json_error(array('message' => 'Unauthorized'));
        }

        $action = isset($_POST['bulk_action']) ? \sanitize_key($_POST['bulk_action']) : '';
        $result = array('message' => 'Unknown action', 'count' => 0);

        global $wpdb;

        switch ($action) {
            case 'clean_revisions':
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.PreparedSQL.NotPrepared
                $count = $wpdb->query("DELETE FROM {$wpdb->posts} WHERE post_type = 'revision'");
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.PreparedSQL.NotPrepared
                $wpdb->query("DELETE pm FROM {$wpdb->postmeta} pm LEFT JOIN {$wpdb->posts} wp ON wp.ID = pm.post_id WHERE wp.ID IS NULL");
                $result = array('message' => sprintf('Deleted %d revisions (orphaned postmeta cleaned)', (int) $count), 'count' => (int) $count);
                break;

            case 'clean_auto_drafts':
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.PreparedSQL.NotPrepared
                $count = $wpdb->query("DELETE FROM {$wpdb->posts} WHERE post_status = 'auto-draft'");
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.PreparedSQL.NotPrepared
                $wpdb->query("DELETE pm FROM {$wpdb->postmeta} pm LEFT JOIN {$wpdb->posts} wp ON wp.ID = pm.post_id WHERE wp.ID IS NULL");
                $result = array('message' => sprintf('Deleted %d auto-drafts (orphaned postmeta cleaned)', (int) $count), 'count' => (int) $count);
                break;

            case 'clean_trashed_posts':
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.PreparedSQL.NotPrepared
                $count = $wpdb->query("DELETE FROM {$wpdb->posts} WHERE post_status = 'trash'");
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.PreparedSQL.NotPrepared
                $wpdb->query("DELETE pm FROM {$wpdb->postmeta} pm LEFT JOIN {$wpdb->posts} wp ON wp.ID = pm.post_id WHERE wp.ID IS NULL");
                $result = array('message' => sprintf('Deleted %d trashed posts (orphaned postmeta cleaned)', (int) $count), 'count' => (int) $count);
                break;

            case 'clean_spam_comments':
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.PreparedSQL.NotPrepared
                $count = $wpdb->query("DELETE FROM {$wpdb->comments} WHERE comment_approved = 'spam'");
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.PreparedSQL.NotPrepared
                $wpdb->query("DELETE cm FROM {$wpdb->commentmeta} cm LEFT JOIN {$wpdb->comments} c ON c.comment_ID = cm.comment_id WHERE c.comment_ID IS NULL");
                $result = array('message' => sprintf('Deleted %d spam comments (orphaned commentmeta cleaned)', (int) $count), 'count' => (int) $count);
                break;

            case 'clean_trashed_comments':
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.PreparedSQL.NotPrepared
                $count = $wpdb->query("DELETE FROM {$wpdb->comments} WHERE comment_approved IN ('trash','post-trashed')");
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.PreparedSQL.NotPrepared
                $wpdb->query("DELETE cm FROM {$wpdb->commentmeta} cm LEFT JOIN {$wpdb->comments} c ON c.comment_ID = cm.comment_id WHERE c.comment_ID IS NULL");
                $result = array('message' => sprintf('Deleted %d trashed comments (orphaned commentmeta cleaned)', (int) $count), 'count' => (int) $count);
                break;

            case 'clean_transients':
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.PreparedSQL.NotPrepared
                $count = $wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE '_transient_%' OR option_name LIKE '_site_transient_%'");
                $result = array('message' => sprintf('Deleted %d transients', (int) $count), 'count' => (int) $count);
                break;

            case 'optimize_tables':
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.PreparedSQL.NotPrepared
                $wpdb->query("OPTIMIZE TABLE {$wpdb->posts}, {$wpdb->comments}, {$wpdb->options}, {$wpdb->postmeta}, {$wpdb->commentmeta}");
                $result = array('message' => 'Tables optimized', 'count' => 0);
                break;

            case 'clean_all':
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.PreparedSQL.NotPrepared
                $r1 = $wpdb->query("DELETE FROM {$wpdb->posts} WHERE post_type = 'revision'");
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.PreparedSQL.NotPrepared
                $r2 = $wpdb->query("DELETE FROM {$wpdb->posts} WHERE post_status = 'auto-draft'");
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.PreparedSQL.NotPrepared
                $wpdb->query("DELETE pm FROM {$wpdb->postmeta} pm LEFT JOIN {$wpdb->posts} wp ON wp.ID = pm.post_id WHERE wp.ID IS NULL");
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.PreparedSQL.NotPrepared
                $r3 = $wpdb->query("DELETE FROM {$wpdb->comments} WHERE comment_approved IN ('spam','trash','post-trashed')");
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.PreparedSQL.NotPrepared
                $wpdb->query("DELETE cm FROM {$wpdb->commentmeta} cm LEFT JOIN {$wpdb->comments} c ON c.comment_ID = cm.comment_id WHERE c.comment_ID IS NULL");
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.PreparedSQL.NotPrepared
                $r4 = $wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE '_transient_%' OR option_name LIKE '_site_transient_%'");
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.PreparedSQL.NotPrepared
                $wpdb->query("OPTIMIZE TABLE {$wpdb->posts}, {$wpdb->comments}, {$wpdb->options}, {$wpdb->postmeta}, {$wpdb->commentmeta}");

                // Clean Action Scheduler tables (common culprit behind 500MB+ WP databases)
                $as_logs_table    = esc_sql($wpdb->prefix . 'actionscheduler_logs');
                $as_actions_table = esc_sql($wpdb->prefix . 'actionscheduler_actions');
                $r5               = 0;
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
                if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($as_logs_table))) === $as_logs_table) {
                    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter
                    $r5 += (int) $wpdb->query("DELETE FROM `{$as_logs_table}`");
                    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter
                    $wpdb->query("OPTIMIZE TABLE `{$as_logs_table}`");
                }
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
                if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($as_actions_table))) === $as_actions_table) {
                    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter
                    $r5 += (int) $wpdb->query("DELETE FROM `{$as_actions_table}` WHERE status IN ('complete', 'failed', 'canceled')");
                    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter
                    $wpdb->query("OPTIMIZE TABLE `{$as_actions_table}`");
                }

                // Truncate oversized PHP error_log / debug.log files (> 5 MB)
                $freed_log_bytes = 0;
                $log_candidates  = array(
                    ABSPATH . 'error_log',
                    ABSPATH . 'wp-admin/error_log',
                    WP_CONTENT_DIR . '/debug.log',
                );
                foreach ($log_candidates as $log_file) {
                    if (is_file($log_file) && \wp_is_writable($log_file)) {
                        $fsize = (int) @filesize($log_file);
                        if ($fsize > 5 * 1024 * 1024 && false !== @file_put_contents($log_file, '')) {
                            $freed_log_bytes += $fsize;
                        }
                    }
                }
                if ($freed_log_bytes > 0) {
                    $prev_cleaned = (float) \get_option('vnspo_db_cleaned_mb', 0);
                    \update_option('vnspo_db_cleaned_mb', round($prev_cleaned + ($freed_log_bytes / 1048576), 2), false);
                }

                $total  = (int) $r1 + (int) $r2 + (int) $r3 + (int) $r4 + (int) $r5;
                $result = array(
                    'message' => sprintf(
                        'Cleaned everything! Deleted %1$d items (including transients/ActionScheduler logs), optimized tables%2$s.',
                        $total,
                        $freed_log_bytes > 0 ? sprintf(', freed %s MB from log files', round($freed_log_bytes / 1048576, 1)) : ''
                    ),
                    'count' => $total,
                );
                break;
        }

        \wp_send_json_success($result);
    }

    public function ajaxAdvancedAction()
    {
        \check_ajax_referer('vnspo_toggle', 'nonce');

        if (!\current_user_can('manage_options')) {
            \wp_send_json_error(array('message' => 'Unauthorized'));
        }

        $action = isset($_POST['adv_action']) ? \sanitize_key($_POST['adv_action']) : '';

        switch ($action) {
            case 'flush_htaccess':
                if (class_exists('VNSPO\\Services\\Optimization\\System\\HtaccessManager')) {
                    $ht = new \VNSPO\Services\Optimization\System\HtaccessManager();
                    if ($ht->syncRules()) {
                        \wp_send_json_success(array('message' => '.htaccess rules updated successfully.'));
                    }
                    \wp_send_json_error(array('message' => 'Could not write VNSPO rules to .htaccess. Check rewrite support, file permissions, and conflicts with another page-cache owner.'));
                } else {
                    \wp_send_json_error(array('message' => 'HtaccessManager not found.'));
                }
                break;

            case 'trigger_preload':
                if (class_exists('VNSPO\\Services\\Optimization\\Preload\\PreloadQueue')) {
                    $pq = new \VNSPO\Services\Optimization\Preload\PreloadQueue();
                    $pq->triggerFullPreload();
                    \wp_send_json_success(array('message' => 'Preload started. Check the preload queue for status.'));
                } else {
                    \wp_send_json_error(array('message' => 'PreloadQueue not found.'));
                }
                break;

            case 'cancel_preload':
                if (class_exists('VNSPO\\Services\\Optimization\\Preload\\PreloadQueue')) {
                    $pq = new \VNSPO\Services\Optimization\Preload\PreloadQueue();
                    $pq->clearQueue();
                    \wp_send_json_success(array('message' => 'Preload queue cleared.'));
                } else {
                    \wp_send_json_error(array('message' => 'PreloadQueue not found.'));
                }
                break;

            default:
                \wp_send_json_error(array('message' => 'Unknown action: ' . $action));
        }
    }

    public function ajaxEnableAll()
    {
        \check_ajax_referer('vnspo_toggle', 'nonce');

        if (!\current_user_can('manage_options')) {
            \wp_send_json_error(array('message' => 'Unauthorized'));
        }

        $all_settings = \get_option('vnspo_options', array());
        $registry     = \VNSPO\Services\Core\OptionsRegistry::all();
        $safe_keys    = \array_flip($this->getScoreOptionKeys());
        $preserve     = array('object_cache_enabled', 'vnspeed_edge_metrics_consent', 'vnspeed_edge_asset_consent');

        foreach ($registry as $key => $def) {
            $type = !empty($def['type']) ? $def['type'] : 'bool';
            if ('bool' === $type && empty($def['standalone']) && !in_array($key, $preserve, true)) {
                $all_settings[$key] = isset($safe_keys[$key]) ? 1 : 0;
            }
        }

        foreach ($this->getScoreOptionKeys() as $key) {
            $all_settings[$key] = 1;
        }
        $all_settings['smart_security_headers'] = 1;

        \update_option('vnspo_options', $all_settings);
        \do_action('vnspo_flush_cache');

        if (class_exists('VNSPO\\Services\\System\\Security\\ImmutableLog')) {
            try {
                $logger = new \VNSPO\Services\System\Security\ImmutableLog();
                $logger->log('enable_all', '1-Click Optimization', \get_current_user_id());
            } catch (\Throwable $e) {}
        }

        $score = $this->calculateScore($all_settings);
        $this->recordActivity('recommended_setup', $score . '%');

        \wp_send_json_success(array(
            'message' => __('Recommended safe optimizations enabled', 'vn-speed-optimizer'),
            'score'   => $score,
            'total'   => count($this->getAllOptions()),
        ));
    }

    /**
     * Record a real admin/optimization event (max 8 entries).
     */
    private function recordActivity($type, $detail = '')
    {
        $log = \get_option('vnspo_activity_log', array());
        if (!is_array($log)) {
            $log = array();
        }
        array_unshift($log, array(
            'type'   => \sanitize_key((string) $type),
            'detail' => \sanitize_text_field((string) $detail),
            'time'   => time(),
        ));
        $log = array_slice($log, 0, 8);
        \update_option('vnspo_activity_log', $log, false);
    }

    /**
     * Detect which Page Cache layer is actually active on disk.
     *
     * @return array{label:string,active:bool}
     */
    private function getCacheLayerStatus($options)
    {
        if (empty($options['page_cache'])) {
            return array(
                'label'  => __('Page Cache disabled', 'vn-speed-optimizer'),
                'active' => false,
            );
        }

        $htaccess_path = \defined('ABSPATH') ? ABSPATH . '.htaccess' : '';
        if ($htaccess_path && is_readable($htaccess_path)) {
            $ht = @file_get_contents($htaccess_path);
            if (is_string($ht) && strpos($ht, 'BEGIN VN Speed Optimizer') !== false) {
                return array(
                    'label'  => __('Zero-PHP (.htaccess)', 'vn-speed-optimizer'),
                    'active' => true,
                );
            }
        }

        $dropin_path = \defined('WP_CONTENT_DIR') ? WP_CONTENT_DIR . '/advanced-cache.php' : '';
        if ($dropin_path && is_readable($dropin_path)) {
            $dp = @file_get_contents($dropin_path);
            if (is_string($dp) && strpos($dp, 'VNSPO') !== false) {
                return array(
                    'label'  => __('Drop-in (advanced-cache.php)', 'vn-speed-optimizer'),
                    'active' => true,
                );
            }
        }

        return array(
            'label'  => __('PHP Page Cache', 'vn-speed-optimizer'),
            'active' => true,
        );
    }

    /**
     * Collect representative public URLs on this site for multi-page TTFB measurement.
     *
     * @return array<int, array{label:string,url:string}>
     */
    private function getBenchmarkTargets()
    {
        $targets = array(
            array(
                'key'   => 'homepage',
                'label' => __('Homepage', 'vn-speed-optimizer'),
                'url'   => \home_url('/'),
            ),
        );

        $posts = \get_posts(array(
            'numberposts'      => 1,
            'post_status'      => 'publish',
            'post_type'        => 'post',
            'no_found_rows'    => true,
        ));
        if (!empty($posts[0])) {
            $post_url = \get_permalink($posts[0]);
            if ($post_url) {
                $targets[] = array(
                    'key'   => 'latest_post',
                    'label' => __('Latest Post', 'vn-speed-optimizer'),
                    'url'   => $post_url,
                );
            }
        }

        if (\function_exists('wc_get_page_id')) {
            $shop_id = (int) \wc_get_page_id('shop');
            if ($shop_id > 0) {
                $shop_url = \get_permalink($shop_id);
                if ($shop_url) {
                    $targets[] = array(
                        'key'   => 'shop',
                        'label' => __('Shop', 'vn-speed-optimizer'),
                        'url'   => $shop_url,
                    );
                }
            }
        }
        if (count($targets) < 3) {
            $cats = \get_categories(array('number' => 1, 'hide_empty' => true));
            if (!empty($cats[0])) {
                $cat_url = \get_category_link($cats[0]->term_id);
                if ($cat_url && !\is_wp_error($cat_url)) {
                    $targets[] = array(
                        'key'   => 'category',
                        'label' => __('Category', 'vn-speed-optimizer'),
                        'url'   => $cat_url,
                    );
                }
            }
        }

        return $targets;
    }

    /**
     * Translate benchmark page label dynamically based on current admin locale.
     */
    private function getBenchmarkPageLabel($pg)
    {
        $key = isset($pg['key']) ? (string) $pg['key'] : '';
        $map = array(
            'homepage'    => __('Homepage', 'vn-speed-optimizer'),
            'latest_post' => __('Latest Post', 'vn-speed-optimizer'),
            'shop'        => __('Shop', 'vn-speed-optimizer'),
            'category'    => __('Category', 'vn-speed-optimizer'),
        );
        if (isset($map[$key])) {
            return $map[$key];
        }
        return isset($pg['label']) ? (string) $pg['label'] : '';
    }

    /**
     * Translate speed recommendation key dynamically based on current admin locale.
     */
    private function getSpeedTipText($tip_key)
    {
        $map = array(
            'cache_off'   => __('Page Cache is currently off — enable Page Cache to serve static HTML directly.', 'vn-speed-optimizer'),
            'slow_cached' => __('Cached response is above 150 ms — enable Zero-PHP (.htaccess) or Drop-in (advanced-cache.php) to bypass WordPress boot.', 'vn-speed-optimizer'),
            'slow_origin' => __('Uncached Origin TTFB exceeds 600 ms — enable Preload Queue so first-time visitors hit warm cache.', 'vn-speed-optimizer'),
            'healthy'     => __('Current configuration is delivering fast cached responses without conflicting bottlenecks.', 'vn-speed-optimizer'),
        );
        return isset($map[$tip_key]) ? $map[$tip_key] : (string) $tip_key;
    }

    /**
     * Build real system tuning advice keys from measured TTFB + active cache layer.
     */
    private function buildSpeedRecommendations($avg_origin_ms, $avg_cached_ms, $options, $cache_layer)
    {
        $keys = array();
        if (empty($options['page_cache'])) {
            $keys[] = 'cache_off';
        } elseif ($avg_cached_ms > 150 && false === strpos($cache_layer['label'], 'Zero-PHP')) {
            $keys[] = 'slow_cached';
        }
        if ($avg_origin_ms > 600 && empty($options['preload_queue'])) {
            $keys[] = 'slow_origin';
        }
        if (empty($keys)) {
            $keys[] = 'healthy';
        }
        return $keys;
    }

    /**
     * Detect cache hit headers emitted by VNSPO Free, LiteSpeed, or Cloudflare.
     */
    public static function isCacheHitHeader(string $vnspo_hdr, string $ls_hdr = '', string $cf_hdr = ''): bool
    {
        return (0 === stripos(trim($vnspo_hdr), 'HIT'))
            || (0 === strcasecmp(trim($ls_hdr), 'hit'))
            || (0 === strcasecmp(trim($cf_hdr), 'HIT'));
    }

    /**
     * Measure real multi-page TTFB: Origin (nocache) vs Warm Cache (2nd hit).
     */
    public function ajaxMeasureTtfb()
    {
        \check_ajax_referer('vnspo_toggle', 'nonce');

        if (!\current_user_can('manage_options')) {
            \wp_send_json_error(array('message' => __('Unauthorized', 'vn-speed-optimizer')));
        }

        $targets = $this->getBenchmarkTargets();
        $pages = array();
        $sum_origin = 0;
        $sum_cached = 0;
        $last_cache_header = '';
        $last_vary_header  = '';
        $sum_origin_bytes  = 0;
        $sum_cached_bytes  = 0;

        foreach ($targets as $target) {
            $url = $target['url'];
            $nocache_url = \add_query_arg('vnspo_nocache', (string) time(), $url);

            $t1 = microtime(true);
            $res_origin = \wp_remote_get($nocache_url, array(
                'timeout'     => 10,
                'sslverify'   => true,
                'redirection' => 2,
                'headers'     => array('Cache-Control' => 'no-cache'),
            ));
            $origin_ms = (int) round((microtime(true) - $t1) * 1000);
            if (\is_wp_error($res_origin)) {
                continue;
            }
            $origin_bytes = strlen((string) \wp_remote_retrieve_body($res_origin));

            // Warm once then measure cached hit
            \wp_remote_get($url, array('timeout' => 10, 'sslverify' => true, 'redirection' => 2));
            $t2 = microtime(true);
            $res_cached = \wp_remote_get($url, array('timeout' => 10, 'sslverify' => true, 'redirection' => 2));
            $cached_ms = (int) round((microtime(true) - $t2) * 1000);
            if (\is_wp_error($res_cached)) {
                continue;
            }
            $cached_bytes = strlen((string) \wp_remote_retrieve_body($res_cached));

            $vnspo_hdr = (string) \wp_remote_retrieve_header($res_cached, 'x-vnspo-cache');
            $ls_hdr    = (string) \wp_remote_retrieve_header($res_cached, 'x-litespeed-cache');
            $cf_hdr    = (string) \wp_remote_retrieve_header($res_cached, 'cf-cache-status');
            $vary_hdr  = (string) \wp_remote_retrieve_header($res_cached, 'vary');
            $cache_hit = self::isCacheHitHeader($vnspo_hdr, $ls_hdr, $cf_hdr);
            $resolved_hdr = $vnspo_hdr ?: ($ls_hdr ?: $cf_hdr);
            if ('' !== $resolved_hdr) {
                $last_cache_header = $resolved_hdr;
            }
            if ('' !== $vary_hdr) {
                $last_vary_header = $vary_hdr;
            }

            $saved = max(0, $origin_ms - $cached_ms);
            $pct = $origin_ms > 0 ? (int) round(($saved / $origin_ms) * 100) : 0;

            $pages[] = array(
                'key'             => $target['key'],
                'label'           => $target['label'],
                'origin_ms'       => $origin_ms,
                'cached_ms'       => $cached_ms,
                'origin_bytes'    => $origin_bytes,
                'cached_bytes'    => $cached_bytes,
                'improvement_pct' => $pct,
                'cache_hit'       => $cache_hit,
                'cache_header'    => $resolved_hdr,
            );
            $sum_origin += $origin_ms;
            $sum_cached += $cached_ms;
            $sum_origin_bytes += $origin_bytes;
            $sum_cached_bytes += $cached_bytes;
        }

        if (empty($pages)) {
            \wp_send_json_error(array('message' => __('Could not reach site URLs for loopback measurement.', 'vn-speed-optimizer')));
        }

        $count = count($pages);
        $avg_origin_ms = (int) round($sum_origin / $count);
        $avg_cached_ms = (int) round($sum_cached / $count);
        $saved_ms = max(0, $avg_origin_ms - $avg_cached_ms);
        $improvement_pct = $avg_origin_ms > 0 ? (int) round(($saved_ms / $avg_origin_ms) * 100) : 0;
        $speedup_factor  = $avg_cached_ms > 0 ? round($avg_origin_ms / $avg_cached_ms, 1) : 0.0;

        $options = \get_option('vnspo_options', array());
        $cache_layer = $this->getCacheLayerStatus($options);
        $tip_keys = $this->buildSpeedRecommendations($avg_origin_ms, $avg_cached_ms, $options, $cache_layer);
        $recommendations = array_map(array($this, 'getSpeedTipText'), $tip_keys);

        $entry = array(
            'origin_ms'       => $avg_origin_ms,
            'cached_ms'       => $avg_cached_ms,
            'saved_ms'        => $saved_ms,
            'improvement_pct' => $improvement_pct,
            'speedup_factor'  => $speedup_factor,
            'cache_header'    => $last_cache_header,
            'vary_header'     => $last_vary_header,
            'origin_bytes'    => (int) round($sum_origin_bytes / $count),
            'cached_bytes'    => (int) round($sum_cached_bytes / $count),
            'pages_count'     => $count,
            'pages'           => $pages,
            'tip_keys'        => $tip_keys,
            'recommendations' => $recommendations,
            'time'            => time(),
        );

        // Record activation/initial baseline once if not yet stored
        $baseline = \get_option('vnspo_activation_baseline', null);
        if (!is_array($baseline)) {
            $baseline = array(
                'origin_ms' => $avg_origin_ms,
                'cached_ms' => $avg_cached_ms,
                'time'      => time(),
            );
            \update_option('vnspo_activation_baseline', $baseline, false);
        }
        $entry['baseline'] = $baseline;

        $history = \get_option('vnspo_ttfb_history', array());
        if (!is_array($history)) {
            $history = array();
        }
        array_unshift($history, $entry);
        $history = array_slice($history, 0, 5);
        \update_option('vnspo_ttfb_history', $history, false);

        $this->recordActivity('ttfb_measured', $count . ' pages: ' . $avg_origin_ms . 'ms -> ' . $avg_cached_ms . 'ms');

        \wp_send_json_success($entry);
    }

    private function calculateScore($options)
    {
        $keys   = $this->getScoreOptionKeys();
        $active = 0;

        foreach ($keys as $opt) {
            if (! empty($options[$opt])) {
                $active++;
            }
        }

        $total = count($keys);
        return $total > 0 ? round(($active / $total) * 100) : 0;
    }

    public function enqueueAssets($hook)
    {
        if ('toplevel_page_vn-speed-optimizer' !== $hook) return;

        $plugin_dir = defined('VNSPO_PATH') ? VNSPO_PATH : (defined('VNSPEED_PATH') ? VNSPEED_PATH : dirname(__DIR__, 3) . '/');
        $plugin_url = defined('VNSPO_PLUGIN_URL') ? VNSPO_PLUGIN_URL : (defined('VNSPEED_PLUGIN_URL') ? VNSPEED_PLUGIN_URL : '');
        $version    = defined('VNSPO_VERSION') ? VNSPO_VERSION : (defined('VNSPEED_VERSION') ? VNSPEED_VERSION : '1.2.2');
        $css_ver    = $version . '-' . (string) (@filemtime($plugin_dir . 'assets/admin.css') ?: '0');
        $js_ver     = $version . '-' . (string) (@filemtime($plugin_dir . 'assets/admin.js') ?: '0');

        \wp_enqueue_style(
            'vnspo-admin-css',
            $plugin_url . 'assets/admin.css',
            array(),
            $css_ver
        );

        \wp_enqueue_script(
            'vnspo-admin-js',
            $plugin_url . 'assets/admin.js',
            array('jquery'),
            $js_ver,
            true
        );

        $options = \get_option('vnspo_options', array());
        $score = $this->calculateScore($options);

        \wp_localize_script(
            'vnspo-admin-js',
            'vnspo_vars',
            array(
                'ajax_url'  => \admin_url('admin-ajax.php'),
                'nonce'     => \wp_create_nonce('vnspo_toggle'),
                'score'     => $score,
                'total'     => count($this->getScoreOptionKeys()),
                'strings'   => array(
                    'saved'   => __('Saved', 'vn-speed-optimizer'),
                    'error'   => __('Error', 'vn-speed-optimizer'),
                    'loading' => __('Working...', 'vn-speed-optimizer'),
                    'confirm' => __('Are you sure?', 'vn-speed-optimizer'),
                ),
            )
        );
    }

    public function renderPage()
    {
        if (!\current_user_can('manage_options')) return;

        $options    = \get_option('vnspo_options', array());
        $options['vnspeed_edge_metrics_consent'] = (bool) \get_option('vnspeed_edge_metrics_consent', false);
        $options['vnspeed_edge_asset_consent'] = (bool) \get_option('vnspeed_edge_asset_consent', false);
        $active_tab = isset($_GET['tab']) ? \sanitize_key(\wp_unslash($_GET['tab'])) : 'dashboard';
        if ('cloud' === $active_tab) {
            $active_tab = 'cloudflare';
        }
        if (!isset($this->tabs[$active_tab])) $active_tab = 'dashboard';

        $notices = '';
        if (isset($_GET['vnspo-enabled'])) {
            $notices = '<div class="vnspo-notice vnspo-notice-success">All optimizations enabled successfully!</div>';
        }
        if (isset($_GET['vnspo-cleared'])) {
            $notices = '<div class="vnspo-notice vnspo-notice-success">Cache cleared successfully!</div>';
        }
        if (isset($_GET['settings-updated'])) {
            $notices = '<div class="vnspo-notice vnspo-notice-success">Settings saved successfully!</div>';
        }

        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Rendered with internal escaping.
        echo $this->buildHtml($options, $active_tab, $notices);
    }

    private function buildHtml($options, $active_tab, $notices)
    {
        $score = $this->calculateScore($options);

        $upload_dir  = \wp_upload_dir();
        $cache_dir   = $upload_dir['basedir'] . '/vnspo-cache/';
        $cache_count = is_dir($cache_dir) ? count(glob($cache_dir . '*.html')) : 0;

        $db_size = $this->getDatabaseSizeMb();

        $plugin_file = defined('VNSPO_PLUGIN_FILE')
            ? VNSPO_PLUGIN_FILE
            : (defined('VNSPEED_PLUGIN_FILE') ? VNSPEED_PLUGIN_FILE : dirname(__DIR__, 3) . '/vn-speed-optimizer.php');
        $plugin_header = function_exists('get_file_data')
            ? \get_file_data($plugin_file, array('Version' => 'Version'), 'plugin')
            : array();
        $display_version = ! empty($plugin_header['Version']) ? $plugin_header['Version'] : '1.2.2';
        $supported_langs = array('en', 'vi', 'de', 'fr', 'es', 'ja');
        $forced_lang = (\function_exists('get_current_user_id') && \get_current_user_id() > 0)
            ? (string) \get_user_meta(\get_current_user_id(), 'vnspo_admin_lang', true)
            : '';
        if (in_array($forced_lang, $supported_langs, true)) {
            $language_code = strtoupper($forced_lang);
        } else {
            $admin_locale = function_exists('get_user_locale') ? \get_user_locale() : \determine_locale();
            $short_loc = substr(strtolower((string) $admin_locale), 0, 2);
            $language_code = in_array($short_loc, $supported_langs, true) ? strtoupper($short_loc) : 'EN';
        }
        $lang_base_url = \admin_url('admin.php?page=vn-speed-optimizer&tab=' . rawurlencode($active_tab));
        $community_enabled = ! empty($options['vnspeed_edge_asset_consent']);
        $edge_connected = (bool) \get_option('vnspo_gateway_registered', false);
        $external_connections_enabled = $community_enabled
            || ! empty($options['vnspeed_edge_metrics_consent'])
            || ! empty($options['cloudflare_integration'])
            || $edge_connected
            || (bool) \get_option('vnspo_telemetry_consent', false);
        $active_plugins = (array) \get_option('active_plugins', array());
        $network_plugins = (array) \get_site_option('active_sitewide_plugins', array());
        $pro_plugin_file = 'vn-speed-optimizer-pro/vn-speed-optimizer-pro.php';
        $pro_active = in_array($pro_plugin_file, $active_plugins, true) || isset($network_plugins[$pro_plugin_file]);
        $pro_licensed = (bool) \apply_filters('vnspo_is_pro_active', false);
        $pro_tier = strtoupper(sanitize_key((string) \apply_filters('vnspo_pro_tier', 'pro')));
        $profile_url = \admin_url('profile.php#your-profile');

        ob_start();
?>
<div class="vnspo-wrap">

<?php if ($notices) echo wp_kses_post($notices); ?>

<!-- PAGE HEADER -->
<div class="vnspo-page-header">
    <div class="vnspo-header-brand">
        <div class="vnspo-logo">
            <svg width="38" height="38" viewBox="0 0 36 36" fill="none" xmlns="http://www.w3.org/2000/svg">
                <rect width="36" height="36" rx="10" fill="url(#lg1)"/>
                <path d="M8 21a10 10 0 0 1 20 0" stroke="white" stroke-width="2" stroke-linecap="round"/>
                <path d="M18 20l6-6" stroke="white" stroke-width="2.5" stroke-linecap="round"/>
                <circle cx="18" cy="21" r="2" fill="white"/>
                <defs><linearGradient id="lg1" x1="0" y1="0" x2="36" y2="36"><stop stop-color="#2382f6"/><stop offset="1" stop-color="#1454bb"/></linearGradient></defs>
            </svg>
        </div>
        <?php
        $brand_name        = (string) \apply_filters('vnspo_brand_name', 'VN Speed Optimizer');
        $default_subtitle  = $pro_licensed
            ? __('Pro Engine Active — RUCSS, Smart Delay JS, Bulk AVIF & Edge Purge', 'vn-speed-optimizer')
            : __('Local-first optimization with optional Edge services', 'vn-speed-optimizer');
        $brand_subtitle    = (string) \apply_filters('vnspo_brand_subtitle', $default_subtitle);
        $hide_vendor_links = (bool) \apply_filters('vnspo_hide_vendor_links', false);
        $support_url       = (string) \apply_filters('vnspo_support_url', 'https://wordpress.org/support/plugin/vn-speed-optimizer/');
        ?>
        <div>
            <h1 class="vnspo-title" style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
                <?php echo esc_html($brand_name); ?>
                <?php if ($pro_licensed) : ?>
                    <span style="display:inline-flex;align-items:center;padding:3px 10px;border-radius:999px;font-size:12px;font-weight:700;letter-spacing:0.04em;line-height:1.2;background:linear-gradient(135deg,#f59e0b,#d97706);color:#fff;box-shadow:0 2px 6px rgba(217,119,6,.35);"><?php echo esc_html($pro_tier ?: 'PRO'); ?></span>
                <?php elseif ($pro_active) : ?>
                    <a href="<?php echo esc_url(admin_url('admin.php?page=vn-speed-optimizer&tab=pro')); ?>" style="display:inline-flex;align-items:center;padding:4px 12px;border-radius:999px;font-size:12px;font-weight:600;letter-spacing:normal;line-height:1.2;background:#fef3c7;color:#92400e;border:1px solid #f59e0b;text-decoration:none;"><?php echo esc_html__('PRO — Activate License', 'vn-speed-optimizer'); ?></a>
                <?php endif; ?>
            </h1>
            <p class="vnspo-subtitle">
                <?php echo esc_html($brand_subtitle); ?>
            </p>
        </div>
    </div>
<?php
$ui_mode = 'advanced' === \get_option('vnspo_ui_mode', 'simple') ? 'advanced' : 'simple';
$auto_heal_exclusions = class_exists(\VNSPO\Services\Optimization\Assets\DelayJsConfig::class)
    ? \VNSPO\Services\Optimization\Assets\DelayJsConfig::get_auto_heal_exclusions()
    : array();
?>
    <div class="vnspo-header-actions">
        <span class="vnspo-version-badge">v<?php echo esc_html($display_version); ?></span>
        <button type="button" class="vnspo-btn-ghost" id="vnspo-btn-ui-mode" data-mode="<?php echo esc_attr($ui_mode); ?>">
            <?php echo 'advanced' === $ui_mode
                ? esc_html__('Switch to Simple Mode', 'vn-speed-optimizer')
                : esc_html__('Switch to Advanced Mode', 'vn-speed-optimizer'); ?>
        </button>
        <span class="vnspo-language-switch" role="group" aria-label="<?php echo esc_attr__('Admin language', 'vn-speed-optimizer'); ?>" title="<?php echo esc_attr__('Switch plugin interface language', 'vn-speed-optimizer'); ?>">
            <?php foreach ($supported_langs as $lang_slug) :
                $lang_upper = strtoupper($lang_slug);
                $is_cur_lang = $lang_upper === $language_code;
                $switch_url = \wp_nonce_url(\add_query_arg('vnspo_lang', $lang_slug, $lang_base_url), 'vnspo_switch_lang');
            ?>
                <a class="<?php echo $is_cur_lang ? 'is-active' : ''; ?>"<?php echo $is_cur_lang ? ' aria-current="true"' : ''; ?> href="<?php echo esc_url($switch_url); ?>"><?php echo esc_html($lang_upper); ?></a>
            <?php endforeach; ?>
        </span>
        <button type="button" class="vnspo-btn-ghost" id="btn-clear-cache" title="Clear Cache">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="1 4 1 10 7 10"/><path d="M3.51 15a9 9 0 1 0 2.13-9.36L1 10"/></svg>
            <?php echo esc_html__('Clear Cache', 'vn-speed-optimizer'); ?>
        </button>
        <button type="button" class="vnspo-btn-primary" id="btn-enable-all">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polygon points="13 2 3 14 12 14 11 22 21 10 12 10 13 2"/></svg>
            <?php echo esc_html__('Recommended Setup', 'vn-speed-optimizer'); ?>
        </button>
    </div>
</div>

<?php
$cwv_report = SafePreviewRollback::getWeeklyCwvReport();
$safe_preview_url = SafePreviewRollback::buildPreviewUrl();
$cwv_lcp_text = null !== $cwv_report['avg_lcp_7d_ms']
    ? sprintf('%d ms', (int) $cwv_report['avg_lcp_7d_ms'])
    : __('No RUM samples yet', 'vn-speed-optimizer');
$cwv_delta_text = null !== $cwv_report['delta_pct']
    ? sprintf(' (%s%.1f%%)', ((float) $cwv_report['delta_pct']) >= 0 ? '+' : '', (float) $cwv_report['delta_pct'])
    : '';
$cwv_badge_color = 'regression_alert' === $cwv_report['status'] ? '#b91c1c' : ('healthy' === $cwv_report['status'] ? '#15803d' : '#475569');
?>
<div id="vnspo-cwv-safety-bar" style="display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;padding:10px 14px;margin:0 0 14px;border-radius:10px;border:1px solid #cbd5e1;background:#f8fafc;font-size:13px;">
    <div>
        <strong style="color:<?php echo esc_attr($cwv_badge_color); ?>;">
            <?php echo esc_html__('Core Web Vitals (7d RUM LCP):', 'vn-speed-optimizer'); ?>
            <?php echo esc_html($cwv_lcp_text . $cwv_delta_text); ?>
        </strong>
        <?php if (!empty($cwv_report['last_rollback']['rolled_back_at'])) : ?>
            <span style="margin-left:8px;color:#b45309;">
                <?php echo esc_html(sprintf(__('Last rollback: %s', 'vn-speed-optimizer'), \gmdate('Y-m-d H:i', (int) $cwv_report['last_rollback']['rolled_back_at']))); ?>
            </span>
        <?php endif; ?>
        <?php if (!empty($auto_heal_exclusions)) : ?>
            <span id="vnspo-ah-exclusions-badge" style="margin-left:8px;color:#1d4ed8;">
                <?php echo esc_html(sprintf(__('Auto-excluded JS: %s', 'vn-speed-optimizer'), implode(', ', $auto_heal_exclusions))); ?>
            </span>
        <?php endif; ?>
    </div>
    <div style="display:flex;gap:8px;flex-wrap:wrap;">
        <a class="vnspo-btn-ghost" href="<?php echo esc_url($safe_preview_url); ?>" target="_blank" rel="noopener noreferrer">
            <?php echo esc_html__('Safe-Preview Homepage', 'vn-speed-optimizer'); ?>
        </a>
        <button type="button" class="vnspo-btn-ghost" id="vnspo-btn-rollback-latest">
            <?php echo esc_html__('Rollback Last Safe Snapshot', 'vn-speed-optimizer'); ?>
        </button>
        <?php if (!empty($auto_heal_exclusions)) : ?>
            <button type="button" class="vnspo-btn-ghost" id="vnspo-btn-clear-ah-exclusions">
                <?php echo esc_html__('Reset Exclusions', 'vn-speed-optimizer'); ?>
            </button>
        <?php endif; ?>
    </div>
</div>

<!-- PRIMARY NAVIGATION -->
<?php
$navigation_groups = array(
    'overview'      => array('label' => __('Overview', 'vn-speed-optimizer'), 'default' => 'dashboard', 'tabs' => array('dashboard')),
    'performance'   => array('label' => __('Performance', 'vn-speed-optimizer'), 'default' => 'performance', 'tabs' => array('performance')),
    'cache'         => array('label' => __('Cache', 'vn-speed-optimizer'), 'default' => 'cache', 'tabs' => array('cache', 'fonts')),
    'media'         => array('label' => __('Media', 'vn-speed-optimizer'), 'default' => 'media', 'tabs' => array('media')),
    'images'        => array('label' => __('Image Optimizer', 'vn-speed-optimizer'), 'default' => 'images', 'tabs' => array('images')),
    'compatibility' => array('label' => __('Compatibility', 'vn-speed-optimizer'), 'default' => 'cleanup', 'tabs' => array('cleanup', 'security', 'advanced')),
    'cloudflare'    => array('label' => __('Edge services', 'vn-speed-optimizer'), 'default' => 'cloudflare', 'tabs' => array('cloudflare')),
    'community'     => array('label' => __('Community', 'vn-speed-optimizer'), 'default' => 'community', 'tabs' => array('community')),
    'alonet'        => array('label' => __('AloNet', 'vn-speed-optimizer'), 'default' => 'alonet', 'tabs' => array('alonet')),
    'tools'         => array('label' => __('Tools', 'vn-speed-optimizer'), 'default' => 'tools', 'tabs' => array('tools', 'database')),
    'pro'           => array('label' => $pro_licensed ? __('Pro Engine', 'vn-speed-optimizer') : __('Pro', 'vn-speed-optimizer'), 'default' => 'pro', 'tabs' => array('pro')),
);
$active_group = 'overview';
foreach ($navigation_groups as $group_id => $group) {
    if (in_array($active_tab, $group['tabs'], true)) {
        $active_group = $group_id;
        break;
    }
}
if ('simple' === $ui_mode) {
    $simple_groups = array('overview', 'performance', 'cache', 'media', 'pro');
    $navigation_groups = array_filter(
        $navigation_groups,
        function ($group, $group_id) use ($simple_groups, $active_group) {
            return in_array($group_id, $simple_groups, true) || $group_id === $active_group;
        },
        ARRAY_FILTER_USE_BOTH
    );
}
?>
<nav class="vnspo-tabs" aria-label="<?php echo esc_attr(__('Primary navigation', 'vn-speed-optimizer')); ?>">
    <div class="vnspo-tab-list">
        <?php foreach ($navigation_groups as $group_id => $group) :
            $has_dropdown = count($group['tabs']) > 1;
            $url = admin_url('admin.php?page=vn-speed-optimizer&tab=' . $group['default']);
            $current_attribute = $active_group === $group_id
                ? ($has_dropdown ? ' aria-current="location"' : ' aria-current="page"')
                : '';
        ?>
            <?php if ($has_dropdown) : ?>
                <div class="vnspo-tab-dropdown <?php echo $active_group === $group_id ? 'is-active' : ''; ?>">
                    <a href="<?php echo esc_url($url); ?>" class="vnspo-tab <?php echo $active_group === $group_id ? 'active' : ''; ?>"<?php echo wp_kses_data($current_attribute); ?>>
                        <?php echo esc_html($group['label']); ?>
                        <span class="vnspo-tab-caret" aria-hidden="true">&#9662;</span>
                    </a>
                    <div class="vnspo-tab-submenu" role="menu" aria-label="<?php /* translators: Dynamic value placeholder. */ echo esc_attr(sprintf(__('%s subnavigation', 'vn-speed-optimizer'), $group['label'])); ?>">
                        <?php foreach ($group['tabs'] as $tab_id) :
                            $tab_name = isset($this->tabs[$tab_id]) ? $this->tabs[$tab_id] : $tab_id;
                            $sub_url = admin_url('admin.php?page=vn-speed-optimizer&tab=' . $tab_id);
                        ?>
                            <a href="<?php echo esc_url($sub_url); ?>" role="menuitem" class="vnspo-tab-sublink <?php echo $active_tab === $tab_id ? 'active' : ''; ?>"<?php echo $active_tab === $tab_id ? ' aria-current="page"' : ''; ?>>
                                <?php echo esc_html($this->tr($tab_name)); ?>
                            </a>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php else : ?>
                <a href="<?php echo esc_url($url); ?>" class="vnspo-tab <?php echo $active_group === $group_id ? 'active' : ''; ?>"<?php echo wp_kses_data($current_attribute); ?>>
                    <?php echo esc_html($group['label']); ?>
                </a>
            <?php endif; ?>
        <?php endforeach; ?>
    </div>
</nav>

<!-- CONTENT -->
<div class="vnspo-content">
<?php // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Rendered with internal escaping.
        echo $this->renderHeroSnapshot($options); ?>
<?php if ('dashboard' === $active_tab) : ?>
<!-- CUSTOMER-FACING SERVICE STATUS -->
<div class="vnspo-release-statuses" aria-label="<?php echo esc_attr__('Website service status', 'vn-speed-optimizer'); ?>">
    <div class="vnspo-release-status is-local"><span class="dashicons dashicons-yes-alt" aria-hidden="true"></span><strong><?php echo esc_html__('Free core: Active locally', 'vn-speed-optimizer'); ?></strong></div>
    <div class="vnspo-release-status <?php /* translators: Dynamic value placeholder. */ echo $pro_active ? 'is-connected' : 'is-optional'; ?>"><span class="dashicons dashicons-admin-links" aria-hidden="true"></span><strong><?php echo esc_html(sprintf(__('Pro add-on: %s', 'vn-speed-optimizer'), $pro_active ? __('Active', 'vn-speed-optimizer') : __('Not connected', 'vn-speed-optimizer'))); ?></strong></div>
    <div class="vnspo-release-status is-neutral"><span class="dashicons dashicons-translation" aria-hidden="true"></span><strong><?php /* translators: Dynamic value placeholder. */ echo esc_html(sprintf(__('Admin language: %s', 'vn-speed-optimizer'), $language_label ?? strtoupper(substr((string) determine_locale(), 0, 2)))); ?></strong></div>
</div>

<!-- PRODUCT CAPABILITIES: each community and AI status appears once -->
<section class="vnspo-release-card-grid" aria-label="<?php echo esc_attr__('Included services', 'vn-speed-optimizer'); ?>">
    <article class="vnspo-release-card is-blue">
        <span class="dashicons dashicons-yes-alt" aria-hidden="true"></span>
        <div><h2><?php echo esc_html__('Free core', 'vn-speed-optimizer'); ?></h2>
            <p><?php echo esc_html__('Runs on this hosting', 'vn-speed-optimizer'); ?></p>
            <p><?php /* translators: Dynamic value placeholder. */ echo esc_html(sprintf(__('External connections: %s', 'vn-speed-optimizer'), $external_connections_enabled ? __('Opted in', 'vn-speed-optimizer') : __('Off', 'vn-speed-optimizer'))); ?></p>
        </div>
    </article>
    <?php if ($pro_licensed || $pro_active) : ?>
    <article class="vnspo-release-card" style="border-color:<?php echo $pro_licensed ? '#f59e0b' : '#d97706'; ?>;background:linear-gradient(135deg,rgba(254,243,199,0.45),rgba(255,255,255,0.9));">
        <span class="dashicons dashicons-star-filled" style="color:#d97706;" aria-hidden="true"></span>
        <div>
            <h2><?php /* translators: Dynamic value placeholder. */ echo esc_html($pro_licensed ? sprintf(__('Pro Engine (%s)', 'vn-speed-optimizer'), $pro_tier ?: 'PRO') : __('Pro Add-on Installed', 'vn-speed-optimizer')); ?></h2>
            <?php if ($pro_licensed) : ?>
                <p><?php echo esc_html__('Unlocked: Bulk AVIF, RUCSS, Enhanced Delay JS v2, Edge Purge & Alerts', 'vn-speed-optimizer'); ?></p>
                <p><a href="<?php echo esc_url(admin_url('admin.php?page=vn-speed-optimizer&tab=pro')); ?>"><?php echo esc_html__('Configure Pro Modules →', 'vn-speed-optimizer'); ?></a></p>
            <?php else : ?>
                <p><?php echo esc_html__('License key not activated on this domain yet.', 'vn-speed-optimizer'); ?></p>
                <p><a href="<?php echo esc_url(admin_url('admin.php?page=vn-speed-optimizer&tab=pro')); ?>"><?php echo esc_html__('Activate License Key →', 'vn-speed-optimizer'); ?></a></p>
            <?php endif; ?>
        </div>
        <span class="vnspo-state-pill <?php echo $pro_licensed ? 'is-on' : 'is-off'; ?>"><?php echo $pro_licensed ? esc_html__('Active', 'vn-speed-optimizer') : esc_html__('Inactive', 'vn-speed-optimizer'); ?></span>
    </article>
    <?php endif; ?>
    <article class="vnspo-release-card is-community">
        <span class="dashicons dashicons-groups" aria-hidden="true"></span>
        <div><h2><?php echo esc_html__('Community Acceleration', 'vn-speed-optimizer'); ?></h2>
            <p><?php echo esc_html__('Opt-in required', 'vn-speed-optimizer'); ?></p>
            <p><?php /* translators: Dynamic value placeholder. */ echo esc_html(sprintf(__('Asset-sharing consent: %s', 'vn-speed-optimizer'), $community_enabled ? __('Granted', 'vn-speed-optimizer') : __('Not granted', 'vn-speed-optimizer'))); ?></p>
        </div>
        <span class="vnspo-state-pill <?php echo $community_enabled ? 'is-on' : 'is-off'; ?>"><?php echo $community_enabled ? esc_html__('On', 'vn-speed-optimizer') : esc_html__('Off', 'vn-speed-optimizer'); ?></span>
    </article>
</section>

<?php if (!$pro_licensed) : ?>
<!-- PLAN SUMMARY & PRO COMPARISON (Free upsell only shown when Pro license is not active) -->
<?php // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Rendered with internal escaping.
        echo $this->renderProComparisonAndPlans('VI' === $language_code); ?>
<?php endif; ?>
<?php
$speed_presets = $this->getSpeedPresets();
$active_preset = isset($options['active_preset']) ? \sanitize_key((string) $options['active_preset']) : '';
?>
<section id="vnspo-presets-bar" style="margin:0 0 16px;padding:14px 16px;border:1px solid #cbd5e1;border-radius:12px;background:#ffffff;" aria-label="<?php echo esc_attr__('1-Click Speed Presets', 'vn-speed-optimizer'); ?>">
    <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;flex-wrap:wrap;margin-bottom:10px;">
        <strong style="font-size:14px;color:#0f172a;"><?php echo esc_html__('1-Click Speed Presets', 'vn-speed-optimizer'); ?></strong>
        <span style="font-size:12px;color:#64748b;"><?php echo esc_html__('Creates an automatic Safe-Rollback checkpoint before switching.', 'vn-speed-optimizer'); ?></span>
    </div>
    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(210px,1fr));gap:10px;">
        <?php foreach ($speed_presets as $preset_id => $preset) :
            $is_active_preset = $active_preset === $preset_id;
            $border_color     = $is_active_preset ? '#2563eb' : '#e2e8f0';
            $bg_color         = $is_active_preset ? '#eff6ff' : '#f8fafc';
        ?>
            <div style="padding:12px;border-radius:10px;border:1px solid <?php echo esc_attr($border_color); ?>;background:<?php echo esc_attr($bg_color); ?>;display:flex;flex-direction:column;justify-content:space-between;gap:8px;">
                <div>
                    <div style="display:flex;align-items:center;justify-content:space-between;gap:6px;margin-bottom:4px;">
                        <strong style="font-size:13px;color:#0f172a;"><?php echo esc_html($preset['label']); ?></strong>
                        <?php if (!empty($preset['badge'])) : ?>
                            <span style="font-size:10px;font-weight:700;padding:2px 6px;border-radius:999px;background:#dbeafe;color:#1d4ed8;"><?php echo esc_html($preset['badge']); ?></span>
                        <?php endif; ?>
                    </div>
                    <p style="margin:0;font-size:12px;line-height:1.4;color:#475569;"><?php echo esc_html($preset['desc']); ?></p>
                </div>
                <button type="button" class="button <?php echo $is_active_preset ? 'button-primary' : 'button-secondary'; ?> vnspo-preset-apply" data-preset="<?php echo esc_attr($preset_id); ?>">
                    <?php echo $is_active_preset ? esc_html__('Active Preset', 'vn-speed-optimizer') : esc_html(sprintf(__('Apply %s', 'vn-speed-optimizer'), $preset['label'])); ?>
                </button>
            </div>
        <?php endforeach; ?>
    </div>
</section>
<?php
$speed_proof = SafePreviewRollback::getBeforeAfterSpeedProof();
$priority_summary = class_exists(\VNSPO\Services\Optimization\PriorityElementsService::class)
    ? \VNSPO\Services\Optimization\PriorityElementsService::vnspo_get_summary()
    : array('count' => 0, 'items' => array());
?>
<section id="vnspo-speed-proof-card" style="margin:0 0 16px;padding:14px 16px;border:1px solid #cbd5e1;border-radius:12px;background:#ffffff;" aria-label="<?php echo esc_attr__('Before and After RUM Speed Proof', 'vn-speed-optimizer'); ?>">
    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(280px,1fr));gap:14px;">
        <div style="padding:12px;border-radius:10px;border:1px solid #e2e8f0;background:#f8fafc;">
            <strong style="display:block;font-size:13px;color:#0f172a;margin-bottom:6px;"><?php echo esc_html__('Before / After RUM Speed Proof', 'vn-speed-optimizer'); ?></strong>
            <?php if (!empty($speed_proof['has_data'])) : ?>
                <div style="display:flex;gap:14px;flex-wrap:wrap;align-items:baseline;font-size:13px;color:#334155;">
                    <span><?php echo esc_html__('Baseline LCP:', 'vn-speed-optimizer'); ?> <strong><?php echo esc_html((string) $speed_proof['baseline_lcp_ms']); ?> ms</strong></span>
                    <span><?php echo esc_html__('Current LCP:', 'vn-speed-optimizer'); ?> <strong><?php echo esc_html((string) $speed_proof['current_lcp_ms']); ?> ms</strong></span>
                    <span style="font-weight:700;color:<?php echo ((float) $speed_proof['lcp_improvement_pct']) >= 0 ? '#15803d' : '#b91c1c'; ?>;">
                        <?php echo esc_html(sprintf('%s%.1f%%', ((float) $speed_proof['lcp_improvement_pct']) >= 0 ? '+' : '', (float) $speed_proof['lcp_improvement_pct'])); ?>
                    </span>
                </div>
                <p style="margin:6px 0 0;font-size:12px;color:#64748b;">
                    <?php echo esc_html(sprintf(__('Calculated from %d real browser RUM samples (no synthetic estimates).', 'vn-speed-optimizer'), (int) $speed_proof['sample_count'])); ?>
                </p>
            <?php else : ?>
                <p style="margin:0;font-size:12px;color:#64748b;">
                    <?php echo esc_html__('No real before/after RUM samples yet — enable Local RUM and browse your site to capture live baseline vs optimized LCP.', 'vn-speed-optimizer'); ?>
                </p>
            <?php endif; ?>
        </div>
        <div style="padding:12px;border-radius:10px;border:1px solid #e2e8f0;background:#f8fafc;display:flex;flex-direction:column;justify-content:space-between;gap:8px;">
            <div>
                <strong style="display:block;font-size:13px;color:#0f172a;margin-bottom:6px;"><?php echo esc_html__('RUM Auto-Priority Elements', 'vn-speed-optimizer'); ?></strong>
                <?php if (!empty($priority_summary['count'])) :
                    $learned_names = array();
                    foreach ($priority_summary['items'] as $tpl_key => $tpl_info) {
                        $path_only = !empty($tpl_info['lcp_url']) ? wp_parse_url((string) $tpl_info['lcp_url'], PHP_URL_PATH) : '';
                        $learned_names[] = $tpl_key . ': ' . ($path_only ? basename((string) $path_only) : 'image');
                    }
                ?>
                    <p style="margin:0;font-size:12px;color:#334155;">
                        <?php echo esc_html(sprintf(__('%d learned templates: %s', 'vn-speed-optimizer'), (int) $priority_summary['count'], implode(' | ', array_slice($learned_names, 0, 4)))); ?>
                    </p>
                <?php else : ?>
                    <p style="margin:0;font-size:12px;color:#64748b;">
                        <?php echo esc_html__('0 templates learned yet — visits will automatically detect hero LCP images.', 'vn-speed-optimizer'); ?>
                    </p>
                <?php endif; ?>
            </div>
            <?php if (!empty($priority_summary['count'])) : ?>
                <div>
                    <button type="button" class="button button-secondary" id="vnspo-btn-reset-priority"><?php echo esc_html__('Reset Learned Elements', 'vn-speed-optimizer'); ?></button>
                </div>
            <?php endif; ?>
        </div>
        <?php
        $live_ttfb_hist = \get_option('vnspo_ttfb_history', array());
        $live_ttfb_last = (\is_array($live_ttfb_hist) && !empty($live_ttfb_hist[0]) && \is_array($live_ttfb_hist[0])) ? $live_ttfb_hist[0] : null;
        ?>
        <div id="vnspo-live-ttfb-proof-box" style="padding:12px;border-radius:10px;border:1px solid #e2e8f0;background:#f8fafc;display:flex;flex-direction:column;justify-content:space-between;gap:8px;">
            <div>
                <strong style="display:block;font-size:13px;color:#0f172a;margin-bottom:6px;"><?php echo esc_html__('Live TTFB Before / After Proof', 'vn-speed-optimizer'); ?></strong>
                <div id="vnspo-live-proof-body" style="font-size:12px;color:#334155;">
                    <?php if ($live_ttfb_last && isset($live_ttfb_last['origin_ms'], $live_ttfb_last['cached_ms'])) :
                        $orig_v = (int) $live_ttfb_last['origin_ms'];
                        $cach_v = (int) $live_ttfb_last['cached_ms'];
                        $pct_v  = (int) ($live_ttfb_last['improvement_pct'] ?? 0);
                        $spd_v  = $cach_v > 0 ? round($orig_v / $cach_v, 1) : 0.0;
                        $hdr_v  = (string) ($live_ttfb_last['cache_header'] ?? '');
                    ?>
                        <span><?php echo esc_html(sprintf('%d ms -> %d ms (-%d%%, %.1fx)', $orig_v, $cach_v, $pct_v, $spd_v)); ?></span>
                        <?php if ('' !== $hdr_v) : ?>
                            <span style="display:inline-block;margin-left:6px;padding:1px 6px;border-radius:999px;background:#dcfce7;color:#166534;font-weight:600;"><?php echo esc_html($hdr_v); ?></span>
                        <?php endif; ?>
                    <?php else : ?>
                        <span style="color:#64748b;"><?php echo esc_html__('No live origin vs cached measurement recorded yet — run a real 1-click measurement below.', 'vn-speed-optimizer'); ?></span>
                    <?php endif; ?>
                </div>
            </div>
            <div>
                <button type="button" class="button button-secondary" id="vnspo-btn-run-speed-proof"><?php echo esc_html__('Measure Live Before / After TTFB', 'vn-speed-optimizer'); ?></button>
            </div>
        </div>
    </div>
</section>
<?php endif; ?>
    <?php // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Rendered with internal escaping.
        echo $this->renderTabContent($active_tab, $options); ?>
</div>

<!-- FOOTER -->
<div class="vnspo-footer">
    <span><?php echo esc_html($brand_name . ' — ' . __('Local-first performance engine', 'vn-speed-optimizer')); ?></span>
    <div class="vnspo-footer-links">
        <?php if (! $hide_vendor_links) : ?>
            <a href="<?php echo esc_url($support_url); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html__('Support', 'vn-speed-optimizer'); ?></a>
            <span>&middot;</span>
            <a href="<?php echo esc_url('https://wordpress.org/plugins/vn-speed-optimizer/#reviews'); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html__('Rate', 'vn-speed-optimizer'); ?></a>
        <?php elseif ('' !== $support_url && false === strpos($support_url, 'wordpress.org/support/plugin/vn-speed-optimizer')) : ?>
            <a href="<?php echo esc_url($support_url); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html__('Support', 'vn-speed-optimizer'); ?></a>
        <?php endif; ?>
    </div>
</div>

<!-- HIDDEN FORMS -->
<form id="frm-enable-all" method="post" style="display:none;">
    <?php wp_nonce_field('vnspo_enable_all_action', 'vnspo_enable_all_nonce'); ?>
    <input type="hidden" name="vnspo_enable_all" value="1">
</form>
<form id="frm-clear-cache" method="post" style="display:none;">
    <?php wp_nonce_field('vnspo_flush_cache', 'vnspo_clear_cache_nonce'); ?>
    <input type="hidden" name="vnspo_clear_cache" value="1">
</form>

<!-- JAVASCRIPT -->
<script>
(function($) {
    // Enable All
    $('#btn-enable-all').on('click', function() {
        var $btn = $(this);
        $btn.prop('disabled', true).find('svg').addClass('spin');
        $.post(vnspo_vars.ajax_url, {
            action: 'vnspo_enable_all',
            nonce: vnspo_vars.nonce
        }, function(res) {
            if (res.success) {
                location.reload();
            }
        }).always(function() {
            $btn.prop('disabled', false).find('svg').removeClass('spin');
        });
    });

    // Clear Cache
    $('#btn-clear-cache').on('click', function() {
        var $btn = $(this);
        $btn.prop('disabled', true).find('svg').addClass('spin');
        $.post(vnspo_vars.ajax_url, {
            action: 'vnspo_clear_cache',
            nonce: vnspo_vars.nonce
        }, function(res) {
            if (res.success) {
                showNotice(res.data.message, 'success');
            }
        }).always(function() {
            $btn.prop('disabled', false).find('svg').removeClass('spin');
        });
    });

    // Safe Rollback Latest Checkpoint
    $('#vnspo-btn-rollback-latest').on('click', function() {
        var $btn = $(this);
        $btn.prop('disabled', true);
        $.post(vnspo_vars.ajax_url, {
            action: 'vnspo_rollback_latest',
            nonce: vnspo_vars.nonce
        }, function(res) {
            if (res.success) {
                showNotice('<?php echo esc_js(__('Configuration rolled back to last safe checkpoint.', 'vn-speed-optimizer')); ?>', 'success');
                window.location.reload();
            } else {
                showNotice((res.data && res.data.message) ? res.data.message : 'No checkpoint available', 'error');
            }
        }).always(function() {
            $btn.prop('disabled', false);
        });
    });

    // One-click Live TTFB Proof button in #vnspo-speed-proof-card
    $(document).on('click', '#vnspo-btn-run-speed-proof', function() {
        var $btn = $(this);
        var origText = $btn.text();
        $btn.prop('disabled', true).text('<?php echo esc_js(__('Measuring...', 'vn-speed-optimizer')); ?>');
        $.post(vnspo_vars.ajax_url, {
            action: 'vnspo_measure_ttfb',
            nonce: vnspo_vars.nonce
        }, function(res) {
            if (res && res.success && res.data) {
                var d = res.data;
                var $body = $('#vnspo-live-proof-body');
                $body.empty();
                var summary = Number(d.origin_ms || 0) + ' ms -> ' + Number(d.cached_ms || 0) + ' ms (-' + Number(d.improvement_pct || 0) + '%, ' + Number(d.speedup_factor || 0) + 'x)';
                $body.append($('<span>').text(summary));
                if (d.cache_header) {
                    $body.append($('<span>').css({display:'inline-block',marginLeft:'6px',padding:'1px 6px',borderRadius:'999px',background:'#dcfce7',color:'#166534',fontWeight:'600'}).text(String(d.cache_header)));
                }
                $('#vnspo-ttfb-origin').text(d.origin_ms + ' ms');
                $('#vnspo-ttfb-cached').text(d.cached_ms + ' ms');
                $('#vnspo-ttfb-gain').text(d.improvement_pct + '%');
                $('#vnspo-ttfb-empty').hide();
                $('#vnspo-ttfb-results').css('display', 'grid');
            } else {
                showNotice((res && res.data && res.data.message) ? res.data.message : vnspo_vars.strings.error, 'error');
            }
        }).fail(function() {
            showNotice(vnspo_vars.strings.error, 'error');
        }).always(function() {
            $btn.prop('disabled', false).text(origText);
        });
    });

    // Measure Real TTFB
    $(document).on('click', '#btn-measure-ttfb', function() {
        var $btn = $(this);
        var origText = $btn.text();
        $btn.prop('disabled', true).text('<?php echo esc_js(__('Measuring...', 'vn-speed-optimizer')); ?>');
        $.post(vnspo_vars.ajax_url, {
            action: 'vnspo_measure_ttfb',
            nonce: vnspo_vars.nonce
        }, function(res) {
            if (res.success && res.data) {
                var d = res.data;
                $('#vnspo-ttfb-origin').text(d.origin_ms + ' ms');
                $('#vnspo-ttfb-cached').text(d.cached_ms + ' ms');
                $('#vnspo-ttfb-gain').text(d.improvement_pct + '%');
                $('#vnspo-ttfb-empty').hide();
                $('#vnspo-ttfb-results').css('display', 'grid');
                if (d.pages && d.pages.length) {
                    var html = '';
                    for (var i = 0; i < d.pages.length; i++) {
                        var p = d.pages[i];
                        html += '<span style="display:inline-block;margin-right:12px;"><strong>' + $('<div>').text(p.label).html() + ':</strong> ' + p.origin_ms + 'ms → ' + p.cached_ms + 'ms (' + p.improvement_pct + '%)</span>';
                    }
                    $('#vnspo-ttfb-pages').html(html);
                }
                if (d.recommendations && d.recommendations.length) {
                    $('#vnspo-ttfb-tips').text(d.recommendations[0]);
                }
                $('#vnspo-ttfb-details').show();
            } else {
                alert((res && res.data && res.data.message) ? res.data.message : vnspo_vars.strings.error);
            }
        }).fail(function() {
            alert(vnspo_vars.strings.error);
        }).always(function() {
            $btn.prop('disabled', false).text(origText);
        });
    });

    // Toggle switch
    $(document).on('change', '.vnspo-toggle-cb', function() {
        var $cb = $(this);
        var option = $cb.data('option');
        var value = $cb.is(':checked') ? 1 : 0;

        $cb.prop('disabled', true);

        $.post(vnspo_vars.ajax_url, {
            action: 'vnspo_save_toggle',
            nonce: vnspo_vars.nonce,
            option: option,
            value: value
        }, function(res) {
            if (res.success) {
                $('#opt-score').text(res.data.score + '%');
                $('#opt-bar').css('width', res.data.score + '%');
                if (option === 'community_acceleration') {
                    var $pill = $('.vnspo-community-heading .vnspo-state-pill');
                    if ($pill.length) {
                        $pill.toggleClass('is-on', !!value).toggleClass('is-off', !value);
                        $pill.text(value ? '<?php echo esc_js(__('Participation on', 'vn-speed-optimizer')); ?>' : '<?php echo esc_js(__('Not participating', 'vn-speed-optimizer')); ?>');
                    }
                }
                if (option === 'vnspeed_edge_metrics_consent' || option === 'vnspeed_edge_asset_consent') {
                    var metricsOn = option === 'vnspeed_edge_metrics_consent' ? !!value : $('#opt-vnspeed_edge_metrics_consent').is(':checked');
                    var assetsOn = option === 'vnspeed_edge_asset_consent' ? !!value : $('#opt-vnspeed_edge_asset_consent').is(':checked');
                    var sharingOn = metricsOn || assetsOn;
                    var $sharingPill = $('.vnspo-community-heading .vnspo-state-pill');
                    if ($sharingPill.length) {
                        $sharingPill.toggleClass('is-on', sharingOn).toggleClass('is-off', !sharingOn);
                        $sharingPill.text(sharingOn ? '<?php echo esc_js(__('Participation on', 'vn-speed-optimizer')); ?>' : '<?php echo esc_js(__('Not participating', 'vn-speed-optimizer')); ?>');
                    }
                }
                if (res.data.consent_sync_pending) {
                    $cb.prop('checked', false);
                    var pendingMessage = option === 'vnspeed_edge_asset_consent'
                        ? 'Public asset sharing is off locally. Edge revocation will retry automatically.'
                        : 'Metrics collection has stopped on this site. Edge revocation will retry automatically.';
                    showNotice(pendingMessage, 'error');
                }
            } else {
                $cb.prop('checked', option === 'vnspeed_edge_metrics_consent' && !value ? false : !value);
                showNotice('Could not confirm this consent choice with Cloudflare Edge. The saved choice is unchanged.', 'error');
            }
        }).fail(function() {
            var isMetricsOptOut = option === 'vnspeed_edge_metrics_consent' && !value;
            $cb.prop('checked', isMetricsOptOut ? false : !value);
            showNotice(isMetricsOptOut
                ? 'The opt-out request could not be confirmed. Reload this page to verify the saved choice.'
                : 'Could not confirm this consent choice with Cloudflare Edge. The saved choice is unchanged.', 'error');
        }).always(function() {
            $cb.prop('disabled', false);
        });
    });

    // URL / text input auto-save
    $(document).on('change', '.vnspo-input[data-option]', function() {
        var $input = $(this);
        var option = $input.data('option');
        var value = ($input.val() || '').trim();

        $input.prop('disabled', true);

        $.post(vnspo_vars.ajax_url, {
            action: 'vnspo_save_toggle',
            nonce: vnspo_vars.nonce,
            option: option,
            value: value
        }, function(res) {
            if (res && res.success) {
                $input.val(res.data && typeof res.data.value !== 'undefined' ? res.data.value : value);
                showNotice('<?php echo esc_js(__('Setting saved.', 'vn-speed-optimizer')); ?>', 'success');
            } else {
                showNotice('<?php echo esc_js(__('Failed to save setting.', 'vn-speed-optimizer')); ?>', 'error');
            }
        }).fail(function() {
            showNotice('<?php echo esc_js(__('Failed to save setting.', 'vn-speed-optimizer')); ?>', 'error');
        }).always(function() {
            $input.prop('disabled', false);
        });
    });

    function vnspoFmtKb(bytes) {
        return (Math.max(0, Number(bytes) || 0) / 1024).toFixed(1) + ' KB';
    }

    function vnspoEscHtml(str) {
        return String(str || '').replace(/[&<>"']/g, function(ch) {
            return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[ch];
        });
    }

    // Scan oversized images (> 80 KB)
    $(document).on('click', '#vnspo-scan-images-btn', function() {
        var $btn = $(this);
        var $out = $('#vnspo-oversized-results');
        $btn.prop('disabled', true).text('<?php echo esc_js(__('Scanning...', 'vn-speed-optimizer')); ?>');
        $out.html('<?php echo esc_js(__('Scanning wp-content/uploads...', 'vn-speed-optimizer')); ?>');

        $.post(vnspo_vars.ajax_url, {
            action: 'vnspo_scan_oversized_images',
            nonce: vnspo_vars.nonce,
            search: ($('#vnspo-scan-image-search').val() || '').trim()
        }, function(res) {
            if (!res || !res.success || !res.data) {
                $out.text('<?php echo esc_js(__('Scan failed.', 'vn-speed-optimizer')); ?>');
                return;
            }
            var data = res.data;
            var items = Array.isArray(data.items) ? data.items : [];
            if (!items.length) {
                $out.html('<span style="color:#16a34a;font-weight:600;"><?php echo esc_js(__('All scanned images are under 80 KB.', 'vn-speed-optimizer')); ?></span>');
                return;
            }
            var totalMb = (Number(data.total_bytes || 0) / (1024 * 1024)).toFixed(2);
            var html = '<div style="margin-bottom:8px;color:var(--v-text);font-weight:600;">' +
                'Found ' + Number(data.total_count || items.length) + ' oversized images (' + totalMb + ' MB total). Showing top ' + items.length + ':' +
                '</div>';
            html += '<div style="overflow-x:auto;border:1px solid var(--v-border);border-radius:8px;">' +
                '<table class="widefat striped" style="border:0;margin:0;"><thead><tr>' +
                '<th><?php echo esc_js(__('File', 'vn-speed-optimizer')); ?></th>' +
                '<th><?php echo esc_js(__('Dimensions', 'vn-speed-optimizer')); ?></th>' +
                '<th><?php echo esc_js(__('Size', 'vn-speed-optimizer')); ?></th>' +
                '<th><?php echo esc_js(__('Action', 'vn-speed-optimizer')); ?></th>' +
                '</tr></thead><tbody>';
            items.forEach(function(item) {
                var dims = (item.width && item.height) ? (item.width + '×' + item.height) : '-';
                html += '<tr>' +
                    '<td><a href="' + vnspoEscHtml(item.url) + '" target="_blank" rel="noopener noreferrer">' + vnspoEscHtml(item.filename) + '</a><br><small style="color:var(--v-muted);">' + vnspoEscHtml(item.rel_path) + '</small></td>' +
                    '<td>' + vnspoEscHtml(dims) + '</td>' +
                    '<td class="vnspo-img-size">' + vnspoFmtKb(item.size_bytes) + '</td>' +
                    '<td><button type="button" class="button button-small vnspo-compress-single-btn" data-rel-path="' + vnspoEscHtml(item.rel_path) + '"><?php echo esc_js(__('Compress (Free)', 'vn-speed-optimizer')); ?></button></td>' +
                    '</tr>';
            });
            html += '</tbody></table></div>';
            <?php if (! $hide_vendor_links) : ?>
            html += '<div style="margin-top:10px;padding:10px 12px;border:1px solid var(--v-border);border-radius:8px;display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:8px;background:rgba(59,130,246,0.06);">' +
                '<span style="color:var(--v-text);"><strong>Pro Tip:</strong> Auto-compress all ' + Number(data.total_count || items.length) + ' images in 1 click, auto-optimize on upload &amp; generate AVIF + Mobile responsive sizes.</span>' +
                '<a href="<?php echo esc_url('https://vn-nexus.com/vnspo-pro?src=wp-free-images'); ?>" target="_blank" rel="noopener noreferrer" class="button button-primary button-small"><?php echo esc_js(__('Upgrade to Pro', 'vn-speed-optimizer')); ?></a>' +
                '</div>';
            <?php endif; ?>
            $out.html(html);
        }).fail(function() {
            $out.text('<?php echo esc_js(__('Scan request failed.', 'vn-speed-optimizer')); ?>');
        }).always(function() {
            $btn.prop('disabled', false).text('<?php echo esc_js(__('Scan Oversized Images', 'vn-speed-optimizer')); ?>');
        });
    });

    // Compress single image manually (Free)
    $(document).on('click', '.vnspo-compress-single-btn', function() {
        var $btn = $(this);
        var $row = $btn.closest('tr');
        var relPath = $btn.data('rel-path');
        if (!relPath) return;

        $btn.prop('disabled', true).text('<?php echo esc_js(__('Compressing...', 'vn-speed-optimizer')); ?>');
        $.post(vnspo_vars.ajax_url, {
            action: 'vnspo_compress_single_image',
            nonce: vnspo_vars.nonce,
            rel_path: relPath
        }, function(res) {
            if (res && res.success && res.data) {
                if (res.data.optimized) {
                    $row.find('.vnspo-img-size').html('<strong>' + vnspoFmtKb(res.data.after_bytes) + '</strong> <span style="color:#16a34a;">(-' + res.data.saved_pct + '%)</span>');
                    if (res.data.dimensions) {
                        $row.find('td:nth-child(2)').text(res.data.dimensions);
                    }
                    $btn.text('<?php echo esc_js(__('Done', 'vn-speed-optimizer')); ?>');
                    showNotice('Compressed ' + relPath + ' (-' + res.data.saved_pct + '%)', 'success');
                } else {
                    $btn.text('<?php echo esc_js(__('Already Optimal', 'vn-speed-optimizer')); ?>');
                    showNotice(res.data.message || 'Already optimal', 'success');
                }
            } else {
                $btn.prop('disabled', false).text('<?php echo esc_js(__('Compress (Free)', 'vn-speed-optimizer')); ?>');
                showNotice((res && res.data && res.data.message) ? res.data.message : 'Compression failed', 'error');
            }
        }).fail(function() {
            $btn.prop('disabled', false).text('<?php echo esc_js(__('Compress (Free)', 'vn-speed-optimizer')); ?>');
            showNotice('Compression request failed', 'error');
        });
    });

    // Pro Bulk Image + AVIF Compressor (Auto-Loop 100%)
    $(document).on('click', '#vnspo-pro-bulk-images-btn', function() {
        var $btn = $(this);
        var $out = $('#vnspo-oversized-results');
        var totalProcessed = 0, totalOptimized = 0, totalSaved = 0, totalAvif = 0;
        $btn.prop('disabled', true);

        function runBatch(isReset) {
            $btn.text('<?php echo esc_js(__('Optimizing...', 'vn-speed-optimizer')); ?>');
            $.post(vnspo_vars.ajax_url, {
                action: 'vnspo_pro_bulk_compress_images',
                nonce: vnspo_vars.nonce,
                reset: isReset ? 1 : 0
            }, function(res) {
                if (!res || !res.success || !res.data) {
                    $btn.prop('disabled', false).text('<?php echo esc_js(__('Bulk Compress + AVIF (Pro)', 'vn-speed-optimizer')); ?>');
                    showNotice((res && res.data && res.data.message) ? res.data.message : 'Bulk optimization failed', 'error');
                    return;
                }
                var d = res.data;
                totalProcessed += (d.processed || 0);
                totalOptimized += (d.optimized || 0);
                totalSaved     += (d.saved_bytes || 0);
                totalAvif      += (d.avif_created || 0);
                var totalTarget = d.total_oversized || totalProcessed;
                var pct = totalTarget > 0 ? Math.min(100, Math.round((totalProcessed / totalTarget) * 100)) : 100;

                if ($out.length) {
                    $out.html('<div style="padding:10px 12px;background:#f0fdf4;border:1px solid #86efac;border-radius:8px;color:#166534;">' +
                        '<strong>Pro Bulk Progress: ' + pct + '%</strong> (' + totalProcessed + ' checked, ' + totalOptimized + ' compressed, ' +
                        vnspoFmtKb(totalSaved) + ' saved, ' + totalAvif + ' AVIF created, ' + (d.remaining || 0) + ' remaining)</div>');
                }

                if (!d.done && (d.remaining || 0) > 0 && (d.processed || 0) > 0) {
                    runBatch(false);
                } else {
                    $btn.prop('disabled', false).text('<?php echo esc_js(__('Bulk Compress + AVIF (Pro)', 'vn-speed-optimizer')); ?>');
                    showNotice('Pro Bulk Complete: compressed ' + totalOptimized + '/' + totalProcessed + ' images, saved ' + vnspoFmtKb(totalSaved) + ', AVIF created: ' + totalAvif, 'success');
                }
            }).fail(function() {
                $btn.prop('disabled', false).text('<?php echo esc_js(__('Bulk Compress + AVIF (Pro)', 'vn-speed-optimizer')); ?>');
                showNotice('Bulk optimization request failed', 'error');
            });
        }
        runBatch(true);
    });

    // 1-Click Competitor Settings Scanner & Importer
    $(document).on('click', '#vnspo-detect-import-btn', function() {
        var $btn = $(this);
        var $out = $('#vnspo-import-results');
        $btn.prop('disabled', true).text('<?php echo esc_js(__('Scanning...', 'vn-speed-optimizer')); ?>');
        $.post(vnspo_vars.ajax_url, {
            action: 'vnspo_detect_import_sources',
            nonce: vnspo_vars.nonce
        }, function(res) {
            if (!res || !res.success || !res.data) {
                $out.text('<?php echo esc_js(__('Scan failed.', 'vn-speed-optimizer')); ?>');
                return;
            }
            var sources = Array.isArray(res.data.sources) ? res.data.sources : [];
            if (!sources.length) {
                $out.html('<span><?php echo esc_js(__('No WP Rocket, LiteSpeed Cache, Autoptimize, or WP-Optimize settings found in database.', 'vn-speed-optimizer')); ?></span>');
                return;
            }
            var html = '<div style="display:flex;flex-direction:column;gap:8px;">';
            sources.forEach(function(src) {
                html += '<div style="display:flex;justify-content:space-between;align-items:center;padding:10px 12px;border:1px solid var(--v-border);border-radius:8px;">' +
                    '<div><strong>' + vnspoEscHtml(src.name) + '</strong> <small style="color:var(--v-muted);">(' + (src.is_active ? 'Active' : 'Saved settings') + ')</small></div>' +
                    '<button type="button" class="button button-primary button-small vnspo-import-source-btn" data-source-id="' + vnspoEscHtml(src.id) + '"><?php echo esc_js(__('Import Settings', 'vn-speed-optimizer')); ?></button>' +
                    '</div>';
            });
            html += '</div>';
            $out.html(html);
        }).fail(function() {
            $out.text('<?php echo esc_js(__('Scan request failed.', 'vn-speed-optimizer')); ?>');
        }).always(function() {
            $btn.prop('disabled', false).text('<?php echo esc_js(__('Scan Other Plugins', 'vn-speed-optimizer')); ?>');
        });
    });

    $(document).on('click', '.vnspo-import-source-btn', function() {
        var $btn = $(this);
        var sourceId = $btn.data('source-id');
        var deactivate = $('#vnspo-import-deactivate').is(':checked') ? 1 : 0;
        if (!sourceId) return;

        $btn.prop('disabled', true).text('<?php echo esc_js(__('Importing...', 'vn-speed-optimizer')); ?>');
        $.post(vnspo_vars.ajax_url, {
            action: 'vnspo_import_competitor_settings',
            nonce: vnspo_vars.nonce,
            source_id: sourceId,
            deactivate: deactivate
        }, function(res) {
            if (res && res.success && res.data) {
                $btn.text('<?php echo esc_js(__('Imported', 'vn-speed-optimizer')); ?>');
                showNotice('Imported ' + (res.data.imported_count || 0) + ' settings from ' + sourceId + (res.data.deactivated ? ' and deactivated old plugin.' : '.'), 'success');
            } else {
                $btn.prop('disabled', false).text('<?php echo esc_js(__('Import Settings', 'vn-speed-optimizer')); ?>');
                showNotice((res && res.data && res.data.message) ? res.data.message : 'Import failed', 'error');
            }
        }).fail(function() {
            $btn.prop('disabled', false).text('<?php echo esc_js(__('Import Settings', 'vn-speed-optimizer')); ?>');
            showNotice('Import request failed', 'error');
        });
    });

    // Database actions
    window.vnspo_db_action = function(action) {
        var $btn = $('[onclick*="' + action + '"]');
        if ($btn.length) $btn.prop('disabled', true);

        $.post(vnspo_vars.ajax_url, {
            action: 'vnspo_db_action',
            nonce: vnspo_vars.nonce,
            db_action: action
        }, function(res) {
            if (res.success) {
                showNotice(res.data.message, 'success');
            }
        }).always(function() {
            if ($btn.length) $btn.prop('disabled', false);
        });
    };

    // Database bulk actions (AdvancedDatabaseCard)
    window.vnspo_db_bulk = function(action) {
        var $btn = $('[onclick*="' + action + '"]');
        if ($btn.length) $btn.prop('disabled', true).find('svg').addClass('spin');

        $.post(vnspo_vars.ajax_url, {
            action: 'vnspo_db_bulk',
            nonce: vnspo_vars.nonce,
            bulk_action: action
        }, function(res) {
            if (res.success) {
                showNotice(res.data.message, 'success');
                // Update count displays if available
                if (res.data.count !== undefined) {
                    var countEl = $('#count-' + action.replace('clean_', ''));
                    if (countEl.length) countEl.text('0');
                }
            }
        }).fail(function() {
            showNotice('Action failed', 'error');
        }).always(function() {
            if ($btn.length) $btn.prop('disabled', false).find('svg').removeClass('spin');
        });
    };

    // Advanced cache actions (htaccess flush, preload, CPCSS)
    function vnspo_adv_action(action, $btn) {
        var $el = $btn || $('[onclick*="' + action + '"]');
        if ($el.length) $el.prop('disabled', true).find('svg').addClass('spin');

        $.post(vnspo_vars.ajax_url, {
            action: 'vnspo_advanced_action',
            nonce: vnspo_vars.nonce,
            adv_action: action
        }, function(res) {
            if (res.success) {
                showNotice(res.data.message, 'success');
            } else {
                showNotice(res.data.message || 'Action failed', 'error');
            }
        }).fail(function() {
            showNotice('Action failed', 'error');
        }).always(function() {
            if ($el.length) $el.prop('disabled', false).find('svg').removeClass('spin');
        });
    }

    window.vnspo_flush_htaccess = function() { vnspo_adv_action('flush_htaccess'); };
    window.vnspo_trigger_preload = function() {
        $('#preload-status').text('Preload started...');
        vnspo_adv_action('trigger_preload');
        setTimeout(function() { $('#preload-status').text(''); }, 5000);
    };
    window.vnspo_cancel_preload = function() { vnspo_adv_action('cancel_preload'); };
    // Notice
    function showNotice(msg, type) {
        var cls = type === 'success' ? 'vnspo-notice-success' : 'vnspo-notice-error';
        var $n = $('<div class="vnspo-notice"></div>').addClass(cls).text(String(msg || ''));
        $('.vnspo-wrap').prepend($n);
        setTimeout(function() { $n.fadeOut(300, function() { $(this).remove(); }); }, 3000);
    }

    // Card collapse
    $(document).on('click', '.vnspo-card-header', function() {
        $(this).next('.vnspo-card-body').slideToggle(200);
        $(this).find('.vnspo-chevron').toggleClass('rotated');
    });

    // 1-Click Speed Presets
    $(document).on('click', '.vnspo-preset-apply', function() {
        var $btn = $(this);
        var preset = $btn.data('preset');
        if (!preset) return;
        $btn.prop('disabled', true);
        $.post(vnspo_vars.ajax_url, {
            action: 'vnspo_apply_preset',
            nonce: vnspo_vars.nonce,
            preset: preset
        }, function(res) {
            if (res && res.success) {
                window.location.reload();
            } else {
                $btn.prop('disabled', false);
                showNotice((res && res.data && res.data.message) ? res.data.message : vnspo_vars.strings.error, 'error');
            }
        }).fail(function() {
            $btn.prop('disabled', false);
            showNotice(vnspo_vars.strings.error, 'error');
        });
    });

    // Simple / Advanced UI Mode Toggle
    $(document).on('click', '#vnspo-btn-ui-mode', function() {
        var $btn = $(this);
        var current = $btn.data('mode') || 'simple';
        var next = current === 'advanced' ? 'simple' : 'advanced';
        $btn.prop('disabled', true);
        $.post(vnspo_vars.ajax_url, {
            action: 'vnspo_toggle_ui_mode',
            nonce: vnspo_vars.nonce,
            mode: next
        }, function(res) {
            if (res && res.success) {
                window.location.reload();
            } else {
                $btn.prop('disabled', false);
                showNotice(vnspo_vars.strings.error, 'error');
            }
        }).fail(function() {
            $btn.prop('disabled', false);
            showNotice(vnspo_vars.strings.error, 'error');
        });
    });

    // Clear Auto-Heal JS Exclusions
    $(document).on('click', '#vnspo-btn-clear-ah-exclusions', function() {
        var $btn = $(this);
        $btn.prop('disabled', true);
        $.post(vnspo_vars.ajax_url, {
            action: 'vnspo_clear_auto_heal_exclusions',
            nonce: vnspo_vars.nonce
        }, function(res) {
            if (res && res.success) {
                window.location.reload();
            } else {
                $btn.prop('disabled', false);
                showNotice(vnspo_vars.strings.error, 'error');
            }
        }).fail(function() {
            $btn.prop('disabled', false);
            showNotice(vnspo_vars.strings.error, 'error');
        });
    });

    // Reset RUM Auto-Priority Elements
    $(document).on('click', '#vnspo-btn-reset-priority', function() {
        var $btn = $(this);
        $btn.prop('disabled', true);
        $.post(vnspo_vars.ajax_url, {
            action: 'vnspo_reset_priority_elements',
            nonce: vnspo_vars.nonce
        }, function(res) {
            if (res && res.success) {
                window.location.reload();
            } else {
                $btn.prop('disabled', false);
                showNotice(vnspo_vars.strings.error, 'error');
            }
        }).fail(function() {
            $btn.prop('disabled', false);
            showNotice(vnspo_vars.strings.error, 'error');
        });
    });
})(jQuery);
</script>
<style>
@keyframes spin { to { transform: rotate(360deg); } }
.spin { animation: spin 1s linear infinite; }
</style>

</div>
<?php
        return ob_get_clean();
    }

    private function renderTabContent($tab, $options)
    {
        switch ($tab) {
            case 'dashboard':   return $this->tabDashboard($options);
            case 'performance': return $this->tabPerformance($options);
            case 'cleanup':     return $this->tabCleanup($options);
            case 'media':      return $this->tabMedia($options);
            case 'images':     return $this->tabImageOptimizer($options);
            case 'cache':      return $this->tabCache($options);
            case 'fonts':      return $this->tabFonts($options);
            case 'database':    return $this->tabDatabase($options);
            case 'security':    return $this->tabSecurity($options);
            case 'advanced':   return $this->tabAdvanced($options);
            case 'cloudflare': return $this->tabCloudflare($options);
            case 'community':  return $this->tabCommunity($options);
            case 'alonet':     return (new AloNetWorkspacePage())->render();
            case 'tools':       return $this->tabTools($options);
            case 'pro':         return $this->tabPro($options);
            default:            return $this->tabDashboard($options);
        }
    }

    private function isVietnameseLocale()
    {
        if (\function_exists('get_current_user_id') && \get_current_user_id() > 0) {
            $forced_lang = (string) \get_user_meta(\get_current_user_id(), 'vnspo_admin_lang', true);
            if ('vi' === $forced_lang) {
                return true;
            }
            if ('en' === $forced_lang) {
                return false;
            }
        }
        $locale = \function_exists('get_user_locale') ? \get_user_locale() : \determine_locale();
        return 0 === \strpos((string) $locale, 'vi');
    }

    private function tabPro($options)
    {
        unset($options);
        if (\has_action('vnspo_render_pro_tab')) {
            ob_start();
            \do_action('vnspo_render_pro_tab');
            return (string) ob_get_clean();
        }

        return $this->renderProComparisonAndPlans($this->isVietnameseLocale());
    }

    /**
     * Render Pro add-on activation status and overview link.
     *
     * @param bool $is_vi Whether admin locale is Vietnamese.
     * @return string
     */
    private function renderProComparisonAndPlans($is_vi)
    {
        if ((bool) \apply_filters('vnspo_hide_vendor_links', false)) {
            return '';
        }

        $is_pro_active = (bool) \apply_filters('vnspo_is_pro_active', false);
        if ($is_pro_active) {
            $title = $is_vi ? 'Gói Pro đang hoạt động' : 'Pro add-on is active';
            $message = $is_vi
                ? 'License Pro đã được kích hoạt trên website này. Các tính năng mở rộng (Bulk AVIF, RUCSS, Smart Delay JS, SEO & Ads Booster) đang sẵn sàng.'
                : 'Your Pro license is active on this website. Extended modules (Bulk AVIF, RUCSS, Smart Delay JS, SEO & Ads Booster) are enabled.';
        } else {
            $title = $is_vi ? 'Giá trị thực tế & So sánh Free vs Pro / Agency' : 'Measured Site Value & Free vs Pro / Agency';
            $message = $is_vi
                ? 'Bản Free chạy hoàn toàn trên hosting của bạn. Chỉ nâng cấp lên Pro / Agency khi bạn cần giảm tải CPU host qua Cloudflare Edge, nén AVIF hàng loạt hoặc quản trị 5+ website White-Label.'
                : 'Free runs locally on your hosting. Upgrade to Pro / Agency only when you need Cloudflare Edge offloading, bulk AVIF compression, or 5+ site White-Label management.';
        }

        $img_counts_raw = \function_exists('wp_count_attachments') ? \wp_count_attachments('image') : array();
        $total_images   = 0;
        if (\is_object($img_counts_raw) || \is_array($img_counts_raw)) {
            foreach ((array) $img_counts_raw as $cnt) {
                $total_images += (int) $cnt;
            }
        }

        $has_local_avif = \function_exists('imageavif');
        if (! $has_local_avif && \class_exists('Imagick') && \method_exists('Imagick', 'queryFormats')) {
            try {
                $formats = \Imagick::queryFormats('AVIF');
                $has_local_avif = \is_array($formats) && \in_array('AVIF', $formats, true);
            } catch (\Throwable $e) {
                $has_local_avif = false;
            }
        }

        $active_plugins_count = \count((array) \get_option('active_plugins', array()));
        $detected_stacks      = array();
        if (\class_exists('WooCommerce')) {
            $detected_stacks[] = 'WooCommerce';
        }
        if (\defined('ELEMENTOR_VERSION')) {
            $detected_stacks[] = 'Elementor';
        }
        if (false !== \stripos((string) \get_stylesheet(), 'flatsome')) {
            $detected_stacks[] = 'Flatsome';
        }
        $stack_label = ! empty($detected_stacks)
            ? \implode(', ', $detected_stacks)
            : ($is_vi ? 'WordPress chuẩn' : 'Standard WordPress');

        $ah_excl_count = \class_exists(\VNSPO\Services\Optimization\Assets\DelayJsConfig::class)
            ? \count(\VNSPO\Services\Optimization\Assets\DelayJsConfig::get_auto_heal_exclusions())
            : 0;
        $speed_proof   = SafePreviewRollback::getBeforeAfterSpeedProof();
        $rum_samples   = isset($speed_proof['sample_count']) ? (int) $speed_proof['sample_count'] : 0;

        $local_cache   = $this->getLocalCacheStats();
        $ttfb_history  = \get_option('vnspo_ttfb_history', array());
        $latest_ttfb   = (\is_array($ttfb_history) && ! empty($ttfb_history[0]) && \is_array($ttfb_history[0])) ? $ttfb_history[0] : null;
        $ttfb_summary  = $latest_ttfb
            ? sprintf('%d ms -> %d ms (-%d%%)', (int) ($latest_ttfb['origin_ms'] ?? 0), (int) ($latest_ttfb['cached_ms'] ?? 0), (int) ($latest_ttfb['improvement_pct'] ?? 0))
            : ($is_vi ? 'Chưa đo TTFB thực tế' : 'Not measured yet');

        $product_url = 'https://vn-nexus.com/vnspo-pro?src=wp-free-dashboard';
        $agency_url  = 'https://vn-nexus.com/vnspo-pro?src=wp-free-dashboard&plan=agency';
        $radar_url   = 'https://vn-nexus.com/radar';

        ob_start();
        ?>
        <section class="vnspo-release-plans" aria-labelledby="vnspo-plans-title">
            <h2 id="vnspo-plans-title"><?php echo esc_html($title); ?></h2>
            <p><?php echo esc_html($message); ?></p>
            <div id="vnspo-pro-diagnostics" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:10px;margin:12px 0;">
                <div style="padding:10px 12px;border:1px solid #e2e8f0;border-radius:8px;background:#f8fafc;">
                    <div style="font-size:11px;color:#64748b;"><?php echo esc_html($is_vi ? 'Hiệu quả Cache & TTFB thực tế' : 'Real Cache & TTFB Measured'); ?></div>
                    <strong style="font-size:14px;color:#0f172a;"><?php echo esc_html(sprintf($is_vi ? '%s | %d trang (%s)' : '%s | %d pages (%s)', $ttfb_summary, (int) $local_cache['count'], $this->formatBytesShort($local_cache['bytes']))); ?></strong>
                </div>
                <div style="padding:10px 12px;border:1px solid #e2e8f0;border-radius:8px;background:#f8fafc;">
                    <div style="font-size:11px;color:#64748b;"><?php echo esc_html($is_vi ? 'Thư viện ảnh thật trên site' : 'Site Media Library'); ?></div>
                    <strong style="font-size:14px;color:#0f172a;"><?php echo esc_html(sprintf($is_vi ? '%d ảnh (AVIF cục bộ: %s)' : '%d images (Local AVIF: %s)', $total_images, $has_local_avif ? ($is_vi ? 'Hỗ trợ' : 'Supported') : ($is_vi ? 'Chưa hỗ trợ' : 'Unavailable'))); ?></strong>
                </div>
                <div style="padding:10px 12px;border:1px solid #e2e8f0;border-radius:8px;background:#f8fafc;">
                    <div style="font-size:11px;color:#64748b;"><?php echo esc_html($is_vi ? 'Plugin & Theme phát hiện' : 'Active Plugins & Stack'); ?></div>
                    <strong style="font-size:14px;color:#0f172a;"><?php echo esc_html(sprintf($is_vi ? '%d plugin (%s)' : '%d plugins (%s)', $active_plugins_count, $stack_label)); ?></strong>
                </div>
                <div style="padding:10px 12px;border:1px solid #e2e8f0;border-radius:8px;background:#f8fafc;">
                    <div style="font-size:11px;color:#64748b;"><?php echo esc_html($is_vi ? 'Dữ liệu tự học cục bộ' : 'Local Learning Signals'); ?></div>
                    <strong style="font-size:14px;color:#0f172a;"><?php echo esc_html(sprintf($is_vi ? '%d JS Auto-Heal | %d mẫu RUM' : '%d Auto-Heal JS | %d RUM samples', $ah_excl_count, $rum_samples)); ?></strong>
                </div>
            </div>
            <table class="widefat striped" style="margin:10px 0 14px;">
                <thead>
                    <tr>
                        <th><?php echo esc_html($is_vi ? 'Công nghệ lõi' : 'Core Engine'); ?></th>
                        <th><?php echo esc_html__('Free (Local Host)', 'vn-speed-optimizer'); ?></th>
                        <th><?php echo esc_html__('Pro / Agency (Cloudflare Edge)', 'vn-speed-optimizer'); ?></th>
                    </tr>
                </thead>
                <tbody>
                    <tr>
                        <td><strong><?php echo esc_html($is_vi ? 'Cắt CSS thừa (Edge RUCSS)' : 'Remove Unused CSS (Edge RUCSS)'); ?></strong></td>
                        <td><?php echo esc_html($is_vi ? 'Chỉ Async CSS' : 'Async CSS only'); ?></td>
                        <td><?php echo esc_html($is_vi ? 'Phân tích trên Cloudflare (0% CPU host)' : 'Computed on Cloudflare (0% origin CPU)'); ?></td>
                    </tr>
                    <tr>
                        <td><strong><?php echo esc_html($is_vi ? 'Nén ảnh hàng loạt AVIF/WebP' : 'Bulk AVIF / WebP Optimizer'); ?></strong></td>
                        <td><?php echo esc_html($has_local_avif ? ($is_vi ? 'Dùng GD/Imagick host' : 'Origin GD/Imagick only') : ($is_vi ? 'Host chưa có AVIF' : 'No local AVIF support')); ?></td>
                        <td><?php echo esc_html($is_vi ? 'Xử lý trên Edge + tạo định dạng AVIF/WebP tự động' : 'Offloaded Edge AVIF/WebP pipeline'); ?></td>
                    </tr>
                    <tr>
                        <td><strong><?php echo esc_html($is_vi ? 'Miễn dịch xung đột Delay JS' : 'JS Conflict Immunity'); ?></strong></td>
                        <td><?php echo esc_html($is_vi ? 'Tự học sau lỗi tại site này' : 'Single-site local Auto-Heal'); ?></td>
                        <td><?php echo esc_html($is_vi ? 'Đồng bộ rule miễn dịch toàn mạng lưới Pro' : 'Global multi-site Edge conflict rules'); ?></td>
                    </tr>
                    <tr>
                        <td><strong><?php echo esc_html($is_vi ? 'Ads Speed, AEO Schema & Agency White-Label' : 'Ads Speed, AEO & Agency White-Label'); ?></strong></td>
                        <td><?php echo esc_html($is_vi ? 'Cache đĩa cục bộ + RUM cơ bản' : 'Local disk cache + basic RUM'); ?></td>
                        <td><?php echo esc_html($is_vi ? 'Edge Purge, Ads Probe, Auto AEO & Agency (5+ site, White-Label)' : 'Edge Purge, Ads Probe, Auto AEO & Agency (5+ sites, White-Label)'); ?></td>
                    </tr>
                </tbody>
            </table>
            <p style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;">
                <a class="button button-primary" href="<?php echo esc_url($product_url); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html($is_vi ? 'Nâng cấp VN Speed Optimizer Pro' : 'Upgrade to VNSPO Pro'); ?></a>
                <a class="button button-secondary" href="<?php echo esc_url($agency_url); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html($is_vi ? 'Gói Agency (5+ sites & White-Label)' : 'Agency Plan (5+ sites & White-Label)'); ?></a>
                <a class="button button-secondary" href="<?php echo esc_url($radar_url); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html($is_vi ? 'Mở Vietnam Speed Radar' : 'Open Speed Radar'); ?></a>
            </p>
        </section>
        <?php
        return (string) ob_get_clean();
    }

    private function tr($text)
    {
        $text = (string) $text;
        if ('' !== $text && \function_exists('translate')) {
            return (string) \translate($text, 'vn-speed-optimizer');
        }
        return $text;
    }

    private function toggleHtml($option, $label, $desc, $options)
    {
        $checked = !empty($options[$option]) ? 'checked' : '';
        $id = 'opt-' . $option;
        return '<div class="vnspo-row">' .
            '<div class="vnspo-row-info">' .
                '<label for="' . esc_attr($id) . '" class="vnspo-row-label">' . esc_html($this->tr($label)) . '</label>' .
                '<span class="vnspo-row-desc">' . esc_html($this->tr($desc)) . '</span>' .
            '</div>' .
            '<label class="vnspo-switch">' .
                '<input type="checkbox" id="' . esc_attr($id) . '" class="vnspo-toggle-cb" data-option="' . esc_attr($option) . '" value="1" ' . $checked . '>' .
                '<span class="vnspo-slider"></span>' .
            '</label>' .
        '</div>';
    }

    private function numberInputHtml($option, $label, $desc, $options, $min = 0, $max = 99999, $step = 1)
    {
        $value = isset($options[$option]) ? intval($options[$option]) : intval($options[$option] ?? 0);
        $id = 'opt-' . $option;
        return '<div class="vnspo-row">' .
            '<div class="vnspo-row-info">' .
                '<label for="' . esc_attr($id) . '" class="vnspo-row-label">' . esc_html($this->tr($label)) . '</label>' .
                '<span class="vnspo-row-desc">' . esc_html($this->tr($desc)) . '</span>' .
            '</div>' .
            '<input type="number" id="' . esc_attr($id) . '" name="vnspo_options[' . esc_attr($option) . ']" ' .
                'value="' . esc_attr($value) . '" min="' . intval($min) . '" max="' . intval($max) . '" step="' . intval($step) . '" ' .
                'class="vnspo-number-input" style="width:80px;padding:4px 8px;border:1px solid var(--v-border);border-radius:6px;">' .
        '</div>';
    }

    private function urlInputHtml($option, $label, $desc, $options, $placeholder = '')
    {
        $raw   = isset($options[$option]) ? (string) $options[$option] : '';
        $value = ('1' === $raw || '0' === $raw) ? '' : $raw;
        $id    = 'opt-' . $option;
        return '<div class="vnspo-row">' .
            '<div class="vnspo-row-info">' .
                '<label for="' . esc_attr($id) . '" class="vnspo-row-label">' . esc_html($this->tr($label)) . '</label>' .
                '<span class="vnspo-row-desc">' . esc_html($this->tr($desc)) . '</span>' .
            '</div>' .
            '<input type="url" id="' . esc_attr($id) . '" name="vnspo_options[' . esc_attr($option) . ']" data-option="' . esc_attr($option) . '" ' .
                'value="' . esc_attr($value) . '" placeholder="' . esc_attr($placeholder) . '" ' .
                'class="vnspo-input" style="min-width:260px;max-width:360px;padding:6px 10px;border:1px solid var(--v-border);border-radius:6px;">' .
        '</div>';
    }

    private function card($title, $icon_svg, $content, $collapsible = true)
    {
        $chevron = $collapsible ? '<svg class="vnspo-chevron" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="6 9 12 15 18 9"/></svg>' : '';
        $header_class = $collapsible ? 'vnspo-card-header' : 'vnspo-card-header no-cursor';

        return '<div class="vnspo-card">' .
            '<div class="' . esc_attr($header_class) . '">' .
                '<div class="vnspo-card-title-row">' .
                    '<div class="vnspo-card-icon">' . $icon_svg . '</div>' .
                    '<h3 class="vnspo-card-title">' . esc_html($this->tr($title)) . '</h3>' .
                '</div>' .
                $chevron .
            '</div>' .
            '<div class="vnspo-card-body">' . $content . '</div>' .
        '</div>';
    }

    /**
     * AJAX: Manually sync OTA JSON exclusions/policy from VN-Nexus Edge.
     */
    public function ajaxSyncOtaPolicy()
    {
        \check_ajax_referer('vnspo_ota_sync_nonce', 'nonce');
        if (!\current_user_can('manage_options')) {
            \wp_send_json_error(array('message' => __('Unauthorized.', 'vn-speed-optimizer')), 403);
        }

        $policy = $this->syncOtaPolicyFromEdge();
        if (empty($policy['version'])) {
            \wp_send_json_error(array('message' => __('Could not reach Edge policy endpoint.', 'vn-speed-optimizer')), 503);
        }

        \wp_send_json_success(array(
            'version'   => $policy['version'],
            'js_count'  => is_array($policy['delay_js_exclusions'] ?? null) ? count($policy['delay_js_exclusions']) : 0,
            'css_count' => is_array($policy['rucss_safelist'] ?? null) ? count($policy['rucss_safelist']) : 0,
        ));
    }

    /**
     * Pull read-only JSON rules from VN-Nexus Edge (WP.org compliant, zero remote PHP execution).
     */
    public function syncOtaPolicyFromEdge()
    {
        $endpoint = \defined('VNSPO_BRAIN_API_URL')
            ? \rtrim(VNSPO_BRAIN_API_URL, '/')
            : (\defined('VNSPO_EDGE_API_URL') ? \rtrim(VNSPO_EDGE_API_URL, '/') : 'https://edge.vn-nexus.com');
        $response = \wp_remote_get($endpoint . '/api/v1/policy', array(
            'timeout'   => 4,
            'sslverify' => true,
            'user-agent' => 'VN-Speed-Optimizer/' . (\defined('VNSPO_VERSION') ? (string) VNSPO_VERSION : (\defined('VNSPEED_VERSION') ? (string) VNSPEED_VERSION : '1.2.2')),
        ));

        if (\is_wp_error($response) || 200 !== (int) \wp_remote_retrieve_response_code($response)) {
            return \get_option('vnspo_ota_policy_v1', array());
        }

        $decoded = \json_decode(\wp_remote_retrieve_body($response), true);
        if (!is_array($decoded) || 1 !== (int) ($decoded['contract_version'] ?? 0)) {
            return \get_option('vnspo_ota_policy_v1', array());
        }

        $sanitized = array(
            'contract_version'    => 1,
            'version'             => \sanitize_text_field((string) ($decoded['version'] ?? '')),
            'updated_at'          => \sanitize_text_field((string) ($decoded['updated_at'] ?? '')),
            'delay_js_exclusions' => array_values(array_filter(array_map('sanitize_text_field', is_array($decoded['delay_js_exclusions'] ?? null) ? $decoded['delay_js_exclusions'] : array()))),
            'rucss_safelist'      => array_values(array_filter(array_map('sanitize_text_field', is_array($decoded['rucss_safelist'] ?? null) ? $decoded['rucss_safelist'] : array()))),
            'synced_at'           => \gmdate('c'),
        );

        $policy_store = new \VNSPO\Services\Cloud\PolicyStore();
        $edge_policy = $policy_store->get();
        $edge_policy['delay_js_exclusions'] = $sanitized['delay_js_exclusions'];
        $policy_store->put($edge_policy, 300);
        \update_option('vnspo_ota_policy_v1', $sanitized);
        return $sanitized;
    }

    /**
     * Emit lightweight PerformanceObserver RUM beacon on frontend to measure real visitor LCP.
     */
    public function renderFrontendRumBeacon()
    {
        if (\is_admin() || \wp_doing_ajax()) {
            return;
        }
        $options = \get_option('vnspo_options', array());
        if (empty($options['rum_enabled'])) {
            return;
        }
        $ajax_url = \admin_url('admin-ajax.php');
        $nonce = \wp_create_nonce('vnspo_rum_nonce');
        echo '<script>(function(){if(!("PerformanceObserver"in window))return;var lcp=0,sent=false;try{var po=new PerformanceObserver(function(l){var e=l.getEntries();if(e.length)lcp=Math.round(e[e.length-1].startTime);});po.observe({type:"largest-contentful-paint",buffered:true});}catch(e){return;}function send(){if(sent||lcp<50||lcp>60000)return;sent=true;var fd=new FormData();fd.append("action","vnspo_rum_beacon");fd.append("nonce","' . esc_js($nonce) . '");fd.append("lcp_ms",String(lcp));if(navigator.sendBeacon){navigator.sendBeacon("' . esc_url($ajax_url) . '",fd);}else{fetch("' . esc_url($ajax_url) . '",{method:"POST",body:fd,keepalive:true});}}document.addEventListener("visibilitychange",function(){if(document.visibilityState==="hidden")send();});window.addEventListener("pagehide",send);})();</script>';
    }

    /**
     * AJAX: Record real-user LCP measurement into vnspo_rum_lcp_ms.
     */
    public function ajaxRumBeacon()
    {
        \check_ajax_referer('vnspo_rum_nonce', 'nonce');
        $options = \get_option('vnspo_options', array());
        if (empty($options['rum_enabled'])) {
            \wp_send_json_error(array('message' => 'Local RUM is disabled.'), 403);
        }
        $lcp_ms = isset($_POST['lcp_ms']) ? (int) $_POST['lcp_ms'] : 0;
        if ($lcp_ms < 50 || $lcp_ms > 60000) {
            \wp_send_json_error(array('message' => 'Invalid LCP'), 400);
        }
        $remote_addr = isset($_SERVER['REMOTE_ADDR']) ? (string) $_SERVER['REMOTE_ADDR'] : '';
        if (false === \filter_var($remote_addr, FILTER_VALIDATE_IP)) {
            \wp_send_json_error(array('message' => 'RUM source could not be rate limited'), 400);
        }
        $rate_key = 'vnspo_rum_rate_' . \hash_hmac('sha256', $remote_addr, (string) \wp_salt('auth'));
        if (false !== \get_transient($rate_key)) {
            \wp_send_json_error(array('message' => 'RUM sample rate limit exceeded'), 429);
        }
        // Keep only a short-lived keyed digest; raw addresses are not stored or sent to Edge.
        \set_transient($rate_key, 1, 300);
        $prev = (int) \get_option('vnspo_rum_lcp_ms', 0);
        $next = $prev > 0 ? (int) round($prev * 0.7 + $lcp_ms * 0.3) : $lcp_ms;
        \update_option('vnspo_rum_lcp_ms', $next, false);
        \update_option('vnspo_rum_lcp_updated_at', \time(), false);
        $cwv = SafePreviewRollback::recordCwvSample($lcp_ms);
        \wp_send_json_success(array(
            'lcp_ms'           => $next,
            'auto_rolled_back' => $cwv['auto_rolled_back'],
        ));
    }

    /**
     * AJAX: Restore latest Safe-Rollback options checkpoint.
     */
    public function ajaxRollbackLatest()
    {
        \check_ajax_referer('vnspo_toggle', 'nonce');
        if (!\current_user_can('manage_options')) {
            \wp_send_json_error(array('message' => 'Unauthorized'), 403);
        }
        $restored = SafePreviewRollback::rollbackLatest();
        if (null === $restored) {
            \wp_send_json_error(array('message' => 'No rollback checkpoint available'), 404);
        }
        \wp_send_json_success(array('restored' => true, 'trigger' => $restored['trigger'] ?? 'manual'));
    }

    /**
     * AJAX: Return weekly Core Web Vitals trend report from recorded RUM samples.
     */
    public function ajaxCwvReport()
    {
        \check_ajax_referer('vnspo_toggle', 'nonce');
        if (!\current_user_can('manage_options')) {
            \wp_send_json_error(array('message' => 'Unauthorized'), 403);
        }
        \wp_send_json_success(SafePreviewRollback::getWeeklyCwvReport());
    }

    /**
     * AJAX: Generate an admin-only Safe-Preview URL for testing JS/CSS optimization.
     */
    public function ajaxPreviewUrl()
    {
        \check_ajax_referer('vnspo_toggle', 'nonce');
        if (!\current_user_can('manage_options')) {
            \wp_send_json_error(array('message' => 'Unauthorized'), 403);
        }
        $target = isset($_POST['url']) && is_scalar($_POST['url']) ? \esc_url_raw((string) \wp_unslash($_POST['url'])) : '';
        \wp_send_json_success(array('preview_url' => SafePreviewRollback::buildPreviewUrl($target)));
    }

    /**
     * Define 4 curated local speed presets for 1-click setup.
     *
     * @return array<string, array<string, mixed>>
     */
    private function getSpeedPresets(): array
    {
        $safe_options = array(
            'page_cache'                 => 1,
            'browser_cache'              => 1,
            'htaccess_gzip'              => 1,
            'htaccess_expires'           => 1,
            'htaccess_etag'              => 1,
            'font_display_swap'          => 1,
            'lazy_load'                  => 1,
            'lazy_iframes'               => 1,
            'disable_emojis'             => 1,
            'disable_embeds'             => 1,
            'smart_cleanup_head'         => 1,
            'fix_img_dimensions'         => 1,
            'defer_js'                   => 0,
            'interaction_delay_v2'       => 0,
            'enable_interaction_delay'   => 0,
            'async_css'                  => 0,
            'minify_html'                => 0,
            'speculation_rules'          => 0,
            'instant_touch'              => 0,
        );

        $balanced_options = array_merge($safe_options, array(
            'minify_html'              => 1,
            'youtube_lazy'             => 1,
            'disable_dashicons'        => 1,
            'disable_jquery_migrate'   => 1,
            'defer_js'                 => 1,
            'interaction_delay_v2'     => 1,
            'fast_llms_txt'            => 1,
            'fix_touch_targets'        => 1,
            'fix_empty_links'          => 1,
            'security_headers_enabled' => 1,
            'smart_security_headers'   => 1,
            'lazy_render'              => 1,
            'dns_prefetch'             => 1,
            'preconnect'               => 1,
        ));

        $aggressive_options = array_merge($balanced_options, array(
            'async_css'                              => 1,
            'speculation_rules'                      => 1,
            'instant_touch'                          => 1,
            'browser_cache_aggressive'               => 1,
            'browser_cache_stale_while_revalidate'   => 1,
            'lazy_vpi'                               => 1,
            'smart_fonts'                            => 1,
        ));

        $woocommerce_options = array_merge($balanced_options, array(
            'woo_optimize'      => 1,
            'speculation_rules' => 0,
            'async_css'         => 0,
            'heartbeat_control' => 'limit',
        ));

        return array(
            'safe' => array(
                'label'   => __('Safe', 'vn-speed-optimizer'),
                'badge'   => '',
                'desc'    => __('Zero-risk caching, browser cache, font-display & safe cleanup (no JS/CSS rewriting).', 'vn-speed-optimizer'),
                'options' => $safe_options,
            ),
            'balanced' => array(
                'label'   => __('Balanced', 'vn-speed-optimizer'),
                'badge'   => __('Recommended', 'vn-speed-optimizer'),
                'desc'    => __('Best speed-to-stability ratio: Page Cache, Delay JS with Auto-Heal, HTML minify & security headers.', 'vn-speed-optimizer'),
                'options' => $balanced_options,
            ),
            'aggressive' => array(
                'label'   => __('Aggressive', 'vn-speed-optimizer'),
                'badge'   => '',
                'desc'    => __('Maximum Core Web Vitals: Async CSS, Speculation Rules, Instant Touch, Smart Local Fonts & VPI.', 'vn-speed-optimizer'),
                'options' => $aggressive_options,
            ),
            'woocommerce' => array(
                'label'   => __('WooCommerce', 'vn-speed-optimizer'),
                'badge'   => '',
                'desc'    => __('Store-safe speed: unloads shop bloat on non-store pages, limits Heartbeat, protects checkout & cart scripts.', 'vn-speed-optimizer'),
                'options' => $woocommerce_options,
            ),
        );
    }

    /**
     * AJAX: Apply one of the curated 1-click speed presets after saving a rollback checkpoint.
     */
    public function ajaxApplyPreset()
    {
        \check_ajax_referer('vnspo_toggle', 'nonce');
        if (!\current_user_can('manage_options')) {
            \wp_send_json_error(array('message' => 'Unauthorized'), 403);
        }

        $preset_id = isset($_POST['preset']) ? \sanitize_key(\wp_unslash($_POST['preset'])) : '';
        $presets   = $this->getSpeedPresets();
        if (!isset($presets[$preset_id])) {
            \wp_send_json_error(array('message' => 'Unknown preset'), 400);
        }

        $options = \get_option('vnspo_options', array());
        if (!is_array($options)) {
            $options = array();
        }

        SafePreviewRollback::saveCheckpoint($options, 'preset_' . $preset_id);

        $preserve = array(
            'object_cache_enabled',
            'vnspeed_edge_metrics_consent',
            'vnspeed_edge_asset_consent',
            'community_acceleration',
            'community_cdn',
        );
        $preserved = array();
        foreach ($preserve as $pk) {
            if (array_key_exists($pk, $options)) {
                $preserved[$pk] = $options[$pk];
            }
        }

        foreach ($presets[$preset_id]['options'] as $key => $val) {
            $options[$key] = $val;
        }
        foreach ($preserved as $pk => $pv) {
            $options[$pk] = $pv;
        }
        $options['active_preset'] = $preset_id;

        \update_option('vnspo_options', $options);
        \do_action('vnspo_flush_cache');
        if (function_exists('wp_cache_flush')) {
            \wp_cache_flush();
        }

        $this->recordActivity('preset_applied', $preset_id);

        \wp_send_json_success(array(
            'preset' => $preset_id,
            'label'  => $presets[$preset_id]['label'],
            'score'  => $this->calculateScore($options),
        ));
    }

    /**
     * AJAX: Switch between Simple and Advanced admin interface modes.
     */
    public function ajaxToggleUiMode()
    {
        \check_ajax_referer('vnspo_toggle', 'nonce');
        if (!\current_user_can('manage_options')) {
            \wp_send_json_error(array('message' => 'Unauthorized'), 403);
        }

        $raw  = isset($_POST['mode']) ? \sanitize_key(\wp_unslash($_POST['mode'])) : 'simple';
        $mode = 'advanced' === $raw ? 'advanced' : 'simple';
        \update_option('vnspo_ui_mode', $mode, false);

        \wp_send_json_success(array('ui_mode' => $mode));
    }

    /**
     * AJAX: Clear scripts automatically excluded by AutoHealService.
     */
    public function ajaxClearAutoHealExclusions()
    {
        \check_ajax_referer('vnspo_toggle', 'nonce');
        if (!\current_user_can('manage_options')) {
            \wp_send_json_error(array('message' => 'Unauthorized'), 403);
        }

        \delete_option('vnspo_auto_heal_exclusions');
        \do_action('vnspo_flush_cache');

        \wp_send_json_success(array('cleared' => true));
    }

    /**
     * AJAX: Clear learned RUM Auto-Priority LCP/ATF elements.
     */
    public function ajaxResetPriorityElements()
    {
        \check_ajax_referer('vnspo_toggle', 'nonce');
        if (!\current_user_can('manage_options')) {
            \wp_send_json_error(array('message' => 'Unauthorized'), 403);
        }

        \delete_option('vnspo_priority_elements');
        \do_action('vnspo_flush_cache');

        \wp_send_json_success(array('cleared' => true));
    }
}
