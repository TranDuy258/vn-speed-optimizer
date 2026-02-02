<?php

namespace VNSPO\Services;

if (!defined('ABSPATH')) {
    exit;
}

class AssetOptimizer
{
    private $exclude_css = [];
    private $exclude_js = ['jquery', 'jquery-core', 'jquery-migrate'];

    public function __construct()
    {
        if (is_admin()) {
            return;
        }

        $options = get_option('vnspo_options');

        // 1. Critical CSS (Inline)
        if (!empty($options['critical_css'])) {
            \add_action('wp_enqueue_scripts', [$this, 'inlineCriticalCSS'], 20);
        }

        // 2. Async CSS (Load non-critical CSS asynchronously)
        if (!empty($options['async_css'])) {
            \add_filter('style_loader_tag', [$this, 'asyncCSS'], 10, 4);
        }

        // 3. Defer JS (Non-blocking JS)
        if (!empty($options['defer_js'])) {
            \add_filter('script_loader_tag', [$this, 'deferJS'], 10, 3);
        }

        // 4. Preload Resources (LCP + Fonts)
        if (!empty($options['preload_lcp'])) {
            \add_action('wp_head', [$this, 'preloadResources'], 1);
        }

        // 5. Font Optimization
        \add_filter('wp_resource_hints', [$this, 'optimizeFonts'], 10, 2);
    }

    /**
     * Async CSS: Load styles with media="print" onload="all"
     */
    public function asyncCSS($html, $handle, $href, $media)
    {
        if (\is_admin()) return $html;

        if ($handle === 'vnspo-critical') return $html;

        $noscript = '<noscript>' . $html . '</noscript>';

        $new_html = str_replace("media='$media'", "media='print' onload=\"this.media='$media'\"", $html);

        if ($new_html === $html) {
            $new_html = str_replace('media="' . $media . '"', 'media="print" onload="this.media=\'' . $media . '\'"', $html);
        }

        return $new_html . $noscript;
    }

    /**
     * Defer JS: Add 'defer' attribute
     */
    public function deferJS($tag, $handle, $src)
    {
        if (\is_admin()) return $tag;

        foreach ($this->exclude_js as $exclude) {
            if (strpos($handle, $exclude) !== false) {
                return $tag;
            }
        }

        return str_replace(' src', ' defer src', $tag);
    }

    /**
     * Inline Critical CSS
     */
    public function inlineCriticalCSS()
    {
        $critical_css = "
        *{box-sizing:border-box}
        body{margin:0;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Oxygen,Ubuntu,Cantarell,sans-serif;line-height:1.6;color:#333;background:#fff}
        img{max-width:100%;height:auto;display:block}
        a{text-decoration:none}
        .site-header{position:relative;z-index:999;background:#fff}
        .main-navigation{display:block}
        .site-content{padding:1rem}
        .wp-block-image,.blocks-gallery-item{position:relative}
        .wp-block-image img{width:100%;height:auto}
        ";

        \wp_register_style('vnspo-critical', false);
        \wp_enqueue_style('vnspo-critical');
        \wp_add_inline_style('vnspo-critical', $this->minifyCSS($critical_css));
    }

    /**
     * Preload Manual Resources (Multi-support)
     */
    public function preloadResources()
    {
        $options = get_option('vnspo_options');
        if (!empty($options['preload_lcp_url'])) {
            // Split by comma for multiple URLs
            $urls = explode(',', $options['preload_lcp_url']);

            foreach ($urls as $url) {
                $url = trim($url);
                if (empty($url)) continue;

                $as = 'image';
                $attr = 'fetchpriority="high"'; // Default for LCP image

                // Auto-detect type
                if (preg_match('/\.(woff2?|ttf|otf)$/i', $url)) {
                    printf('<link rel="preload" href="%s" as="font" crossorigin>' . "\n", \esc_url($url));
                } elseif (preg_match('/\.(css)$/i', $url)) {
                    printf('<link rel="preload" href="%s" as="style">' . "\n", \esc_url($url));
                } elseif (preg_match('/\.(js)$/i', $url)) {
                    printf('<link rel="preload" href="%s" as="script">' . "\n", \esc_url($url));
                } else {
                    // Default to image (LCP)
                    printf('<link rel="preload" href="%s" as="image" fetchpriority="high">' . "\n", \esc_url($url));
                }
            }
        }
    }

    public function optimizeFonts($urls, $relation_type)
    {
        if ('preconnect' === $relation_type) {
            $urls[] = 'https://fonts.gstatic.com';
            $urls[] = 'https://fonts.googleapis.com';
        }
        return $urls;
    }

    private function minifyCSS($css)
    {
        $css = preg_replace('/\s+/', ' ', $css);
        return str_replace([' {', '{ ', ' }', '; ', ': '], ['{', '{', '}', ';', ':'], trim($css));
    }
}
