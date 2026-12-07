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
    /**
     * Get scripts automatically excluded by AutoHealService circuit breaker.
     *
     * @return array<int, string>
     */
    public static function get_auto_heal_exclusions(): array
    {
        $saved = \get_option('vnspo_auto_heal_exclusions', array());
        if (!is_array($saved)) {
            return array();
        }
        $clean = array();
        foreach ($saved as $item) {
            if (!is_string($item)) {
                continue;
            }
            $pattern = trim(\sanitize_text_field($item), " \t\n\r\0\x0B/");
            if ('' !== $pattern) {
                $clean[] = $pattern;
            }
        }
        return array_values(array_unique($clean));
    }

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

        $options = \get_option('vnspo_options', array());
        if (is_array($options) && !empty($options['delay_js_exclusions'])) {
            $manual = is_array($options['delay_js_exclusions'])
                ? $options['delay_js_exclusions']
                : preg_split('/[\r\n,]+/', (string) $options['delay_js_exclusions']);
            if (is_array($manual)) {
                foreach ($manual as $pattern) {
                    if (is_string($pattern)) {
                        $trimmed = trim(\sanitize_text_field($pattern), " \t\n\r\0\x0B/");
                        if ('' !== $trimmed) {
                            $exclusions[] = $trimmed;
                        }
                    }
                }
            }
        }

        foreach (self::get_auto_heal_exclusions() as $healed) {
            $exclusions[] = $healed;
        }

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
        $handle     = (string) $handle;
        $src        = (string) $src;

        foreach ($exclusions as $pattern) {
            $pattern = trim((string) $pattern, '/');
            if ('' === $pattern) {
                continue;
            }

            if (stripos($handle, $pattern) !== false || stripos($src, $pattern) !== false) {
                return true;
            }
        }

        return false;
    }
}