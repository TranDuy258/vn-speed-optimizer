<?php

namespace VNSPO\Services\Optimization\Assets;

defined('ABSPATH') || exit;

/**
 * DelayJS Smart Exclusions Config
 *
 * Keeps the public/base compatibility list local while merging optional Edge
 * policy exclusions from the local cache. No frontend request calls the API.
 */
class DelayJsConfig
{
    public static function get_exclusions()
    {
        $exclusions = [
            // Page Builders
            '/elementor-frontend/',
            '/elementor-pro-frontend/',
            '/elementor-animations/',
            '/divi-builder/',
            '/fusion-builder/',
            '/fl-builder/',
            '/vc_',
            '/js_composer/',

            // WooCommerce Critical
            '/wc-',
            '/woocommerce/',
            '/wc_add_to_cart/',
            '/add-to-cart/',
            '/wc-cart-fragments/',

            // Forms (Critical for functionality)
            '/contact-form-7/',
            '/gravity/',
            '/wpforms/',
            '/formidable/',
            '/ninja-forms/',
            '/fluentform/',

            // Security & Auth
            '/recaptcha/',
            '/google.com/recaptcha/',
            // phpcs:ignore PluginCheck.CodeAnalysis.Offloading.OffloadedContent -- URL pattern used for localizing/preconnect/blocking, not offloading.
            '/gstatic.com/recaptcha/',
            '/wordfence/',

            // Social Sharing
            '/addtoany/',
            '/sharethis/',
            '/shareaholic/',

            // Comments
            '/disqus/',
            '/jetpack-mu-wpcom-settings/',

            // Sliders
            '/revolution/',
            '/revslider/',
            '/layerslider/',
            '/metaslider/',

            // Performance Plugins
            '/autoptimize/',
            '/wp-rocket/',
            '/litespeed-cache/',
            '/w3-total-cache/',
            '/wp-super-cache/',

            // Popular Tech
            '/jquery-migrate/',
            '/jquery.min.js/',
            '/jquery-core/',

            // CDNs & Common Libraries
            // phpcs:ignore PluginCheck.CodeAnalysis.Offloading.OffloadedContent -- URL pattern used for localizing/preconnect/blocking, not offloading.
            '/cloudflare.com/',
            '/jsdelivr.net/',
            // phpcs:ignore PluginCheck.CodeAnalysis.Offloading.OffloadedContent -- URL pattern used for localizing/preconnect/blocking, not offloading.
            '/cdnjs.cloudflare.com/',

            // WordPress Core Critical
            '/wp-includes/js/dist/',
            '/wp-polyfill/',

            // Others
            '/lazyload/',
            '/lazysizes/',
        ];

        $policy = (new \VNSPO\Services\Cloud\PolicyStore())->getSection('delay_js_exclusions');
        foreach ($policy as $pattern) {
            if (is_string($pattern) && '' !== trim($pattern)) {
                $exclusions[] = \sanitize_text_field($pattern);
            }
        }

        return apply_filters('vnspo_delayjs_smart_exclusions', array_values(array_unique($exclusions)));
    }

    public static function should_exclude($handle, $src)
    {
        $exclusions = self::get_exclusions();

        foreach ($exclusions as $pattern) {
            $pattern = trim($pattern, '/');

            if (stripos($handle, $pattern) !== false || stripos($src, $pattern) !== false) {
                return true;
            }
        }

        return false;
    }
}