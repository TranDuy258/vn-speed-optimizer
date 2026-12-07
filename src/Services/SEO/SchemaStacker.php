<?php
namespace VNSPO\Services\SEO;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class SchemaStacker {

    public function init() {
        // AJAX to save Schema
        add_action('wp_ajax_vnspo_apply_schema', [$this, 'handle_apply_schema']);
        
        // Output Schema in frontend <head>
        add_action('wp_head', [$this, 'output_schema'], 2);
    }

    public function handle_apply_schema() {
        check_ajax_referer('vnspo_aeo_nonce', 'security');

        $post_id = isset($_POST['post_id']) ? intval($_POST['post_id']) : 0;

        // SECURITY (P0 #7): Capability must be tied to the specific post, not a generic edit_posts.
        if (!$post_id || !current_user_can('edit_post', $post_id)) {
            wp_send_json_error(['message' => 'Unauthorized']);
        }

        // Raw schema from admin; JSON-decoded + re-encoded with XSS-safe flags below.
        $schema_json = isset($_POST['schema']) ? wp_unslash($_POST['schema']) : '';

        if (!$post_id || empty($schema_json)) {
            wp_send_json_error(['message' => 'Lỗi: Thiếu ID bài viết hoặc dữ liệu Schema.']);
        }

        // Validate JSON
        $decoded = json_decode($schema_json, true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            wp_send_json_error(['message' => 'Lỗi: Dữ liệu Schema không đúng định dạng JSON.']);
        }

        // Auto-update dateModified and add Speakable if enabled
        $options = get_option('vnspo_options', []);
        $enable_speakable = !empty($options['aeo_speakable']);

        if (isset($decoded['@graph']) && is_array($decoded['@graph'])) {
            foreach ($decoded['@graph'] as &$node) {
                // Freshness Update
                if (isset($node['@type']) && in_array($node['@type'], ['Article', 'WebPage', 'FAQPage', 'HowTo'])) {
                    $node['dateModified'] = current_time('c');
                }

                // Speakable Injection (AEO Feature)
                if ($enable_speakable && isset($node['@type']) && in_array($node['@type'], ['Article', 'WebPage'])) {
                    $node['speakable'] = [
                        '@type' => 'SpeakableSpecification',
                        'cssSelector' => ['#vnspo-aeo-summary']
                    ];
                }
            }
        }

        // Encode with XSS-safe flags so values cannot break out of <script> context.
        // SECURITY (P0 #7): JSON_HEX_TAG|AMP|APOS|QUOT neutralises </script>, ', ", &.
        $storing_json = wp_json_encode(
            $decoded,
            JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
        );

        update_post_meta($post_id, '_vnspo_stacked_schema', $storing_json);

        wp_send_json_success(['message' => 'Schema Stacking đã được gắn thành công!']);
    }

    public function output_schema() {
        if (!is_singular()) {
            return;
        }

        $post_id = get_the_ID();
        $schema = get_post_meta($post_id, '_vnspo_stacked_schema', true);

        if (!empty($schema)) {
            // SECURITY (P0 #7): Re-encode with XSS-safe flags at render time even if DB value is old.
            $decoded = json_decode($schema);
            if (null === $decoded) {
                return;
            }
            $minified_schema = wp_json_encode(
                $decoded,
                JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
            );

            echo "\n<!-- VN Speed Optimizer AEO Schema Stacking -->\n";
            // The escape flags above guarantee no </script> breakout is possible.
            echo '<script type="application/ld+json">' . $minified_schema . '</script>' . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
        }
    }
}
