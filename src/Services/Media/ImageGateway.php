<?php

namespace VNSPO\Services\Media;

defined('ABSPATH') || exit;

// EdgeIntegration loaded optionally

/**
 * Class ImageGateway
 *
 * Implements optional remote Image Gateway URL rewriting.
 * Rewrites local image URLs to serve via the VN-Nexus Edge Network.
 *
 * Architecture:
 * Local URL: https://mysite.com/wp-content/uploads/img.jpg
 * Gateway URL: https://edge.vn-nexus.com/opt/https://mysite.com/wp-content/uploads/img.jpg
 *
 * @since 1.2.0
 */
class ImageGateway
{

    private $edge_integration;
    private $gateway_base;

    public function __construct()
    {
        $options = \get_option('vnspo_options', array());

        // Only enabled if Community CDN is active
        if (!\VNSPO\Services\Core\CommunitySettings::isEnabled($options)) {
            return;
        }

        $edge_class = '\\VNSPO\\Services\\Edge\\EdgeIntegration';
        if ( \class_exists( $edge_class ) ) {
            $this->edge_integration = new $edge_class();
            $this->gateway_base = \rtrim( $this->edge_integration->get_endpoint(), '/' ) . '/vn-opt/';
        } else {
            $endpoint = (string) \get_option( 'vnspo_edge_image_gateway_url', '' );
            if ( '' === $endpoint ) { return; }
            $this->gateway_base = \rtrim( $endpoint, '/' ) . '/vn-opt/';
        }

        // Hook into template redirect to buffer output
        // [RESOLVED] Re-enabled with strict logo exclusions
        \add_action('template_redirect', array($this, 'start_buffering'), 1);

        // Frontend fallback script: nếu edge 4xx/5xx → auto swap về URL gốc.
        \add_action('wp_footer', array($this, 'print_fallback_script'), 99);
    }

    /**
     * Kiểm tra edge có online không.
     *
     * WP.org graceful degradation: không rewrite URL ảnh nếu edge chưa chắc
     * chắn khoẻ. Điều này ngăn chặn hiện tượng "gãy ảnh toàn site" khi worker
     * bị rollback, CF outage, hoặc license chưa đăng ký.
     *
     * @return bool
     */
    private function is_edge_healthy()
    {
        // Circuit breaker — đếm số lần fail liên tiếp.
        $fail_count = (int) \get_option('vnspo_edge_fail_count', 0);
        if ($fail_count >= 3) {
            return false;
        }

        // Flag chính, được vnspo_check_edge_status() cron daily cập nhật.
        return (bool) \get_option('vnspo_edge_mode_active', false);
    }

    /**
     * Build gateway image URL when a verified gateway endpoint is healthy; otherwise return origin URL.
     */
    public function generate_url(string $url, array $params = array()): string
    {
        if (empty($url) || empty($this->gateway_base) || ! $this->is_edge_healthy()) {
            return $url;
        }
        $site_url = \get_site_url();
        if (! $this->should_rewrite($url, $site_url)) {
            return $url;
        }
        return $this->gateway_base . $url;
    }

    public function start_buffering()
    {
        if (\is_admin() || \is_feed()) {
            return;
        }
        // Guard: chỉ buffer và rewrite khi edge thực sự sống.
        if (! $this->is_edge_healthy()) {
            return;
        }
        \ob_start(array($this, 'rewrite_images'));
    }

    /**
     * In script fallback tối thiểu — nếu một <img> đã rewrite bị lỗi network,
     * swap thẳng về `data-vnspo-fallback` (URL gốc).
     *
     * Dùng addEventListener capture = true để bắt cả ảnh không có onerror.
     * Không dùng inline onerror để tránh CSP unsafe-inline.
     */
    public function print_fallback_script()
    {
        if (! $this->is_edge_healthy()) {
            return;
        }
        ?>
        <script id="vnspo-img-fallback">
        (function(){
            document.addEventListener('error', function(e){
                var t = e.target;
                if (!t || t.tagName !== 'IMG') return;
                var orig = t.getAttribute('data-vnspo-fallback');
                if (orig && t.src !== orig) {
                    t.src = orig;
                    t.removeAttribute('data-vnspo-opt');
                }
            }, true);
        })();
        </script>
        <?php
    }

    /**
     * Rewrite image URLs in HTML
     * Uses WP_HTML_Tag_Processor for safety (Phase 18 Compliance)
     */
    public function rewrite_images($html)
    {
        if (! class_exists('WP_HTML_Tag_Processor')) {
            return $html;
        }

        $site_url = \get_site_url();
        $tags = new \WP_HTML_Tag_Processor($html);

        // Counter for LCP detection
        $image_count = 0;

        // Process <img> tags
        while ($tags->next_tag(['tag_name' => 'img'])) {
            $image_count++;

            // LCP Heuristic: Prioritize first 3 images (Logo, Hero, etc.)
            // By forcing them Eager + High Priority, we fix the 9.9s LCP issue.
            if ($image_count <= 3) {
                $tags->set_attribute('loading', 'eager');
                $tags->set_attribute('fetchpriority', 'high');
                $tags->remove_attribute('decoding'); // Default sync decoding is faster for LCP
            }

            $src = $tags->get_attribute('src');

            // Skip if already optimized or manually excluded
            if ($tags->get_attribute('data-vnspo-opt') || $tags->get_attribute('data-no-optimize')) {
                continue;
            }

            // Exclude Logos by Class or ID (Broad Match)
            $class = $tags->get_attribute('class');
            $id = $tags->get_attribute('id');

            // Check for 'logo' in class or ID (case-insensitive)
            if (($class && stripos($class, 'logo') !== false) || ($id && stripos($id, 'logo') !== false)) {
                continue;
            }

            // Exclude Placeholders (WooCommerce, etc.)
            if ($class && stripos($class, 'placeholder') !== false) {
                continue;
            }

            if ($this->should_rewrite($src, $site_url)) {
                $new_src = $this->gateway_base . $src; // Append source image URL to configured gateway prefix.
                $tags->set_attribute('src', $new_src);
                $tags->set_attribute('data-vnspo-opt', '1'); // Mark as optimized
                // Lưu URL gốc để fallback khi edge fail — tránh gãy ảnh toàn site.
                $tags->set_attribute('data-vnspo-fallback', $src);
            }
        }

        return $tags->get_updated_html();
    }

    /**
     * Check if an image should be rewritten
     * 1. Must be local (hosted on this site)
     * 2. Must be an image file extension
     * 3. Must not already be optimized
     */
    private function should_rewrite($url, $site_url)
    {
        if (empty($url)) return false;

        // 0. Exclude Data URIs (Base64)
        if (strpos($url, 'data:') === 0) {
            return false;
        }

        // 1. Verify it belongs to this domain
        if (strpos($url, $site_url) !== 0) {
            return false;
        }

        // 2. Exclude already rewritten URLs
        if (strpos($url, '/vn-opt/') !== false) {
            return false;
        }

        // 3. Exclude SVG (Logo protection)
        if (substr($url, -4) === '.svg') {
            return false;
        }

        // 4. Exclude Admin/Core Icons
        if (strpos($url, 'wp-includes') !== false || strpos($url, 'wp-admin') !== false) {
            return false;
        }

        return true;
    }
}
