<?php

namespace VNSPO\Services;

if (!defined('ABSPATH')) {
    exit;
}

class AdminPage
{
    public function __construct()
    {
        \add_action('admin_menu', [$this, 'registerMenu']);
        \add_action('admin_init', [$this, 'registerSettings']);
        \add_action('admin_enqueue_scripts', [$this, 'enqueueAssets']);

        // Handle Manual Cache Flush
        if (isset($_POST['vnspo_clear_cache_nonce']) && \wp_verify_nonce(\sanitize_text_field(\wp_unslash($_POST['vnspo_clear_cache_nonce'])), 'vnspo_flush_cache')) {
            \do_action('vnspo_flush_cache');
            \add_action('admin_notices', function () {
                echo '<div class="notice notice-success is-dismissible"><p>🚀 Cache cleared successfully!</p></div>';
            });
        }
    }

    public function enqueueAssets($hook)
    {
        if ($hook !== 'toplevel_page_vn-speed-optimizer') {
            return;
        }

        \wp_enqueue_style(
            'vnspo-admin-css',
            VNSPO_URL . 'assets/css/admin.css',
            [],
            VNSPO_VERSION
        );
    }

    public function registerMenu()
    {
        \add_menu_page(
            'VN Speed Optimizer',
            'VN Speed Optimizer',
            'manage_options',
            'vn-speed-optimizer',
            [$this, 'renderPage'],
            'dashicons-performance',
            99
        );
    }

    public function registerSettings()
    {
        \register_setting('vnspo_settings_group', 'vnspo_options', [
            'sanitize_callback' => [$this, 'sanitizeOptions']
        ]);
    }

    public function sanitizeOptions($input)
    {
        $new_input = [];
        if (isset($input['cleanup_head'])) $new_input['cleanup_head'] = absint($input['cleanup_head']);
        if (isset($input['db_optimizer'])) $new_input['db_optimizer'] = absint($input['db_optimizer']);
        if (isset($input['page_cache'])) $new_input['page_cache'] = absint($input['page_cache']);
        if (isset($input['critical_css'])) $new_input['critical_css'] = absint($input['critical_css']);
        if (isset($input['async_css'])) $new_input['async_css'] = absint($input['async_css']);
        if (isset($input['defer_js'])) $new_input['defer_js'] = absint($input['defer_js']);
        if (isset($input['preload_lcp'])) $new_input['preload_lcp'] = absint($input['preload_lcp']);
        if (isset($input['preload_lcp_url'])) $new_input['preload_lcp_url'] = sanitize_textarea_field($input['preload_lcp_url']);

        return $new_input;
    }

    public function renderPage()
    {
        $options = \get_option('vnspo_options');
        $cleanup = isset($options['cleanup_head']) ? $options['cleanup_head'] : 0;
        $db_opt = isset($options['db_optimizer']) ? $options['db_optimizer'] : 0;
        $community_cdn = isset($options['community_cdn']) ? $options['community_cdn'] : 0;

        // Cache Stats
        $upload_dir = \wp_upload_dir();
        $cache_dir = $upload_dir['basedir'] . '/vnspo-page-cache/';
        $cache_count = is_dir($cache_dir) ? count(glob($cache_dir . '*.html')) : 0;
?>
        <div class="wrap vnspo-wrap">
            <div class="vnspo-header">
                <div>
                    <h1>VN Speed Optimizer <span class="vnspo-badge">Free Edition</span></h1>
                    <p>Advanced Performance & LCP Optimization</p>
                </div>
            </div>

            <form method="post" action="options.php">
                <?php \settings_fields('vnspo_settings_group'); ?>

                <div class="vnspo-grid">
                    <!-- Left Column: Settings -->
                    <div class="vnspo-col-main">
                        <div class="vnspo-card">
                            <h2>⚡ Core & Database</h2>

                            <!-- Toggle: Cleanup Head -->
                            <div class="vnspo-toggle-wrapper">
                                <div>
                                    <div class="vnspo-toggle-label">Smart Header Cleanup</div>
                                    <span class="vnspo-toggle-desc">Remove unnecessary metadata.</span>
                                </div>
                                <label class="vnspo-switch">
                                    <input type="checkbox" name="vnspo_options[cleanup_head]" value="1" <?php \checked(1, $cleanup); ?>>
                                    <span class="vnspo-slider"></span>
                                </label>
                            </div>

                            <!-- Community CDN (Coming Soon) -->
                            <!--
                            <div class="vnspo-toggle-wrapper">
                                <div>
                                    <div class="vnspo-toggle-label">Enable Distributed Acceleration</div>
                                    <span class="vnspo-toggle-desc">Use the VN-Nexus Mesh Network. <br><em>By enabling, you agree to the <a href="https://vn-nexus.com/terms" target="_blank">Terms of Service</a>.</em></span>
                                </div>
                                <label class="vnspo-switch">
                                    <input type="checkbox" name="vnspo_options[community_cdn]" value="1" <?php \checked(1, $community_cdn); ?>>
                                    <span class="vnspo-slider"></span>
                                </label>
                            </div>
                            --> <!-- Toggle: DB Optimizer -->
                            <div class="vnspo-toggle-wrapper">
                                <div>
                                    <div class="vnspo-toggle-label">Auto Database Detoxing</div>
                                    <span class="vnspo-toggle-desc">Clean revisions daily.</span>
                                </div>
                                <label class="vnspo-switch">
                                    <input type="checkbox" name="vnspo_options[db_optimizer]" value="1" <?php \checked(1, $db_opt); ?>>
                                    <span class="vnspo-slider"></span>
                                </label>
                            </div>
                        </div>

                        <div class="vnspo-card">
                            <h2>🚀 Asset Optimization (Fix LCP)</h2>

                            <!-- Toggle: Page Cache -->
                            <div class="vnspo-toggle-wrapper" style="background: #f0fdf4; border: 1px dashed #16a34a; border-radius: 8px; padding: 15px; margin-bottom: 15px;">
                                <div>
                                    <div class="vnspo-toggle-label" style="color: #166534;">🔥 Static HTML Page Cache</div>
                                    <span class="vnspo-toggle-desc">Bypass PHP/MySQL. Improves TTFB. <strong>Cached Pages: <?php echo esc_html($cache_count); ?></strong></span>
                                </div>
                                <label class="vnspo-switch">
                                    <input type="checkbox" name="vnspo_options[page_cache]" value="1" <?php \checked(1, isset($options['page_cache']) ? $options['page_cache'] : 0); ?>>
                                    <span class="vnspo-slider"></span>
                                </label>
                            </div>

                            <!-- Toggle: Critical CSS -->
                            <div class="vnspo-toggle-wrapper">
                                <div>
                                    <div class="vnspo-toggle-label">Inline Critical CSS</div>
                                    <span class="vnspo-toggle-desc">Fixes "Render-blocking resources".</span>
                                </div>
                                <label class="vnspo-switch">
                                    <input type="checkbox" name="vnspo_options[critical_css]" value="1" <?php \checked(1, isset($options['critical_css']) ? $options['critical_css'] : 0); ?>>
                                    <span class="vnspo-slider"></span>
                                </label>
                            </div>

                            <!-- Toggle: Async CSS -->
                            <div class="vnspo-toggle-wrapper">
                                <div>
                                    <div class="vnspo-toggle-label">Async CSS Load</div>
                                    <span class="vnspo-toggle-desc">Load non-critical CSS asynchronously. (Requires Critical CSS).</span>
                                </div>
                                <label class="vnspo-switch">
                                    <input type="checkbox" name="vnspo_options[async_css]" value="1" <?php \checked(1, isset($options['async_css']) ? $options['async_css'] : 0); ?>>
                                    <span class="vnspo-slider"></span>
                                </label>
                            </div>

                            <!-- Toggle: Defer JS -->
                            <div class="vnspo-toggle-wrapper">
                                <div>
                                    <div class="vnspo-toggle-label">Defer JavaScript</div>
                                    <span class="vnspo-toggle-desc">Move JS to footer (Safe Mode: Excludes jQuery).</span>
                                </div>
                                <label class="vnspo-switch">
                                    <input type="checkbox" name="vnspo_options[defer_js]" value="1" <?php \checked(1, isset($options['defer_js']) ? $options['defer_js'] : 0); ?>>
                                    <span class="vnspo-slider"></span>
                                </label>
                            </div>

                            <!-- Input: Preload LCP -->
                            <div class="vnspo-toggle-wrapper" style="display:block;">
                                <div class="vnspo-toggle-label">Preload Critical Assets (LCP + Fonts)</div>
                                <span class="vnspo-toggle-desc">Enter URLs separated by comma (<code>,</code>). Supports Images, Fonts (.woff2), CSS, JS.</span>

                                <div style="margin-top: 10px;">
                                    <label>
                                        <input type="checkbox" name="vnspo_options[preload_lcp]" value="1" <?php \checked(1, isset($options['preload_lcp']) ? $options['preload_lcp'] : 0); ?>> Enable Preload
                                    </label>
                                    <textarea name="vnspo_options[preload_lcp_url]" class="large-text" rows="3" placeholder="https://site.com/banner.jpg, https://site.com/fonts/icon.woff2"><?php echo isset($options['preload_lcp_url']) ? esc_textarea($options['preload_lcp_url']) : ''; ?></textarea>
                                </div>
                            </div>
                        </div>

                        <?php \submit_button('Save Changes', 'primary vnspo-btn-primary'); ?>
                    </div>

                    <!-- Right Column: Status -->
                    <div class="vnspo-col-sidebar">
                        <div class="vnspo-card">
                            <h2>Cache Controls</h2>
                            <p><strong>Status:</strong> <?php echo isset($options['page_cache']) && $options['page_cache'] ? '<span style="color:#16a34a">Active</span>' : '<span style="color:#dc2626">Inactive</span>'; ?></p>
                            <p><strong>Files:</strong> <?php echo esc_html($cache_count); ?></p>
                            <form method="post" action="">
                                <?php \wp_nonce_field('vnspo_flush_cache', 'vnspo_clear_cache_nonce'); ?>
                                <button type="submit" name="vnspo_clear_cache" class="button button-secondary" style="width:100%">🗑️ Clear Cache</button>
                            </form>
                        </div>
                    </div>
                </div>
            </form>
        </div>
<?php
    }
}
