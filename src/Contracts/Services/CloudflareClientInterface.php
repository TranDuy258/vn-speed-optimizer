<?php

namespace VNSPO\Contracts\Services;

use VNSPO\DTO\PurgeResult;

defined('ABSPATH') || exit;

/**
 * CloudflareClientInterface — Contract for Cloudflare CDN and edge cache operations.
 *
 * @package VNSPO\Contracts\Services
 * @since 1.2.1
 */
interface CloudflareClientInterface
{
    /**
     * Purge specific URLs from Cloudflare Edge Cache.
     *
     * @param string[] $urls List of full URLs to purge.
     * @return PurgeResult Result DTO.
     */
    public function purgeUrls(array $urls): PurgeResult;

    /**
     * Purge cache tags (Pro/Enterprise zones).
     *
     * @param string[] $tags List of cache tags to purge.
     * @return PurgeResult Result DTO.
     */
    public function purgeTags(array $tags): PurgeResult;

    /**
     * Check API connection & token health.
     *
     * @return bool True if credentials are valid and active.
     */
    public function isHealthy(): bool;
}
