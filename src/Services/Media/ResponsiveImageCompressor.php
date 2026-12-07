<?php

namespace VNSPO\Services\Media;

defined('ABSPATH') || exit;

/**
 * ResponsiveImageCompressor — Optimizes responsive images and compression quality.
 *
 * Sets optimal image compression levels and ensures clean, responsive srcset generation.
 *
 * @package VNSPO\Services\Media
 */
class ResponsiveImageCompressor
{
    private $quality = 82;

    public function boot(): void
    {
        add_filter('wp_editor_set_quality', [$this, 'setQuality'], 10, 2);
        add_filter('max_srcset_image_width', [$this, 'filterMaxSrcsetWidth']);
        add_filter('wp_calculate_image_srcset', [$this, 'filterSrcset'], 10, 5);
    }

    public function setQuality(int $quality, string $mime_type): int
    {
        $options = \get_option('vnspo_options', []);
        $opt_quality = isset($options['image_quality']) ? (int) $options['image_quality'] : 82;
        return max(50, min(100, $opt_quality));
    }

    public function filterMaxSrcsetWidth(int $max_width): int
    {
        $options = \get_option('vnspo_options', []);
        $limit = isset($options['max_image_width']) ? (int) $options['max_image_width'] : 2560;
        return max(1024, $limit);
    }

    public function filterSrcset($sources, $size_array, $image_src, $image_meta, $attachment_id)
    {
        if (!is_array($sources) || empty($sources)) {
            return $sources;
        }

        // Deduplicate and filter out invalid/oversized entries
        $filtered = [];
        foreach ($sources as $width => $data) {
            if ($width > 3840) {
                continue;
            }
            $filtered[$width] = $data;
        }

        return !empty($filtered) ? $filtered : $sources;
    }
}
