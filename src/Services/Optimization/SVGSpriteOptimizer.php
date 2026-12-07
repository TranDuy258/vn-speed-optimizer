<?php

namespace VNSPO\Services\Optimization;

use VNSPO\Services\Media\SVGSanitizer;

defined('ABSPATH') || exit;

/**
 * SVGSpriteOptimizer — Inlines, optimizes, and secures SVG icons and graphics.
 *
 * Automatically checks and sanitizes SVGs against XSS before sprite generation or inlining.
 *
 * @package VNSPO\Services\Optimization
 * @since 1.2.1
 */
class SVGSpriteOptimizer
{
    public function boot(): void
    {
        \add_filter('vnspo_sanitize_svg', [$this, 'sanitize_svg'], 10, 1);
        \add_filter('vnspo_is_svg_safe', [$this, 'is_svg_safe'], 10, 1);
    }

    /**
     * Filter: Sanitize SVG content.
     *
     * @param string $svg_content
     * @return string
     */
    public function sanitize_svg(string $svg_content): string
    {
        return SVGSanitizer::sanitize($svg_content);
    }

    /**
     * Filter: Check if SVG is safe.
     *
     * @param string $svg_content
     * @return bool
     */
    public function is_svg_safe(string $svg_content): bool
    {
        return SVGSanitizer::is_safe($svg_content);
    }
}
