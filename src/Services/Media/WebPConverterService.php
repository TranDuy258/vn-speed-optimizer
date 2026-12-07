<?php

namespace VNSPO\Services\Media;

use VNSPO\Services\Media\WebPOptimizer;

defined('ABSPATH') || exit;

/**
 * WebPConverterService - Wrapper to activate WebPOptimizer based on options
 *
 * Implements 3 WebP/AVIF options:
 * - webp_converter: Enable WebP conversion
 * - webp_avif: Enable AVIF support
 * - webp_backup: Keep original files as backup
 */
class WebPConverterService {
    private $options;
    private $optimizer;

    public function __construct() {
        $this->options = get_option('vnspo_options', []);
    }

    public function boot() {
        // Only load WebPOptimizer if webp_converter is enabled
        if (!empty($this->options['webp_converter'])) {
            $this->optimizer = new WebPOptimizer();

            // Hook into upload process
            add_filter('wp_handle_upload', [$this, 'convertOnUpload'], 10, 2);
        }
    }

    public function convertOnUpload($upload, $context = 'upload') {
        if (!isset($upload['file']) || !isset($upload['type'])) {
            return $upload;
        }

        // Only convert images
        if (strpos($upload['type'], 'image/') !== 0) {
            return $upload;
        }

        $file_path = $upload['file'];
        $file_info = pathinfo($file_path);

        // Convert to WebP
        $webp_path = $file_info['dirname'] . '/' . $file_info['filename'] . '.webp';
        $this->convertToWebP($file_path, $webp_path);

        // Convert to AVIF if enabled
        if (!empty($this->options['webp_avif'])) {
            $avif_path = $file_info['dirname'] . '/' . $file_info['filename'] . '.avif';
            $this->convertToAVIF($file_path, $avif_path);
        }

        return $upload;
    }

    private function convertToWebP($source, $destination) {
        // Try GD first
        if (function_exists('imagewebp')) {
            $image = $this->loadImage($source);
            if ($image) {
                imagewebp($image, $destination, 82);
                imagedestroy($image);
                return true;
            }
        }

        // Try Imagick if GD not available
        if (class_exists('Imagick')) {
            try {
                $imagick = new \Imagick($source);
                $imagick->setImageFormat('webp');
                $imagick->setImageCompressionQuality(82);
                $imagick->writeImage($destination);
                $imagick->clear();
                $imagick->destroy();
                return true;
            } catch (\Exception $e) {
                if (defined('WP_DEBUG') && WP_DEBUG && defined('WP_DEBUG_LOG') && WP_DEBUG_LOG) {
                    // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
                    error_log('[VNSPO] WebP conversion failed: ' . $e->getMessage());
                }
            }
        }

        return false;
    }

    private function convertToAVIF($source, $destination) {
        // AVIF requires Imagick with AVIF support
        if (class_exists('Imagick')) {
            try {
                $imagick = new \Imagick($source);
                $imagick->setImageFormat('avif');
                $imagick->setImageCompressionQuality(70);
                $imagick->writeImage($destination);
                $imagick->clear();
                $imagick->destroy();
                return true;
            } catch (\Exception $e) {
                if (defined('WP_DEBUG') && WP_DEBUG && defined('WP_DEBUG_LOG') && WP_DEBUG_LOG) {
                    // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
                    error_log('[VNSPO] AVIF conversion failed: ' . $e->getMessage());
                }
            }
        }

        return false;
    }

    private function loadImage($file) {
        $info = getimagesize($file);
        if (!$info) {
            return false;
        }

        switch ($info[2]) {
            case IMAGETYPE_JPEG:
                return imagecreatefromjpeg($file);
            case IMAGETYPE_PNG:
                return imagecreatefrompng($file);
            case IMAGETYPE_GIF:
                return imagecreatefromgif($file);
            default:
                return false;
        }
    }
}
