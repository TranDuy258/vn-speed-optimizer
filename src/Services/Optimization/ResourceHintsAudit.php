<?php

namespace VNSPO\Services\Optimization;

defined('ABSPATH') || exit;

/**
 * ResourceHintsAudit — Audits and deduplicates resource hints (<link rel="dns-prefetch|preconnect">).
 *
 * @package VNSPO\Services\Optimization
 */
class ResourceHintsAudit
{
    public function boot(): void
    {
        \add_filter('wp_resource_hints', [$this, 'filterHints'], 999, 2);
    }

    public function filterHints(array $urls, string $relation_type): array
    {
        return array_values(array_unique(array_filter($urls)));
    }
}
