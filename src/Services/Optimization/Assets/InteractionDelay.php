<?php

namespace VNSPO\Services\Optimization\Assets;

defined('ABSPATH') || exit;

class InteractionDelay
{

    public function __construct()
    {
        $options = \get_option('vnspo_options', array());

        if (empty($options['interaction_delay_v2']) && empty($options['enable_interaction_delay'])) {
            return;
        }

        if ( \is_admin() ) {
            return;
        }

        // Hybrid Approach:
        // 1. Filter Enqueued Scripts (Cleanest)
        \add_filter('script_loader_tag', array($this, 'delay_enqueued_script'), 10, 3);

        // 2. Buffer for Inline Scripts / Hardcoded Tags (Robust via Tag Processor)
        \add_action('template_redirect', array($this, 'start_buffering'), 3);
    }

    public function start_buffering()
    {
        if (\is_admin() || \is_feed() || $this->is_bot() || $this->is_builder_preview()) return;
        \ob_start(array($this, 'process_html'));
    }

    // ... (lines 30-63 skipped for brevity in this thought process, but included in file) ...

    // Process Enqueued Scripts (Standard WP)
    public function delay_enqueued_script($tag, $handle, $src)
    {
        if (\is_admin() || $this->is_builder_preview()) return $tag;
        if ($this->should_delay($handle) || $this->should_delay($src)) {
            return $this->convert_tag($tag);
        }
        return $tag;
    }

    // Process Buffer using WP_HTML_Tag_Processor
    public function process_html($html)
    {
        // Ensure WP 6.2+ class exists
        if (! class_exists('\WP_HTML_Tag_Processor')) {
            return $html;
        }

        $tags = new \WP_HTML_Tag_Processor($html);

        // Loop through all <script> tags
        while ($tags->next_tag(array('tag_name' => 'script'))) {
            // Skip if already processed
            if ($tags->get_attribute('type') === 'vnspo/delay') {
                continue;
            }

            $src = $tags->get_attribute('src');
            $content = ''; // TagProcessor doesn't easily access innerHTML yet in early 6.2, 
            // but we can check attributes. For innerHTML checks, Regex is still sadly needed 
            // until HTML Processor (WP 6.4) is fully mature.
            // However, checking 'src' covers 90% of heavy scripts.

            if ($src && $this->should_delay($src)) {
                $tags->set_attribute('type', 'vnspo/delay');
                $tags->set_attribute('data-src', $src);
                $tags->remove_attribute('src');
                continue;
            }

            // For inline scripts, we can't easily check content with TagProcessor in 6.2.
            // Leaving Regex for Inline Scripts ONLY if absolutely necessary, 
            // but for safety, let's rely on src checks for now.
        }

        $html = $tags->get_updated_html();

        // 1. Strip unused Google Fonts preconnect tags emitted directly by themes/builders regardless of attribute order
        if (stripos($html, 'fonts.googleapis.com/css') === false) {
            $html = preg_replace_callback('/<link\b[^>]*>\s*/i', function ($m) {
                $tag = $m[0];
                if (preg_match('/\brel=["\']?preconnect["\']?/i', $tag)
                    && preg_match('/fonts\.(?:googleapis|gstatic)\.com/i', $tag)
                ) {
                    return '';
                }
                return $tag;
            }, $html);
        }

        // 2. Auto-preload the first fetchpriority="high" LCP image in <head> when enabled and not already preloaded
        $options = \get_option('vnspo_options', array());
        if ((! empty($options['lcp_optimizer']) || ! empty($options['lcp_preload_url']))
            && stripos($html, 'as="image"') === false
            && stripos($html, "as='image'") === false
            && preg_match('/<img[^>]+fetchpriority=["\']high["\'][^>]*>/i', $html, $img_match)
            && preg_match('/\bsrc=["\'](https?:\/\/[^"\']+|\/\/[^"\']+)["\']/i', $img_match[0], $src_match)
        ) {
            $lcp_href = \esc_url($src_match[1]);
            if ($lcp_href !== '') {
                $preload_tag = '<link rel="preload" as="image" href="' . $lcp_href . '" fetchpriority="high">' . "\n";
                $html = preg_replace('/<\/head>/i', $preload_tag . '</head>', $html, 1);
            }
        }

        // Also delay inline tracker snippets (FB Pixel / GTM / PYS) so they don't inject external scripts before interaction
        $html = preg_replace_callback(
            '/<script(?![^>]*\bsrc=)(?![^>]*\btype=["\']?(?:application\/ld\+json|speculationrules|vnspo\/delay))([^>]*)>([\s\S]*?)<\/script>/i',
            function ($m) {
                $attrs = $m[1];
                $body  = $m[2];
                if (preg_match('/fbevents\.js|fbq\s*\(|googletagmanager\.com\/gtm\.js|pysPbidPrefetch|var\s+pysOptions\s*=/i', $body)) {
                    return '<script type="vnspo/delay"' . $attrs . '>' . $body . '</script>';
                }
                return $m[0];
            },
            $html
        );

        // Inject Loader
        return str_replace('</body>', $this->get_loader_script() . '</body>', $html);
    }

    private function should_delay($str)
    {
        if (empty($str)) return false;

        // Never delay scripts identified by the local compatibility rules or
        // the optional Edge policy cached in PolicyStore.
        if (\VNSPO\Services\Optimization\Assets\DelayJsConfig::should_exclude($str, $str)) {
            return false;
        }

        $options = \get_option('vnspo_options', array());
        // Cache keywords to avoid exploding every time
        static $keywords = null;
        if ($keywords === null) {
            $raw_keywords = $options['delay_js_keywords'] ?? '';

            // Smart Defaults: If enabled but no keywords, use common heavy scripts
            if (empty($raw_keywords)) {
                $raw_keywords = "google-analytics\ngoogletagmanager\nfacebook\nfbevents\npixel\npixelyoursite\ngtag\nchat\nchatbot\nalonet\ntidio\nzalo\nrecaptcha\nadsense\nadsbygoogle\nsourcebuster\norder-attribution\nstats.wp.com\nautoptimize\nchunk.\nflatsome\nleaflet\ninstagram\ntwitter";
            }

            $keywords = explode("\n", $raw_keywords);
            $keywords = array_filter(array_map('trim', $keywords));
        }

        foreach ($keywords as $keyword) {
            if (stripos($str, $keyword) !== false) {
                return true;
            }
        }
        return false;
    }

    private function convert_tag($tag)
    {
        // Fallback helper for string manipulation
        $tag = str_replace('<script', '<script type="vnspo/delay"', $tag);
        $tag = str_replace('src=', 'data-src=', $tag);
        return $tag;
    }

    private function get_loader_script()
    {
        $options     = \get_option('vnspo_options', array());
        $timeout_sec = max(5, min(120, (int) ($options['delay_js_timeout'] ?? 10)));
        $timeout_ms  = $timeout_sec * 1000;

        return "
        <script>
        (function() {
            var loaded = false;
            var events = ['mousemove', 'touchstart', 'scroll', 'keydown', 'click'];
            function loadScripts() {
                if (loaded) return;
                loaded = true;
                document.querySelectorAll('script[type=\"vnspo/delay\"]').forEach(function(s) {
                    var n = document.createElement('script');
                    for (var i=0; i<s.attributes.length; i++) {
                        var a = s.attributes[i];
                        if (a.name !== 'type') n.setAttribute(a.name === 'data-src' ? 'src' : a.name, a.value);
                    }
                    n.innerHTML = s.innerHTML;
                    s.parentNode.replaceChild(n, s);
                });
            }
            events.forEach(function(e) { window.addEventListener(e, loadScripts, {passive: true, once: true}); });
            setTimeout(loadScripts, " . $timeout_ms . ");
        })();
        </script>";
    }

    private function is_bot()
    {
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized below
        $user_agent = isset($_SERVER['HTTP_USER_AGENT']) ? \sanitize_text_field(\wp_unslash($_SERVER['HTTP_USER_AGENT'])) : '';
        if (empty($user_agent)) return false;

        $bots = array(
            'googlebot',
            'bingbot',
            'slurp',
            'duckduckgo',
            'baidu',
            'yandex',
            'sogou',
            'exabot',
            'facebot',
            'ia_archiver',
            'semrushbot',
            'ahrefsbot',
            'gtmetrix',
            'lighthouse',
            'mediapartners-google',
            'adsbot-google'
        );

        foreach ($bots as $bot) {
            if (stripos($user_agent, $bot) !== false) {
                return true;
            }
        }
        return false;
    }

    private function is_builder_preview()
    {
        if (function_exists('is_customize_preview') && \is_customize_preview()) {
            return true;
        }
        // Flatsome UX Builder
        if (isset($_GET['uxb_iframe'])) {
            return true;
        }
        // Elementor
        if (isset($_GET['action']) && $_GET['action'] === 'elementor') {
            return true;
        }
        // Beaver Builder
        if (isset($_GET['fl_builder'])) {
            return true;
        }
        return false;
    }
}
