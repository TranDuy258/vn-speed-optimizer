<?php

namespace VNSPO\Services\Optimization\Assets;

defined('ABSPATH') || exit;

/**
 * LocalAnalytics — Self-host Google Tag Manager (gtag.js) and Google Analytics locally.
 *
 * Eliminates Google's 2-hour HTTP cache header warning on Lighthouse and PageSpeed Insights
 * by downloading the tracking script daily and serving it locally with 30-day cache headers
 * and Brotli/Gzip compression.
 *
 * @package VNSPO\Services\Optimization\Assets
 * @since 1.2.2
 */
class LocalAnalytics
{
    private array $options;
    private string $cache_dir;
    private string $cache_url;

    public function __construct()
    {
        $this->options = \get_option('vnspo_options', array());

        $upload_dir = \wp_upload_dir();
        $this->cache_dir = $upload_dir['basedir'] . '/vnspo-cache/';
        $this->cache_url = $upload_dir['baseurl'] . '/vnspo-cache/';

        // Register Daily Cron Refresh Hook
        \add_action('vnspo_refresh_local_gtag', array($this, 'refresh_local_script'));

        if (! empty($this->options['local_analytics']) || ! empty($this->options['enable_local_analytics']) || ! empty($this->options['enable_asset_localization'])) {
            $this->register_hooks();
        }
    }

    /**
     * Register optimization hooks.
     */
    private function register_hooks(): void
    {
        if (\is_admin()) {
            return;
        }

        // Filter enqueued script URLs
        \add_filter('script_loader_src', array($this, 'rewrite_script_src'), 20, 2);

        // Schedule daily cron if not scheduled
        if (!\wp_next_scheduled('vnspo_refresh_local_gtag')) {
            \wp_schedule_event(\time() + \DAY_IN_SECONDS, 'daily', 'vnspo_refresh_local_gtag');
        }
    }

    /**
     * Rewrite Google Tag Manager or Google Analytics script to local hosted file.
     *
     * @param string $src
     * @param string $handle
     * @return string
     */
    public function rewrite_script_src($src, $handle)
    {
        if (empty($src)) {
            return $src;
        }

        // Match Google Tag Manager (gtag.js)
        if (stripos($src, 'googletagmanager.com/gtag/js') !== false) {
            $local_file = $this->get_or_download_script($src, 'gtag');
            if ($local_file) {
                return $local_file;
            }
        }

        // Match Google Analytics (analytics.js)
        if (stripos($src, 'google-analytics.com/analytics.js') !== false) {
            $local_file = $this->get_or_download_script($src, 'analytics');
            if ($local_file) {
                return $local_file;
            }
        }

        return $src;
    }

    /**
     * Retrieve existing local script URL or fetch from Google.
     *
     * @param string $remote_url
     * @param string $type
     * @return string|false Local URL or false on failure.
     */
    public function get_or_download_script(string $remote_url, string $type = 'gtag')
    {
        if (!$this->is_supported_remote_url($remote_url, $type)) {
            return false;
        }

        if (!file_exists($this->cache_dir)) {
            \wp_mkdir_p($this->cache_dir);
        }

        $filename = ($type === 'analytics') ? 'analytics.js' : 'gtag.js';
        $filepath = $this->cache_dir . $filename;

        // If file exists and is less than 24 hours old, serve local URL
        if (file_exists($filepath) && (\time() - filemtime($filepath) < \DAY_IN_SECONDS) && filesize($filepath) > 500) {
            $query = \wp_parse_url($remote_url, PHP_URL_QUERY);
            return $this->cache_url . $filename . ($query ? '?' . $query : '');
        }

        // Download fresh script
        $downloaded = $this->fetch_and_save($remote_url, $filepath);
        if ($downloaded) {
            $query = \wp_parse_url($remote_url, PHP_URL_QUERY);
            return $this->cache_url . $filename . ($query ? '?' . $query : '');
        }

        // Fallback to original remote URL if download fails
        return false;
    }

    /**
     * Fetch remote script and write to disk.
     *
     * @param string $remote_url
     * @param string $target_path
     * @return bool
     */
    private function fetch_and_save(string $remote_url, string $target_path): bool
    {
        $type = false !== \strpos($target_path, 'analytics.js') ? 'analytics' : 'gtag';
        if (!$this->is_supported_remote_url($remote_url, $type)) {
            return false;
        }

        $response = \wp_remote_get($remote_url, array(
            'timeout'    => 10,
            'sslverify'  => true,
            'user-agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36',
        ));

        if (\is_wp_error($response)) {
            return false;
        }

        $code = \wp_remote_retrieve_response_code($response);
        if ($code !== 200) {
            return false;
        }

        $body = \wp_remote_retrieve_body($response);
        if (empty($body) || strlen($body) < 500) {
            return false;
        }

        global $wp_filesystem;
        if (empty($wp_filesystem)) {
            require_once ABSPATH . 'wp-admin/includes/file.php';
            \WP_Filesystem();
        }

        return (bool) $wp_filesystem->put_contents($target_path, $body, FS_CHMOD_FILE);
    }

    /**
     * Restrict downloaded executable analytics code to Google's documented script hosts.
     */
    private function is_supported_remote_url(string $url, string $type): bool
    {
        $parts = \wp_parse_url($url);
        if (!is_array($parts) || 'https' !== strtolower((string) ($parts['scheme'] ?? ''))) {
            return false;
        }

        $host = strtolower((string) ($parts['host'] ?? ''));
        $path = (string) ($parts['path'] ?? '');
        if ('gtag' === $type) {
            return 'www.googletagmanager.com' === $host && '/gtag/js' === $path;
        }

        return 'analytics' === $type
            && 'www.google-analytics.com' === $host
            && '/analytics.js' === $path;
    }

    /**
     * Daily refresh cron callback.
     */
    public function refresh_local_script(): void
    {
        $gtag_url = 'https://www.googletagmanager.com/gtag/js';
        $this->fetch_and_save($gtag_url, $this->cache_dir . 'gtag.js');

        $ga_url = 'https://www.google-analytics.com/analytics.js';
        $this->fetch_and_save($ga_url, $this->cache_dir . 'analytics.js');
    }
}
