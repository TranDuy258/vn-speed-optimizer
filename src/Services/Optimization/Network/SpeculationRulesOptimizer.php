<?php

namespace VNSPO\Services\Optimization\Network;

defined('ABSPATH') || exit;

/**
 * SpeculationRulesOptimizer — Speculation Rules API (Chrome 121+).
 *
 * Replaces older prefetch/prerender with the new Speculation Rules API:
 * 1. Prerender: full page load in background (0ms click)
 * 2. Prefetch: just DNS+TCP+content fetch (faster but not instant)
 * 3. Document rules: auto-discover links matching selectors
 * 4. Anchor rules: explicit URL-based prerendering
 *
 * @since 1.2.1
 */
class SpeculationRulesOptimizer {

    private $options;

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

        \add_action('wp_head', [$this, 'inject_speculation_rules'], 0);
    }

    /**
     * Check if enabled.
     */
    public function is_enabled() {
        return $this->option('speculation_enabled', false);
    }

    /**
     * Inject Speculation Rules JSON into <head>.
     */
    public function inject_speculation_rules() {
        $mode = $this->option('speculation_mode', 'prerender');
        if ($mode === 'none') {
            return;
        }

        $rules = $this->build_speculation_rules($mode);
        if (empty($rules)) {
            return;
        }

        $json = wp_json_encode($rules);
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON encoded via wp_json_encode for speculationrules.
        echo '<script type="speculationrules">' . $json . '</script>' . "\n";
    }

    /**
     * Build the Speculation Rules JSON structure.
     */
    private function build_speculation_rules($mode) {
        $wait = (int) $this->option('speculation_wait', 200);
        $selectors = $this->option('speculation_selectors', 'nav a, .post-navigation a, #comments a');

        $rules = [];

        if ($mode === 'prerender' || $mode === 'both') {
            $rules['prerender'] = [[
                'where' => [
                    'selector_matches' => $selectors
                ],
                'eagerness' => 'moderate'
            ]];
        }

        if ($mode === 'prefetch' || $mode === 'both') {
            $rules['prefetch'] = [[
                'where' => [
                    'selector_matches' => $selectors
                ],
                'eagerness' => 'conservative'
            ]];
        }

        return $rules;
    }

    /**
     * Get option value.
     */
    private function option($key, $default = null) {
        return isset($this->options[$key]) ? $this->options[$key] : $default;
    }
}
