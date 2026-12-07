<?php

namespace VNSPO\Services\Optimization\Assets;

if (! defined('ABSPATH')) {
    exit;
}

/**
 * Class AssetPreloader
 *
 * Handles DNS Prefetching, Font Preloading, and Instant Page functionalities.
 * Inspired by WP Rocket & Flying Press.
 *
 * @package VNSPO\Services\Optimization
 * @since 1.3.0
 */
class AssetPreloader
{

    public function __construct()
    {
        $options = \get_option('vnspo_options', array());

        if (empty($options['enable_preloader'])) {
            return;
        }

        // Frontend only
        if ( \is_admin() ) {
            return;
        }

        \add_action('wp_head', array($this, 'dns_prefetch'), 1);
        \add_action('wp_head', array($this, 'preload_fonts'), 1);
        \add_action('wp_head', array($this, 'preload_lcp_image'), 1);
        \add_action('wp_footer', array($this, 'instant_page_script'), 999);
    }

    /**
     * DNS Prefetch for external domains.
     */
    public function dns_prefetch()
    {
        $options = \get_option('vnspo_options', array());
        $domains = isset($options['dns_prefetch']) ? $options['dns_prefetch'] : array();

        // Add common domains by default if enabled
        if (! empty($options['auto_dns_prefetch'])) {
            $common_domains = array(
                '//fonts.googleapis.com',
                '//fonts.gstatic.com',
                '//www.google-analytics.com',
                '//www.googletagmanager.com',
                '//connect.facebook.net',
            );
            $domains = array_merge($domains, $common_domains);
        }

        $domains = array_filter(array_unique($domains));

        if (empty($domains)) {
            return;
        }

        echo "\n<!-- VNSPO DNS Prefetch -->\n";
        foreach ($domains as $domain) {
            echo '<link rel="dns-prefetch" href="' . \esc_url($domain) . '" />' . "\n";
        }
    }

    /**
     * Preload Fonts.
     */
    public function preload_fonts()
    {
        $options = \get_option('vnspo_options', array());
        $fonts   = isset($options['preload_fonts']) ? $options['preload_fonts'] : array();

        if (empty($fonts)) {
            return;
        }

        echo "\n<!-- VNSPO Font Preload -->\n";
        foreach ($fonts as $font_url) {
        }
    }

    /**
     * Preload LCP Image.
     * 
     * Auto-detected by LCPDetector and saved to options.
     */
    public function preload_lcp_image()
    {
        $options = \get_option('vnspo_options', array());

        // Manual override or Auto-detected
        $lcp_url = $this->normalize_preload_url($options['lcp_preload_url'] ?? '');

        if (empty($lcp_url)) {
            return;
        }

        echo "\n<!-- VNSPO LCP Preload -->\n";
        echo '<link rel="preload" href="' . \esc_url($lcp_url) . '" as="image" fetchpriority="high" />' . "\n";
    }

    /**
     * Normalize and validate preload URLs.
     */
    private function normalize_preload_url($url)
    {
        $url = trim((string) $url);
        if ($url === '') {
            return '';
        }

        if (strpos($url, '//') === 0) {
            $url = \is_ssl() ? 'https:' . $url : 'http:' . $url;
        } elseif (strpos($url, '/') === 0) {
            $url = \home_url($url);
        }

        $parts = wp_parse_url($url);
        if (empty($parts['scheme']) || empty($parts['host']) || ! in_array(strtolower($parts['scheme']), array('http', 'https'), true)) {
            return '';
        }

        $host = strtolower($parts['host']);
        if ($host === 'localhost' || $host === '0.0.0.0' || $host === '0.0.0.1' || ctype_digit($host)) {
            return '';
        }

        if (filter_var($host, FILTER_VALIDATE_IP) && ! filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
            return '';
        }

        return \esc_url_raw($url);
    }

    /**
     * Instant Page (Link Preloading on Hover).
     * Injects a simplified version of instant.page library.
     */
    public function instant_page_script()
    {
        $options = \get_option('vnspo_options', array());

        if (empty($options['instant_page'])) {
            return;
        }
?>
        <script type="text/javascript" id="vnspo-instant-page">
            /*! instant.page v5.1.0 - (C) 2019-2020 Alexandre Dieulot - https://instant.page/license */
            let t, e;
            const n = new Set,
                o = document.createElement("link"),
                s = o.relList && o.relList.supports && o.relList.supports("prefetch") && window.IntersectionObserver && "isInputPending" in navigator;
            let i, a = !1,
                c = !1;

            function r(t) {
                if (n.has(t)) return;
                const e = document.createElement("link");
                e.rel = "prefetch", e.href = t, document.head.appendChild(e), n.add(t)
            }

            function l(n) {
                e = n.target.closest("a"), e && e.href && (!e.origin || e.origin === location.origin) && -1 === ["#", "?"].indexOf(e.href.substr(0, 1)) && (t = setTimeout(() => r(e.href), 65), a = !0, c = !0, e.addEventListener("mouseout", d, {
                    passive: true
                }), i = e)
            }

            function d(n) {
                e === n.target.closest("a") && (a = !1, c = !1, clearTimeout(t), e.removeEventListener("mouseout", d), i = null)
            }
            s && (document.addEventListener("touchstart", function(t) {
                const e = t.target.closest("a");
                e && e.href && (!e.origin || e.origin === location.origin) && -1 === ["#", "?"].indexOf(e.href.substr(0, 1)) && r(e.href)
            }, {
                passive: true,
                capture: true
            }), document.addEventListener("mouseover", l, {
                passive: true,
                capture: true
            }));
        </script>
<?php
    }
}
