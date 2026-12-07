<?php

namespace VNSPO\Services\Optimization;

defined('ABSPATH') || exit;

/**
 * SemanticCacheLayer — Injects semantic cache headers and tagging for CMS content types.
 *
 * @package VNSPO\Services\Optimization
 */
class SemanticCacheLayer
{
    public function boot(): void
    {
        \add_action('send_headers', [$this, 'sendSemanticHeaders'], 15);
    }

    public function sendSemanticHeaders(): void
    {
        if (\is_admin() || headers_sent()) {
            return;
        }

        if (\is_singular()) {
            $post_type = \get_post_type();
            header('X-VNSPO-Content-Type: ' . \sanitize_key($post_type));
        } elseif (\is_front_page()) {
            header('X-VNSPO-Content-Type: frontpage');
        } elseif (\is_archive()) {
            header('X-VNSPO-Content-Type: archive');
        }
    }
}
