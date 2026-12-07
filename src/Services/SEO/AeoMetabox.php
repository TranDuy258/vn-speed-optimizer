<?php
namespace VNSPO\Services\SEO;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class AeoMetabox {
    private $api_endpoint;

    public function __construct() {
        $base = defined('VNSPO_EDGE_API_URL') ? rtrim(VNSPO_EDGE_API_URL, '/') : '';
        $this->api_endpoint = $base ? ($base . '/api/v1/ai/aeo-preflight') : '';
    }

    public function init() {
        add_action( 'add_meta_boxes', array( $this, 'add_aeo_metabox' ) );
        add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
        add_action( 'wp_ajax_vnspo_aeo_check', array( $this, 'handle_aeo_ajax' ) );
        add_action( 'wp_ajax_vnspo_apply_aeo_summary', array( $this, 'handle_apply_aeo_summary' ) );
        
        // 6.3 AEO Auto-Trigger Listener (v6.3)
        add_action( 'vnspo_trigger_aeo_sync', array( $this, 'handle_aeo_sync' ), 10, 2 );
    }

    public function add_aeo_metabox() {
        // Register metabox in 'side' context for posts and pages
        add_meta_box(
            'vnspo_aeo_dashboard',
            esc_html__( 'VN Speed Optimizer AEO Check', 'vn-speed-optimizer' ),
            array( $this, 'render_metabox_html' ),
            array( 'post', 'page' ),
            'side',
            'high'
        );
    }

    public function enqueue_assets($hook) {
        if ($hook !== 'post.php' && $hook !== 'post-new.php') {
            return;
        }

        $plugin_url = defined('VNSPO_PLUGIN_URL') ? VNSPO_PLUGIN_URL : (defined('VNSPEED_PLUGIN_URL') ? VNSPEED_PLUGIN_URL : '');
        $version    = defined('VNSPO_VERSION') ? VNSPO_VERSION : (defined('VNSPEED_VERSION') ? VNSPEED_VERSION : '1.2.2');

        wp_enqueue_style(
            'vnspo-aeo-css',
            $plugin_url . 'assets/aeo-dashboard.css',
            array(),
            $version
        );

        wp_enqueue_script(
            'vnspo-aeo-js',
            $plugin_url . 'assets/aeo-dashboard.js',
            array( 'jquery' ),
            $version,
            true
        );

        // Pass Nonce, Post ID, and AJAX URL to JS
        $post_id = isset($_GET['post']) ? intval($_GET['post']) : 0;
        wp_localize_script( 'vnspo-aeo-js', 'vnspoAeo', array(
            'ajax_url' => admin_url( 'admin-ajax.php' ),
            'nonce'    => wp_create_nonce( 'vnspo_aeo_nonce' ),
            'post_id'  => $post_id
        ) );
    }

    public function render_metabox_html($post) {
        ?>
        <div id="vnspo-aeo-container">
            <div class="aeo-gauge-wrap">
                <!-- SVG Gauge Rendered by JS -->
                <svg id="aeo-gauge" viewBox="0 0 100 50">
                    <path class="gauge-bg" d="M 10 50 A 40 40 0 0 1 90 50" fill="none" stroke="#e2e8f0" stroke-width="10"/>
                    <path class="gauge-value" d="M 10 50 A 40 40 0 0 1 90 50" fill="none" stroke="#22c55e" stroke-width="10" stroke-dasharray="125" stroke-dashoffset="125"/>
                </svg>
                <div class="aeo-score-text">--</div>
            </div>
            
            <button type="button" id="vnspo-analyze-aeo" class="components-button is-primary">
                <span class="dashicons dashicons-chart-pie"></span> Analyze AEO
            </button>

            <div id="aeo-results-box" style="display:none; margin-top: 15px;">
                <h4>⚡ Quick Answer</h4>
                <div id="aeo-quick-answer" class="aeo-qa-box" style="font-style:italic; border-left: 3px solid #f59e0b; padding-left: 10px;"></div>
                
                <h4>🎯 Missing Elements</h4>
                <ul id="aeo-missing" class="aeo-checklist"></ul>
                
                <h4>🧠 Entity Density</h4>
                <div id="aeo-entity" class="aeo-entity-box"></div>

                <div id="aeo-schema-section" style="display:none; margin-top:20px; padding-top:15px; border-top:1px solid #e2e8f0;">
                    <h4 style="color:#0ea5e9;">🤖 AI Generated Schemas</h4>
                    <p style="font-size:11px; color:#64748b; margin-top:-5px;">Manual Review Required</p>
                    <pre><code id="aeo-schema-code" style="display:block; background:#1e293b; color:#38bdf8; padding:10px; border-radius:4px; font-size:11px; overflow-x:auto; max-height:150px;"></code></pre>
                    <button type="button" id="vnspo-apply-schema" class="components-button" style="width:100%; margin-top:10px; background:#10b981; color:white; border-color:#10b981; font-weight:bold;">
                        ⚡ Apply All Schema
                    </button>
                    <div id="vnspo-schema-status" style="font-size:12px; margin-top:5px; text-align:center;"></div>
                </div>
            </div>
        </div>
        <?php
    }

    public function handle_aeo_ajax() {
        check_ajax_referer('vnspo_aeo_nonce', 'security');

        if ( ! current_user_can( 'edit_posts' ) ) {
            wp_send_json_error( array( 'message' => 'Unauthorized' ) );
        }

        $content = isset( $_POST['content'] ) ? wp_kses_post( wp_unslash( $_POST['content'] ) ) : '';
        
        $result = $this->perform_aeo_analysis( $content );

        if ( is_wp_error( $result ) ) {
            wp_send_json_error( array( 'message' => $result->get_error_message() ) );
        }

        wp_send_json_success($result);
    }

    /**
     * Listener for automatic AEO sync from AI Auto Post
     */
    public function handle_aeo_sync($post_id, $keyword) {
        $post = get_post($post_id);
        if (!$post) return;

        $result = $this->perform_aeo_analysis($post->post_content);
        
        if (!is_wp_error($result) && !empty($result['quick_answer'])) {
            // Automatically save the Quick Answer to post meta
            update_post_meta($post_id, '_vnspo_aeo_summary', $result['quick_answer']);
            
            // Log success for audit (optional)
            if ( defined( 'WP_DEBUG' ) && WP_DEBUG && defined( 'WP_DEBUG_LOG' ) && WP_DEBUG_LOG ) {
                // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
                error_log( "[VNSPO AEO] Auto-applied summary for post $post_id ($keyword)" );
            }
        }
    }

    /**
     * Core AEO Analysis Logic (Reusable)
     */
    public function perform_aeo_analysis($content) {
        $content = \wp_strip_all_tags($content); // Strip HTML to save tokens and focus on text

        if (empty($content) || strlen($content) < 50) {
            return new \WP_Error('short_content', 'Nội dung bài viết quá ngắn (Cần ít nhất 50 ký tự).');
        }

        // HMAC Calculation using PHP.
        // SECURITY (P0 #1): Secret MUST come from wp_options, never hardcoded in distributable source.
        // The option is populated by the server after license activation (one-time exchange).
        $secret_key = (string) \get_option('vnspo_hmac_secret', '');
        if ('' === $secret_key) {
            return new \WP_Error(
                'vnspo_no_hmac',
                \esc_html__('Chưa kích hoạt bản quyền: HMAC secret trống. Vui lòng activate license trước khi dùng AEO.', 'vn-speed-optimizer')
            );
        }
        $timestamp = (string) ( time() * 1000 );
        $url_path  = '/api/v1/ai/aeo-preflight';
        $signature = hash_hmac('sha256', $timestamp . '|' . $url_path, $secret_key);

        $args = array(
            'method'      => 'POST',
            'timeout'     => 30,
            'headers'     => array(
                'Content-Type'       => 'application/json',
                'X-Nexus-Timestamp'  => $timestamp,
                'X-Nexus-Signature'  => $signature
            ),
            'body'        => json_encode( array( 'content' => $content ) )
        );

        $response = wp_remote_post($this->api_endpoint, $args);

        if (is_wp_error($response)) {
            return $response;
        }

        $body = wp_remote_retrieve_body($response);
        $data = json_decode($body, true);

        if (!isset($data['aeo_score'])) {
             return new \WP_Error('ai_error', 'Lỗi xử lý từ AI: ' . $body);
        }

        return $data;
    }

    public function handle_apply_aeo_summary() {
        check_ajax_referer('vnspo_aeo_nonce', 'security');

        if ( ! current_user_can( 'edit_posts' ) ) {
            wp_send_json_error( array( 'message' => 'Unauthorized' ) );
        }

        $post_id = isset( $_POST['post_id'] ) ? intval( $_POST['post_id'] ) : 0;
        $summary = isset( $_POST['summary'] ) ? sanitize_textarea_field( wp_unslash( $_POST['summary'] ) ) : '';

        if ( ! $post_id || empty( $summary ) ) {
            wp_send_json_error( array( 'message' => 'Lỗi: Thiếu ID bài viết hoặc nội dung tóm tắt.' ) );
        }

        update_post_meta( $post_id, '_vnspo_aeo_summary', $summary );

        wp_send_json_success( array( 'message' => 'Quick Answer đã được lưu thành công!' ) );
    }
}
