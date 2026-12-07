<?php

namespace VNSPO\Services\Optimization;

defined('ABSPATH') || exit;

/**
 * FontSubsetOptimizer — Optimizes Google Fonts loading by appending subset parameters (e.g. latin, vietnamese).
 *
 * @package VNSPO\Services\Optimization
 */
class FontSubsetOptimizer
{
    public function boot(): void
    {
        \add_filter('style_loader_src', [$this, 'filterFontSubset'], 10, 2);
    }

    public function filterFontSubset(string $src, string $handle): string
    {
        if (false !== strpos($src, 'fonts.googleapis.com/css') && false === strpos($src, 'subset=')) {
            $src = \add_query_arg('subset', 'latin,vietnamese', $src);
        }
        return $src;
    }
}
