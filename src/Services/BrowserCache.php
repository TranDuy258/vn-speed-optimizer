<?php

namespace VNSPO\Services;

if (!defined('ABSPATH')) {
    exit;
}

class BrowserCache
{
    public function __construct()
    {
        if (\is_admin()) {
            \add_action('admin_init', [$this, 'verifyRules']);
        }
    }

    public function verifyRules()
    {
        // Only run if option is enabled
        $options = \get_option('vnspo_options');
        if (empty($options['browser_cache'])) {
            return;
        }

        $htaccess_path = ABSPATH . '.htaccess';
        if (!file_exists($htaccess_path)) {
            return;
        }

        // Use WP Filesystem to read
        global $wp_filesystem;
        if (empty($wp_filesystem)) {
            require_once ABSPATH . 'wp-admin/includes/file.php';
            \WP_Filesystem();
        }

        if ($wp_filesystem && $wp_filesystem->exists($htaccess_path)) {
            $content = $wp_filesystem->get_contents($htaccess_path);
            if (strpos($content, '# VN-Speed Browser Cache Start') === false) {
                $this->injectRules($htaccess_path, $content);
            }
        }
    }

    private function injectRules($path, $content)
    {
        $rules = $this->getRules();
        $new_content = $rules . "\n" . $content;

        // Use WP Filesystem API
        global $wp_filesystem;
        if (empty($wp_filesystem)) {
            require_once ABSPATH . 'wp-admin/includes/file.php';
            \WP_Filesystem();
        }

        if ($wp_filesystem && $wp_filesystem->is_writable($path)) {
            $wp_filesystem->put_contents($path, $new_content);
        }
    }

    private function getRules()
    {
        return '
# VN-Speed Browser Cache Start
<IfModule mod_expires.c>
    ExpiresActive On
    ExpiresDefault "access plus 1 month"
    ExpiresByType text/css "access plus 1 year"
    ExpiresByType text/javascript "access plus 1 year"
    ExpiresByType application/javascript "access plus 1 year"
    ExpiresByType image/jpg "access plus 1 year"
    ExpiresByType image/jpeg "access plus 1 year"
    ExpiresByType image/png "access plus 1 year"
    ExpiresByType image/webp "access plus 1 year"
    ExpiresByType font/woff2 "access plus 1 year"
</IfModule>
<IfModule mod_deflate.c>
    AddOutputFilterByType DEFLATE text/html text/plain text/xml text/css application/javascript application/json
</IfModule>
# VN-Speed Browser Cache End';
    }
}
