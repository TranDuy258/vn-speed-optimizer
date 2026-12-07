<?php

namespace VNSPO\Services\Cloud;

defined('ABSPATH') || exit;

/**
 * LocalHubResponder — Hosting-backed Redis + WordPress Hub for VN-Nexus endpoints.
 *
 * Uses local AZDIGI/cPanel Redis (/tmp/redis.sock) when available (with WP option
 * fallback) so mesh heartbeats, exclusion policy, SEO ping queue, and telemetry
 * can be served directly by the hosting server behind Cloudflare CDN caching.
 */
class LocalHubResponder
{
    private const REDIS_NODES_HASH = 'vnmesh:optin_nodes_v1';
    private const REDIS_POPS_KEY   = 'vnmesh:edge_pops_v1';
    private const REDIS_POPS_SYNC  = 'vnmesh:edge_pops_sync_v1';
    private const REDIS_PING_LIST  = 'vnmesh:seo_pings_v1';
    private const REDIS_RUM_LIST   = 'vnmesh:telemetry_v1';
    private const OPTION_NODES     = 'vnspo_local_hub_nodes_v1';
    private const OPTION_PINGS     = 'vnspo_local_hub_pings_v1';
    private const TRANSIENT_POPS   = 'vnspo_edge_pops_cache_v1';
    private const NODE_TTL         = 86400;
    private const EDGE_SYNC_TTL    = 300;

    /**
     * Connect to shared local Redis (/tmp/redis.sock first) or return null.
     *
     * @return \Redis|null
     */
    private static function getRedisClient()
    {
        if (!class_exists('\VNSPO\Services\Database\ObjectCache') || !class_exists('\Redis')) {
            return null;
        }
        $cfg = \VNSPO\Services\Database\ObjectCache::detect_and_probe_redis();
        if (!is_array($cfg)) {
            return null;
        }
        try {
            $redis = new \Redis();
            $ok = 0 === (int) $cfg['port']
                ? @$redis->connect($cfg['host'], 0, 1.0)
                : @$redis->connect($cfg['host'], (int) $cfg['port'], 1.0);
            if (!$ok) {
                return null;
            }
            if (defined('WP_REDIS_PASSWORD') && '' !== (string) WP_REDIS_PASSWORD) {
                @$redis->auth(WP_REDIS_PASSWORD);
            }
            return $redis;
        } catch (\Throwable $e) {
            return null;
        }
    }

    /**
     * Map WordPress timezone & locale into a coarse, privacy-safe region bucket.
     *
     * @return array{region:string,colo:string,country:string,city:string,lat:float,lon:float}
     */
    private static function resolveSiteRegion(): array
    {
        $tz = \function_exists('wp_timezone_string') ? (string) \wp_timezone_string() : '';
        $locale = \function_exists('get_locale') ? (string) \get_locale() : '';

        if (stripos($tz, 'Ho_Chi_Minh') !== false || stripos($tz, 'Saigon') !== false || stripos($locale, 'vi') === 0) {
            return ['region' => 'vn', 'colo' => 'SGN', 'country' => 'VN', 'city' => 'Vietnam', 'lat' => 16.0, 'lon' => 107.0];
        }
        if (stripos($tz, 'Singapore') !== false) {
            return ['region' => 'sg', 'colo' => 'SIN', 'country' => 'SG', 'city' => 'Singapore', 'lat' => 1.35, 'lon' => 103.8];
        }
        if (stripos($tz, 'Tokyo') !== false) {
            return ['region' => 'jp', 'colo' => 'NRT', 'country' => 'JP', 'city' => 'Japan', 'lat' => 35.7, 'lon' => 139.7];
        }
        if (stripos($tz, 'Asia/') === 0) {
            return ['region' => 'ap', 'colo' => 'HKG', 'country' => 'AP', 'city' => 'Asia Pacific', 'lat' => 22.3, 'lon' => 114.2];
        }
        if (stripos($tz, 'Europe/') === 0) {
            return ['region' => 'eu', 'colo' => 'FRA', 'country' => 'EU', 'city' => 'Europe', 'lat' => 50.1, 'lon' => 8.7];
        }
        if (stripos($tz, 'America/') === 0) {
            return ['region' => 'us', 'colo' => 'IAD', 'country' => 'US', 'city' => 'United States', 'lat' => 39.0, 'lon' => -77.5];
        }

        return ['region' => 'global', 'colo' => 'GLB', 'country' => 'GL', 'city' => 'Global', 'lat' => 20.0, 'lon' => 0.0];
    }

    /**
     * Record or remove the current site's coarse, pseudonymous opt-in heartbeat.
     */
    public static function registerLocalNodeHeartbeat(bool $optedIn): void
    {
        $siteUrl  = \function_exists('home_url') ? (string) \home_url('/') : '';
        if ($siteUrl === '') {
            return;
        }
        $siteHash = \substr(\hash('sha256', $siteUrl), 0, 16);
        $redis    = self::getRedisClient();
        $local    = \get_option(self::OPTION_NODES, array());
        if (!is_array($local)) {
            $local = array();
        }

        if (!$optedIn) {
            unset($local[$siteHash]);
            \update_option(self::OPTION_NODES, $local, false);
            if ($redis) {
                try {
                    $redis->hDel(self::REDIS_NODES_HASH, $siteHash);
                } catch (\Throwable $e) {
                }
            }
            return;
        }

        $meta = self::resolveSiteRegion();
        $entry = $meta + [
            'site_hash'  => $siteHash,
            'updated_at' => \time(),
        ];

        $local[$siteHash] = $entry;
        \update_option(self::OPTION_NODES, \array_slice($local, -100, 100, true), false);

        if ($redis) {
            try {
                $redis->hSet(self::REDIS_NODES_HASH, $siteHash, \wp_json_encode($entry));
                $redis->expire(self::REDIS_NODES_HASH, self::NODE_TTL);
            } catch (\Throwable $e) {
            }
        }
    }

    /**
     * Build aggregated mesh status directly from live Redis/WP opt-in heartbeats.
     *
     * @return array<string, mixed>
     */
    public static function getMeshStatusPayload(): array
    {
        $now      = \time();
        $cutoff   = $now - self::NODE_TTL;
        $nodes    = array();
        $usedRedis = false;
        $edgePops = array();
        $redis    = self::getRedisClient();

        if ($redis) {
            try {
                $rawNodes = $redis->hGetAll(self::REDIS_NODES_HASH);
                if (is_array($rawNodes)) {
                    $usedRedis = true;
                    foreach ($rawNodes as $hash => $json) {
                        $row = \json_decode((string) $json, true);
                        if (is_array($row) && isset($row['updated_at']) && (int) $row['updated_at'] >= $cutoff) {
                            $nodes[$hash] = $row;
                        } else {
                            @$redis->hDel(self::REDIS_NODES_HASH, (string) $hash);
                        }
                    }
                }
                $rawPops = $redis->get(self::REDIS_POPS_KEY);
                if (is_string($rawPops) && '' !== $rawPops) {
                    $decodedPops = \json_decode($rawPops, true);
                    if (is_array($decodedPops)) {
                        $edgePops = \array_values(\array_filter($decodedPops, static function ($p) {
                            return is_array($p) && !empty($p['colo']) && !empty($p['count']);
                        }));
                    }
                }
            } catch (\Throwable $e) {
            }
        }

        if (empty($edgePops)) {
            $edgePops = self::syncEdgePopsFromWorker($redis);
        }

        $local = \get_option(self::OPTION_NODES, array());
        if (is_array($local)) {
            foreach ($local as $hash => $row) {
                if (is_array($row) && isset($row['updated_at']) && (int) $row['updated_at'] >= $cutoff && !isset($nodes[$hash])) {
                    $nodes[$hash] = $row;
                }
            }
        }

        $regionCounts = array();
        foreach ($nodes as $node) {
            $reg = isset($node['region']) ? \strtolower((string) $node['region']) : 'global';
            $regionCounts[$reg] = ($regionCounts[$reg] ?? 0) + 1;
        }

        $regions = array();
        foreach ($regionCounts as $reg => $cnt) {
            $regions[] = array('region' => $reg, 'count' => $cnt);
        }
        \usort($regions, static function ($a, $b) {
            return $b['count'] <=> $a['count'];
        });

        $popRequests = 0;
        foreach ($edgePops as $pop) {
            $popRequests += (int) ($pop['count'] ?? 0);
        }
        $onlinePeers = \count($nodes);

        return array(
            'available'         => $onlinePeers > 0,
            'version'           => \defined('VNSPEED_VERSION') ? VNSPEED_VERSION : '1.2.0',
            'online_peers'      => $onlinePeers,
            'edge_pop_requests' => empty($edgePops) ? null : $popRequests,
            'regions'           => $regions,
            'edge_pops'         => \array_slice($edgePops, 0, 30),
            'source'            => $usedRedis ? 'hosting_redis' : 'local_wp',
        );
    }

    /**
     * Sync Edge PoP telemetry from Cloudflare Worker and cache it for five minutes.
     *
     * @param \Redis|null $redis
     * @return array<int, array<string, mixed>>
     */
    private static function syncEdgePopsFromWorker($redis): array
    {
        $cached = \get_transient(self::TRANSIENT_POPS);
        if (is_array($cached)) {
            return $cached;
        }

        if ($redis) {
            try {
                $locked = $redis->get(self::REDIS_POPS_SYNC);
                if (false !== $locked) {
                    $raw = $redis->get(self::REDIS_POPS_KEY);
                    $dec = is_string($raw) ? \json_decode($raw, true) : null;
                    return is_array($dec) ? $dec : array();
                }
            } catch (\Throwable $e) {
            }
        }

        $edgePops = array();
        $edgeBase = \defined('VNSPO_EDGE_API_URL')
            ? \rtrim((string) VNSPO_EDGE_API_URL, '/')
            : (\defined('VNSPO_BRAIN_API_URL') ? \rtrim((string) VNSPO_BRAIN_API_URL, '/') : 'https://edge.vn-nexus.com');
        $workerUrl = (string) \apply_filters(
            'vnspo_edge_pops_source_url',
            $edgeBase . '/api/v1/mesh/status'
        );
        $response = \wp_remote_get($workerUrl, array(
            'timeout' => 6,
            'sslverify' => true,
            'user-agent' => 'VN-Speed-Optimizer/' . (\defined('VNSPEED_VERSION') ? (string) VNSPEED_VERSION : '1.2.0'),
        ));
        if (!\is_wp_error($response) && 200 === (int) \wp_remote_retrieve_response_code($response)) {
            $decoded = \json_decode((string) \wp_remote_retrieve_body($response), true);
            if (is_array($decoded) && !empty($decoded['edge_pops']) && is_array($decoded['edge_pops'])) {
                $edgePops = \array_values(\array_filter($decoded['edge_pops'], static function ($p) {
                    return is_array($p) && !empty($p['colo']) && !empty($p['count']);
                }));
            }
        }

        if (!empty($edgePops)) {
            \set_transient(self::TRANSIENT_POPS, $edgePops, self::EDGE_SYNC_TTL);
            if ($redis) {
                try {
                    $redis->setex(self::REDIS_POPS_SYNC, self::EDGE_SYNC_TTL, (string) \time());
                    $redis->setex(self::REDIS_POPS_KEY, self::EDGE_SYNC_TTL, \wp_json_encode($edgePops));
                } catch (\Throwable $e) {
                }
            }
        } else {
            // Back off briefly on transient upstream errors so we do not lock empty PoPs for 6 hours.
            \set_transient(self::TRANSIENT_POPS, array(), 2 * \MINUTE_IN_SECONDS);
        }

        return $edgePops;
    }

    /**
     * Serve compatible VN-Nexus Edge API routes directly from Hosting + Redis.
     *
     * @param string $path Normalized request path.
     * @return bool True if handled and exited.
     */
    public static function maybeServeHubEndpoint(string $path): bool
    {
        $method = isset($_SERVER['REQUEST_METHOD']) ? \strtoupper((string) $_SERVER['REQUEST_METHOD']) : 'GET';

        if ('/api/v1/mesh/status' === $path && 'GET' === $method) {
            self::sendJson(self::getMeshStatusPayload(), 200, 'public, max-age=300, s-maxage=600');
            return true;
        }

        if ('/api/v1/policy' === $path && 'GET' === $method) {
            $policy = (new PolicyStore())->get();
            if (empty($policy['version'])) {
                $policy['version'] = 'local-hub-' . (\defined('VNSPEED_VERSION') ? VNSPEED_VERSION : '1.2.0');
            }
            self::sendJson($policy, 200, 'public, max-age=3600, s-maxage=21600');
            return true;
        }

        if ('/api/v1/seo/distribute-ping' === $path && 'POST' === $method) {
            $raw = \file_get_contents('php://input');
            $data = \json_decode((string) $raw, true);
            $postUrl = is_array($data) ? \esc_url_raw((string) ($data['postUrl'] ?? $data['url'] ?? '')) : '';
            $siteUrl = is_array($data) ? \esc_url_raw((string) ($data['siteUrl'] ?? $data['site'] ?? '')) : '';
            if ('' === $postUrl || '' === $siteUrl) {
                self::sendJson(array('error' => 'siteUrl and postUrl are required'), 400);
                return true;
            }
            $item = array(
                'site_url'   => $siteUrl,
                'post_url'   => $postUrl,
                'created_at' => \time(),
            );
            $redis = self::getRedisClient();
            if ($redis) {
                try {
                    $redis->lPush(self::REDIS_PING_LIST, \wp_json_encode($item));
                    $redis->lTrim(self::REDIS_PING_LIST, 0, 199);
                } catch (\Throwable $e) {
                }
            } else {
                $pings = \get_option(self::OPTION_PINGS, array());
                if (!is_array($pings)) {
                    $pings = array();
                }
                \array_unshift($pings, $item);
                \update_option(self::OPTION_PINGS, \array_slice($pings, 0, 50), false);
            }
            self::sendJson(array('status' => 'success', 'postUrl' => $postUrl, 'storage' => $redis ? 'redis' : 'wp'), 200);
            return true;
        }

        if ('/api/v1/analytics/telemetry' === $path && 'POST' === $method) {
            $raw = \file_get_contents('php://input');
            $data = \json_decode((string) $raw, true);
            if (!is_array($data)) {
                self::sendJson(array('error' => 'invalid_json'), 400);
                return true;
            }
            $redis = self::getRedisClient();
            if ($redis) {
                try {
                    $redis->lPush(self::REDIS_RUM_LIST, \wp_json_encode(array('received_at' => \time(), 'count' => \count($data))));
                    $redis->lTrim(self::REDIS_RUM_LIST, 0, 199);
                } catch (\Throwable $e) {
                }
            }
            self::sendJson(array('success' => true, 'received' => true, 'storage' => $redis ? 'redis' : 'wp'), 200);
            return true;
        }

        return false;
    }

    private static function sendJson(array $payload, int $status = 200, string $cacheControl = 'no-store, max-age=0'): void
    {
        \status_header($status);
        if (!\headers_sent()) {
            \header('Content-Type: application/json; charset=utf-8');
            \header('Cache-Control: ' . $cacheControl);
            \header('X-VNSPO-Hub: AZDIGI-Local');
        }
        echo \wp_json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        exit;
    }
}
