<?php

namespace VNSPO\Services\System;

defined('ABSPATH') || exit;

/**
 * SettingsImporter — 1-Click migration from WP Rocket, LiteSpeed Cache,
 * Autoptimize, and WP-Optimize into vnspo_options.
 */
class SettingsImporter
{
    /**
     * Detect competitor plugins that currently have saved settings in wp_options.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function detectSources(): array
    {
        $sources = array();

        $wpRocket = \get_option('wp_rocket_settings', null);
        if (is_array($wpRocket) && !empty($wpRocket)) {
            $sources[] = array(
                'id'          => 'wp_rocket',
                'name'        => 'WP Rocket',
                'plugin_file' => 'wp-rocket/wp-rocket.php',
                'is_active'   => self::isPluginActive('wp-rocket/wp-rocket.php'),
                'option_count'=> count($wpRocket),
            );
        }

        $litespeedProbe = \get_option('litespeed.conf._version', null);
        $litespeedHtml  = \get_option('litespeed.conf.optm-html_min', null);
        $litespeedLazy  = \get_option('litespeed.conf.media-lazy', null);
        if (null !== $litespeedProbe || null !== $litespeedHtml || null !== $litespeedLazy) {
            $sources[] = array(
                'id'          => 'litespeed',
                'name'        => 'LiteSpeed Cache',
                'plugin_file' => 'litespeed-cache/litespeed-cache.php',
                'is_active'   => self::isPluginActive('litespeed-cache/litespeed-cache.php'),
                'option_count'=> 1,
            );
        }

        $aoJs   = \get_option('autoptimize_js', null);
        $aoCss  = \get_option('autoptimize_css', null);
        $aoHtml = \get_option('autoptimize_html', null);
        if (null !== $aoJs || null !== $aoCss || null !== $aoHtml) {
            $sources[] = array(
                'id'          => 'autoptimize',
                'name'        => 'Autoptimize',
                'plugin_file' => 'autoptimize/autoptimize.php',
                'is_active'   => self::isPluginActive('autoptimize/autoptimize.php'),
                'option_count'=> 3,
            );
        }

        $wpoCache = \get_option('wpo_cache_config', null);
        if (is_array($wpoCache) && !empty($wpoCache)) {
            $sources[] = array(
                'id'          => 'wp_optimize',
                'name'        => 'WP-Optimize',
                'plugin_file' => 'wp-optimize/wp-optimize.php',
                'is_active'   => self::isPluginActive('wp-optimize/wp-optimize.php'),
                'option_count'=> count($wpoCache),
            );
        }

        return $sources;
    }

    /**
     * Import compatible optimization flags from the selected competitor plugin.
     *
     * @param string $sourceId
     * @param bool   $deactivateSource
     * @return array<string, mixed>|\WP_Error
     */
    public static function importFromSource(string $sourceId, bool $deactivateSource = false)
    {
        $sourceId = \sanitize_key($sourceId);
        $mapped   = array();
        $pluginFile = '';

        switch ($sourceId) {
            case 'wp_rocket':
                $pluginFile = 'wp-rocket/wp-rocket.php';
                $raw = \get_option('wp_rocket_settings', array());
                if (!is_array($raw) || empty($raw)) {
                    return new \WP_Error('no_source_data', 'No WP Rocket settings found.');
                }
                $mapped = self::mapWpRocket($raw);
                break;

            case 'litespeed':
                $pluginFile = 'litespeed-cache/litespeed-cache.php';
                $mapped = self::mapLiteSpeed();
                break;

            case 'autoptimize':
                $pluginFile = 'autoptimize/autoptimize.php';
                $mapped = self::mapAutoptimize();
                break;

            case 'wp_optimize':
                $pluginFile = 'wp-optimize/wp-optimize.php';
                $raw = \get_option('wpo_cache_config', array());
                if (!is_array($raw) || empty($raw)) {
                    return new \WP_Error('no_source_data', 'No WP-Optimize settings found.');
                }
                $mapped = self::mapWpOptimize($raw);
                break;

            default:
                return new \WP_Error('unknown_source', 'Unsupported competitor source.');
        }

        $options = \get_option('vnspo_options', array());
        if (!is_array($options)) {
            $options = array();
        }

        $appliedKeys = array();
        foreach ($mapped as $key => $val) {
            $options[$key] = $val ? 1 : 0;
            $appliedKeys[] = $key;
        }
        \update_option('vnspo_options', $options);

        $deactivated = false;
        if ($deactivateSource && '' !== $pluginFile && \current_user_can('activate_plugins')) {
            if (!\function_exists('deactivate_plugins')) {
                require_once ABSPATH . 'wp-admin/includes/plugin.php';
            }
            if (\function_exists('deactivate_plugins') && self::isPluginActive($pluginFile)) {
                \deactivate_plugins($pluginFile, true);
                $deactivated = true;
            }
        }

        return array(
            'source'        => $sourceId,
            'imported_keys' => $appliedKeys,
            'imported_count'=> count($appliedKeys),
            'deactivated'   => $deactivated,
        );
    }

    /**
     * @param array<string, mixed> $raw
     * @return array<string, int>
     */
    private static function mapWpRocket(array $raw): array
    {
        $out = array('page_cache' => 1);
        $map = array(
            'cache_mobile'            => 'mobile_cache',
            'do_caching_mobile_files' => 'mobile_cache',
            'minify_html'             => 'minify_html',
            'defer_all_js'            => 'defer_js',
            'delay_js'                => 'interaction_delay_v2',
            'lazyload'                => 'lazy_load',
            'lazyload_iframes'        => 'lazy_iframes',
            'lazyload_youtube'        => 'youtube_lazy',
            'emoji'                   => 'disable_emojis',
            'embeds'                  => 'disable_embeds',
            'async_css'               => 'critical_css',
            'preload_fonts'           => 'font_display_swap',
        );
        foreach ($map as $srcKey => $dstKey) {
            if (!empty($raw[$srcKey])) {
                $out[$dstKey] = 1;
            }
        }
        return $out;
    }

    /**
     * @return array<string, int>
     */
    private static function mapLiteSpeed(): array
    {
        $out = array('page_cache' => 1);
        $map = array(
            'litespeed.conf.cache-mobile'       => 'mobile_cache',
            'litespeed.conf.optm-html_min'      => 'minify_html',
            'litespeed.conf.optm-js_defer'      => 'defer_js',
            'litespeed.conf.media-lazy'         => 'lazy_load',
            'litespeed.conf.media-iframe_lazy'  => 'lazy_iframes',
            'litespeed.conf.optm-emoji_rm'      => 'disable_emojis',
            'litespeed.conf.optm-css_async'     => 'critical_css',
            'litespeed.conf.optm-ggfonts_async' => 'font_display_swap',
            'litespeed.conf.media-vpi'          => 'lazy_vpi',
        );
        foreach ($map as $optName => $dstKey) {
            $val = \get_option($optName, null);
            if (!empty($val) && '0' !== (string) $val) {
                $out[$dstKey] = 1;
            }
        }
        return $out;
    }

    /**
     * @return array<string, int>
     */
    private static function mapAutoptimize(): array
    {
        $out = array();
        if (!empty(\get_option('autoptimize_html'))) {
            $out['minify_html'] = 1;
        }
        if (!empty(\get_option('autoptimize_js'))) {
            $out['defer_js'] = 1;
        }
        if (!empty(\get_option('autoptimize_css'))) {
            $out['font_display_swap'] = 1;
        }
        if (!empty(\get_option('autoptimize_optimize_checkout'))) {
            $out['woo_optimize'] = 1;
        }
        return $out;
    }

    /**
     * @param array<string, mixed> $raw
     * @return array<string, int>
     */
    private static function mapWpOptimize(array $raw): array
    {
        $out = array();
        if (!empty($raw['enable_page_caching'])) {
            $out['page_cache'] = 1;
        }
        if (!empty($raw['enable_mobile_caching'])) {
            $out['mobile_cache'] = 1;
        }
        if (!empty($raw['enable_browser_caching'])) {
            $out['browser_cache'] = 1;
        }
        $minify = \get_option('wpo_minify_config', array());
        if (is_array($minify)) {
            if (!empty($minify['html_minification'])) {
                $out['minify_html'] = 1;
            }
            if (!empty($minify['enable_defer_js'])) {
                $out['defer_js'] = 1;
            }
            if (!empty($minify['disable_emojis'])) {
                $out['disable_emojis'] = 1;
            }
        }
        return $out;
    }

    private static function isPluginActive(string $pluginFile): bool
    {
        if (!\function_exists('is_plugin_active')) {
            $pluginPhp = ABSPATH . 'wp-admin/includes/plugin.php';
            if (\file_exists($pluginPhp)) {
                require_once $pluginPhp;
            }
        }
        return \function_exists('is_plugin_active') && \is_plugin_active($pluginFile);
    }
}
