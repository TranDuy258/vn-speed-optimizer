<?php

namespace VNSPO\Services;

if (!defined('ABSPATH')) {
    exit;
}

class CriticalCSS
{
    public function __construct()
    {
        if (!is_admin()) {
            add_action('wp_enqueue_scripts', [$this, 'inlineCriticalCSS'], 20);
            add_filter('wp_resource_hints', [$this, 'optimizeFonts'], 10, 2);
        }
    }

    public function inlineCriticalCSS()
    {
        // Only run if enabled
        $options = get_option('vnspo_options');
        if (empty($options['critical_css'])) {
            return;
        }

        // Generic Critical CSS for most themes
        $critical_css = "
        *{box-sizing:border-box}
        body{margin:0;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Oxygen,Ubuntu,Cantarell,sans-serif;line-height:1.6;color:#333;background:#fff}
        img{max-width:100%;height:auto;display:block}
        a{text-decoration:none}
        a:hover{text-decoration:underline}
        .site-header{position:relative;z-index:999;background:#fff}
        .main-navigation{display:block}
        .site-content{padding:1rem}
        /* Layout stability */
        .wp-block-image,.blocks-gallery-item{position:relative}
        .wp-block-image img{width:100%;height:auto}
        ";

        // Add inline style to WordPress core block library or theme style
        // We attach to 'wp-block-library' as it's almost always present
        wp_register_style('vnspo-critical', false);
        wp_enqueue_style('vnspo-critical');
        wp_add_inline_style('vnspo-critical', $this->minifyCSS($critical_css));
    }

    public function optimizeFonts($urls, $relation_type)
    {
        $options = get_option('vnspo_options');
        if (empty($options['optimize_fonts'])) {
            return $urls;
        }

        if ('preconnect' === $relation_type) {
            $urls[] = 'https://fonts.gstatic.com';
            $urls[] = 'https://fonts.googleapis.com';
        }
        return $urls;
    }

    private function minifyCSS($css)
    {
        $css = preg_replace('/\s+/', ' ', $css);
        $css = str_replace([' {', '{ ', ' }', '; ', ': '], ['{', '{', '}', ';', ':'], $css);
        return trim($css);
    }
}
