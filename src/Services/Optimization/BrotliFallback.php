<?php

namespace VNSPO\Services\Optimization;

defined('ABSPATH') || exit;

/**
 * BrotliFallback — Adds Brotli compression headers and handles compression fallback.
 *
 * @package VNSPO\Services\Optimization
 */
class BrotliFallback
{
    public function boot(): void
    {
        \add_action('send_headers', [$this, 'addBrotliHeaders'], 10);
    }

    public function addBrotliHeaders(): void
    {
        if (headers_sent()) {
            return;
        }

        header('Vary: Accept-Encoding', false);
    }
}
