<?php

namespace VNSPO\Services\Integration;

use VNSPO\Services\Cloud\BrainClient;
use VNSPO\Services\Optimization\Cache\CacheCleaner;

defined('ABSPATH') || exit;

/**
 * EdgeCachingIntegration — Coordinates bi-directional edge cache headers, remote purge, and auto-prewarm.
 *
 * @package VNSPO\Services\Integration
 */
class EdgeCachingIntegration
{
    private $options;
    private $brainClient;

    public function __construct(?BrainClient $brainClient = null)
    {
        $this->options = \get_option('vnspo_options', []);
        $this->brainClient = $brainClient ?: new BrainClient();
    }

    public function boot(): void
    {
        \add_action('send_headers', [$this, 'sendEdgeHeaders'], 10);
        \add_action('save_post', [$this, 'onPostUpdated'], 10, 2);
        \add_action('vnspo_edge_purge_url', [$this, 'purgeEdgeUrl'], 10, 1);
        \add_action('vnspo_after_clean_files', [$this, 'purgeEdgeUrls'], 10, 1);
        \add_action('rest_api_init', [$this, 'registerRestRoutes']);
    }

    public function registerRestRoutes(): void
    {
        \register_rest_route('vnspo/v1', '/cache/purge', [
            'methods' => 'POST',
            'callback' => [$this, 'handleRemotePurge'],
            'permission_callback' => [$this, 'verifyRemotePurgePermission'],
        ]);
    }

    public function verifyRemotePurgePermission(\WP_REST_Request $request): bool
    {
        $authHeader = (string) $request->get_header('Authorization');
        if (0 !== \strncmp($authHeader, 'Bearer ', 7)) {
            return false;
        }

        $token = \substr($authHeader, 7);
        $expected = (string) \get_option('vnspeed_edge_site_credential', '');
        return '' !== $expected && \hash_equals($expected, $token);
    }

    public function handleRemotePurge(\WP_REST_Request $request): \WP_REST_Response
    {
        $params = $request->get_json_params();
        $urls = isset($params['urls']) && \is_array($params['urls']) ? $params['urls'] : [];
        $purgeAll = !empty($params['purge_all']);

        if ($purgeAll || empty($urls)) {
            \do_action('vnspo_cache_flushed');
            \do_action('vnspo_flush_cache');
            return \rest_ensure_response([
                'success' => true,
                'type' => 'all',
                'timestamp' => \time(),
            ]);
        }

        $cleaner = new CacheCleaner();
        $cleanUrls = [];
        foreach ($urls as $url) {
            if (\is_string($url) && '' !== $url) {
                $cleanUrls[] = \esc_url_raw($url);
            }
        }
        $cleaner->cleanFiles($cleanUrls);

        return \rest_ensure_response([
            'success' => true,
            'type' => 'urls',
            'count' => \count($cleanUrls),
            'timestamp' => \time(),
        ]);
    }

    public function purgeEdgeUrl(string $url): void
    {
        if ('' !== $url) {
            $this->purgeEdgeUrls([$url]);
        }
    }

    public function purgeEdgeUrls(array $urls): void
    {
        if (empty($urls) || !$this->brainClient->isEnrolled()) {
            return;
        }

        $this->brainClient->purgeEdgeCache($urls, true);
    }

    public function sendEdgeHeaders(): void
    {
        if (empty($this->options['edge_caching_enabled']) && empty($this->options['html_cache_headers'])) {
            return;
        }

        if (\is_admin() || \is_user_logged_in()) {
            return;
        }

        if (headers_sent()) {
            return;
        }

        // Edge cache control headers
        header('Cache-Control: public, max-age=3600, s-maxage=86400, stale-while-revalidate=600');
        header('X-VNSPO-Edge-Cache: ENABLED');
    }

    public function onPostUpdated($post_id, $post): void
    {
        if (\wp_is_post_revision($post_id) || \wp_is_post_autosave($post_id)) {
            return;
        }

        $permalink = (string) \get_permalink($post_id);
        if ('' !== $permalink) {
            // Fire bi-directional edge cache purge and local flush
            \do_action('vnspo_edge_purge_url', $permalink);
        }
        \do_action('vnspo_flush_cache');
    }
}

