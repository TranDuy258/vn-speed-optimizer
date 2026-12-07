<?php

namespace VNSPO\Services\Edge;

defined('ABSPATH') || exit;

/**
 * Critical CSS Generator
 *
 * Generates critical CSS for above-the-fold content
 * Using VN-Speed Worker API for Puppeteer-based extraction
 *
 * @package VNSPO\\Services\\Edge
 * @since 1.2.0
 */
class CriticalCSSGenerator
{

    /**
     * VN-Speed Worker API endpoint
     *
     * @var string
     */
    private $api_endpoint = 'https://edge.vn-nexus.com/api/critical-css';

    /**
     * Generate critical CSS for a URL
     *
     * @param string $url URL to generate critical CSS for
     * @param array  $dimensions Viewport dimensions (width, height)
     * @return array|WP_Error Generated CSS or error
     */
    public function generate($url, $dimensions = array('width' => 1920, 'height' => 1080))
    {
        // [Compliance] Verify Agreement
        $options = get_option('vnspo_options', array());
        if (empty($options['critical_css_agreement'])) {
            return new \WP_Error('compliance_error', 'User has not agreed to share data with Critical CSS service.');
        }

        $response = wp_remote_post(
            $this->api_endpoint,
            array(
                'timeout' => 60,
                'body'    => array(
                    'url'    => $url,
                    'width'  => $dimensions['width'],
                    'height' => $dimensions['height'],
                ),
            )
        );

        if (is_wp_error($response)) {
            return $response;
        }

        $body = wp_remote_retrieve_body($response);
        $data = json_decode($body, true);

        if (empty($data['css'])) {
            return new \WP_Error('no_css', 'No critical CSS generated');
        }

        return array(
            'css'  => $data['css'],
            'size' => strlen($data['css']),
        );
    }

    /**
     * Generate and save critical CSS for homepage
     *
     * @return bool Success status
     */
    public function generate_for_homepage()
    {
        $home_url = home_url('/');
        $result   = $this->generate($home_url);

        if (is_wp_error($result)) {
            return false;
        }

        // Save to option
        $options = get_option('vnspo_options', array());
        $options['critical_css_homepage'] = $result['css'];
        update_option('vnspo_options', $options);

        // Also save metadata
        set_transient(
            'vnspo_critical_css_meta',
            array(
                'generated_at' => time(),
                'size'         => $result['size'],
                'url'          => $home_url,
            ),
            MONTH_IN_SECONDS
        );

        return true;
    }

    /**
     * Generate critical CSS for specific post/page
     *
     * @param int $post_id Post ID
     * @return bool Success status
     */
    public function generate_for_post($post_id)
    {
        $url    = get_permalink($post_id);
        $result = $this->generate($url);

        if (is_wp_error($result)) {
            return false;
        }

        // Save to post meta
        update_post_meta($post_id, '_vnspo_critical_css', $result['css']);
        update_post_meta($post_id, '_vnspo_critical_css_size', $result['size']);
        update_post_meta($post_id, '_vnspo_critical_css_generated', time());

        return true;
    }

    /**
     * Get critical CSS for current page
     *
     * @return string Critical CSS or empty string
     */
    public function get_current_critical_css()
    {
        // Homepage
        if (is_front_page() || is_home()) {
            $options = get_option('vnspo_options', array());
            return $options['critical_css_homepage'] ?? '';
        }

        // Single post/page
        if (is_singular()) {
            $css = get_post_meta(get_the_ID(), '_vnspo_critical_css', true);
            return $css ?: '';
        }

        return '';
    }

    /**
     * Inline critical CSS in head
     */
    public function inline_critical_css()
    {
        $css = $this->get_current_critical_css();

        if (empty($css)) {
            return;
        }

        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
        echo '<style id="vnspo-critical-css">' . \wp_strip_all_tags($css) . '</style>' . "\n";
    }

    /**
     * Get critical CSS metadata
     *
     * @return array|null Metadata or null
     */
    public function get_meta()
    {
        return get_transient('vnspo_critical_css_meta');
    }

    /**
     * Get formatted meta info for admin display
     *
     * @return string HTML formatted info
     */
    public function get_meta_html()
    {
        $meta = $this->get_meta();

        if (empty($meta)) {
            return '<p class="vnspo-description-sm">⏳ No critical CSS generated yet.</p>';
        }

        $size = round($meta['size'] / 1024, 2);
        $time = human_time_diff($meta['generated_at'], time());

        $output = '<div class="vnspo-critical-css-meta">';
        $output .= '<p><strong>Status:</strong> ✅ Generated</p>';
        $output .= '<p><strong>Size:</strong> ' . $size . ' KB</p>';
        $output .= '<p><strong>Generated:</strong> ' . $time . ' ago</p>';
        $output .= '<button type="button" class="button button-small" onclick="vnspoRegenerateCriticalCSS()">🔄 Regenerate</button>';
        $output .= '</div>';

        return $output;
    }
}
