<?php

namespace VNSPO\Services;

if (!defined('ABSPATH')) {
    exit;
}

class PageCache
{
    private $cache_dir;

    public function __construct()
    {
        // Cache management hooks (Run in admin too)
        \add_action('save_post', [$this, 'clearCache']);
        \add_action('comment_post', [$this, 'clearCache']);
        \add_action('wp_trash_post', [$this, 'clearCache']);
        \add_action('switch_theme', [$this, 'clearCache']);
        \add_action('vnspo_flush_cache', [$this, 'clearCache']);

        // Only run cache serving on frontend
        if (\is_admin()) {
            return;
        }

        $upload_dir = \wp_upload_dir();
        $this->cache_dir = $upload_dir['basedir'] . '/vnspo-page-cache/';

        // Initialize cache dir if needed
        if (!file_exists($this->cache_dir)) {
            \wp_mkdir_p($this->cache_dir);
            file_put_contents($this->cache_dir . 'index.php', '<?php // Silence is golden');
        }

        // Hook early to serve cache
        \add_action('template_redirect', [$this, 'serveCache'], 1);

        // Hook to start buffering
        \add_action('template_redirect', [$this, 'startBuffer'], 2);
    }

    public function startBuffer()
    {
        if (!$this->shouldCache()) {
            return;
        }
        ob_start([$this, 'cacheOutput']);
    }

    public function cacheOutput($buffer)
    {
        if (strlen($buffer) < 1000) {
            return $buffer;
        }

        $key = $this->getCacheKey();
        $file = $this->cache_dir . $key . '.html';
        $signature = '<!-- VN-Speed Cached: ' . gmdate('r') . ' -->';

        file_put_contents($file, $buffer . "\n" . $signature);

        return $buffer;
    }

    public function serveCache()
    {
        // Check Request Method safely
        if (\is_admin() || \is_user_logged_in() || !isset($_SERVER['REQUEST_METHOD']) || $_SERVER['REQUEST_METHOD'] !== 'GET') {
            return;
        }

        // Basic Sanitization for Host and URI
        $host = isset($_SERVER['HTTP_HOST']) ? \sanitize_text_field(\wp_unslash($_SERVER['HTTP_HOST'])) : '';
        $uri = isset($_SERVER['REQUEST_URI']) ? \sanitize_text_field(\wp_unslash($_SERVER['REQUEST_URI'])) : '';

        if (empty($host) || empty($uri)) {
            return;
        }

        $file = $this->getCachePath($host . $uri);

        if (file_exists($file) && (time() - filemtime($file) < 3600)) {
            // Serve File securely using WP Filesystem
            global $wp_filesystem;
            if (empty($wp_filesystem)) {
                require_once ABSPATH . 'wp-admin/includes/file.php';
                \WP_Filesystem();
            }
            if ($wp_filesystem->exists($file)) {
                // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                echo $wp_filesystem->get_contents($file);
                exit;
            }
        }

        ob_start([$this, 'cacheOutput']);
    }

    public function clearCache()
    {
        $upload_dir = \wp_upload_dir();
        $dir = $upload_dir['basedir'] . '/vnspo-page-cache/';

        if (is_dir($dir)) {
            $files = glob($dir . '*.html');
            if ($files) {
                global $wp_filesystem;
                if (empty($wp_filesystem)) {
                    require_once ABSPATH . 'wp-admin/includes/file.php';
                    \WP_Filesystem();
                }
                foreach ($files as $file) {
                    if ($wp_filesystem->exists($file)) $wp_filesystem->delete($file);
                }
            }
        }
    }

    private function shouldCache()
    {
        if (is_user_logged_in() || (isset($_SERVER['REQUEST_METHOD']) && $_SERVER['REQUEST_METHOD'] !== 'GET') || is_search() || is_404()) {
            return false;
        }

        $options = get_option('vnspo_options');
        return !empty($options['page_cache']);
    }

    private function getCacheKey()
    {
        $host = isset($_SERVER['HTTP_HOST']) ? \sanitize_text_field(\wp_unslash($_SERVER['HTTP_HOST'])) : '';
        $uri = isset($_SERVER['REQUEST_URI']) ? \sanitize_text_field(\wp_unslash($_SERVER['REQUEST_URI'])) : '';
        $protocol = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? "https" : "http");
        $url = $protocol . "://" . $host . $uri;
        return md5($url);
    }
}
