<?php

namespace VNSPO\Services\Optimization\Assets;

defined('ABSPATH') || exit;

class AssetLocalizer
{

    private $map = array(
        'https://www.googletagmanager.com/gtag/js' => 'gtag.js',
        'https://www.google-analytics.com/analytics.js' => 'analytics.js',
        'https://connect.facebook.net/en_US/fbevents.js' => 'fbevents.js',
    );

    public function __construct()
    {
        $options = \get_option('vnspo_options', array());

        if (empty($options['enable_asset_localization'])) {
            return;
        }

        \add_action('template_redirect', array($this, 'start_buffering'), 2);
        \add_action('vnspo_daily_asset_update', array($this, 'update_assets'));

        if (! \wp_next_scheduled('vnspo_daily_asset_update')) {
            \wp_schedule_event(time(), 'daily', 'vnspo_daily_asset_update');
        }
    }

    public function start_buffering()
    {
        if (\is_admin() || \is_feed()) return;
        \ob_start(array($this, 'process_html'));
    }

    public function process_html($html)
    {
        if (! class_exists('WP_HTML_Tag_Processor')) {
            return $html;
        }

        $upload_dir = \wp_upload_dir();
        $base_url = $upload_dir['baseurl'] . '/vnspo-assets';
        $base_dir = $upload_dir['basedir'] . '/vnspo-assets';

        if (! file_exists($base_dir)) {
            return $html;
        }

        $tags = new \WP_HTML_Tag_Processor($html);

        // Iterate strictly over <script> tags
        while ($tags->next_tag(array('tag_name' => 'script'))) {
            $src = $tags->get_attribute('src');
            if (! $src) continue;

            foreach ($this->map as $external_url => $filename) {
                if (file_exists($base_dir . '/' . $filename) && strpos($src, $external_url) !== false) {
                    $tags->set_attribute('src', $base_url . '/' . $filename);
                    break;
                }
            }
        }

        return $tags->get_updated_html();
    }

    /**
     * Validate URL is safe (not internal IP, whitelisted domain)
     * Prevents SSRF attacks
     *
     * @param string $url URL to validate
     * @return bool True if safe, false otherwise
     */
    private function is_safe_url($url)
    {
        $parsed = \wp_parse_url($url);
        $scheme = isset($parsed['scheme']) ? strtolower((string) $parsed['scheme']) : '';
        if (! $parsed || ! in_array($scheme, array('http', 'https'), true) || empty($parsed['host'])) {
            return false;
        }

        $host = strtolower(rtrim((string) $parsed['host'], '.'));
        if ('' === $host) {
            return false;
        }

        // Strict exact or subdomain match against whitelisted domains before any DNS resolution.
        $allowed_domains = array(
            'googletagmanager.com',
            'google-analytics.com',
            'facebook.net',
        );

        $domain_allowed = false;
        foreach ($allowed_domains as $domain) {
            $suffix = '.' . $domain;
            if ($host === $domain || (strlen($host) > strlen($suffix) && substr($host, -strlen($suffix)) === $suffix)) {
                $domain_allowed = true;
                break;
            }
        }

        if (! $domain_allowed) {
            if (defined('WP_DEBUG') && WP_DEBUG && defined('WP_DEBUG_LOG') && WP_DEBUG_LOG) {
                // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
                error_log('VNSPO Security: Domain not whitelisted - ' . $host);
            }
            return false;
        }

        // Block internal/private IP ranges across all resolved IPv4 addresses (RFC1918, link-local, loopback).
        $ips = filter_var($host, FILTER_VALIDATE_IP) ? array($host) : @gethostbynamel($host);
        if (empty($ips) || ! is_array($ips)) {
            if (defined('WP_DEBUG') && WP_DEBUG && defined('WP_DEBUG_LOG') && WP_DEBUG_LOG) {
                // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
                error_log('VNSPO Security: Failed to resolve host - ' . $host);
            }
            return false;
        }

        foreach ($ips as $ip) {
            if (false === filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                if (defined('WP_DEBUG') && WP_DEBUG && defined('WP_DEBUG_LOG') && WP_DEBUG_LOG) {
                    // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
                    error_log('VNSPO Security: Blocked internal IP access attempt - ' . $url);
                }
                return false;
            }
        }

        return true;
    }

    public function update_assets()
    {
        $upload_dir = \wp_upload_dir();
        $base_dir = $upload_dir['basedir'] . '/vnspo-assets';

        if (! file_exists($base_dir)) {
            \wp_mkdir_p($base_dir);
        }

        foreach ($this->map as $url => $filename) {
            // SECURITY: Validate URL before making request (SSRF prevention)
            if (!$this->is_safe_url($url)) {
                continue;
            }

            // SECURITY: Sanitize filename to prevent path traversal
            $safe_filename = basename($filename);
            $safe_filename = preg_replace('/[^a-zA-Z0-9._-]/', '', $safe_filename);
            if (empty($safe_filename)) {
                continue;
            }

            $response = \wp_remote_get($url, array('timeout' => 10, 'sslverify' => true));
            if (! \is_wp_error($response) && \wp_remote_retrieve_response_code($response) === 200) {
                $body = \wp_remote_retrieve_body($response);
                if (! empty($body)) {
                    $target_file = $base_dir . '/' . $safe_filename;
                    // Additional check: ensure file is still within base_dir
                    $real_target = realpath(dirname($target_file));
                    $real_base = realpath($base_dir);
                    if ($real_target && $real_base && strpos($real_target, $real_base) === 0) {
                        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Atomic write with LOCK_EX for third-party assets
                        file_put_contents($target_file, $body, LOCK_EX);
                    }
                }
            }
        }
    }
}
