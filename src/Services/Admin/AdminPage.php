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
     * This replaces the hardcoded $all_options array.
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
        \add_action('wp_footer', array($this, 'renderFrontendRumBeacon'), 99);
        \add_action('vnspo_ota_policy_cron', array($this, 'syncOtaPolicyFromEdge'));
        // Older releases scheduled this external request without an opt-in.
        // Keep policy refresh administrator-initiated and remove legacy events.
        \wp_clear_scheduled_hook('vnspo_ota_policy_cron');
        \add_action('admin_post_vnspo_save_settings', array($this, 'handleSettingsSave'));
    }

    public function addAdminMenu()
    {
        \add_menu_page(
            __('VN Speed Optimizer', 'vn-speed-optimizer'),
            __('VN Speed Optimizer', 'vn-speed-optimizer'),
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
                    ? \sanitize_text_field($_POST['vnspo_options'][$key])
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

        // Handle special options & keep community opt-in state mirrored cleanly
        $options[$option] = $value;
        if ('security_headers_enabled' === $option) {
            $options['smart_security_headers'] = $value;
        }
        \update_option('vnspo_options', $options);

        if (in_array($option, array('vnspeed_edge_metrics_consent', 'vnspeed_edge_asset_consent', 'community_acceleration', 'community_cdn'), true)) {
            $is_any_opted_in = (bool) \get_option('vnspeed_edge_metrics_consent', false)
                || (bool) \get_option('vnspeed_edge_asset_consent', false);
            if (class_exists('\VNSPO\Services\Cloud\LocalHubResponder')) {
                \VNSPO\Services\Cloud\LocalHubResponder::registerLocalNodeHeartbeat($is_any_opted_in);
            }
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

            // Warm once then measure cached hit
            \wp_remote_get($url, array('timeout' => 10, 'sslverify' => true, 'redirection' => 2));
            $t2 = microtime(true);
            $res_cached = \wp_remote_get($url, array('timeout' => 10, 'sslverify' => true, 'redirection' => 2));
            $cached_ms = (int) round((microtime(true) - $t2) * 1000);
            if (\is_wp_error($res_cached)) {
                continue;
            }

            $vnspo_hdr = (string) \wp_remote_retrieve_header($res_cached, 'x-vnspo-cache');
            $ls_hdr    = (string) \wp_remote_retrieve_header($res_cached, 'x-litespeed-cache');
            $cf_hdr    = (string) \wp_remote_retrieve_header($res_cached, 'cf-cache-status');
            $cache_hit = (0 === strcasecmp($vnspo_hdr, 'HIT'))
                || (0 === strcasecmp($ls_hdr, 'hit'))
                || (0 === strcasecmp($cf_hdr, 'HIT'));

            $saved = max(0, $origin_ms - $cached_ms);
            $pct = $origin_ms > 0 ? (int) round(($saved / $origin_ms) * 100) : 0;

            $pages[] = array(
                'key'             => $target['key'],
                'label'           => $target['label'],
                'origin_ms'       => $origin_ms,
                'cached_ms'       => $cached_ms,
                'improvement_pct' => $pct,
                'cache_hit'       => $cache_hit,
                'cache_header'    => $vnspo_hdr ?: ($ls_hdr ?: $cf_hdr),
            );
            $sum_origin += $origin_ms;
            $sum_cached += $cached_ms;
        }

        if (empty($pages)) {
            \wp_send_json_error(array('message' => __('Could not reach site URLs for loopback measurement.', 'vn-speed-optimizer')));
        }

        $count = count($pages);
        $avg_origin_ms = (int) round($sum_origin / $count);
        $avg_cached_ms = (int) round($sum_cached / $count);
        $saved_ms = max(0, $avg_origin_ms - $avg_cached_ms);
        $improvement_pct = $avg_origin_ms > 0 ? (int) round(($saved_ms / $avg_origin_ms) * 100) : 0;

        $options = \get_option('vnspo_options', array());
        $cache_layer = $this->getCacheLayerStatus($options);
        $tip_keys = $this->buildSpeedRecommendations($avg_origin_ms, $avg_cached_ms, $options, $cache_layer);
        $recommendations = array_map(array($this, 'getSpeedTipText'), $tip_keys);

        $entry = array(
            'origin_ms'       => $avg_origin_ms,
            'cached_ms'       => $avg_cached_ms,
            'saved_ms'        => $saved_ms,
            'improvement_pct' => $improvement_pct,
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

        $plugin_dir = defined('VNSPEED_PATH') ? VNSPEED_PATH : dirname(__DIR__, 3) . '/';
        $css_ver = VNSPEED_VERSION . '-' . (string) (@filemtime($plugin_dir . 'assets/admin.css') ?: '0');
        $js_ver  = VNSPEED_VERSION . '-' . (string) (@filemtime($plugin_dir . 'assets/admin.js') ?: '0');

        \wp_enqueue_style(
            'vnspo-admin-css',
            VNSPEED_PLUGIN_URL . 'assets/admin.css',
            array(),
            $css_ver
        );

        \wp_enqueue_script(
            'vnspo-admin-js',
            VNSPEED_PLUGIN_URL . 'assets/admin.js',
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

        $eyes_active = class_exists('VNSPO\\Services\\AI\\SmartEyes') && (bool) \get_option('vnspo_smart_eyes_enabled');
        $plugin_header = function_exists('get_file_data')
            ? \get_file_data(VNSPEED_PLUGIN_FILE, array('Version' => 'Version'), 'plugin')
            : array();
        $display_version = ! empty($plugin_header['Version']) ? $plugin_header['Version'] : '1.2.0';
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
        <div>
            <h1 class="vnspo-title" style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
                VN Speed Optimizer
                <?php if ($pro_licensed) : ?>
                    <span style="display:inline-flex;align-items:center;padding:3px 10px;border-radius:999px;font-size:12px;font-weight:700;letter-spacing:0.04em;line-height:1.2;background:linear-gradient(135deg,#f59e0b,#d97706);color:#fff;box-shadow:0 2px 6px rgba(217,119,6,.35);"><?php echo esc_html($pro_tier ?: 'PRO'); ?></span>
                <?php elseif ($pro_active) : ?>
                    <a href="<?php echo esc_url(admin_url('admin.php?page=vn-speed-optimizer&tab=pro')); ?>" style="display:inline-flex;align-items:center;padding:4px 12px;border-radius:999px;font-size:12px;font-weight:600;letter-spacing:normal;line-height:1.2;background:#fef3c7;color:#92400e;border:1px solid #f59e0b;text-decoration:none;"><?php echo esc_html__('PRO — Activate License', 'vn-speed-optimizer'); ?></a>
                <?php endif; ?>
            </h1>
            <p class="vnspo-subtitle">
                <?php echo $pro_licensed
                    ? esc_html__('Pro Engine Active — RUCSS, Smart Delay JS, Bulk AVIF & Edge Purge', 'vn-speed-optimizer')
                    : esc_html__('Local-first optimization with optional Edge services', 'vn-speed-optimizer'); ?>
            </p>
        </div>
    </div>
    <div class="vnspo-header-actions">
        <span class="vnspo-version-badge">v<?php echo esc_html($display_version); ?></span>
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
<?php endif; ?>
    <?php // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Rendered with internal escaping.
        echo $this->renderTabContent($active_tab, $options); ?>
</div>

<!-- FOOTER -->
<div class="vnspo-footer">
    <span><?php echo esc_html__('VN Speed Optimizer — Edge-powered performance', 'vn-speed-optimizer'); ?></span>
    <div class="vnspo-footer-links">
        <a href="https://wordpress.org/support/plugin/vn-speed-optimizer/" target="_blank"><?php echo esc_html__('Support', 'vn-speed-optimizer'); ?></a>
        <span>&middot;</span>
        <a href="https://wordpress.org/plugins/vn-speed-optimizer/#reviews" target="_blank"><?php echo esc_html__('Rate', 'vn-speed-optimizer'); ?></a>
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
            html += '<div style="margin-top:10px;padding:10px 12px;border:1px solid var(--v-border);border-radius:8px;display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:8px;background:rgba(59,130,246,0.06);">' +
                '<span style="color:var(--v-text);"><strong>Pro Tip:</strong> Auto-compress all ' + Number(data.total_count || items.length) + ' images in 1 click, auto-optimize on upload &amp; generate AVIF + Mobile responsive sizes.</span>' +
                '<a href="<?php echo esc_url('https://vn-nexus.com/vnspo-pro'); ?>" target="_blank" rel="noopener noreferrer" class="button button-primary button-small"><?php echo esc_js(__('Upgrade to Pro', 'vn-speed-optimizer')); ?></a>' +
                '</div>';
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
        var $n = $('<div class="vnspo-notice ' + cls + '">' + msg + '</div>');
        $('.vnspo-wrap').prepend($n);
        setTimeout(function() { $n.fadeOut(300, function() { $(this).remove(); }); }, 3000);
    }

    // Card collapse
    $(document).on('click', '.vnspo-card-header', function() {
        $(this).next('.vnspo-card-body').slideToggle(200);
        $(this).find('.vnspo-chevron').toggleClass('rotated');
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
        $is_pro_active = (bool) \apply_filters('vnspo_is_pro_active', false);
        if ($is_pro_active) {
            $title = $is_vi ? 'Gói Pro đang hoạt động' : 'Pro add-on is active';
            $message = $is_vi
                ? 'License Pro đã được kích hoạt trên website này. Các tính năng mở rộng (Bulk AVIF, RUCSS, Smart Delay JS, SEO & Ads Booster) đang sẵn sàng.'
                : 'Your Pro license is active on this website. Extended modules (Bulk AVIF, RUCSS, Smart Delay JS, SEO & Ads Booster) are enabled.';
        } else {
            $title = $is_vi ? 'Gói Pro chưa được kích hoạt' : 'Pro add-on is not activated';
            $message = $is_vi
                ? 'Website này đang chạy bản Free. Cài đặt add-on Pro và kích hoạt license để mở khóa Bulk AVIF, RUCSS, Smart Delay JS và SEO & Ads Booster.'
                : 'This website is running the Free edition. Install the Pro add-on and activate a license to unlock Bulk AVIF, RUCSS, Smart Delay JS, and SEO & Ads Booster.';
        }
        $product_url = 'https://vn-nexus.com/vnspo-pro';

        ob_start();
        ?>
        <section class="vnspo-release-plans" aria-labelledby="vnspo-plans-title">
            <h2 id="vnspo-plans-title"><?php echo esc_html($title); ?></h2>
            <p><?php echo esc_html($message); ?></p>
            <p><a class="button button-secondary" href="<?php echo esc_url($product_url); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html($is_vi ? 'Xem thông tin gói Pro' : 'Explore VNSPO Pro'); ?></a></p>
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
                '<label for="' . $id . '" class="vnspo-row-label">' . esc_html($this->tr($label)) . '</label>' .
                '<span class="vnspo-row-desc">' . esc_html($this->tr($desc)) . '</span>' .
            '</div>' .
            '<label class="vnspo-switch">' .
                '<input type="checkbox" id="' . $id . '" class="vnspo-toggle-cb" data-option="' . esc_attr($option) . '" value="1" ' . $checked . '>' .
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
                '<label for="' . $id . '" class="vnspo-row-label">' . esc_html($this->tr($label)) . '</label>' .
                '<span class="vnspo-row-desc">' . esc_html($this->tr($desc)) . '</span>' .
            '</div>' .
            '<input type="number" id="' . $id . '" name="vnspo_options[' . esc_attr($option) . ']" ' .
                'value="' . esc_attr($value) . '" min="' . $min . '" max="' . $max . '" step="' . $step . '" ' .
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
                '<label for="' . $id . '" class="vnspo-row-label">' . esc_html($this->tr($label)) . '</label>' .
                '<span class="vnspo-row-desc">' . esc_html($this->tr($desc)) . '</span>' .
            '</div>' .
            '<input type="url" id="' . $id . '" name="vnspo_options[' . esc_attr($option) . ']" data-option="' . esc_attr($option) . '" ' .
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

    private function tabDashboard($options)
    {
        // Use new Dashboard V2
        return $this->renderDashboardV2($options);
    }

    private function tabCleanup($options)
    {
        $icon = '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="1 4 1 10 7 10"/><path d="M3.51 15a9 9 0 1 0 2.13-9.36L1 10"/></svg>';

        $content  = '<div class="vnspo-section-title">Head Cleanup</div>';
        $content .= $this->toggleHtml('disable_emojis', 'Disable Emojis', 'Remove wp-emoji.js from frontend to save bandwidth', $options);
        $content .= $this->toggleHtml('disable_embeds', 'Disable Embeds', 'Prevent others from embedding your site (oEmbed)', $options);
        $content .= $this->toggleHtml('smart_cleanup_head', 'Smart Head Cleanup', 'Remove Shortlink, RSD, WLW manifest, and Windows Live Writer tags', $options);
        $content .= $this->toggleHtml('disable_dashicons', 'Disable Dashicons', 'Remove dashicons.min.css from frontend', $options);

        $content .= '<div class="vnspo-section-title">Advanced Bloat</div>';
        $content .= $this->toggleHtml('disable_xmlrpc', 'Disable XML-RPC', 'Block XML-RPC pingbacks and trackbacks for security', $options);
        $content .= $this->toggleHtml('disable_jquery_migrate', 'Disable jQuery Migrate', 'Remove legacy jQuery migration script', $options);
        $content .= $this->toggleHtml('disable_block_css', 'Disable Block CSS', 'Remove Gutenberg block library CSS if using Page Builder', $options);
        $content .= $this->toggleHtml('disable_rss_feeds', 'Disable RSS Feeds', 'Disable site feeds to save CPU cycles', $options);
        if (class_exists('WooCommerce')) {
            $content .= $this->toggleHtml('woo_optimize', 'Smart WooCommerce', 'Unload WooCommerce scripts and styles on non-shop pages', $options);
        }

        $content .= '<div class="vnspo-section-title">Database Cleanup</div>';
        $content .= $this->toggleHtml('db_auto_revisions', 'Auto-Revisions', 'Automatically clean post revisions on schedule', $options);
        $content .= $this->toggleHtml('db_auto_drafts', 'Auto-Drafts', 'Remove auto-drafts periodically', $options);
        $content .= $this->toggleHtml('db_auto_trash', 'Auto-Trash', 'Auto-purge items in trash', $options);
        $content .= $this->toggleHtml('db_auto_spam', 'Auto-Spam', 'Automatically delete comments already marked as spam', $options);
        $content .= $this->toggleHtml('db_auto_transients', 'Auto-Transients', 'Clean expired transients automatically', $options);
        $content .= '<div class="vnspo-row"><div class="vnspo-row-info"><label class="vnspo-row-label">' . esc_html__('Immediate Database & Log Cleanup', 'vn-speed-optimizer') . '</label><span class="vnspo-row-desc">' . esc_html__('Delete revisions, auto-drafts, expired transients, completed ActionScheduler logs, optimize tables, and truncate oversized error_log files (>5MB).', 'vn-speed-optimizer') . '</span></div><button type="button" class="button button-secondary" onclick="vnspo_db_bulk(\'clean_all\')">' . esc_html__('Clean Database, ActionScheduler & Error Logs Now', 'vn-speed-optimizer') . '</button></div>';

        $content .= '<div class="vnspo-section-title">Heartbeat Control</div>';
        $hb = $options['heartbeat_control'] ?? '';
        $content .= '<div class="vnspo-row"><div class="vnspo-row-info"><label class="vnspo-row-label">Heartbeat Frequency</label><span class="vnspo-row-desc">Control WordPress heartbeat (admin-ajax.php usage)</span></div>' .
            '<select name="vnspo_options[heartbeat_control]" class="vnspo-select">' .
            '<option value=""' . ($hb === '' ? ' selected' : '') . '>Default (WP)</option>' .
            '<option value="limit"' . ($hb === 'limit' ? ' selected' : '') . '>Limit (60s)</option>' .
            '<option value="aggressive"' . ($hb === 'aggressive' ? ' selected' : '') . '>Aggressive (120s)</option>' .
            '<option value="disable_dashboard"' . ($hb === 'disable_dashboard' ? ' selected' : '') . '>Disable Dashboard</option>' .
            '<option value="desktop_only"' . ($hb === 'desktop_only' ? ' selected' : '') . '>Desktop Only</option>' .
            '</select></div>';

        return $this->card('Cleanup & Optimization', $icon, $content);
    }

    private function tabPerformance($options)
    {
        $icon = '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="13 2 3 14 12 14 11 22 21 10 12 10 13 2"/></svg>';

        $t1  = '<div class="vnspo-section-title">Render Blocking Elimination</div>';
        $t1 .= $this->toggleHtml('async_css', 'Async CSS Loading', 'Load stylesheets asynchronously to eliminate render-blocking (preload+onload pattern)', $options);
        $t1 .= $this->urlInputHtml('lcp_preload_url', 'LCP Preload URL', 'Full image URL of the hero/LCP image to preload in head (leave empty when unused)', $options, 'https://example.com/wp-content/uploads/hero.webp');
        $t1 .= $this->toggleHtml('interaction_delay_v2', 'Delay Non-Critical JS', 'Delay non-critical JS until user interaction with automatic fallback', $options);
        $t1 .= $this->numberInputHtml('delay_js_timeout', 'Auto-Trigger Delay (seconds)', 'Automatically trigger delayed JS after this many seconds (default: 10)', $options, 5, 120);
        $t1 .= $this->toggleHtml('speculation_rules', 'Speculation Rules API', 'Instant page navigation on hover using Chrome\'s native Speculation Rules API', $options);
        $t1 .= $this->toggleHtml('instant_touch', 'Instant Touch', 'Prefetch next page when user hovers a link for zero-latency navigation', $options);

        $t1 .= '<div class="vnspo-section-title">DNS & Connection Hints</div>';
        $t1 .= $this->toggleHtml('dns_prefetch', 'DNS Prefetch', 'Pre-resolve DNS for external domains to speed up connections', $options);
        $t1 .= $this->toggleHtml('dns_prefetch_enhancer', 'DNS Prefetch Enhancer', 'Auto-detect external domains in HTML and add preconnect hints for 50+ services', $options);
        $t1 .= $this->toggleHtml('preconnect', 'Preconnect Hints', 'Pre-establish TCP/TLS connections to third-party origins', $options);

        $t1 .= '<div class="vnspo-section-title">Browser Caching</div>';
        $t1 .= $this->toggleHtml('browser_cache', 'Browser Cache', 'Set Cache-Control and Expires headers via .htaccess for static assets', $options);
        $t1 .= $this->toggleHtml('browser_cache_aggressive', 'Aggressive Browser Cache', 'Extend cache duration for images, fonts, and media files', $options);
        $t1 .= $this->toggleHtml('browser_cache_immutable', 'Immutable Cache Headers', 'Mark versioned assets as immutable to prevent unnecessary revalidation', $options);
        $t1 .= $this->toggleHtml('browser_cache_stale_while_revalidate', 'Stale-While-Revalidate', 'Serve cached content immediately while fetching updates in background', $options);

        $t1 .= '<div class="vnspo-section-title">Core</div>';
        $t1 .= $this->toggleHtml('lazy_render', 'Native Lazy Render', 'Use CSS content-visibility:auto to skip rendering off-screen elements', $options);
        $t1 .= $this->toggleHtml('minify_html', 'Minify HTML', 'Remove whitespace and HTML comments from page output', $options);
        $t1 .= $this->toggleHtml('fast_llms_txt', 'Fast /llms.txt (Agentic Ready)', 'Serve a lightweight cached /llms.txt compliant with llmstxt.org without SEO-plugin timeouts', $options);

        return $this->card('Performance', $icon, $t1);
    }

    private function tabFonts($options)
    {
        $icon = '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="4 7 4 4 20 4 20 7"/><line x1="9" y1="20" x2="15" y2="20"/><line x1="12" y1="4" x2="12" y2="20"/></svg>';

        $content  = '<div class="vnspo-section-title">Font Optimization</div>';
        $content .= $this->toggleHtml('font_display_swap', 'Font Display Swap', 'Add font-display:swap to prevent Flash of Invisible Text (FOIT)', $options);
        $content .= $this->toggleHtml('smart_fonts', 'Smart Fonts (Local Google Fonts)', 'Download and self-host Google Fonts to eliminate external requests', $options);
        $content .= $this->toggleHtml('smart_fonts_local', 'Font CLS Fix', 'Fix Cumulative Layout Shift from font loading', $options);

        $content .= '<div class="vnspo-section-title">Self-Host CDN</div>';
        $content .= $this->toggleHtml('local_cdn_enabled', 'Enable Self-Host CDN', 'Self-host remote icon/JS libraries (Font Awesome, jsDelivr, cdnjs) locally to eliminate external requests', $options);
        $content .= $this->toggleHtml('local_cdn_fontawesome', 'Local CDN: Font Awesome', 'Mirror Font Awesome locally', $options);
        $content .= $this->toggleHtml('local_cdn_jsdelivr', 'Local CDN: jsDelivr', 'Mirror jsDelivr assets locally', $options);
        $content .= $this->toggleHtml('local_cdn_cdnjs', 'Local CDN: cdnjs', 'Mirror cdnjs assets locally', $options);

        return $this->card('Fonts & CDN Assets', $icon, $content);
    }

    private function tabMedia($options)
    {
        $icon = '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="8.5" cy="8.5" r="1.5"/><polyline points="21 15 16 10 5 21"/></svg>';

        $content  = '<div class="vnspo-section-title">Lazy Loading</div>';
        $content .= $this->toggleHtml('lazy_load', 'Lazy Load Images', 'Load images only when scrolled into viewport using IntersectionObserver', $options);
        $content .= $this->toggleHtml('lazy_load_v2', 'Enhanced Lazy Load v2', 'Use native lazy loading with IntersectionObserver fallback for older browsers', $options);
        $content .= $this->toggleHtml('lazy_images', 'Lazy Images', 'Lazy load all images including background images and picture sources', $options);
        $content .= $this->toggleHtml('lazy_iframes', 'Lazy Load Iframes', 'Lazy load all iframes (video embeds, widgets)', $options);
        $content .= $this->toggleHtml('lazy_backgrounds', 'Lazy Load Backgrounds', 'Lazy load CSS background-image with IntersectionObserver', $options);
        $content .= $this->toggleHtml('lazy_vpi', 'Viewport Images Priority (VPI)', 'Eager load first 3 above-the-fold images for faster LCP', $options);
        $content .= $this->toggleHtml('lqip_placeholder', 'LQIP Placeholders', 'Generate Low Quality Image Placeholders to prevent CLS during lazy load', $options);

        $content .= '<div class="vnspo-section-title">Video Optimization</div>';
        $content .= $this->toggleHtml('youtube_lazy', 'YouTube Lazy Load', 'Replace iframes with clickable preview thumbnail (privacy-enhanced)', $options);
        $yt_quality = $options['youtube_thumb_quality'] ?? 'hq';
        $content .= '<div class="vnspo-row"><div class="vnspo-row-info"><label class="vnspo-row-label">YouTube Thumbnail Quality</label><span class="vnspo-row-desc">Image quality for YouTube thumbnails</span></div>' .
            '<select name="vnspo_options[youtube_thumb_quality]" class="vnspo-select">' .
            '<option value="default"' . ($yt_quality === 'default' ? ' selected' : '') . '>Default</option>' .
            '<option value="mqdefault"' . ($yt_quality === 'mqdefault' ? ' selected' : '') . '>Medium</option>' .
            '<option value="hqdefault"' . ($yt_quality === 'hqdefault' ? ' selected' : '') . '>High</option>' .
            '<option value="sddefault"' . ($yt_quality === 'sddefault' ? ' selected' : '') . '>Standard</option>' .
            '<option value="maxresdefault"' . ($yt_quality === 'maxresdefault' ? ' selected' : '') . '>Max Resolution</option>' .
            '</select></div>';

        $content .= '<div class="vnspo-section-title">Other Media</div>';
        $content .= $this->toggleHtml('smart_images', 'Smart Image Priority & Local WebP', 'Prioritize hero image (fetchpriority=high) and serve local .webp files when available on disk', $options);
        $content .= $this->toggleHtml('google_maps_lazy', 'Smart Maps (Click-to-Load)', 'Replace Google Maps with clickable preview', $options);
        $content .= $this->toggleHtml('local_gravatar', 'Local Gravatar Cache', 'Cache avatars locally to reduce DNS lookups', $options);
        $content .= $this->toggleHtml('smart_embeds', 'Smart Embeds', 'Optimize embedded content (videos, maps, social posts)', $options);
        $content .= $this->toggleHtml('fix_img_dimensions', 'Fix Image Dimensions', 'Add width/height attributes to prevent CLS', $options);

        return $this->card('Media & Images', $icon, $content);
    }

    private function tabImageOptimizer($options)
    {
        $icon = '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="8.5" cy="8.5" r="1.5"/><polyline points="21 15 16 10 5 21"/></svg>';

        $imagick_formats = array();
        if (\class_exists('\\Imagick')) {
            try {
                $imagick_formats = array_map('strtoupper', \Imagick::queryFormats());
            } catch (\Throwable $e) {
                $imagick_formats = array();
            }
        }
        $imagick_jpeg = in_array('JPEG', $imagick_formats, true) || in_array('JPG', $imagick_formats, true);
        $imagick_png  = in_array('PNG', $imagick_formats, true);
        $imagick_webp = in_array('WEBP', $imagick_formats, true);
        $imagick_avif = in_array('AVIF', $imagick_formats, true);
        $gd_jpeg = \function_exists('imagecreatefromjpeg') && \function_exists('imagejpeg');
        $gd_png  = \function_exists('imagecreatefrompng') && \function_exists('imagepng');
        $gd_webp = \function_exists('imagecreatefromwebp') && \function_exists('imagewebp');
        $gd_avif = \function_exists('imageavif');
        $status_text = static function ($available) {
            return $available ? __('Available', 'vn-speed-optimizer') : __('Not detected', 'vn-speed-optimizer');
        };

        $is_pro_licensed  = (bool) \apply_filters('vnspo_is_pro_active', false);
        $is_pro_installed = \defined('VNSPO_PRO_VERSION');

        if ($is_pro_licensed) {
            $pro_action_btn = '<button type="button" id="vnspo-pro-bulk-images-btn" class="button button-primary">' . esc_html__('Bulk Compress + AVIF (Pro)', 'vn-speed-optimizer') . '</button>';
        } elseif ($is_pro_installed) {
            $pro_action_btn = '<a href="' . esc_url(admin_url('admin.php?page=vn-speed-optimizer&tab=pro')) . '" class="button button-secondary">' . esc_html__('Activate Pro for Bulk + AVIF', 'vn-speed-optimizer') . '</a>';
        } else {
            $pro_action_btn = '<a href="' . esc_url('https://vn-nexus.com/vnspo-pro') . '" target="_blank" rel="noopener noreferrer" class="button button-secondary">' . esc_html__('Bulk + AVIF + Auto-Resize (Pro)', 'vn-speed-optimizer') . '</a>';
        }

        $scanner  = '<div class="vnspo-row" style="flex-direction:column;align-items:stretch;gap:12px;">';
        $scanner .= '<div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px;">' .
            '<div class="vnspo-row-info">' .
                '<span class="vnspo-row-label">' . esc_html($is_pro_licensed ? __('Pro Bulk Image & AVIF Optimizer (> 80 KB)', 'vn-speed-optimizer') : __('Local WebP / Image Compressor (> 80 KB)', 'vn-speed-optimizer')) . '</span>' .
                '<span class="vnspo-row-desc">' . esc_html($is_pro_licensed
                    ? __('Scan wp-content/uploads, run 1-click Bulk Compress + AVIF (25 images/batch), or auto-compress on upload using hosting Imagick/GD.', 'vn-speed-optimizer')
                    : __('Scan wp-content/uploads for oversized images and manually re-compress individual files locally using hosting Imagick/GD (only overwrites when smaller).', 'vn-speed-optimizer')) . '</span>' .
            '</div>' .
            '<div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;">' .
                '<input type="search" id="vnspo-scan-image-search" placeholder="' . esc_attr__('Filter filename (e.g. hero-mobile)...', 'vn-speed-optimizer') . '" class="vnspo-input" style="min-width:210px;padding:4px 10px;border:1px solid var(--v-border);border-radius:6px;">' .
                '<button type="button" id="vnspo-scan-images-btn" class="button button-primary">' . esc_html__('Scan Oversized Images', 'vn-speed-optimizer') . '</button>' .
                $pro_action_btn .
            '</div>' .
        '</div>';
        $scanner .= '<div id="vnspo-oversized-results" style="font-size:13px;color:var(--v-muted);">' . esc_html__('Click "Scan Oversized Images" to inspect real file sizes in wp-content/uploads.', 'vn-speed-optimizer') . '</div>';
        $scanner .= '<div class="notice notice-info inline" style="margin:12px 0;padding:8px 12px;">';
        $scanner .= '<p><strong>' . esc_html__('PHP image support detected on this site', 'vn-speed-optimizer') . '</strong></p><ul style="list-style:disc;margin-left:20px;">';
        /* translators: Dynamic value placeholder. */
        $scanner .= '<li><strong>JPEG:</strong> ' . esc_html(sprintf(__('Imagick: %1$s; GD: %2$s', 'vn-speed-optimizer'), $status_text($imagick_jpeg), $status_text($gd_jpeg))) . '</li>';
        /* translators: Dynamic value placeholder. */
        $scanner .= '<li><strong>PNG:</strong> ' . esc_html(sprintf(__('Imagick: %1$s; GD: %2$s', 'vn-speed-optimizer'), $status_text($imagick_png), $status_text($gd_png))) . '</li>';
        /* translators: Dynamic value placeholder. */
        $scanner .= '<li><strong>WebP:</strong> ' . esc_html(sprintf(__('Imagick: %1$s; GD: %2$s', 'vn-speed-optimizer'), $status_text($imagick_webp), $status_text($gd_webp))) . '</li>';
        /* translators: Dynamic value placeholder. */
        $scanner .= '<li><strong>AVIF generation:</strong> ' . esc_html(sprintf(__('Imagick: %1$s; GD: %2$s', 'vn-speed-optimizer'), $status_text($imagick_avif), $status_text($gd_avif))) . '</li>';
        $scanner .= '</ul>';
        if ($is_pro_licensed) {
            $scanner .= '<p><strong>' . esc_html__('Pro Bulk + AVIF Engine Active:', 'vn-speed-optimizer') . '</strong> ' . esc_html__('Batch compression (up to 25 images/click), automatic upload optimization, and .avif sibling generation are enabled. Configure quality in the Pro Engine tab.', 'vn-speed-optimizer') . '</p></div>';
        } else {
            $scanner .= '<p>' . esc_html__('The Free compressor handles one image at a time and needs Imagick or GD support for that format. In cPanel, enable imagick or gd for the PHP version used by this site; GD must include WebP support to process WebP. If an extension is unavailable, ask your hosting provider to enable it. VN Speed Optimizer cannot enable PHP extensions itself.', 'vn-speed-optimizer') . '</p></div>';
        }
        $scanner .= '</div>';

        if ($is_pro_licensed) {
            $settings  = '<p style="margin:0;">' . esc_html__('Automatic WebP/AVIF conversion on upload, bulk compression, and frontend AVIF delivery are active via VNSPO Pro.', 'vn-speed-optimizer') . ' ';
            $settings .= '<a href="' . esc_url(admin_url('admin.php?page=vn-speed-optimizer&tab=pro')) . '">' . esc_html__('Configure in Pro Engine →', 'vn-speed-optimizer') . '</a></p>';
        } else {
            $settings  = '<p style="margin:0;">' . esc_html__('The Free edition provides manual per-image scanning and compression above. Automatic compression on upload, bulk library optimization, and AVIF generation require VNSPO Pro.', 'vn-speed-optimizer') . ' ';
            $settings .= '<a href="' . esc_url('https://vn-nexus.com/vnspo-pro') . '" target="_blank" rel="noopener noreferrer">' . esc_html__('Learn more about VNSPO Pro →', 'vn-speed-optimizer') . '</a></p>';
        }

        return $this->card('Image Optimizer (Scanner & Compressor)', $icon, $scanner) .
            $this->card('Automatic WebP & AVIF (Pro)', $icon, $settings);
    }

    private function tabCache($options)
    {
        $icon = '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="22 12 18 12 15 21 9 3 6 12 2 12"/></svg>';

        $content  = '<div class="vnspo-section-title">Cache Preload</div>';
        $content .= $this->toggleHtml('preload_queue_enabled', 'Preload Queue', 'Database-backed persistent queue for preloading pages via sitemap', $options);
        $content .= $this->toggleHtml('preloader_enabled', 'Cache Preloader', 'Warm up page cache by crawling your XML sitemap automatically', $options);
        $content .= $this->numberInputHtml('preload_queue_concurrent', 'Concurrent Requests', 'Simultaneous preload requests (default: 3)', $options, 1, 20);
        $content .= $this->numberInputHtml('preload_queue_batch_size', 'Batch Size', 'URLs to preload per batch (default: 10)', $options, 1, 100);

        $content .= '<div class="vnspo-section-title">Critical CSS</div>';
        $content .= $this->toggleHtml('critical_css', 'Inline Critical CSS', 'Eliminate render-blocking CSS by inlining critical styles', $options);
        $content .= '<div class="vnspo-section-title">Object Cache (Redis)</div>';
        $content .= $this->toggleHtml('object_cache_enabled', 'Object Cache (Redis/Memcached)', 'Install object-cache.php drop-in for persistent object caching', $options);
        $redis_host = isset($options['object_cache_redis_host']) ? esc_attr($options['object_cache_redis_host']) : '127.0.0.1';
        $redis_port = isset($options['object_cache_redis_port']) ? esc_attr($options['object_cache_redis_port']) : '6379';
        $redis_db = isset($options['object_cache_redis_database']) ? esc_attr($options['object_cache_redis_database']) : '0';
        $redis_pass = isset($options['object_cache_redis_password']) ? esc_attr($options['object_cache_redis_password']) : '';
        $redis_prefix = isset($options['object_cache_redis_prefix']) ? esc_attr($options['object_cache_redis_prefix']) : '';
        $content .= '<div class="vnspo-field"><label>Redis Host</label><input type="text" name="vnspo_options[object_cache_redis_host]" value="' . $redis_host . '" placeholder="127.0.0.1" class="vnspo-input"></div>';
        $content .= '<div class="vnspo-field"><label>Redis Port</label><input type="number" name="vnspo_options[object_cache_redis_port]" value="' . $redis_port . '" placeholder="6379" class="vnspo-input" style="width:100px;"></div>';
        $content .= '<div class="vnspo-field"><label>Redis Password</label><input type="password" name="vnspo_options[object_cache_redis_password]" value="' . $redis_pass . '" placeholder="Leave empty for no auth" class="vnspo-input"></div>';
        $content .= '<div class="vnspo-field"><label>Redis Database</label><input type="number" name="vnspo_options[object_cache_redis_database]" value="' . $redis_db . '" placeholder="0" class="vnspo-input" style="width:80px;"></div>';
        $content .= '<div class="vnspo-field"><label>Redis Key Prefix</label><input type="text" name="vnspo_options[object_cache_redis_prefix]" value="' . $redis_prefix . '" placeholder="vnspo_" class="vnspo-input"></div>';

        $content .= '<div class="vnspo-section-title">Varnish Integration</div>';
        $content .= $this->toggleHtml('varnish_auto_purge', 'Varnish Auto-Purge', 'Automatically purge Varnish cache when content changes', $options);

        $content .= '<div class="vnspo-section-title">Static Caching</div>';
        $content .= $this->toggleHtml('page_cache', 'Static Page Cache', 'Cache HTML pages to disk for instant delivery', $options);
        $content .= $this->toggleHtml('defer_js', 'Defer JavaScript', 'Move non-critical JS to footer', $options);

        return $this->card('Cache & Preload', $icon, $content);
    }

    private function tabDatabase($options)
    {
        $card = new AdvancedDatabaseCard($options);
        $html = $card->render();
        // Strip the outer <div class="vnspo-card"> wrapper added by the card class
        $html = preg_replace('/^<div class="vnspo-card">/', '', $html);
        $html = preg_replace('/<\/div>\s*$/s', '', $html);
        return $html;
    }

    private function tabSecurity($options)
    {
        $icon = '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg>';

        $content  = '<div class="vnspo-section-title">Core Security</div>';
        $content .= $this->toggleHtml('security_headers_enabled', 'Enable Security Headers', 'Master toggle for all HTTP security headers', $options);
        $content .= $this->toggleHtml('security_x_content_type', 'X-Content-Type-Options', 'Prevent MIME-type sniffing (nosniff)', $options);
        $content .= $this->toggleHtml('security_hide_powered_by', 'Hide X-Powered-By', 'Remove server signature from HTTP headers', $options);

        $xframe = $options['security_xframe'] ?? 'sameorigin';
        $content .= '<div class="vnspo-row"><div class="vnspo-row-info"><label class="vnspo-row-label">X-Frame-Options</label><span class="vnspo-row-desc">Prevent clickjacking via iframe embedding</span></div>' .
            '<select name="vnspo_options[security_xframe]" class="vnspo-select">' .
            '<option value="sameorigin"' . ($xframe === 'sameorigin' ? ' selected' : '') . '>SameOrigin (Recommended)</option>' .
            '<option value="deny"' . ($xframe === 'deny' ? ' selected' : '') . '>Deny (Most restrictive)</option>' .
            '</select></div>';

        $content .= '<div class="vnspo-section-title">HSTS (Strict Transport Security)</div>';
        $content .= $this->toggleHtml('security_hsts', 'Enable HSTS', 'Force browsers to connect via HTTPS only. Only enable if your site is fully HTTPS.', $options);
        $hsts_age = $options['security_hsts_max_age'] ?? '31536000';
        $content .= '<div class="vnspo-row"><div class="vnspo-row-info"><label class="vnspo-row-label">HSTS Max-Age</label><span class="vnspo-row-desc">How long to remember HSTS setting</span></div>' .
            '<select name="vnspo_options[security_hsts_max_age]" class="vnspo-select">' .
            '<option value="15768000"' . ($hsts_age === '15768000' ? ' selected' : '') . '>6 months</option>' .
            '<option value="31536000"' . ($hsts_age === '31536000' ? ' selected' : '') . '>1 year (Recommended)</option>' .
            '<option value="63072000"' . ($hsts_age === '63072000' ? ' selected' : '') . '>2 years</option>' .
            '</select></div>';
        $content .= $this->toggleHtml('security_hsts_subdomains', 'Include Subdomains', 'Apply HSTS policy to all subdomains', $options);

        $content .= '<div class="vnspo-section-title">Advanced Headers</div>';
        $ref_policy = $options['security_referrer_policy'] ?? 'no-referrer-when-downgrade';
        $content .= '<div class="vnspo-row"><div class="vnspo-row-info"><label class="vnspo-row-label">Referrer-Policy</label><span class="vnspo-row-desc">Controls information sent in the Referer header</span></div>' .
            '<select name="vnspo_options[security_referrer_policy]" class="vnspo-select">' .
            '<option value="no-referrer-when-downgrade"' . ($ref_policy === 'no-referrer-when-downgrade' ? ' selected' : '') . '>no-referrer-when-downgrade</option>' .
            '<option value="strict-origin-when-cross-origin"' . ($ref_policy === 'strict-origin-when-cross-origin' ? ' selected' : '') . '>strict-origin-when-cross-origin</option>' .
            '<option value="same-origin"' . ($ref_policy === 'same-origin' ? ' selected' : '') . '>same-origin</option>' .
            '<option value="no-referrer"' . ($ref_policy === 'no-referrer' ? ' selected' : '') . '>no-referrer</option>' .
            '<option value="strict-origin"' . ($ref_policy === 'strict-origin' ? ' selected' : '') . '>strict-origin</option>' .
            '<option value="origin"' . ($ref_policy === 'origin' ? ' selected' : '') . '>origin</option>' .
            '<option value="origin-when-cross-origin"' . ($ref_policy === 'origin-when-cross-origin' ? ' selected' : '') . '>origin-when-cross-origin</option>' .
            '</select></div>';
        $content .= $this->toggleHtml('security_permissions_policy', 'Permissions-Policy', 'Control browser features (camera, mic, geolocation, payments)', $options);
        $content .= $this->toggleHtml('security_csp', 'Content-Security-Policy (CSP)', 'Advanced control over resource loading. May break site if misconfigured.', $options);

        return $this->card('Security & Headers', $icon, $content);
    }

    private function tabAdvanced($options)
    {
        $icon = '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="3"/><path d="M19.07 4.93a10 10 0 0 1 0 14.14M4.93 4.93a10 10 0 0 0 0 14.14"/></svg>';

        $html  = '<div class="vnspo-section-title">Asset Optimization</div>';
        $html .= $this->toggleHtml('asset_combination', 'Combine CSS/JS Files', 'Merge multiple CSS/JS files into single requests for HTTP/1.x optimization', $options);
        $html .= $this->numberInputHtml('inline_threshold', 'Inline Threshold (bytes)', 'Inline small CSS/JS files below this size (default: 500)', $options, 0, 10000, 100);
        $html .= $this->toggleHtml('asset_organizer', 'Asset Organizer', 'Re-order and group CSS/JS by dependency for optimal loading sequence', $options);
        $html .= $this->toggleHtml('asset_organizer_group', 'Group by Category', 'Group assets by source (core, theme, plugins) and type', $options);
        $html .= $this->toggleHtml('asset_organizer_woo', 'WooCommerce Optimization', 'Special handling for WooCommerce asset loading order', $options);

        $html .= '<div class="vnspo-section-title">Prefetch & Navigation</div>';
        $html .= $this->toggleHtml('smart_prefetch', 'Smart Prefetch', 'Prefetch pages based on hover intent, viewport visibility, and data-saver mode', $options);
        $html .= $this->toggleHtml('prefetch_viewport', 'Viewport Prefetch', 'Prefetch links currently in or near the viewport', $options);
        $html .= $this->toggleHtml('prefetch_prerender', 'Prerender Next Page', 'Full prerender of next likely page (uses more bandwidth)', $options);
        $html .= $this->toggleHtml('prefetch_data_saver', 'Data Saver Aware', 'Only prefetch when user has not enabled data saver mode', $options);

        $prefetch_method = $options['prefetch_method'] ?? 'hover';
        $html .= '<div class="vnspo-row"><div class="vnspo-row-info"><label class="vnspo-row-label">Prefetch Method</label><span class="vnspo-row-desc">When to trigger prefetch</span></div>' .
            '<select name="vnspo_options[prefetch_method]" class="vnspo-select">' .
            '<option value="hover"' . ($prefetch_method === 'hover' ? ' selected' : '') . '>On Link Hover</option>' .
            '<option value="viewport"' . ($prefetch_method === 'viewport' ? ' selected' : '') . '>On Viewport Entry</option>' .
            '<option value="both"' . ($prefetch_method === 'both' ? ' selected' : '') . '>Both Hover + Viewport</option>' .
            '</select></div>';

        $prefetch_eag = $options['prefetch_eagerness'] ?? 'moderate';
        $html .= '<div class="vnspo-row"><div class="vnspo-row-info"><label class="vnspo-row-label">Prefetch Eagerness</label><span class="vnspo-row-desc">How aggressively to prefetch</span></div>' .
            '<select name="vnspo_options[prefetch_eagerness]" class="vnspo-select">' .
            '<option value="conservative"' . ($prefetch_eag === 'conservative' ? ' selected' : '') . '>Conservative</option>' .
            '<option value="moderate"' . ($prefetch_eag === 'moderate' ? ' selected' : '') . '>Moderate</option>' .
            '<option value="aggressive"' . ($prefetch_eag === 'aggressive' ? ' selected' : '') . '>Aggressive</option>' .
            '</select></div>';

        $html .= $this->numberInputHtml('prefetch_hover_delay', 'Hover Delay (ms)', 'Wait this many ms after hover before prefetching (default: 200)', $options, 0, 2000, 50);

        $html .= '<div class="vnspo-section-title">Webmaster Verification</div>';
        $google_val = isset($options['google_verify']) ? esc_attr($options['google_verify']) : '';
        $bing_val = isset($options['bing_verify']) ? esc_attr($options['bing_verify']) : '';
        $html .= '<div class="vnspo-field"><label>Google Verification ID</label><input type="text" name="vnspo_options[google_verify]" value="' . $google_val . '" placeholder="Google Search Console" class="vnspo-input"></div>';
        $html .= '<div class="vnspo-field"><label>Bing Verification ID</label><input type="text" name="vnspo_options[bing_verify]" value="' . $bing_val . '" placeholder="Bing Webmaster" class="vnspo-input"></div>';

        return $this->card('Advanced', $icon, $html);
    }

    private function tabCloudflare($options)
    {
        $icon = '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M17.5 19H9a7 7 0 1 1 6.71-9h1.79a4.5 4.5 0 1 1 0 9Z"/></svg>';
        $local_edge_active = !empty($options['html_cache_headers'])
            || !empty($options['smart_prefetch'])
            || !empty($options['preload_queue_enabled'])
            || !empty($options['browser_cache_immutable']);
        $local_status = $local_edge_active
            ? __('Enabled by settings', 'vn-speed-optimizer')
            : __('Disabled by settings', 'vn-speed-optimizer');

        $ota_policy = \get_option('vnspo_ota_policy_v1', array());
        $ota_ver = is_array($ota_policy) && !empty($ota_policy['version']) ? $ota_policy['version'] : __('Default local rules', 'vn-speed-optimizer');
        $ota_js_count = (is_array($ota_policy) && !empty($ota_policy['delay_js_exclusions'])) ? count($ota_policy['delay_js_exclusions']) : 0;

        $content = '<div class="vnspo-cf-status icon-yellow">' .
            '<svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M17.5 19H9a7 7 0 1 1 6.71-9h1.79a4.5 4.5 0 1 1 0 9Z"/></svg>' .
            '<div><strong>' . esc_html__('VN-Nexus Edge services', 'vn-speed-optimizer') . '</strong><span>' . esc_html__('This Free edition does not proxy page HTML through Edge. You can request compatibility exclusions for delayed scripts here; metrics and asset sharing have separate controls in Community settings.', 'vn-speed-optimizer') . '</span></div>' .
        '</div>' .
        '<div class="vnspo-edge-note" style="display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;">' .
            '<div><strong>' . esc_html__('Delayed-script compatibility rules:', 'vn-speed-optimizer') . '</strong> <span id="vnspo-ota-status">' . esc_html($ota_ver) . ' (' . intval($ota_js_count) . ' script exclusions)</span></div>' .
            '<button type="button" class="button button-secondary" id="btn-vnspo-sync-ota" data-nonce="' . esc_attr(\wp_create_nonce('vnspo_ota_sync_nonce')) . '">' . esc_html__('Fetch rules from Edge', 'vn-speed-optimizer') . '</button>' .
        '</div>' .
        '<p class="description">' . esc_html__('This administrator-initiated request sends no page URL or content. The returned script exclusion patterns are stored locally and used by Delay Non-Critical JS.', 'vn-speed-optimizer') . '</p>' .
        '<script>(function(){var b=document.getElementById("btn-vnspo-sync-ota");if(!b)return;b.addEventListener("click",function(){b.disabled=true;var s=document.getElementById("vnspo-ota-status");if(s)s.textContent="Fetching...";var fd=new FormData();fd.append("action","vnspo_sync_ota_policy");fd.append("nonce",b.getAttribute("data-nonce")||"");fetch(ajaxurl,{method:"POST",body:fd}).then(function(r){return r.json();}).then(function(d){b.disabled=false;if(d&&d.success&&d.data&&s){s.textContent=d.data.version+" ("+d.data.js_count+" script exclusions)";}else if(s){s.textContent="Fetch failed";}}).catch(function(){b.disabled=false;if(s)s.textContent="Fetch failed";});});})();</script>' .
        '<div class="vnspo-edge-note">' .
            '<h4>' . esc_html__('Local optimization settings:', 'vn-speed-optimizer') . ' ' . esc_html($local_status) . '</h4>' .
            '<p>' . esc_html__('These WordPress settings control local cache, preload, and navigation features. This screen does not verify runtime execution and does not disable local settings when remote health is unknown. Remote edge health will be shown separately after secure pairing and live health checks are available.', 'vn-speed-optimizer') . '</p>' .
        '</div>' .
        '<div class="vnspo-cf-toggles">' .
            $this->toggleHtml('html_cache_headers', 'Edge Cache Headers', 'Send cache-friendly headers for static HTML and edge accelerators', $options) .
        '</div>';

        return $this->card('VN-Nexus Edge', $icon, $content, false);
    }

    /**
     * Fetch aggregated community mesh status from Edge (cached 5 minutes).
     *
     * @return array{online_nodes:int,mesh_available:bool,mesh_version:string}
     */
    private function getCommunityMeshStatus()
    {
        $default = array(
            'opted_in'       => false,
            'online_nodes'   => 0,
            'edge_requests'  => null,
            'mesh_available' => false,
            'mesh_version'   => '',
            'regions'        => array(),
            'edge_pops'      => array(),
        );

        $options = \get_option('vnspo_options', array());
        $opted_in = !empty($options['vnspeed_edge_metrics_consent'])
            || (bool) \get_option('vnspeed_edge_metrics_consent', false);
        if (!$opted_in) {
            return $default;
        }
        $default['opted_in'] = true;

        $cached = \get_transient('vnspo_community_mesh_status_v3');
        if (is_array($cached) && !empty($cached['online_nodes']) && !empty($cached['edge_pops'])) {
            return $cached;
        }

        $data = null;
        $endpoint = (string) \apply_filters(
            'vnspo_edge_endpoint',
            \get_option('vnspo_edge_endpoint', 'https://edge.vn-nexus.com')
        );
        $endpoint = rtrim($endpoint, '/');
        if (!empty($endpoint)) {
            $host = (string) \wp_parse_url($endpoint, PHP_URL_HOST);
            if (!$host || !function_exists('gethostbyname') || @gethostbyname($host) !== $host) {
                $response = \wp_remote_get(
                    $endpoint . '/api/v1/mesh/status',
                    array(
                        'timeout'    => 4,
                        'sslverify'  => true,
                        'user-agent' => 'VN-Speed-Optimizer/' . (\defined('VNSPEED_VERSION') ? (string) VNSPEED_VERSION : '1.2.1'),
                    )
                );
                if (!\is_wp_error($response) && 200 === (int) \wp_remote_retrieve_response_code($response)) {
                    $decoded = json_decode((string) \wp_remote_retrieve_body($response), true);
                    if (is_array($decoded)) {
                        $data = $decoded;
                    }
                }
            }
        }

        if (!is_array($data)) {
            \set_transient('vnspo_community_mesh_status_v3', $default, 5 * MINUTE_IN_SECONDS);
            return $default;
        }

        $regions = isset($data['regions']) && is_array($data['regions']) ? $data['regions'] : array();
        $edge_pops = isset($data['edge_pops']) && is_array($data['edge_pops']) ? $data['edge_pops'] : array();
        $unified_total = 0;
        foreach ($edge_pops as $pop) {
            if (!empty($pop['count'])) {
                $unified_total += (int) $pop['count'];
            }
        }
        $edge_requests = isset($data['edge_pop_requests'])
            ? (int) $data['edge_pop_requests']
            : (!empty($edge_pops) ? $unified_total : null);

        $online_count = isset($data['online_peers'])
            ? (int) $data['online_peers']
            : (isset($data['online_nodes']) ? (int) $data['online_nodes'] : 0);

        $result = array(
            'online_nodes'   => max(0, $online_count),
            'edge_requests'  => null === $edge_requests ? null : max(0, $edge_requests),
            'mesh_available' => (!empty($data['available']) || !empty($data['mesh_available'])) && $online_count > 0,
            'mesh_version'   => isset($data['version'])
                ? \sanitize_text_field((string) $data['version'])
                : (isset($data['mesh_version']) ? \sanitize_text_field((string) $data['mesh_version']) : ''),
            'regions'        => $regions,
            'edge_pops'      => $edge_pops,
        );
        \set_transient('vnspo_community_mesh_status_v3', $result, 5 * MINUTE_IN_SECONDS);

        return $result;
    }

    /**
     * Show the opt-in sharing state and privacy-safe node map summary.
     */
    private function tabCommunity($options)
    {
        $metrics_on = (bool) \get_option('vnspeed_edge_metrics_consent', false) || !empty($options['vnspeed_edge_metrics_consent']);
        $asset_on   = (bool) \get_option('vnspeed_edge_asset_consent', false) || !empty($options['vnspeed_edge_asset_consent']);
        $options['vnspeed_edge_metrics_consent'] = $metrics_on ? 1 : 0;
        $options['vnspeed_edge_asset_consent']   = $asset_on ? 1 : 0;
        $enabled = $metrics_on || $asset_on || !empty($options['community_acceleration']) || !empty($options['community_cdn']);
        $mesh_status = $this->getCommunityMeshStatus();
        $online_nodes = (int) $mesh_status['online_nodes'];
        $regions = !empty($mesh_status['regions']) && is_array($mesh_status['regions']) ? $mesh_status['regions'] : array();
        $edge_pops = !empty($mesh_status['edge_pops']) && is_array($mesh_status['edge_pops']) ? $mesh_status['edge_pops'] : array();

        // Projection helper matching assets/world-map.svg (Equirectangular 1000x500, lat -60..85)
        $proj = static function ($lon, $lat) {
            $lat_c = max(-60.0, min(85.0, (float) $lat));
            $x = round((((float) $lon + 180.0) / 360.0) * 1000.0, 1);
            $y = round(((90.0 - $lat_c) / 150.0) * 500.0, 1);
            return array('x' => $x, 'y' => $y);
        };

        $region_latlon = array(
            'vn'     => array('lat' => 16.0, 'lon' => 107.0, 'label' => 'Vietnam (VN)'),
            'sg'     => array('lat' => 1.35, 'lon' => 103.8, 'label' => 'Singapore (SG)'),
            'ap'     => array('lat' => 22.3, 'lon' => 114.2, 'label' => 'Asia Pacific (AP)'),
            'asia'   => array('lat' => 26.0, 'lon' => 108.0, 'label' => 'Asia (ASIA)'),
            'jp'     => array('lat' => 35.7, 'lon' => 139.7, 'label' => 'Japan (JP)'),
            'kr'     => array('lat' => 37.5, 'lon' => 127.0, 'label' => 'South Korea (KR)'),
            'in'     => array('lat' => 20.6, 'lon' => 78.9, 'label' => 'India (IN)'),
            'eu'     => array('lat' => 50.1, 'lon' => 8.7, 'label' => 'Europe (EU)'),
            'uk'     => array('lat' => 51.5, 'lon' => -0.1, 'label' => 'London, GB (UK)'),
            'us'     => array('lat' => 39.0, 'lon' => -77.5, 'label' => 'United States (US)'),
            'na'     => array('lat' => 39.0, 'lon' => -98.0, 'label' => 'North America (NA)'),
            'sa'     => array('lat' => -23.5, 'lon' => -46.6, 'label' => 'South America (SA)'),
            'au'     => array('lat' => -33.9, 'lon' => 151.2, 'label' => 'Australia (AU)'),
            'global' => array('lat' => 20.0, 'lon' => 0.0, 'label' => 'Global Edge'),
        );

        // Public Cloudflare Data Center (IATA) coordinates for map pins (contains zero visitor/origin PII).
        $colo_latlon = array(
            'SIN' => array(1.35, 103.82), 'SGN' => array(10.82, 106.63), 'HAN' => array(21.03, 105.85),
            'HKG' => array(22.31, 114.17), 'NRT' => array(35.76, 140.39), 'KIX' => array(34.43, 135.24),
            'ICN' => array(37.46, 126.44), 'TPE' => array(25.08, 121.23), 'BKK' => array(13.69, 100.75),
            'IAD' => array(38.95, -77.45), 'EWR' => array(40.69, -74.17), 'CMH' => array(40.00, -82.89),
            'ATL' => array(33.64, -84.43), 'DFW' => array(32.90, -97.04), 'SJC' => array(37.36, -121.93),
            'LAX' => array(33.94, -118.41), 'ORD' => array(41.97, -87.90), 'SEA' => array(47.45, -122.31),
            'LHR' => array(51.47, -0.45),  'FRA' => array(50.03, 8.56),   'AMS' => array(52.31, 4.76),
            'CDG' => array(49.01, 2.55),   'SYD' => array(-33.94, 151.18), 'BOM' => array(19.09, 72.87),
        );

        // Merge Edge PoPs and Opt-in WordPress regions into unified global node list
        $unified_nodes = array();
        $total_hits_or_nodes = 0;
        foreach ($edge_pops as $pop) {
            $colo = isset($pop['colo']) ? strtoupper((string) $pop['colo']) : '';
            $cnt = isset($pop['count']) ? (int) $pop['count'] : 0;
            if (!$colo || $cnt <= 0) continue;
            $lat = isset($pop['lat']) && is_numeric($pop['lat']) ? (float) $pop['lat'] : null;
            $lon = isset($pop['lon']) && is_numeric($pop['lon']) ? (float) $pop['lon'] : null;
            if (($lat === null || $lon === null) && isset($colo_latlon[$colo])) {
                $lat = $colo_latlon[$colo][0];
                $lon = $colo_latlon[$colo][1];
            }
            $country = isset($pop['country']) ? strtoupper((string) $pop['country']) : '';
            $city = isset($pop['city']) ? (string) $pop['city'] : '';
            $has_coordinates = $lat !== null && $lon !== null
                && is_finite($lat) && is_finite($lon)
                && $lat >= -90 && $lat <= 90 && $lon >= -180 && $lon <= 180;
            $pt = $has_coordinates ? $proj($lon, $lat) : array('x' => null, 'y' => null);
            $label = trim(($city ? $city . ', ' : '') . ($country ? $country . ' ' : '') . '(' . $colo . ')');
            $unified_nodes[] = array(
                'label' => $label,
                'count' => $cnt,
                'x'     => $pt['x'],
                'y'     => $pt['y'],
                'kind'  => 'edge',
            );
            $total_hits_or_nodes += $cnt;
        }
        foreach ($regions as $reg) {
            $code = isset($reg['region']) ? strtolower((string) $reg['region']) : 'global';
            $cnt = isset($reg['count']) ? (int) $reg['count'] : 0;
            if ($cnt <= 0) continue;
            $ll = isset($region_latlon[$code]) ? $region_latlon[$code] : $region_latlon['global'];
            $pt = isset($region_latlon[$code]) && 'global' !== $code
                ? $proj($ll['lon'], $ll['lat']) : array('x' => null, 'y' => null);
            $unified_nodes[] = array(
                'label' => $ll['label'] . ' — WP',
                'count' => $cnt,
                'x'     => $pt['x'],
                'y'     => $pt['y'],
                'kind'  => 'wp',
            );
            $total_hits_or_nodes += $cnt;
        }

        usort($unified_nodes, static function ($a, $b) {
            return $b['count'] <=> $a['count'];
        });
        $max_node_count = !empty($unified_nodes) ? max(1, (int) $unified_nodes[0]['count']) : 1;
        $edge_requests = isset($mesh_status['edge_requests']) ? (int) $mesh_status['edge_requests'] : 0;
        $has_live_nodes = !empty($unified_nodes) || $online_nodes > 0;
        $display_peers = max(0, $online_nodes);
        $display_requests = max(0, $edge_requests);
        $map_svg_url = \defined('VNSPEED_PLUGIN_URL') ? VNSPEED_PLUGIN_URL . 'assets/world-map.svg' : '';
        ob_start();
        ?>
        <section class="vnspo-community-page">
            <header class="vnspo-community-heading">
                <div>
                    <h2><?php echo esc_html__('Community network', 'vn-speed-optimizer'); ?></h2>
                    <p><?php echo esc_html__('Optional, privacy-conscious sharing of public static assets.', 'vn-speed-optimizer'); ?></p>
                </div>
                <span class="vnspo-state-pill <?php echo $enabled ? 'is-on' : 'is-off'; ?>">
                    <?php echo $enabled ? esc_html__('Participation on', 'vn-speed-optimizer') : esc_html__('Not participating', 'vn-speed-optimizer'); ?>
                </span>
            </header>

            <!-- GLOBAL NODE MAP + DISTRIBUTION LIST (2 COLUMNS) -->
            <section class="vnspo-community-panel vnspo-community-map-panel" aria-labelledby="vnspo-node-map-title" style="margin-bottom: 20px;">
                <div class="vnspo-community-panel-heading">
                    <h3 id="vnspo-node-map-title"><?php echo esc_html__('Global Node Distribution', 'vn-speed-optimizer'); ?></h3>
                    <span>
                        <?php
                        $is_vi = function_exists('get_user_locale') && 0 === strpos((string) \get_user_locale(), 'vi');
                        if (empty($mesh_status['opted_in']) && !$enabled) {
                            echo esc_html($is_vi
                                ? 'Chưa bật Speed Radar'
                                : __('Speed Radar is off', 'vn-speed-optimizer'));
                        } elseif (!isset($mesh_status['edge_requests']) || null === $mesh_status['edge_requests']) {
                            echo esc_html($is_vi
                                ? sprintf('%s node đã đăng ký • Không lấy được số liệu Edge', \number_format_i18n($display_peers))
                                : sprintf(__('%s registered peers • Could not fetch Edge metrics', 'vn-speed-optimizer'), \number_format_i18n($display_peers)));
                        } elseif ($has_live_nodes || 0 === $display_requests) {
                            /* translators: Dynamic value placeholder. */
                            echo esc_html(sprintf(__('%1$s registered peers • %2$s Edge PoP requests', 'vn-speed-optimizer'), \number_format_i18n($display_peers), \number_format_i18n($display_requests)));
                        } else {
                            echo esc_html__('Node map', 'vn-speed-optimizer');
                        }
                        ?>
                    </span>
                </div>

                <div style="display: grid; grid-template-columns: minmax(0, 1.7fr) minmax(260px, 1fr); gap: 20px; align-items: stretch;">
                    <div class="vnspo-community-map" role="img" aria-label="<?php /* translators: Dynamic value placeholder. */ echo esc_attr($has_live_nodes ? sprintf(__('World map with %1$d peers and %2$d Edge requests', 'vn-speed-optimizer'), $display_peers, $display_requests) : __('World map with no live node locations reported yet', 'vn-speed-optimizer')); ?>">
                        <div style="position:relative;width:100%;max-width:620px;aspect-ratio:2/1;margin:0 auto;">
                        <?php if ($map_svg_url) : ?>
                            <img src="<?php echo esc_url($map_svg_url); ?>" alt="" aria-hidden="true" style="position:absolute;inset:0;width:100%;height:100%;object-fit:contain;pointer-events:none;"/>
                        <?php endif; ?>
                        <svg viewBox="0 0 1000 500" preserveAspectRatio="xMidYMid meet" aria-hidden="true" focusable="false" style="position:absolute;inset:0;width:100%;height:100%;">
                            <?php if (!empty($unified_nodes)) : ?>
                                <?php foreach (array_slice($unified_nodes, 0, 30) as $node) :
                                    if ($node['x'] === null || $node['y'] === null) continue;
                                    $cnt = (int) $node['count'];
                                    $ratio = $cnt / $max_node_count;
                                    $r = round(5 + $ratio * 16, 1);
                                    $fill = 'wp' === $node['kind'] ? '#dc2626' : '#2563eb';
                                ?>
                                    <g>
                                        <title><?php echo esc_html($node['label'] . ': ' . \number_format_i18n($cnt)); ?></title>
                                        <circle class="vnspo-map-pulse" cx="<?php echo esc_attr($node['x']); ?>" cy="<?php echo esc_attr($node['y']); ?>" r="<?php echo esc_attr($r + 6); ?>" fill="<?php echo esc_attr('wp' === $node['kind'] ? 'rgba(220, 38, 38, 0.22)' : 'rgba(37, 99, 235, 0.20)'); ?>"/>
                                        <circle cx="<?php echo esc_attr($node['x']); ?>" cy="<?php echo esc_attr($node['y']); ?>" r="<?php echo esc_attr($r); ?>" fill="<?php echo esc_attr($fill); ?>" fill-opacity="0.82" stroke="#ffffff" stroke-width="1.5"/>
                                    </g>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </svg>
                        </div>
                        <?php if (!$has_live_nodes) : ?>
                        <div class="vnspo-community-empty">
                            <span class="dashicons dashicons-location" aria-hidden="true"></span>
                            <strong><?php echo esc_html__('No live node locations reported yet', 'vn-speed-optimizer'); ?></strong>
                            <p><?php echo esc_html__('Only opted-in participants can appear here. Locations are grouped by broad region after privacy checks.', 'vn-speed-optimizer'); ?></p>
                        </div>
                        <?php endif; ?>
                    </div>

                    <!-- RIGHT COLUMN: RANKED NODE DISTRIBUTION LIST (CLOUDFLARE STYLE) -->
                    <div style="background: #ffffff; border: 1px solid var(--vnspo-border); border-radius: 12px; padding: 14px 16px; max-height: 310px; overflow-y: auto;">
                        <div style="font-size: 0.8125rem; font-weight: 700; color: var(--vnspo-text-main); margin-bottom: 10px;">
                            <?php echo esc_html__('Registered peers and observed Edge requests', 'vn-speed-optimizer'); ?>
                        </div>
                        <?php if (empty($unified_nodes)) : ?>
                            <p style="font-size: 0.8125rem; color: var(--vnspo-text-muted); margin: 0;">
                                <?php echo esc_html__('Waiting for Edge node distribution data.', 'vn-speed-optimizer'); ?>
                            </p>
                        <?php else : ?>
                            <div style="display: grid; gap: 10px;">
                                <?php foreach (array_slice($unified_nodes, 0, 15) as $node) :
                                    $pct = max(4, (int) round(($node['count'] / $max_node_count) * 100));
                                ?>
                                    <div style="display: grid; grid-template-columns: minmax(0, 1fr) 72px auto; gap: 10px; align-items: center; font-size: 0.8125rem;">
                                        <span style="white-space: nowrap; overflow: hidden; text-overflow: ellipsis; color: var(--vnspo-text-main);" title="<?php echo esc_attr($node['label']); ?>">
                                            <?php echo esc_html($node['label']); ?>
                                        </span>
                                        <div style="height: 6px; background: #e2e8f0; border-radius: 999px; overflow: hidden;">
                                            <div style="height: 100%; width: <?php echo esc_attr($pct); ?>%; background: <?php echo 'wp' === $node['kind'] ? '#dc2626' : '#2563eb'; ?>; border-radius: 999px;"></div>
                                        </div>
                                        <strong style="font-variant-numeric: tabular-nums; color: var(--vnspo-text-main);">
                                            <?php echo esc_html(\number_format_i18n($node['count'])); ?>
                                        </strong>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
                <p class="vnspo-community-map-caption">
                    <?php
                    echo $has_live_nodes
                        ? esc_html__('Aggregate Edge region counts are shown here. The public map does not show visitor IPs, site domains, or exact site locations; Cloudflare still receives ordinary connection metadata such as the origin server IP.', 'vn-speed-optimizer')
                        : esc_html__('No participant counts or locations are shown until verified aggregate data is available.', 'vn-speed-optimizer');
                    ?>
                </p>
            </section>

            <div class="vnspo-community-layout">

                <?php
                $is_vi = $this->isVietnameseLocale();
                ?>
                <aside class="vnspo-community-panel vnspo-community-privacy">
                    <h3><?php echo esc_html($is_vi ? 'Tùy chọn chia sẻ cộng đồng' : __('Community sharing choices', 'vn-speed-optimizer')); ?></h3>

                    <div class="vnspo-community-toggle-box" style="margin-bottom: 14px;">
                        <?php
                        $rum_title     = $is_vi ? 'Thu thập số liệu hiệu năng cục bộ' : 'Collect local performance samples';
                        $rum_desc      = $is_vi ? 'Tắt mặc định. Khi bật, trình duyệt gửi các mẫu hiệu năng đã cấu hình về website này để hiển thị trong quản trị; plugin không lưu URL. Chia sẻ số liệu cấp website với Edge cần bật quyền riêng bên dưới.' : 'Off by default. When enabled, configured performance samples are sent to this site for the admin dashboard; URLs are not stored. Sharing site-level metrics with Edge requires the separate consent below.';
                        $metrics_title = $is_vi ? 'Speed Radar (Số liệu Edge công khai & Telemetry)' : 'Speed Radar (Public Edge Metrics & Telemetry)';
                        $metrics_desc  = $is_vi ? 'Mặc định tắt. Khi bật, dashboard đọc số liệu Edge PoP công khai từ Edge; việc gửi telemetry cấp website (tối đa 1 mẫu LCP/ngày, không có URL/PII) yêu cầu ghép nối Edge riêng và chỉ tính là đã gửi khi Edge xác nhận. Có thể tắt bất cứ lúc nào.' : 'Off by default. When enabled, the dashboard reads public Edge PoP totals; sending site-level telemetry (at most one LCP summary per day, zero URLs/PII) requires separate Edge pairing and is only counted after Edge confirmation.';
                        $shield_title  = $is_vi ? 'Community Threat Shield (Lá chắn WAF Cộng đồng)' : 'Community Threat Shield (Crowdsourced WAF)';
                        $shield_bl     = \get_transient('vnspo_community_threat_blacklist');
                        $shield_active = !empty($options['community_threat_shield_enabled']) && is_array($shield_bl) && !empty($shield_bl);
                        $shield_state  = $shield_active
                            ? ($is_vi ? ' [Đang tự chặn ' . count($shield_bl) . ' IP]' : ' [Active: ' . count($shield_bl) . ' IPs]')
                            : '';
                        $shield_desc   = $is_vi ? 'Mặc định tắt. Khi bật, website tải danh sách IP tấn công đã được xác thực từ Edge và chỉ gửi báo cáo IP khi phát hiện >= 5 lần đăng nhập sai trong 5 phút. Có thể tắt bất cứ lúc nào.' : 'Off by default. When enabled, the site fetches verified attacker IPs from Edge and reports an IP only after >= 5 failed logins within 5 minutes.';
                        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped inside toggleHtml().
                        echo $this->toggleHtml('rum_enabled', $rum_title, $rum_desc, $options);
                        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped inside toggleHtml().
                        echo $this->toggleHtml('vnspeed_edge_metrics_consent', $metrics_title, $metrics_desc, $options);
                        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped inside toggleHtml().
                        echo $this->toggleHtml('community_threat_shield_enabled', $shield_title . $shield_state, $shield_desc, $options);
                        ?>
                    </div>
                    <h3><?php echo esc_html($is_vi ? 'Quyền riêng tư mặc định' : __('Privacy by design', 'vn-speed-optimizer')); ?></h3>

                    <ul>
                        <li><?php echo esc_html($is_vi ? 'Thu thập RUM cục bộ, chia sẻ metrics lên Edge và chia sẻ tài nguyên là ba quyền riêng biệt, đều tắt mặc định.' : __('Local RUM collection, Edge metrics sharing, and public-asset sharing are separate permissions, all off by default.', 'vn-speed-optimizer')); ?></li>

                        <li><?php echo esc_html($is_vi ? 'Trình duyệt chỉ gửi mẫu hiệu năng về website khi bật RUM; Edge chỉ nhận số liệu tổng hợp khi bật quyền chia sẻ riêng. Trình duyệt khách không chuyển tiếp tài nguyên cho nhau.' : __('Browsers send performance samples to your site only when RUM is enabled; Edge receives aggregates only with separate consent. Visitor browsers do not relay assets.', 'vn-speed-optimizer')); ?></li>

                        <li><?php echo esc_html($is_vi ? 'Bản đồ công khai không hiển thị IP, domain hoặc vị trí chính xác; Cloudflare vẫn nhận metadata kết nối thông thường.' : __('The public map does not show IPs, domains, or exact locations; Cloudflare still receives ordinary connection metadata.', 'vn-speed-optimizer')); ?></li>

                    </ul>
                </aside>
            </div>
        </section>
        <?php
        return \ob_get_clean();
    }

    private function tabTools($options)
    {
        $icon = '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="3"/><path d="M19.07 4.93a10 10 0 0 1 0 14.14M4.93 4.93a10 10 0 0 0 0 14.14"/></svg>';

        $content  = '<div class="vnspo-section-title">' . esc_html__('Error & Accessibility', 'vn-speed-optimizer') . '</div>';
        $content .= $this->toggleHtml('enable_404_monitor', '404 Monitor', 'Track and log 404 errors for analysis', $options);
        $content .= $this->toggleHtml('fix_touch_targets', 'Mobile Touch Targets', 'Expand small clickable areas for mobile accessibility', $options);
        $content .= $this->toggleHtml('fix_empty_links', 'Fix Empty Links', 'Add aria-label to icon-only links', $options);

        $content .= '<div class="vnspo-section-title">' . esc_html__('SEO', 'vn-speed-optimizer') . '</div>';
        $content .= $this->toggleHtml('auto_meta_desc', 'Auto Meta Description', 'Automatically generate meta descriptions from content', $options);
        $content .= $this->toggleHtml('aeo_engine', 'AEO Answer Engine', 'AI-powered Quick Answers markup for search engines', $options);
        $content .= $this->toggleHtml('aeo_speakable', 'Speakable Schema', 'Voice search optimization markup', $options);

        return $this->card('Tools & SEO', $icon, $content);
    }

    /**
     * Render 1-Click Settings Importer card (shared between Overview Dashboard and Tools tab).
     */
    private function renderSettingsImporterCard()
    {
        $is_vi  = $this->isVietnameseLocale();
        $icon   = '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="17 1 21 5 17 9"/><path d="M3 11V9a4 4 0 0 1 4-4h14"/><polyline points="7 23 3 19 7 15"/><path d="M21 13v2a4 4 0 0 1-4 4H3"/></svg>';

        $title      = $is_vi ? 'Chuyển đổi cấu hình 1-Click từ Plugin Tăng tốc khác' : __('1-Click Switch from Other Speed Plugins', 'vn-speed-optimizer');
        $label      = $is_vi ? 'Nhập cấu hình 1-Click từ WP Rocket, LiteSpeed Cache, Autoptimize, WP-Optimize' : __('1-Click Switch from WP Rocket, LiteSpeed, Autoptimize, WP-Optimize', 'vn-speed-optimizer');
        $desc       = $is_vi ? 'Tự động quét cấu hình plugin tăng tốc cũ trong cơ sở dữ liệu WordPress và chuyển đổi các tùy chọn tương thích mà không làm mất thiết lập.' : __('Detect existing speed plugin settings in your WordPress database and migrate compatible options cleanly without losing your setup.', 'vn-speed-optimizer');
        $btnText    = $is_vi ? 'Quét Plugin Khác' : __('Scan Other Plugins', 'vn-speed-optimizer');
        $deactText  = $is_vi ? 'Tự động tắt plugin cũ sau khi nhập thành công (tránh xung đột)' : __('Deactivate competitor plugin automatically after successful import (prevents conflicts)', 'vn-speed-optimizer');
        $hintText   = $is_vi ? 'Bấm "Quét Plugin Khác" để kiểm tra các cấu hình đã lưu.' : __('Click "Scan Other Plugins" to detect saved settings.', 'vn-speed-optimizer');

        $importer_html  = '<div style="display:flex;flex-direction:column;gap:12px;">';
        $importer_html .= '<div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px;">';
        $importer_html .= '<div class="vnspo-row-info"><span class="vnspo-row-label">' . esc_html($label) . '</span><span class="vnspo-row-desc">' . esc_html($desc) . '</span></div>';
        $importer_html .= '<button type="button" id="vnspo-detect-import-btn" class="button button-primary">' . esc_html($btnText) . '</button>';
        $importer_html .= '</div>';
        $importer_html .= '<label style="display:inline-flex;align-items:center;gap:6px;font-size:13px;"><input type="checkbox" id="vnspo-import-deactivate" checked> ' . esc_html($deactText) . '</label>';
        $importer_html .= '<div id="vnspo-import-results" style="font-size:13px;color:var(--v-muted);">' . esc_html($hintText) . '</div>';
        $importer_html .= '</div>';

        return $this->card($title, $icon, $importer_html);
    }

    /**
     * Get cached database size in MB (5-minute transient to avoid repeated information_schema scans).
     */
    private function getDatabaseSizeMb()
    {
        $cached = \get_transient('vnspo_db_size_mb_v1');
        if (false !== $cached && is_numeric($cached)) {
            return (float) $cached;
        }
        global $wpdb;
        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Read-only aggregate cached via transient.
        $db_size = $wpdb->get_var("SELECT ROUND(SUM(data_length) / 1024 / 1024, 2) FROM information_schema.tables WHERE table_schema = DATABASE()");
        $val = $db_size ? (float) $db_size : 0.0;
        \set_transient('vnspo_db_size_mb_v1', $val, 5 * MINUTE_IN_SECONDS);
        return $val;
    }

    /**
     * Format byte count for human display (real values only).
     */
    private function formatBytesShort($bytes)
    {
        $bytes = max(0, (int) $bytes);
        if ($bytes >= 1073741824) {
            return number_format_i18n($bytes / 1073741824, 2) . ' GB';
        }
        if ($bytes >= 1048576) {
            return number_format_i18n($bytes / 1048576, 2) . ' MB';
        }
        if ($bytes >= 1024) {
            return number_format_i18n($bytes / 1024, 1) . ' KB';
        }
        return number_format_i18n($bytes) . ' B';
    }

    /**
     * Scan all supported local page-cache directories recursively.
     *
     * @return array{count:int,bytes:int}
     */
    private function getLocalCacheStats()
    {
        $upload_dir = \wp_upload_dir();
        $cache_dirs = array(
            $upload_dir['basedir'] . '/vnspo-cache/',
            WP_CONTENT_DIR . '/cache/vnspo/',
            WP_CONTENT_DIR . '/cache/vn-speed-optimizer/',
        );
        $cache_count = 0;
        $cached_html_bytes = 0;
        foreach ($cache_dirs as $c_dir) {
            if (!is_dir($c_dir)) {
                continue;
            }
            try {
                $it = new \RecursiveIteratorIterator(
                    new \RecursiveDirectoryIterator($c_dir, \FilesystemIterator::SKIP_DOTS)
                );
                foreach ($it as $file) {
                    if ($file->isFile() && preg_match('/\.(html|html\.gz)$/i', $file->getFilename())) {
                        $cache_count++;
                        $cached_html_bytes += (int) $file->getSize();
                    }
                }
            } catch (\Throwable $e) {
                // Ignore unreadable cache directory.
            }
        }
        return array('count' => $cache_count, 'bytes' => $cached_html_bytes);
    }

    /**
     * Top-of-page Hero Snapshot (Score Ring + 4 high-impact real metrics) placed right below primary tabs.
     */
    private function renderHeroSnapshot($options)
    {
        $score = $this->calculateScore($options);
        $grade = $this->getScoreGrade($score);
        $gradeClass = $this->getScoreGradeClass($grade);

        $local_cache = $this->getLocalCacheStats();
        $cache_count = $local_cache['count'];
        $cached_html_bytes = $local_cache['bytes'];

        $ttfb_history = \get_option('vnspo_ttfb_history', array());
        $latest_ttfb = (is_array($ttfb_history) && !empty($ttfb_history[0]) && is_array($ttfb_history[0])) ? $ttfb_history[0] : null;
        $ttfb_text = $latest_ttfb
            ? ((int) $latest_ttfb['cached_ms'] . ' ms (-' . (int) $latest_ttfb['improvement_pct'] . '%)')
            : __('Not measured', 'vn-speed-optimizer');

        $security_headers_active = !empty($options['security_headers_enabled']);
        $security_headers_text = $security_headers_active
            ? __('Enabled by settings', 'vn-speed-optimizer')
            : __('Off', 'vn-speed-optimizer');

        $active_count = 0;
        $dashboard_options = $this->getAllDashboardBoolOptionKeys();
        foreach ($dashboard_options as $opt) {
            if (!empty($options[$opt])) $active_count++;
        }
        $total_options = count($dashboard_options);

        $core_active = 0;
        $core_keys = $this->getScoreOptionKeys();
        foreach ($core_keys as $opt) {
            if (!empty($options[$opt])) {
                $core_active++;
            }
        }
        $core_total = count($core_keys);

        $circumference = 283;
        $offset = $circumference - ($circumference * $score) / 100;
        $ring_color = $this->getScoreRingColor($score);

        ob_start();
        ?>
        <div class="vnspo-dashboard-hero">
            <div class="vnspo-hero-score">
                <div class="vnspo-score-ring" id="score-ring">
                    <svg class="vnspo-score-ring-svg" viewBox="0 0 100 100">
                        <circle class="vnspo-score-ring-bg" cx="50" cy="50" r="45"/>
                        <circle class="vnspo-score-ring-circle vnspo-score-animate"
                            cx="50" cy="50" r="45"
                            style="stroke-dashoffset: <?php echo esc_attr($offset); ?>; stroke: <?php echo esc_attr($ring_color); ?>;"/>
                    </svg>
                    <div class="vnspo-score-ring-content">
                        <div class="vnspo-score-ring-grade <?php echo esc_attr($gradeClass); ?>"><?php echo esc_html($grade); ?></div>
                        <div class="vnspo-score-ring-percent" id="opt-score"><?php echo esc_html($score); ?>%</div>
                    </div>
                </div>
                <p style="color: var(--vnspo-text-muted); font-size: 0.875rem; margin: 8px 0 0;">
                    <?php
                    /* translators: 1: active core options count, 2: total core options count, 3: total active options count, 4: total boolean options count */
                    echo esc_html(sprintf(__('Core Optimization: %1$d/%2$d active (Total: %3$d/%4$d options)', 'vn-speed-optimizer'), $core_active, $core_total, $active_count, $total_options));
                    ?>
                </p>
            </div>

            <div class="vnspo-hero-metrics">
                <?php
                // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped inside getMetricCardHtml().
                echo $this->getMetricCardHtml(
                    __('Avg TTFB', 'vn-speed-optimizer'),
                    $ttfb_text,
                    'database',
                    $latest_ttfb ? 'primary' : 'warning'
                );
                // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped inside getMetricCardHtml().
                echo $this->getMetricCardHtml(
                    __('Cached Pages', 'vn-speed-optimizer'),
                    number_format_i18n($cache_count),
                    'server',
                    $cache_count > 0 ? 'primary' : 'warning'
                );
                // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped inside getMetricCardHtml().
                echo $this->getMetricCardHtml(
                    __('Cached Disk Size', 'vn-speed-optimizer'),
                    $this->formatBytesShort($cached_html_bytes),
                    'eye',
                    $cached_html_bytes > 0 ? 'primary' : 'warning'
                );
                // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped inside getMetricCardHtml().
                echo $this->getMetricCardHtml(
                    __('Security headers', 'vn-speed-optimizer'),
                    $security_headers_text,
                    'shield',
                    $security_headers_active ? 'primary' : 'warning'
                ); ?>
            </div>
        </div>
        <?php
        return ob_get_clean();
    }

    /**
     * Dashboard V2 - Premium SaaS-grade layout
     */
    private function renderDashboardV2($options)
    {
        $cache_layer = $this->getCacheLayerStatus($options);
        $ttfb_history = \get_option('vnspo_ttfb_history', array());
        if (!is_array($ttfb_history)) {
            $ttfb_history = array();
        }
        $latest_ttfb = !empty($ttfb_history[0]) && is_array($ttfb_history[0]) ? $ttfb_history[0] : null;
        $baseline = \get_option('vnspo_activation_baseline', null);
        if (!is_array($baseline)) {
            $baseline = null;
        }
        $activity_log = \get_option('vnspo_activity_log', array());
        if (!is_array($activity_log)) {
            $activity_log = array();
        }
        $activity_labels = array(
            'setting_toggled'   => __('Setting updated', 'vn-speed-optimizer'),
            'recommended_setup' => __('Recommended setup applied', 'vn-speed-optimizer'),
            'ttfb_measured'     => __('TTFB benchmark measured', 'vn-speed-optimizer'),
            'cache_cleared'     => __('Cache cleared', 'vn-speed-optimizer'),
            'db_optimized'      => __('Database optimized', 'vn-speed-optimizer'),
        );

        ob_start();
?>
<div class="vnspo-dashboard-v2">

    <!-- REAL SPEED PROOF (MULTI-PAGE ORIGIN VS CACHE HIT) -->
    <div class="vnspo-card-glass">
        <div class="vnspo-card-glass-header">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="var(--vnspo-primary)" stroke-width="2">
                <polyline points="22 12 18 12 15 21 9 3 6 12 2 12"/>
            </svg>
            <h3 style="margin: 0; font-size: 1rem; font-weight: 700;"><?php echo esc_html__('Real Site Speed (Multi-Page TTFB)', 'vn-speed-optimizer'); ?></h3>
            <span class="vnspo-state-pill <?php echo $cache_layer['active'] ? 'is-on' : 'is-off'; ?>" style="margin-left: auto; margin-right: 10px;">
                <?php echo esc_html($cache_layer['label']); ?>
            </span>
            <button type="button" class="vnspo-btn-primary" id="btn-measure-ttfb" style="padding: 6px 14px; font-size: 0.8125rem;">
                <?php echo esc_html__('Measure Speed Now', 'vn-speed-optimizer'); ?>
            </button>
        </div>
        <div class="vnspo-card-glass-body">
            <div id="vnspo-ttfb-results" style="display: <?php echo $latest_ttfb ? 'grid' : 'none'; ?>; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 16px;">
                <div class="vnspo-metric-card">
                    <div class="vnspo-metric-info">
                        <div class="vnspo-metric-label"><?php echo esc_html__('Origin (Uncached)', 'vn-speed-optimizer'); ?></div>
                        <div class="vnspo-metric-value" id="vnspo-ttfb-origin" style="color: var(--vnspo-danger);"><?php echo $latest_ttfb ? esc_html((int) $latest_ttfb['origin_ms'] . ' ms') : '—'; ?></div>
                    </div>
                </div>
                <div class="vnspo-metric-card">
                    <div class="vnspo-metric-info">
                        <div class="vnspo-metric-label"><?php echo esc_html__('Cached (Warm Hit)', 'vn-speed-optimizer'); ?></div>
                        <div class="vnspo-metric-value" id="vnspo-ttfb-cached" style="color: var(--vnspo-primary);"><?php echo $latest_ttfb ? esc_html((int) $latest_ttfb['cached_ms'] . ' ms') : '—'; ?></div>
                    </div>
                </div>
                <div class="vnspo-metric-card">
                    <div class="vnspo-metric-info">
                        <div class="vnspo-metric-label"><?php echo esc_html__('Speed Improvement', 'vn-speed-optimizer'); ?></div>
                        <div class="vnspo-metric-value" id="vnspo-ttfb-gain" style="color: var(--vnspo-primary);"><?php echo $latest_ttfb ? esc_html((int) $latest_ttfb['improvement_pct'] . '%') : '—'; ?></div>
                        <div style="font-size: 0.72rem; color: var(--vnspo-text-muted); margin-top: 2px;">
                            <?php echo esc_html__('Direct test: uncached Origin vs Page Cache', 'vn-speed-optimizer'); ?>
                        </div>
                    </div>
                </div>
            </div>
            <div id="vnspo-ttfb-details" style="margin-top: 12px; font-size: 0.8125rem; color: var(--vnspo-text-muted); <?php echo $latest_ttfb ? '' : 'display:none;'; ?>">
                <?php if ($baseline) : ?>
                    <div id="vnspo-ttfb-baseline" style="margin-bottom: 6px;">
                        <strong><?php echo esc_html__('Initial Baseline:', 'vn-speed-optimizer'); ?></strong>
                        <?php
                        /* translators: 1: origin TTFB in ms, 2: cached TTFB in ms */
                        echo esc_html(sprintf(__('Origin %1$d ms / Cached %2$d ms', 'vn-speed-optimizer'), (int) $baseline['origin_ms'], (int) $baseline['cached_ms']));
                        ?>
                    </div>
                <?php endif; ?>
                <div id="vnspo-ttfb-pages">
                    <?php if ($latest_ttfb && !empty($latest_ttfb['pages']) && is_array($latest_ttfb['pages'])) : ?>
                        <?php foreach ($latest_ttfb['pages'] as $pg) :
                            $pg_label = $this->getBenchmarkPageLabel($pg);
                            if (empty($pg['key'])) {
                                $legacy_map = array(
                                    'Trang chủ'         => __('Homepage', 'vn-speed-optimizer'),
                                    'Bài viết mới nhất' => __('Latest Post', 'vn-speed-optimizer'),
                                    'Cửa hàng'          => __('Shop', 'vn-speed-optimizer'),
                                    'Chuyên mục'        => __('Category', 'vn-speed-optimizer'),
                                );
                                if (isset($legacy_map[$pg_label])) {
                                    $pg_label = $legacy_map[$pg_label];
                                }
                            }
                        ?>
                            <span style="display: inline-block; margin-right: 12px;">
                                <strong><?php echo esc_html($pg_label); ?>:</strong>
                                <?php echo esc_html((int) $pg['origin_ms'] . 'ms → ' . (int) $pg['cached_ms'] . 'ms (' . (int) $pg['improvement_pct'] . '%)'); ?>
                            </span>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
                <div id="vnspo-ttfb-tips" style="margin-top: 6px; color: var(--vnspo-primary);">
                    <?php if ($latest_ttfb && !empty($latest_ttfb['tip_keys']) && is_array($latest_ttfb['tip_keys'])) : ?>
                        <?php echo esc_html($this->getSpeedTipText($latest_ttfb['tip_keys'][0])); ?>
                    <?php elseif ($latest_ttfb && !empty($latest_ttfb['recommendations']) && is_array($latest_ttfb['recommendations'])) : ?>
                        <?php
                        $tip_raw = (string) $latest_ttfb['recommendations'][0];
                        if (false !== strpos($tip_raw, 'Cấu hình hiện tại')) {
                            $tip_raw = $this->getSpeedTipText('healthy');
                        }
                        echo esc_html($tip_raw);
                        ?>
                    <?php endif; ?>
                </div>
            </div>
            <?php if (!$latest_ttfb) : ?>
                <p id="vnspo-ttfb-empty" style="text-align: center; color: var(--vnspo-text-muted); font-size: 0.875rem; margin: 6px 0;">
                    <?php echo esc_html__('No real measurement recorded yet. Click "Measure Speed Now" to compare uncached Origin vs cached response time across your pages.', 'vn-speed-optimizer'); ?>
                </p>
            <?php endif; ?>
        </div>
    </div>

    <?php
    $local_cache = $this->getLocalCacheStats();
    $cached_html_bytes = $local_cache['bytes'];
    $cache_pages_count = $local_cache['count'];
    if ($cache_pages_count > 0) {
        /* translators: Dynamic value placeholder. */
        $cache_file_status = sprintf(__('%d static HTML files on disk', 'vn-speed-optimizer'), $cache_pages_count);
    } elseif (!empty($options['page_cache'])) {
        $cache_file_status = __('Enabled — no cached HTML files yet', 'vn-speed-optimizer');
    } else {
        $cache_file_status = __('Off', 'vn-speed-optimizer');
    }

    $db_size = $this->getDatabaseSizeMb();
    $db_cleaned_mb = (float) \get_option('vnspo_db_cleaned_mb', 0);

    $rum_lcp_ms = (int) \get_option('vnspo_rum_lcp_ms', 0);
    $security_headers_active = !empty($options['security_headers_enabled']);
    $woo_active = \class_exists('WooCommerce');

    $community_on = (bool) \get_option('vnspeed_edge_metrics_consent', false)
        || (bool) \get_option('vnspeed_edge_asset_consent', false);
    $mesh_status = $community_on ? $this->getCommunityMeshStatus() : array('online_nodes' => 0, 'mesh_available' => false);
    $active_plugins = (array) \get_option('active_plugins', array());
    $pro_active = in_array('vn-speed-optimizer-pro/vn-speed-optimizer-pro.php', $active_plugins, true);
    ?>

    <!-- 4 CORE VALUE PILLARS (REAL DATA ONLY) -->
    <div style="display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 20px; margin-bottom: 24px;">
        <!-- 1. Speed Before & After -->
        <div class="vnspo-card-glass">
            <div class="vnspo-card-glass-header">
                <h3 style="margin: 0; font-size: 0.95rem; font-weight: 700;"><?php echo esc_html__('1. Before vs After Speed', 'vn-speed-optimizer'); ?></h3>
            </div>
            <div class="vnspo-card-glass-body" style="font-size: 0.875rem; line-height: 1.7;">
                <div><strong><?php echo esc_html__('TTFB:', 'vn-speed-optimizer'); ?></strong>
                    <?php echo $latest_ttfb
                        ? esc_html((int) $latest_ttfb['origin_ms'] . ' ms → ' . (int) $latest_ttfb['cached_ms'] . ' ms (-' . (int) $latest_ttfb['improvement_pct'] . '%)')
                        : esc_html__('Click "Measure Speed Now" above', 'vn-speed-optimizer'); ?>
                </div>
                <div><strong><?php echo esc_html__('LCP (Real User / CWV):', 'vn-speed-optimizer'); ?></strong>
                    <?php echo $rum_lcp_ms > 0 ? esc_html($rum_lcp_ms . ' ms') : esc_html__('Waiting for local RUM sample', 'vn-speed-optimizer'); ?>
                </div>
                <div><strong><?php echo esc_html__('HTML Cache Files:', 'vn-speed-optimizer'); ?></strong> <?php echo esc_html($cache_file_status); ?></div>
            </div>
        </div>

        <!-- 2. Hosting Resources Saved -->
        <div class="vnspo-card-glass">
            <div class="vnspo-card-glass-header">
                <h3 style="margin: 0; font-size: 0.95rem; font-weight: 700;"><?php echo esc_html__('2. Hosting Resources Saved', 'vn-speed-optimizer'); ?></h3>
            </div>
            <div class="vnspo-card-glass-body" style="font-size: 0.875rem; line-height: 1.7;">
                <div><strong><?php echo esc_html__('Cached Pages on Disk:', 'vn-speed-optimizer'); ?></strong> <?php echo esc_html(\number_format_i18n($cache_pages_count)); ?></div>
                <div><strong><?php echo esc_html__('Cached Disk Size:', 'vn-speed-optimizer'); ?></strong> <?php echo esc_html($this->formatBytesShort($cached_html_bytes)); ?></div>
                <div><strong><?php /* translators: Dynamic value placeholder. */ echo esc_html__('Database Size:', 'vn-speed-optimizer'); ?></strong> <?php echo esc_html($db_size . ' MB' . ($db_cleaned_mb > 0 ? ' (' . sprintf(__('Cleaned %s MB', 'vn-speed-optimizer'), $db_cleaned_mb) . ')' : '')); ?></div>
            </div>
        </div>

        <!-- 3. Safety & Automation Shield -->
        <div class="vnspo-card-glass">
            <div class="vnspo-card-glass-header">
                <h3 style="margin: 0; font-size: 0.95rem; font-weight: 700;"><?php echo esc_html__('3. Security & Compatibility', 'vn-speed-optimizer'); ?></h3>
            </div>
            <div class="vnspo-card-glass-body" style="font-size: 0.875rem; line-height: 1.7;">
                <div><strong><?php echo esc_html__('Security headers:', 'vn-speed-optimizer'); ?></strong>
                    <?php echo $security_headers_active
                        ? esc_html__('Enabled by settings', 'vn-speed-optimizer')
                        : esc_html__('Off', 'vn-speed-optimizer'); ?>
                </div>
                <div><strong><?php echo esc_html__('WooCommerce Safe Bypass:', 'vn-speed-optimizer'); ?></strong>
                    <?php echo $woo_active
                        ? esc_html__('Protected (Cart, Checkout, Account)', 'vn-speed-optimizer')
                        : esc_html__('Ready (No-cache rules active)', 'vn-speed-optimizer'); ?>
                </div>
            </div>
        </div>

        <!-- 4. Edge Services / Pro -->
        <div class="vnspo-card-glass">
            <div class="vnspo-card-glass-header">
                <h3 style="margin: 0; font-size: 0.95rem; font-weight: 700;"><?php echo esc_html__('4. Edge Services & Pro', 'vn-speed-optimizer'); ?></h3>
            </div>
            <div class="vnspo-card-glass-body" style="font-size: 0.875rem; line-height: 1.7;">
                <div><strong><?php echo esc_html__('Edge service status:', 'vn-speed-optimizer'); ?></strong>
                    <?php if (!$community_on) : ?>
                        <?php echo esc_html__('Off (Opt-in required)', 'vn-speed-optimizer'); ?>
                    <?php elseif (empty($mesh_status['mesh_available'])) : ?>
                        <?php echo esc_html__('Edge metrics unavailable', 'vn-speed-optimizer'); ?>
                    <?php else : ?>
                        <?php /* translators: 1: registered peers count, 2: edge PoP requests count */
                        echo esc_html(sprintf(__('%1$s registered peers • %2$s Edge PoP requests', 'vn-speed-optimizer'), \number_format_i18n((int) $mesh_status['online_nodes']), \number_format_i18n((int) ($mesh_status['edge_pop_requests'] ?? 0)))); ?>
                    <?php endif; ?>
                </div>
                <div><strong><?php echo esc_html__('Edge Delivery:', 'vn-speed-optimizer'); ?></strong>
                    <?php echo esc_html__('Not measured', 'vn-speed-optimizer'); ?>
                </div>
                <?php if (empty($pro_licensed) && 'active' !== get_option('vnspo_pro_license_status', '')) : ?>
                    <div style="margin-top:6px;padding-top:6px;border-top:1px solid var(--v-border, #e2e8f0);">
                        <strong><?php echo esc_html__('Pro Add-on:', 'vn-speed-optimizer'); ?></strong>
                        <?php if ($pro_active) : ?>
                            <a href="<?php echo esc_url(admin_url('admin.php?page=vn-speed-optimizer&tab=pro')); ?>"><?php echo esc_html__('Installed — Activate License', 'vn-speed-optimizer'); ?></a>
                        <?php else : ?>
                            <a href="<?php echo esc_url('https://vn-nexus.com/vnspo-pro'); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html__('Available (Bulk AVIF, Edge RUCSS, SEO & Ads Booster) →', 'vn-speed-optimizer'); ?></a>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- 1-CLICK MIGRATION / SETTINGS IMPORTER (VISIBLE ON OVERVIEW) -->
    <div style="margin-bottom: 24px;">
        <?php // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Rendered with internal escaping.
        echo $this->renderSettingsImporterCard(); ?>
    </div>

    <!-- QUICK ACTIONS + ACTIVITY FEED -->
    <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 24px;">
        <?php if (!empty($_GET['tab']) && $_GET['tab'] === 'dashboard'): ?>
        <!-- Quick Actions -->
        <div class="vnspo-card-glass">
            <div class="vnspo-card-glass-header">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="var(--vnspo-primary)" stroke-width="2">
                    <polygon points="13 2 3 14 12 14 11 22 21 10 12 10 13 2"/>
                </svg>
                <h3 style="margin: 0; font-size: 1rem; font-weight: 700;"><?php echo esc_html__('Quick Actions', 'vn-speed-optimizer'); ?></h3>
            </div>
            <div class="vnspo-card-glass-body">
                <div class="vnspo-quick-grid">
                    <?php // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Rendered with internal escaping.
        echo $this->getQuickActionBtn(__('Performance', 'vn-speed-optimizer'), 'settings', 'tab=performance'); ?>
                    <?php // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Rendered with internal escaping.
        echo $this->getQuickActionBtn(__('Cache', 'vn-speed-optimizer'), 'database', 'tab=cache'); ?>
                    <?php // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Rendered with internal escaping.
        echo $this->getQuickActionBtn(__('Media', 'vn-speed-optimizer'), 'image', 'tab=media'); ?>
                    <?php // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Rendered with internal escaping.
        echo $this->getQuickActionBtn(__('Security', 'vn-speed-optimizer'), 'shield', 'tab=security'); ?>
                </div>
            </div>
        </div>

        <!-- Activity Feed (Real Events) -->
        <div class="vnspo-card-glass">
            <div class="vnspo-card-glass-header">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="var(--vnspo-primary)" stroke-width="2">
                    <polyline points="22 12 18 12 15 21 9 3 6 12 2 12"/>
                </svg>
                <h3 style="margin: 0; font-size: 1rem; font-weight: 700;"><?php echo esc_html__('Recent Activity', 'vn-speed-optimizer'); ?></h3>
            </div>
            <div class="vnspo-card-glass-body">
                <div class="vnspo-activity-feed">
                    <?php if (empty($activity_log)) : ?>
                        <p style="color: var(--vnspo-text-muted); font-size: 0.875rem; margin: 0;">
                            <?php echo esc_html__('No real optimization activity recorded yet.', 'vn-speed-optimizer'); ?>
                        </p>
                    <?php else : ?>
                        <?php foreach (array_slice($activity_log, 0, 4) as $item) :
                            $ev_type = isset($item['type']) ? (string) $item['type'] : '';
                            $ev_title = isset($activity_labels[$ev_type]) ? $activity_labels[$ev_type] : $ev_type;
                            if (!empty($item['detail'])) {
                                $ev_title .= ' (' . $item['detail'] . ')';
                            }
                            $ev_time = !empty($item['time'])
                                /* translators: Dynamic value placeholder. */
                                ? sprintf(__('%s ago', 'vn-speed-optimizer'), \human_time_diff((int) $item['time'], time()))
                                : __('Just now', 'vn-speed-optimizer');
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Rendered with internal escaping.
                            echo $this->getActivityItem($ev_title, $ev_time, 'info');
                        endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>
        </div>
        <?php endif; ?>
    </div>

</div>
<?php
        return ob_get_clean();
    }

    /**
     * Get score grade letter
     */
    private function getScoreGrade($score)
    {
        if ($score >= 90) return 'A';
        if ($score >= 70) return 'B';
        if ($score >= 50) return 'C';
        if ($score >= 30) return 'D';
        return 'F';
    }

    /**
     * Get score grade CSS class
     */
    private function getScoreGradeClass($grade)
    {
        return 'vnspo-grade-' . strtolower($grade);
    }

    /**
     * Get score ring SVG color
     */
    private function getScoreRingColor($score)
    {
        if ($score >= 70) return '#2563eb'; // Blue
        return '#dc2626'; // Red
    }

    /**
     * Generate metric card HTML
     */
    private function getMetricCardHtml($label, $value, $icon, $type = 'primary')
    {
        $icons = array(
            'database' => '<svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><ellipse cx="12" cy="5" rx="9" ry="3"/><path d="M21 12c0 1.66-4 3-9 3s-9-1.34-9-3"/><path d="M3 5v14c0 1.66 4 3 9 3s9-1.34 9-3V5"/></svg>',
            'server' => '<svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="2" y="2" width="20" height="8" rx="2" ry="2"/><rect x="2" y="14" width="20" height="8" rx="2" ry="2"/><line x1="6" y1="6" x2="6.01" y2="6"/><line x1="6" y1="18" x2="6.01" y2="18"/></svg>',
            'shield' => '<svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg>',
            'eye' => '<svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>',
        );

        $iconSvg = isset($icons[$icon]) ? $icons[$icon] : $icons['database'];

        return sprintf(
            '<div class="vnspo-metric-card">
                <div class="vnspo-metric-icon icon-%s">%s</div>
                <div class="vnspo-metric-info">
                    <div class="vnspo-metric-value">%s</div>
                    <div class="vnspo-metric-label">%s</div>
                </div>
            </div>',
            esc_attr($type),
            $iconSvg,
            esc_html($value),
            esc_html($label)
        );
    }

    /**
     * Generate quick action button HTML
     */
    private function getQuickActionBtn($label, $icon, $tab)
    {
        $icons = array(
            'settings' => '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 0 1 0 2.83 2 2 0 0 1-2.83 0l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-2 2 2 2 0 0 1-2-2v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 0 1-2.83 0 2 2 0 0 1 0-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1-2-2 2 2 0 0 1 2-2h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 0 1 0-2.83 2 2 0 0 1 2.83 0l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 2-2 2 2 0 0 1 2 2v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 0 1 2.83 0 2 2 0 0 1 0 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 2 2 2 2 0 0 1-2 2h-.09a1.65 1.65 0 0 0-1.51 1z"/></svg>',
            'database' => '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><ellipse cx="12" cy="5" rx="9" ry="3"/><path d="M21 12c0 1.66-4 3-9 3s-9-1.34-9-3"/><path d="M3 5v14c0 1.66 4 3 9 3s9-1.34 9-3V5"/></svg>',
            'image' => '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="8.5" cy="8.5" r="1.5"/><polyline points="21 15 16 10 5 21"/></svg>',
            'shield' => '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg>',
        );

        $iconSvg = isset($icons[$icon]) ? $icons[$icon] : $icons['settings'];

        return sprintf(
            '<a href="%s" class="vnspo-quick-btn">%s<span>%s</span></a>',
            esc_url(admin_url('admin.php?page=vn-speed-optimizer&' . $tab)),
            $iconSvg,
            esc_html($label)
        );
    }

    /**
     * Generate activity item HTML
     */
    private function getActivityItem($title, $time, $type = 'info')
    {
        $icons = array(
            'success' => '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="20 6 9 17 4 12"/></svg>',
            'warning' => '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>',
            'info' => '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><line x1="12" y1="16" x2="12" y2="12"/><line x1="12" y1="8" x2="12.01" y2="8"/></svg>',
        );

        $iconSvg = isset($icons[$type]) ? $icons[$type] : $icons['info'];

        return sprintf(
            '<div class="vnspo-activity-item">
                <div class="vnspo-activity-icon %s">%s</div>
                <div class="vnspo-activity-content">
                    <div class="vnspo-activity-title">%s</div>
                    <div class="vnspo-activity-time">%s</div>
                </div>
            </div>',
            esc_attr($type),
            $iconSvg,
            esc_html($title),
            esc_html($time)
        );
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
            'user-agent' => 'VN-Speed-Optimizer/' . (\defined('VNSPEED_VERSION') ? (string) VNSPEED_VERSION : '1.2.0'),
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
        \wp_send_json_success(array('lcp_ms' => $next));
    }
}
