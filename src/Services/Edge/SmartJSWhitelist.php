<?php

namespace VNSPO\Services\Edge;

defined('ABSPATH') || exit;

/**
 * Smart JS Whitelist
 *
 * Auto-detect essential JavaScript files that should not be delayed
 *
 * @package VNSPO\\Services\\Edge
 * @since 1.2.0
 */
class SmartJSWhitelist
{

    /**
     * Essential script patterns (always excluded from delay)
     *
     * @var array
     */
    private $essential_patterns = array(
        // jQuery (WordPress core)
        '/jquery(-[\d.]+)?(\.min)?\.js',
        '/jquery-migrate(\.min)?\.js',

        // Analytics & Tracking
        '/gtag\.js',
        '/analytics\.js',
        '/ga\.js',
        '/gtm\.js',

        // Security & Verification
        '/recaptcha',
        '/hcaptcha',
        '/turnstile',

        // Payment Gateways
        '/stripe\.js',
        '/paypal',
        '/square\.com',

        // Chat & Support
        '/tawk\.to',
        '/intercom',
        '/drift\.com',
        '/crisp\.chat',

        // CDN Providers
        '/cdn\.jsdelivr\.net',
        '/cdnjs\.cloudflare\.com',
        '/unpkg\.com',

        // WordPress Essentials
        '/wp-includes/js/',
        '/wp-admin/js/',
    );

    /**
     * Get smart whitelist (essential + user-defined)
     *
     * @return array Merged whitelist patterns
     */
    public function get_whitelist()
    {
        $options        = get_option('vnspo_options', array());
        $user_whitelist = $options['js_delay_exclusions'] ?? '';

        // Parse user whitelist
        $user_patterns = array_filter(array_map('trim', explode("\n", $user_whitelist)));

        // Merge with essential patterns
        $merged = array_merge($this->essential_patterns, $user_patterns);

        // Remove duplicates
        return array_unique($merged);
    }

    /**
     * Check if a script URL should be excluded from delay
     *
     * @param string $url Script URL
     * @return bool True if should be excluded
     */
    public function should_exclude($url)
    {
        $whitelist = $this->get_whitelist();

        foreach ($whitelist as $pattern) {
            // Simple string match first (faster)
            if (strpos($url, $pattern) !== false) {
                return true;
            }

            // Regex match for patterns
            if (preg_match('#' . $pattern . '#i', $url)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Get formatted whitelist for admin display
     *
     * @return string Formatted list
     */
    public function get_formatted_list()
    {
        $output = '<div class="vnspo-smart-whitelist">';
        $output .= '<h4>🧠 Smart Exclusions (Auto-detected)</h4>';
        $output .= '<ul class="vnspo-list-compact">';

        foreach ($this->essential_patterns as $pattern) {
            $output .= '<li><code>' . esc_html($pattern) . '</code></li>';
        }

        $output .= '</ul>';
        $output .= '<p class="description">These scripts are automatically excluded from JS delay.</p>';
        $output .= '</div>';

        return $output;
    }

    /**
     * Auto-detect scripts on current page (for admin analysis)
     *
     * @return array Detected scripts categorized
     */
    public function analyze_page_scripts()
    {
        $html = $this->fetch_homepage();

        if (empty($html)) {
            return array();
        }

        // Extract all script tags
        preg_match_all('/<script[^>]+src=["\'](https?:\/\/[^"\']+)["\']/', $html, $matches);

        $scripts = array(
            'essential' => array(),
            'delayable' => array(),
        );

        foreach ($matches[1] as $url) {
            if ($this->should_exclude($url)) {
                $scripts['essential'][] = $url;
            } else {
                $scripts['delayable'][] = $url;
            }
        }

        return $scripts;
    }

    /**
     * Fetch homepage HTML for analysis
     *
     * @return string HTML content
     */
    private function fetch_homepage()
    {
        $response = wp_remote_get(home_url('/'), array('timeout' => 30));

        if (is_wp_error($response)) {
            return '';
        }

        return wp_remote_retrieve_body($response);
    }
}
