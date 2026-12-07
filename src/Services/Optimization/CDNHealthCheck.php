<?php

namespace VNSPO\Services\Optimization;

defined('ABSPATH') || exit;

/**
 * CDNHealthCheck — Checks and caches the reachability of the configured CDN/Edge endpoint.
 *
 * @package VNSPO\Services\Optimization
 */
class CDNHealthCheck
{
    public function boot(): void
    {
    }

    public function checkStatus(): bool
    {
        $cached = \get_transient('vnspo_cdn_health');
        if (false !== $cached) {
            return (bool) $cached;
        }

        $options = \get_option('vnspo_options', []);
        $cdn_url = !empty($options['cdn_url']) ? $options['cdn_url'] : '';
        if (empty($cdn_url)) {
            return false;
        }

        $response = \wp_remote_head($cdn_url, [
            'timeout' => 3,
            'redirection' => 0,
            'sslverify' => true,
        ]);

        $is_ok = !is_wp_error($response) && in_array(wp_remote_retrieve_response_code($response), [200, 301, 302, 304], true);
        \set_transient('vnspo_cdn_health', $is_ok ? 1 : 0, 10 * MINUTE_IN_SECONDS);

        return $is_ok;
    }
}
