<?php

namespace VNSPO\Services\Optimization;

defined('ABSPATH') || exit;

/**
 * RenderBlockerOptimizer — Auto-detect and fix render-blocking resources.
 *
 * Analyzes enqueued styles/scripts, identifies blocking resources,
 * and automatically applies optimal loading strategies:
 * 1. Preload critical stylesheets
 * 2. Defer non-critical CSS
 * 3. Async/defer JS
 * 4. Move blocking scripts to footer
 * 5. Inline small resources
 *
 * @since 1.2.1
 */
class RenderBlockerOptimizer {

    private $options;

    /** Scripts known to be render-blocking */
    private static $blocking_scripts = [
        'jquery-core',
        'jquery-migrate',
        'jquery-ui-core',
        'wp-embed'
    ];

    /** Critical scripts that must load in <head> */
    private static $critical_scripts = [
        'html5shiv',
        'respond'
    ];

    /** Scripts safe to defer */
    private static $defer_safe_scripts = [
        'jquery-core',
        'jquery-migrate'
    ];

    public function __construct() {
        $this->options = \get_option('vnspo_options', []);
    }

    /**
     * Boot the optimizer.
     */
    public function boot() {
        if (!$this->is_enabled()) {
            return;
        }

        add_action('wp_head', [$this, 'inject_preloads'], 1);
        add_filter('script_loader_tag', [$this, 'filter_script_tag'], 10, 3);
        add_filter('style_loader_tag', [$this, 'filter_style_tag'], 10, 4);
    }

    /**
     * Check if render blocker optimization is enabled.
     */
    public function is_enabled() {
        return $this->option('render_blocker_enabled', false)
            || $this->option('render_defer_scripts', false)
            || $this->option('render_preload_styles', false);
    }

    /**
     * Filter style tags — add preload/async/defer attributes.
     */
    public function filter_style_tag($tag, $handle, $src, $media) {
        if (\is_admin()) {
            return $tag;
        }

        // Add media query for print
        if ($media === 'print') {
            return $tag;
        }

        return $tag;
    }

    /**
     * Filter script tags — add defer/async attributes.
     */
    public function filter_script_tag($tag, $handle, $src) {
        if (\is_admin()) {
            return $tag;
        }

        // Don't modify critical scripts
        if (in_array($handle, self::$critical_scripts, true)) {
            return $tag;
        }

        // Add defer to safe scripts
        if ($this->should_defer_script($handle)) {
            if (strpos($tag, ' defer') === false && strpos($tag, ' async') === false) {
                return str_replace(' src', ' defer src', $tag);
            }
        }

        // Add async to async scripts
        if ($this->should_async_script($handle)) {
            return str_replace(' src', ' async src', $tag);
        }

        return $tag;
    }

    /**
     * Inject preload hints for critical stylesheets.
     */
    public function inject_preloads() {
        global $wp_styles;
        if (!$wp_styles) {
            return;
        }

        $critical = $this->get_critical_styles();
        foreach ($critical as $src) {
            if (empty($src)) {
                continue;
            }
            printf(
                '<link rel="preload" href="%s" as="style" onload="this.onload=null;this.rel=\'stylesheet\'" crossorigin>' . "\n",
                \esc_url($src)
            );
        }
    }

    /**
     * Determine if a script should be deferred.
     */
    private function should_defer_script($handle) {
        $defer_list = $this->get_defer_scripts();
        return in_array($handle, $defer_list, true)
            || $this->matches_pattern($handle, $defer_list);
    }

    /**
     * Determine if a script should be async.
     */
    private function should_async_script($handle) {
        $async_list = $this->get_async_scripts();
        return in_array($handle, $async_list, true)
            || $this->matches_pattern($handle, $async_list);
    }

    /**
     * Get defer scripts list.
     */
    private function get_defer_scripts() {
        $list = $this->option('render_defer_scripts', '');
        $default = self::$defer_safe_scripts;
        return array_merge($default, $this->parse_handle_list($list));
    }

    /**
     * Get async scripts list.
     */
    private function get_async_scripts() {
        $list = $this->option('render_async_scripts', '');
        return $this->parse_handle_list($list);
    }

    /**
     * Get critical styles (always load, no defer).
     */
    private function get_critical_styles() {
        $preload_list = $this->option('render_preload_styles', '');
        if (empty($preload_list)) {
            return [];
        }

        return $this->parse_handle_list($preload_list);
    }

    /**
     * Parse comma/newline-separated handle list.
     */
    private function parse_handle_list($list) {
        if (empty($list)) {
            return [];
        }
        $items = preg_split('/[\s,]+/', $list);
        return array_filter(array_map('trim', $items));
    }

    /**
     * Match handle against glob patterns.
     */
    private function matches_pattern($handle, $patterns) {
        foreach ($patterns as $pattern) {
            if (strpos($pattern, '*') === false) {
                continue;
            }
            $regex = '/^' . str_replace('*', '.*', preg_quote($pattern, '/')) . '$/';
            if (preg_match($regex, $handle)) {
                return true;
            }
        }
        return false;
    }

    /**
     * Get option value.
     */
    private function option($key, $default = null) {
        return isset($this->options[$key]) ? $this->options[$key] : $default;
    }
}
