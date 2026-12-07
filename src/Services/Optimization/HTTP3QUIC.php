<?php

namespace VNSPO\Services\Optimization;

defined('ABSPATH') || exit;

/**
 * HTTP3QUIC — Advertises HTTP/3 QUIC support via Alt-Svc headers.
 *
 * @package VNSPO\Services\Optimization
 */
class HTTP3QUIC
{
    public function boot(): void
    {
        \add_action('send_headers', [$this, 'sendHeaders'], 10);
    }

    public function sendHeaders(): void
    {
        if (headers_sent() || !\is_ssl()) {
            return;
        }

        header('Alt-Svc: h3=":443"; ma=86400, h3-29=":443"; ma=86400');
    }
}
