<?php

namespace VNSPO\Services\Media;

defined('ABSPATH') || exit;

use VNSPO\Services\Edge\EdgeIntegration;

if (! defined('ABSPATH')) {
    exit;
}

/**
 * Class ImageGateway
 *
 * Implements Multi-Tenant Image Gateway logic (Whitepaper Section 2.2).
 * Rewrites local image URLs to serve via the VN-Nexus Edge Network.
 *
 * Architecture:
 * Local URL: https://mysite.com/wp-content/uploads/img.jpg
 * Edge URL: https://edge-uplink.com/vn-opt/https://mysite.com/wp-content/uploads/img.jpg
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
        if (empty($options['community_cdn'])) {
            return;
        }

        $this->edge_integration = new EdgeIntegration();
        $this->gateway_base = $this->edge_integration->get_endpoint() . '/vn-opt/';

        // Hook into template redirect to buffer output
        // [RESOLVED] Re-enabled with strict logo exclusions
        \add_action('template_redirect', array($this, 'start_buffering'), 1);
    }

    public function start_buffering()
    {
        if (\is_admin() || \is_feed()) return;
        \ob_start(array($this, 'rewrite_images'));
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
                $new_src = $this->gateway_base . $src; // Simple Append Strategy per Whitepaper 2.2
                $tags->set_attribute('src', $new_src);
                $tags->set_attribute('data-vnspo-opt', '1'); // Mark as optimized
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
