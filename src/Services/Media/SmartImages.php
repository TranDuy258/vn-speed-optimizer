<?php

namespace VNSPO\Services\Media;

if (! defined('ABSPATH')) {
    exit;
}

/**
 * Smart Images Service
 *
 * Handles context-aware image optimization and AI adaptation.
 *
 * @package VNSPO\Services\Media
 * @since 1.2.0
 */
class SmartImages
{

    /**
     * Constructor
     */
    public function __construct()
    {
        // Initialize hooks — frontend only
        if ( \is_admin() ) {
            return;
        }

        \add_filter('wp_get_attachment_image_attributes', array($this, 'enrichImageAttributes'), 10, 3);
    }

    /**
     * Enrich attachment attributes with LCP priority and real local WebP substitution when available on disk.
     *
     * @param array  $attr       Attributes.
     * @param object $attachment Attachment object.
     * @param string $size       Size name.
     * @return array
     */
    public function enrichImageAttributes($attr, $attachment, $size)
    {
        static $hero_count = 0;
        $cls = isset($attr['class']) ? (string) $attr['class'] : '';
        $is_logo = (bool) preg_match('/\b(logo|custom-logo|icon|avatar|emoji)\b/i', $cls);
        $is_candidate = !$is_logo && ($size === 'full' || $size === 'large' || $size === 'hero');

        if ($is_candidate && $hero_count === 0) {
            $hero_count++;
            $attr['fetchpriority'] = 'high';
            $attr['loading'] = 'eager';
            $attr['decoding'] = 'async';
        } else {
            if (!isset($attr['loading'])) {
                $attr['loading'] = 'lazy';
            }
            $attr['decoding'] = 'async';
        }

        // Only serve a local .webp variant when it physically exists in wp-content/uploads
        if (!empty($attr['src']) && is_string($attr['src']) && strpos($attr['src'], '.webp') === false) {
            $upload_dir = \wp_upload_dir();
            $baseurl    = isset($upload_dir['baseurl']) ? (string) $upload_dir['baseurl'] : '';
            $basedir    = isset($upload_dir['basedir']) ? (string) $upload_dir['basedir'] : '';
            $clean_src  = strtok($attr['src'], '?');
            if ($baseurl && $basedir && strpos($clean_src, $baseurl) === 0) {
                $rel_path  = substr($clean_src, strlen($baseurl));
                $webp_file = $basedir . $rel_path . '.webp';
                if (!@file_exists($webp_file)) {
                    $alt_file = preg_replace('/\.(jpe?g|png)$/i', '.webp', $basedir . $rel_path);
                    if (is_string($alt_file) && $alt_file !== $basedir . $rel_path && @file_exists($alt_file)) {
                        $webp_file = $alt_file;
                    }
                }
                if (@file_exists($webp_file)) {
                    $attr['src'] = $baseurl . substr($webp_file, strlen($basedir));
                }
            }
        }

        return $attr;
    }
}
