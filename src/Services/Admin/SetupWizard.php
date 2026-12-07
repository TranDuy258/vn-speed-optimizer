<?php
namespace VNSPO\Services\Admin;

if (! defined('ABSPATH')) { exit; }

/**
 * Setup Wizard — "60 Seconds to Results"
 *
 * Philosophy: WP Rocket có 1M+ installs không phải vì feature tốt nhất —
 * mà vì user thấy kết quả trong 60 giây sau khi activate.
 *
 * This wizard delivers results BEFORE user leaves the page.
 *
 * Flow:
 * 1. Welcome (2s) — Show value proposition
 * 2. One-Click Activate (5s) — Apply recommended settings
 * 3. Optional Cloud Setup (10s) — Cloudflare/R2 integration
 * 4. Done! (43s left) — Show real results
 *
 * @since 1.8.1
 */
class SetupWizard {

    /** @var string Current step */
    private $current_step = 'welcome';

    /** @var array Wizard options */
    private $wizard_options = [];

    /** Preset configurations */
    const PRESETS = [
        'safe' => [
            'label' => '🚀 Safe Start',
            'desc' => 'Perfect for shared hosting. No risk, instant improvement.',
            'features' => [
                'disable_emojis' => 1,
                'disable_embeds' => 1,
                'smart_fonts_local' => 1,
                'heartbeat_control' => 'limit',
            ],
            'expected_lcp' => 'Measure live',
            'expected_tti' => 'Safe scope',
        ],
        'balanced' => [
            'label' => '⚡ Balanced',
            'desc' => 'Best for most sites. Page cache + image optimization.',
            'features' => [
                'disable_emojis' => 1,
                'disable_embeds' => 1,
                'smart_fonts_local' => 1,
                'heartbeat_control' => 'limit',
                'page_cache' => 1,
                'browser_cache' => 1,
                'smart_images' => 1,
                'lazy_load' => 1,
                'auto_meta_desc' => 1,
            ],
            'expected_lcp' => 'Measure live',
            'expected_tti' => 'Balanced scope',
        ],
        'aggressive' => [
            'label' => '🔥 Aggressive',
            'desc' => 'Maximum performance. For developers & high-traffic sites.',
            'features' => [
                'disable_emojis' => 1,
                'disable_embeds' => 1,
                'smart_fonts_local' => 1,
                'heartbeat_control' => 'aggressive',
                'page_cache' => 1,
                'browser_cache' => 1,
                'smart_images' => 1,
                'lazy_load' => 1,
                'auto_meta_desc' => 1,
                'critical_css' => 1,
                'defer_js' => 1,
                'smart_js_delay' => 1,
                'preload_lcp' => 1,
            ],
            'expected_lcp' => 'Measure live',
            'expected_tti' => 'Full scope',
        ],
    ];

    public function __construct() {
        // Intercept wizard page requests early — before WordPress menu permission checks.
        // This avoids the 403 caused by the admin_init redirect firing before admin_menu.
        add_action('admin_init', [$this, 'maybe_render_wizard_early'], 1);

        // Still register via admin_menu so WP knows the page exists (needed for
        // enqueue_scripts hook suffix matching and nonce context).
        add_action('admin_menu', [$this, 'add_wizard_menu'], 1);
        add_action('wp_ajax_vnspo_wizard_activate',   [$this, 'ajax_activate']);
        add_action('wp_ajax_vnspo_wizard_skip',        [$this, 'ajax_skip']);
        add_action('wp_ajax_vnspo_wizard_complete',    [$this, 'ajax_complete']);
    }

    /**
     * Intercept wizard page early in admin_init (priority 1).
     *
     * WordPress evaluates menu-page access AFTER admin_init runs. By rendering
     * and exiting here we bypass that check entirely while still running inside
     * a fully-authenticated admin request (nonces, current_user_can all work).
     */
    public function maybe_render_wizard_early() {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        if ( ! isset( $_GET['page'] ) || $_GET['page'] !== 'vnspo-setup-wizard' ) {
            return;
        }

        if ( ! \current_user_can( 'manage_options' ) ) {
            \wp_die(
                \esc_html__( 'You do not have permission to access this page.', 'vn-speed-optimizer' ),
                403
            );
        }

        // Load WordPress admin header (styles, scripts, admin bar)
        // then render the wizard, then load the admin footer and exit.
        // This is the same pattern used by WooCommerce, Jetpack, and others.
        \do_action( 'vnspo_wizard_before_render' );

        // Output a standalone HTML page with all required assets inline.
        // We cannot use wp_enqueue_* here because wp_head() has not fired.
        $plugin_url = \defined( 'VNSPO_PLUGIN_URL' ) ? VNSPO_PLUGIN_URL : ( \defined( 'VNSPEED_PLUGIN_URL' ) ? VNSPEED_PLUGIN_URL : '' );
        $css_url    = $plugin_url . 'assets/css/wizard.css';
        $nonce      = \wp_create_nonce( 'vnspo_wizard_nonce' );
        $ajax_url   = \admin_url( 'admin-ajax.php' );
        $version    = \defined( 'VNSPO_VERSION' ) ? VNSPO_VERSION : ( \defined( 'VNSPEED_VERSION' ) ? VNSPEED_VERSION : '1.2.2' );
        $wizard_data = [
            'ajaxUrl' => $ajax_url,
            'ajax_url' => $ajax_url,
            'nonce' => $nonce,
            'version' => $version,
            'presets' => self::PRESETS,
        ];

        // WordPress admin styles (login/base) for a consistent look
        $admin_css = \includes_url( 'css/buttons.min.css' );

        // Capture render_wizard() output so we can hoist its <style> block into <head>
        ob_start();
        $this->render_wizard();
        $body_html = ob_get_clean();

        // Extract inline <style>...</style> blocks and move them to <head>
        $inline_styles = '';
        $body_html = preg_replace_callback(
            '~<style[^>]*>(.*?)</style>~si',
            function ( $m ) use ( &$inline_styles ) {
                $inline_styles .= '<style>' . $m[1] . '</style>';
                return ''; // remove from body
            },
            $body_html
        );

        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Safe internal HTML/asset output.
        echo '<!DOCTYPE html><html lang="vi"><head>';
        echo '<meta charset="UTF-8">';
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Safe internal HTML/asset output.
        echo '<meta name="viewport" content="width=device-width, initial-scale=1">';
        echo '<title>VN Speed Optimizer — Setup Wizard</title>';
        // body reset so WordPress admin.css doesn't collapse our layout
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Safe internal HTML/asset output.
        echo '<style>body{background:#f0f0f1!important;margin:0;padding:20px 0}</style>';
        // phpcs:ignore WordPress.WP.EnqueuedResources.NonEnqueuedStylesheet -- Standalone wizard document shell.
        echo '<link rel="stylesheet" href="' . \esc_url( $admin_css ) . '">';
        // phpcs:ignore WordPress.WP.EnqueuedResources.NonEnqueuedStylesheet -- Standalone wizard document shell.
        echo '<link rel="stylesheet" href="' . \esc_url( $css_url . '?ver=' . $version ) . '">';
        // Hoisted inline styles from render_wizard()
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Safe internal HTML/asset output.
        echo $inline_styles; // already contains <style> tags, safe — our own output
        // jQuery before any inline script
        // phpcs:ignore WordPress.WP.EnqueuedResources.NonEnqueuedScript -- Standalone wizard document shell.
        echo '<script src="' . \esc_url( \includes_url( 'js/jquery/jquery.min.js' ) ) . '"></script>';
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Safe internal HTML/asset output.
        echo '<script>var vnspo_vars = ' . \wp_json_encode( $wizard_data ) . '; var vnspoWizardData = ' . \wp_json_encode( $wizard_data ) . ';</script>';
        echo '</head><body class="wp-admin vnspo-wizard-page">';

        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Safe internal HTML/asset output.
        echo $body_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped

        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Safe internal HTML/asset output.
        echo '</body></html>';
        exit;
    }

    /**
     * Add wizard to admin menu (hidden from sidebar).
     *
     * Registered so WordPress is aware of the page slug for nonce/context
     * purposes. Visually hidden via CSS.
     */
    public function add_wizard_menu() {
        add_submenu_page(
            'admin.php',
            'VN Speed Optimizer — Setup Wizard',
            'Setup Wizard',
            'manage_options',
            'vnspo-setup-wizard',
            '__return_false'   // never called — maybe_render_wizard_early exits first
        );

        // Hide the menu item from the sidebar
        add_action( 'admin_head', static function () {
            // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Safe internal HTML/asset output.
            echo '<style>.toplevel_page_admin .wp-submenu a[href*="vnspo-setup-wizard"]{display:none!important}</style>';
        } );
    }

    /**
     * Check if wizard should be shown
     */
    public static function should_show_wizard() {
        $options = get_option('vnspo_options', []);

        // Already completed
        if (! empty($options['wizard_completed'])) {
            return false;
        }

        // Legacy users (already configured) - skip silently
        if (! empty($options['smart_images']) || ! empty($options['page_cache'])) {
            $options['wizard_completed'] = 1;
            update_option('vnspo_options', $options);
            return false;
        }

        // First install - show wizard
        return true;
    }

    /**
     * Show wizard on activation (one-time)
     */
    public static function redirect_to_wizard() {
        if (self::should_show_wizard()) {
            wp_safe_redirect(esc_url_raw(admin_url('admin.php?page=vnspo-setup-wizard')));
            exit;
        }
    }

    /**
     * Render wizard HTML
     */
    public function render_wizard() {
        // Security check
        if (! current_user_can('manage_options')) {
            wp_die('Unauthorized - User cannot manage_options');
        }

        ?>
        <div class="vnspo-wizard-container">
            <!-- Progress Bar -->
            <div class="vnspo-wizard-progress">
                <div class="vnspo-progress-bar">
                    <div class="vnspo-progress-fill" style="width: 25%"></div>
                </div>
                <div class="vnspo-progress-steps">
                    <span class="vnspo-step active" data-step="1">🚀 Start</span>
                    <span class="vnspo-step" data-step="2">⚡ Mode</span>
                    <span class="vnspo-step" data-step="3">☁️ Cloud</span>
                    <span class="vnspo-step" data-step="4">✅ Done</span>
                </div>
            </div>

            <!-- Step 1: Welcome -->
            <div class="vnspo-wizard-step active" id="step-welcome" data-step="1">
                <div class="vnspo-welcome">
                    <h1>⚡ Welcome to VN Speed Optimizer</h1>
                    <p class="vnspo-subtitle">Choose a starting preset, review its changes, and adjust the settings at any time.</p>

                    <div class="vnspo-welcome-stats">
                        <div class="vnspo-stat">
                            <span class="vnspo-stat-number">Local-first</span>
                            <span class="vnspo-stat-label">Core optimization does not require an Edge account</span>
                        </div>
                        <div class="vnspo-stat">
                            <span class="vnspo-stat-number">Review</span>
                            <span class="vnspo-stat-label">Check compatibility on staging after applying changes</span>
                        </div>
                        <div class="vnspo-stat">
                            <span class="vnspo-stat-number">Control</span>
                            <span class="vnspo-stat-label">Change or disable optimization settings at any time</span>
                        </div>
                    </div>

                    <div class="vnspo-welcome-features">
                        <div class="vnspo-feature">
                            <span class="vnspo-feature-icon">📦</span>
                            <div>
                                <strong>Static HTML Cache</strong>
                                <span>Instant page loads</span>
                            </div>
                        </div>
                        <div class="vnspo-feature">
                            <span class="vnspo-feature-icon">🖼️</span>
                            <div>
                                <strong>Smart Images</strong>
                                <span>WebP, AVIF, lazy load</span>
                            </div>
                        </div>
                        <div class="vnspo-feature">
                            <span class="vnspo-feature-icon">⚛️</span>
                            <div>
                                <strong>Adaptive Engine AI</strong>
                                <span>Optimizes for each device</span>
                            </div>
                        </div>
                    </div>

                    <div class="vnspo-wizard-actions">
                        <button class="vnspo-btn vnspo-btn-primary vnspo-btn-large" onclick="vnspoWizard.nextStep()">
                            🚀 Let's Go! (60 seconds)
                        </button>
                        <button class="vnspo-btn vnspo-btn-link" onclick="vnspoWizard.skipWizard()">
                            Skip — I'll configure manually
                        </button>
                    </div>
                </div>
            </div>

            <!-- Step 2: Mode Selection -->
            <div class="vnspo-wizard-step" id="step-mode" data-step="2" style="display: none;">
                <div class="vnspo-mode-selection">
                    <h1>⚡ Choose Your Speed Level</h1>
                    <p class="vnspo-subtitle">Pick a preset — we'll handle the rest.</p>

                    <div class="vnspo-presets">
                        <?php foreach (self::PRESETS as $key => $preset): ?>
                        <div class="vnspo-preset" data-preset="<?php echo esc_attr($key); ?>">
                            <div class="vnspo-preset-header">
                                <h3><?php echo esc_html($preset['label']); ?></h3>
                                <p><?php echo esc_html($preset['desc']); ?></p>
                            </div>
                            <div class="vnspo-preset-stats">
                                <div class="vnspo-preset-stat">
                                    <span class="label">LCP</span>
                                    <span class="value"><?php echo esc_html($preset['expected_lcp']); ?></span>
                                </div>
                                <div class="vnspo-preset-stat">
                                    <span class="label">TTI</span>
                                    <span class="value"><?php echo esc_html($preset['expected_tti']); ?></span>
                                </div>
                            </div>
                            <ul class="vnspo-preset-features">
                                <?php
                                $feature_labels = [
                                    'disable_emojis' => '🔤 Remove Emojis',
                                    'disable_embeds' => '📺 Disable Embeds',
                                    'smart_fonts_local' => '🔤 Local Fonts',
                                    'heartbeat_control' => '💓 Heartbeat Control',
                                    'page_cache' => '📦 Page Cache',
                                    'browser_cache' => '🌐 Browser Cache',
                                    'smart_images' => '🖼️ Smart Images',
                                    'lazy_load' => '⏳ Lazy Load',
                                    'auto_meta_desc' => '📝 Auto Meta',
                                    'critical_css' => '🎨 Critical CSS',
                                    'defer_js' => '⚡ Defer JS',
                                    'smart_js_delay' => '⏰ Delay JS',
                                    'preload_lcp' => '🚀 Preload LCP',
                                ];
                                foreach ($preset['features'] as $feature => $val):
                                    if ($val && isset($feature_labels[$feature])):
                                ?>
                                <li><?php echo esc_html($feature_labels[$feature]); ?></li>
                                <?php endif; endforeach; ?>
                            </ul>
                            <button class="vnspo-btn vnspo-btn-preset" data-preset="<?php echo esc_attr($key); ?>">
                                Select
                            </button>
                        </div>
                        <?php endforeach; ?>
                    </div>

                    <div class="vnspo-wizard-actions">
                        <button class="vnspo-btn vnspo-btn-secondary" onclick="vnspoWizard.prevStep()">
                            ← Back
                        </button>
                        <button class="vnspo-btn vnspo-btn-primary" id="activate-btn" onclick="vnspoWizard.activatePreset()" disabled>
                            ⚡ Activate Selected
                        </button>
                    </div>
                </div>
            </div>

            <!-- Step 3: Cloud Setup (Optional) -->
            <div class="vnspo-wizard-step" id="step-cloud" data-step="3" style="display: none;">
                <div class="vnspo-cloud-setup">
                    <h1><?php echo esc_html__('Optional Smart Sync & Protection', 'vn-speed-optimizer'); ?></h1>
                    <p class="vnspo-subtitle"><?php echo esc_html__('Local optimization works 100% independently. You can optionally enable read-only exclusion sync or explore Pro Edge acceleration.', 'vn-speed-optimizer'); ?></p>

                    <div class="vnspo-cloud-card">
                        <div class="vnspo-cloud-info">
                            <h3><?php echo esc_html__('Conflict-Safe Exclusion Sync (Optional)', 'vn-speed-optimizer'); ?></h3>
                            <p><?php echo esc_html__('Read-only JSON rules to keep page builders & checkout smooth:', 'vn-speed-optimizer'); ?></p>
                            <ul>
                                <li>&#10003; <?php echo esc_html__('Pre-tuned safelists for Elementor, WooCommerce & Flatsome', 'vn-speed-optimizer'); ?></li>
                                <li>&#10003; <?php echo esc_html__('Zero personal data or site content transmitted', 'vn-speed-optimizer'); ?></li>
                                <li>&#10003; <?php echo esc_html__('100% WordPress.org compliant (JSON policy only)', 'vn-speed-optimizer'); ?></li>
                            </ul>
                        </div>
                        <div class="vnspo-cloud-actions">
                            <button class="vnspo-btn vnspo-btn-cloud" onclick="vnspoWizard.enableCDN()">
                                <?php echo esc_html__('Review Edge settings and consent', 'vn-speed-optimizer'); ?>
                            </button>
                            <button class="vnspo-btn vnspo-btn-link" onclick="vnspoWizard.skipCloud()">
                                <?php echo esc_html__('Skip for now', 'vn-speed-optimizer'); ?>
                            </button>
                        </div>
                    </div>

                    <div class="vnspo-cloud-card">
                        <div class="vnspo-cloud-info">
                            <h3><?php echo esc_html__('VN-Nexus Global Edge & AI Autopilot (Pro Add-on)', 'vn-speed-optimizer'); ?></h3>
                            <p><?php echo esc_html__('For high-traffic WooCommerce & Flash Sale sites:', 'vn-speed-optimizer'); ?></p>
                            <ul>
                                <li>&#10003; <?php echo esc_html__('Global Edge HTML Cache & Traffic Spike Shield', 'vn-speed-optimizer'); ?></li>
                                <li>&#10003; <?php echo esc_html__('Smart Delay JS & Remove Unused CSS (95-100 Mobile)', 'vn-speed-optimizer'); ?></li>
                                <li>&#10003; <?php echo esc_html__('Scheduled Performance Analysis & Admin-Reviewed Proposals', 'vn-speed-optimizer'); ?></li>
                            </ul>
                        </div>
                        <div class="vnspo-cloud-actions">
                            <a class="vnspo-btn vnspo-btn-red" href="<?php echo esc_url('https://vn-nexus.com/vnspo-pro?src=wp-free-wizard&plan=pro'); ?>" target="_blank" rel="noopener noreferrer" style="text-decoration:none;text-align:center;">
                                <?php echo esc_html__('Explore Pro Early Access', 'vn-speed-optimizer'); ?>
                            </a>
                        </div>
                    </div>

                    <div class="vnspo-wizard-actions">
                        <button class="vnspo-btn vnspo-btn-secondary" onclick="vnspoWizard.prevStep()">
                            &larr; <?php echo esc_html__('Back', 'vn-speed-optimizer'); ?>
                        </button>
                        <button class="vnspo-btn vnspo-btn-primary" onclick="vnspoWizard.finishWizard()">
                            <?php echo esc_html__('Finish & Go to Dashboard', 'vn-speed-optimizer'); ?>
                        </button>
                    </div>
                </div>
            </div>

            <!-- Step 4: Success -->
            <div class="vnspo-wizard-step" id="step-success" data-step="4" style="display: none;">
                <div class="vnspo-success">
                    <div class="vnspo-success-icon">🎉</div>
                    <h1>You're All Set!</h1>
                    <p class="vnspo-subtitle">Your site is now optimized. Let's verify it works.</p>

                    <div class="vnspo-success-stats">
                        <div class="vnspo-success-stat">
                            <span class="number" id="activated-count">0</span>
                            <span class="label">Features Activated</span>
                        </div>
                        <div class="vnspo-success-stat">
                            <span class="number" id="expected-lcp">&mdash;</span>
                            <span class="label"><?php echo esc_html__('Run real Speed Proof on Dashboard', 'vn-speed-optimizer'); ?></span>
                        </div>
                    </div>

                    <div class="vnspo-success-actions">
                        <a href="<?php echo esc_url(admin_url('admin.php?page=vn-speed-optimizer')); ?>" class="vnspo-btn vnspo-btn-primary vnspo-btn-large">
                            📊 View Dashboard
                        </a>
                        <a href="<?php /* phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped */ echo get_site_url(); ?>" class="vnspo-btn vnspo-btn-secondary" target="_blank">
                            🚀 Test Your Site
                        </a>
                    </div>

                    <div class="vnspo-success-tips">
                        <h4>💡 Quick Tips</h4>
                        <ul>
                            <li>Clear cache after making changes: <code>Settings → VN Speed → Clear Cache</code></li>
                            <li>Check Core Web Vitals: PageSpeed Insights or GTmetrix</li>
                            <li>Monitor in real-time: Dashboard → Performance Monitor</li>
                        </ul>
                    </div>
                </div>
            </div>

        </div>

        <style>
        /* Wizard Styles */
        .vnspo-wizard-container {
            max-width: 900px;
            margin: 30px auto;
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
        }

        .vnspo-wizard-progress {
            margin-bottom: 40px;
        }

        .vnspo-progress-bar {
            height: 6px;
            background: #e0e0e0;
            border-radius: 3px;
            overflow: hidden;
            margin-bottom: 20px;
        }

        .vnspo-progress-fill {
            height: 100%;
            background: linear-gradient(90deg, #2563eb, #dc2626);
            transition: width 0.3s ease;
        }

        .vnspo-progress-steps {
            display: flex;
            justify-content: space-between;
        }

        .vnspo-step {
            color: #64748b;
            font-size: 14px;
            transition: color 0.3s;
        }

        .vnspo-step.active {
            color: #2563eb;
            font-weight: 600;
        }

        .vnspo-wizard-step {
            background: #fff;
            border: 1px solid #e2e8f0;
            border-radius: 12px;
            padding: 40px;
            box-shadow: 0 4px 20px rgba(15,23,42,0.06);
        }

        .vnspo-welcome h1,
        .vnspo-mode-selection h1,
        .vnspo-cloud-setup h1,
        .vnspo-success h1 {
            font-size: 30px;
            margin-bottom: 10px;
            color: #0f172a;
        }

        .vnspo-subtitle {
            font-size: 16px;
            color: #475569;
            margin-bottom: 30px;
        }

        .vnspo-welcome-stats {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 20px;
            margin-bottom: 40px;
        }

        .vnspo-stat {
            background: #0f172a;
            color: #fff;
            padding: 25px;
            border-radius: 12px;
            text-align: center;
        }

        .vnspo-stat-number {
            display: block;
            font-size: 36px;
            font-weight: 700;
            color: #60a5fa;
        }

        .vnspo-stat-label {
            display: block;
            font-size: 13px;
            color: #aaa;
            margin-top: 5px;
        }

        .vnspo-welcome-features {
            margin-bottom: 40px;
        }

        .vnspo-feature {
            display: flex;
            align-items: center;
            gap: 15px;
            padding: 15px;
            background: #f8f9fa;
            border-radius: 8px;
            margin-bottom: 10px;
        }

        .vnspo-feature-icon {
            font-size: 28px;
        }

        .vnspo-feature strong {
            display: block;
            color: #0f172a;
        }

        .vnspo-feature span {
            font-size: 13px;
            color: #475569;
        }

        .vnspo-wizard-actions {
            display: flex;
            gap: 15px;
            align-items: center;
            justify-content: center;
            margin-top: 30px;
        }

        .vnspo-btn {
            padding: 12px 24px;
            border: none;
            border-radius: 8px;
            font-size: 15px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.2s;
        }

        .vnspo-btn-primary {
            background: #2563eb;
            color: #fff;
        }

        .vnspo-btn-primary:hover {
            background: #1d4ed8;
            transform: translateY(-1px);
            box-shadow: 0 4px 12px rgba(37,99,235,0.28);
        }

        .vnspo-btn-large {
            padding: 16px 40px;
            font-size: 18px;
        }

        .vnspo-btn-secondary {
            background: #e0e0e0;
            color: #333;
        }

        .vnspo-btn-link {
            background: none;
            color: #666;
            text-decoration: underline;
        }

        .vnspo-btn:disabled {
            opacity: 0.5;
            cursor: not-allowed;
        }

        /* Presets */
        .vnspo-presets {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 20px;
            margin-bottom: 30px;
        }

        .vnspo-preset {
            border: 2px solid #e0e0e0;
            border-radius: 12px;
            padding: 25px;
            transition: all 0.2s;
            cursor: pointer;
        }

        .vnspo-preset:hover {
            border-color: #2563eb;
        }

        .vnspo-preset.selected {
            border-color: #2563eb;
            background: #eff6ff;
        }

        .vnspo-preset-header h3 {
            margin: 0 0 10px 0;
            font-size: 20px;
        }

        .vnspo-preset-header p {
            color: #666;
            font-size: 14px;
            margin-bottom: 20px;
        }

        .vnspo-preset-stats {
            display: flex;
            gap: 15px;
            margin-bottom: 20px;
        }

        .vnspo-preset-stat {
            flex: 1;
            text-align: center;
            padding: 10px;
            background: #f8f9fa;
            border-radius: 6px;
        }

        .vnspo-preset-stat .label {
            display: block;
            font-size: 11px;
            color: #888;
            text-transform: uppercase;
        }

        .vnspo-preset-stat .value {
            display: block;
            font-size: 20px;
            font-weight: 700;
            color: #2563eb;
        }

        .vnspo-preset-features {
            list-style: none;
            padding: 0;
            margin: 0 0 20px 0;
        }

        .vnspo-preset-features li {
            padding: 5px 0;
            font-size: 13px;
            color: #555;
        }

        .vnspo-btn-preset {
            width: 100%;
            background: #2563eb;
            color: #fff;
        }

        .vnspo-btn-preset:hover {
            background: #1d4ed8;
        }

        /* Cloud Setup */
        .vnspo-cloud-card {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 25px;
            background: #f8f9fa;
            border-radius: 12px;
            margin-bottom: 20px;
        }

        .vnspo-cloud-info h3 {
            margin: 0 0 10px 0;
        }

        .vnspo-cloud-info ul {
            list-style: none;
            padding: 0;
            margin: 10px 0 0 0;
        }

        .vnspo-cloud-info li {
            padding: 5px 0;
            color: #555;
        }

        .vnspo-cloud-actions {
            display: flex;
            flex-direction: column;
            gap: 10px;
        }

        .vnspo-btn-cloud {
            background: #2563eb;
            color: #fff;
        }

        .vnspo-btn-cloud:hover {
            background: #1d4ed8;
        }

        .vnspo-btn-red {
            background: #dc2626;
            color: #fff;
        }

        .vnspo-btn-red:hover {
            background: #b91c1c;
        }

        /* Success */
        .vnspo-success {
            text-align: center;
        }

        .vnspo-success-icon {
            font-size: 80px;
            margin-bottom: 20px;
        }

        .vnspo-success-stats {
            display: flex;
            justify-content: center;
            gap: 40px;
            margin: 30px 0;
        }

        .vnspo-success-stat {
            text-align: center;
        }

        .vnspo-success-stat .number {
            display: block;
            font-size: 48px;
            font-weight: 700;
            color: #2563eb;
        }

        .vnspo-success-stat .label {
            display: block;
            color: #666;
            font-size: 14px;
        }

        .vnspo-success-actions {
            display: flex;
            justify-content: center;
            gap: 15px;
            margin-bottom: 30px;
        }

        .vnspo-success-tips {
            background: #f8f9fa;
            padding: 20px;
            border-radius: 8px;
            text-align: left;
        }

        .vnspo-success-tips h4 {
            margin: 0 0 10px 0;
        }

        .vnspo-success-tips ul {
            margin: 0;
            padding-left: 20px;
        }

        .vnspo-success-tips li {
            margin: 5px 0;
            color: #555;
        }

        .vnspo-success-tips code {
            background: #e0e0e0;
            padding: 2px 6px;
            border-radius: 4px;
        }
        </style>

        <script>
        /**
         * VN Speed Optimizer - Setup Wizard JS
         */
        (function($) {
            'use strict';

            window.vnspoWizard = {
                currentStep: 1,
                selectedPreset: null,
                activatedFeatures: [],

                init: function() {
                    $('.vnspo-preset').on('click', function() {
                        $('.vnspo-preset').removeClass('selected');
                        $(this).addClass('selected');
                        var preset = $(this).data('preset');
                        vnspoWizard.selectPreset(preset);
                    });

                    // Trigger click on balanced by default
                    setTimeout(function() {
                        $('.vnspo-preset[data-preset="balanced"]').click();
                    }, 500);
                },

                nextStep: function() {
                    if (this.currentStep < 4) {
                        this.goToStep(this.currentStep + 1);
                    }
                },

                prevStep: function() {
                    if (this.currentStep > 1) {
                        this.goToStep(this.currentStep - 1);
                    }
                },

                goToStep: function(step) {
                    // Hide all steps
                    $('.vnspo-wizard-step').hide();

                    // Show target step
                    $('#step-' + (step === 1 ? 'welcome' : step === 2 ? 'mode' : step === 3 ? 'cloud' : 'success')).show();

                    // Update progress
                    var progress = (step / 4) * 100;
                    $('.vnspo-progress-fill').css('width', progress + '%');

                    // Update step indicators
                    $('.vnspo-step').removeClass('active');
                    for (var i = 1; i <= step; i++) {
                        $('.vnspo-step[data-step="' + i + '"]').addClass('active');
                    }

                    this.currentStep = step;
                },

                selectPreset: function(preset) {
                    this.selectedPreset = preset;
                    $('#activate-btn').prop('disabled', false);
                },

                activatePreset: function() {
                    if (!this.selectedPreset) return;

                    var $btn = $('#activate-btn');
                    $btn.text('⚡ Activating...').prop('disabled', true);

                    $.ajax({
                        url: vnspoWizardData.ajaxUrl,
                        type: 'POST',
                        data: {
                            action: 'vnspo_wizard_activate',
                            nonce: vnspoWizardData.nonce,
                            preset: this.selectedPreset
                        },
                        success: function(response) {
                            if (response.success) {
                                vnspoWizard.activatedFeatures = response.data.features;
                                vnspoWizard.nextStep();
                            } else {
                                alert('Error: ' + response.data.message);
                                $btn.text('⚡ Activate Selected').prop('disabled', false);
                            }
                        },
                        error: function() {
                            alert('Network error. Please try again.');
                            $btn.text('⚡ Activate Selected').prop('disabled', false);
                        }
                    });
                },

                skipWizard: function() {
                    $.ajax({
                        url: vnspoWizardData.ajaxUrl,
                        type: 'POST',
                        data: {
                            action: 'vnspo_wizard_skip',
                            nonce: vnspoWizardData.nonce
                        },
                        success: function() {
                            window.location.href = '<?php /* phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped */ echo admin_url('admin.php?page=vn-speed-optimizer'); ?>';
                        }
                    });
                },

                connectCloudflare: function() {
                    window.location.href = '<?php /* phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped */ echo admin_url('admin.php?page=vn-speed-optimizer&tab=cloudflare'); ?>';
                },

                skipCloud: function() {
                    this.finishWizard();
                },

                enableCDN: function() {
                    this.connectCloudflare();
                },

                finishWizard: function() {
                    $.ajax({
                        url: vnspoWizardData.ajaxUrl,
                        type: 'POST',
                        data: {
                            action: 'vnspo_wizard_complete',
                            nonce: vnspoWizardData.nonce
                        },
                        success: function(response) {
                            // Update success stats
                            $('#activated-count').text(vnspoWizard.activatedFeatures.length);

                            var preset = vnspoWizardData.presets[vnspoWizard.selectedPreset] || vnspoWizardData.presets.balanced;
                            $('#expected-lcp').text(preset.expected_lcp);

                            vnspoWizard.nextStep();
                        }
                    });
                }
            };

            $(document).ready(function() {
                vnspoWizard.init();
            });

        })(jQuery);
        </script>
        <?php
    }

    public function ajax_activate() {
        check_ajax_referer('vnspo_wizard_nonce', 'nonce');

        if (! current_user_can('manage_options')) {
            wp_send_json_error(['message' => 'Unauthorized']);
        }

        $preset_key = isset($_POST['preset']) && is_string($_POST['preset'])
            ? sanitize_key(wp_unslash($_POST['preset']))
            : '';
        if (! isset(self::PRESETS[$preset_key])) {
            wp_send_json_error(['message' => 'Invalid preset'], 400);
            return;
        }

        $preset = self::PRESETS[$preset_key];
        $options = get_option('vnspo_options', []);

        // Apply preset features
        foreach ($preset['features'] as $key => $value) {
            $options[$key] = $value;
        }

        // Mark wizard completed
        $options['wizard_completed'] = 1;
        $options['wizard_completed_at'] = time();

        update_option('vnspo_options', $options);

        // Flush cache
        if (function_exists('flush_rewrite_rules')) {
            flush_rewrite_rules();
        }

        wp_send_json_success([
            'message' => 'Configuration saved!',
            'features' => array_keys($preset['features']),
            'preset' => $preset_key,
        ]);
    }

    /**
     * AJAX: Skip wizard
     */
    public function ajax_skip() {
        check_ajax_referer('vnspo_wizard_nonce', 'nonce');

        if (! current_user_can('manage_options')) {
            wp_send_json_error(['message' => 'Unauthorized'], 403);
        }

        $options = get_option('vnspo_options', []);
        $options['wizard_completed'] = 1;
        update_option('vnspo_options', $options);

        wp_send_json_success();
    }

    /**
     * AJAX: Complete wizard
     */
    public function ajax_complete() {
        check_ajax_referer('vnspo_wizard_nonce', 'nonce');

        if (! current_user_can('manage_options')) {
            wp_send_json_error(['message' => 'Unauthorized'], 403);
        }

        $options = get_option('vnspo_options', []);
        $options['wizard_completed'] = 1;
        $options['wizard_completed_at'] = time();
        update_option('vnspo_options', $options);

        wp_send_json_success();
    }

}
