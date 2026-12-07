<?php

namespace VNSPO\Services\Optimization;

defined('ABSPATH') || exit;

/**
 * PrivacyEdge — Strips identifying telemetry data and applies strict privacy policy.
 *
 * @package VNSPO\Services\Optimization
 */
class PrivacyEdge
{
    public function boot(): void
    {
        \add_action('send_headers', [$this, 'sendPrivacyHeaders'], 5);
    }

    public function sendPrivacyHeaders(): void
    {
        if (headers_sent()) {
            return;
        }

        header('Referrer-Policy: strict-origin-when-cross-origin');
    }
}
