<?php

namespace VNSPO\Services\Media;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Browser Capability Detector for Image Format Negotiation
 * 
 * Detects client support for modern image formats (WebP, AVIF) and device characteristics (DPR).
 * Used by SmartImages to deliver optimal image formats via Edge Worker.
 * 
 * @package VNSPO\Services\Media
 * @since 1.5.0
 */
class BrowserDetector
{
    /**
     * Check if browser supports WebP format
     * 
     * @return bool True if WebP is supported
     */
    public static function supports_webp(): bool
    {
        $accept = isset($_SERVER['HTTP_ACCEPT']) ? \sanitize_text_field(\wp_unslash($_SERVER['HTTP_ACCEPT'])) : '';
        return strpos($accept, 'image/webp') !== false;
    }

    /**
     * Check if browser supports AVIF format
     * 
     * @return bool True if AVIF is supported
     */
    public static function supports_avif(): bool
    {
        $accept = isset($_SERVER['HTTP_ACCEPT']) ? \sanitize_text_field(\wp_unslash($_SERVER['HTTP_ACCEPT'])) : '';
        return strpos($accept, 'image/avif') !== false;
    }

    /**
     * Get optimal image format for current browser
     * 
     * Priority: AVIF > WebP > auto (JPEG/PNG fallback)
     * 
     * @return string Format identifier ('avif', 'webp', or 'auto')
     */
    public static function get_optimal_format(): string
    {
        if (self::supports_avif()) {
            return 'avif';
        }
        if (self::supports_webp()) {
            return 'webp';
        }
        return 'auto'; // Let Edge Worker decide best legacy format
    }

    /**
     * Get client Device Pixel Ratio (DPR)
     * 
     * v1.5.1: Enhanced with Client Hints support.
     * Priority: Client Hints > Cloudflare Header > Default
     * Caps at 3x to prevent excessive image sizes.
     * 
     * @return int DPR value (1, 2, or 3)
     */
    public static function get_client_dpr(): int
    {
        // Priority 1: Client Hints (Chrome 89+, Edge 89+)
        if (isset($_SERVER['HTTP_SEC_CH_DPR'])) {
            $dpr = (float)$_SERVER['HTTP_SEC_CH_DPR'];
            return min((int)round($dpr), 3);
        }

        // Priority 2: Cloudflare DPR header
        if (isset($_SERVER['HTTP_DPR'])) {
            return min((int)$_SERVER['HTTP_DPR'], 3);
        }

        // Default: 1x (standard resolution)
        return 1;
    }

    /**
     * Get optimal quality setting based on format
     * 
     * AVIF can use lower quality due to superior compression.
     * WebP is middle ground. JPEG/PNG need higher quality.
     * 
     * @param string $format Image format ('avif', 'webp', 'auto')
     * @return int Quality value (1-100)
     */
    public static function get_optimal_quality(string $format): int
    {
        switch ($format) {
            case 'avif':
                return 65; // AVIF: Excellent compression even at lower quality
            case 'webp':
                return 80; // WebP: Good balance
            default:
                return 85; // JPEG/PNG: Need higher quality for acceptable results
        }
    }

    /**
     * v1.5.1: Get client viewport width
     * 
     * Used for responsive image optimization.
     * Returns viewport width from Client Hints or estimates from User-Agent.
     * 
     * @return int Viewport width in pixels (defaults to 1920 if unknown)
     */
    public static function get_viewport_width(): int
    {
        // Check Client Hints
        if (isset($_SERVER['HTTP_SEC_CH_VIEWPORT_WIDTH'])) {
            return (int)$_SERVER['HTTP_SEC_CH_VIEWPORT_WIDTH'];
        }

        // Check older Viewport-Width header
        if (isset($_SERVER['HTTP_VIEWPORT_WIDTH'])) {
            return (int)$_SERVER['HTTP_VIEWPORT_WIDTH'];
        }

        // Fallback: Estimate from mobile detection
        if (self::is_mobile()) {
            return 375; // iPhone SE/8 width
        }

        // Default: Desktop
        return 1920;
    }

    /**
     * v1.5.1: Detect if device is mobile
     * 
     * Uses Client Hints or User-Agent as fallback.
     * 
     * @return bool True if mobile device
     */
    public static function is_mobile(): bool
    {
        // Check Client Hints (most reliable)
        if (isset($_SERVER['HTTP_SEC_CH_UA_MOBILE'])) {
            return $_SERVER['HTTP_SEC_CH_UA_MOBILE'] === '?1';
        }

        // Fallback: User-Agent detection
        $user_agent = isset($_SERVER['HTTP_USER_AGENT']) ? \sanitize_text_field(\wp_unslash($_SERVER['HTTP_USER_AGENT'])) : '';
        return preg_match('/Mobile|Android|iPhone|iPad|iPod/i', $user_agent) === 1;
    }

    /**
     * v1.5.1: Check if user has Save-Data mode enabled
     * 
     * Save-Data is a HTTP header sent by browsers when user enables
     * data saving mode (common on mobile networks).
     * 
     * @return bool True if Save-Data is enabled
     */
    public static function has_save_data(): bool
    {
        $save_data = isset($_SERVER['HTTP_SAVE_DATA']) ? \sanitize_text_field(\wp_unslash($_SERVER['HTTP_SAVE_DATA'])) : '';
        return strtolower($save_data) === 'on';
    }

    /**
     * v1.5.1: Get adaptive quality based on all factors
     * 
     * Considers: format, Save-Data mode, mobile device, network speed.
     * This is the "intelligent" quality selector.
     * 
     * @param string $format Image format
     * @return int Quality value (1-100)
     */
    public static function get_adaptive_quality(string $format): int
    {
        // Base quality from format
        $quality = self::get_optimal_quality($format);

        // Save-Data mode: Aggressive compression (60% of base)
        if (self::has_save_data()) {
            return max(40, (int)($quality * 0.6));
        }

        // Mobile + slow connection: Moderate compression (75% of base)
        if (self::is_mobile() && self::is_slow_connection()) {
            return max(50, (int)($quality * 0.75));
        }

        return $quality;
    }

    /**
     * v1.5.1: Detect slow network connection
     * 
     * Uses Network Information API hints if available.
     * 
     * @return bool True if connection appears slow
     */
    public static function is_slow_connection(): bool
    {
        // Check for Save-Data (strong signal of slow connection)
        if (self::has_save_data()) {
            return true;
        }

        // Check ECT (Effective Connection Type) Client Hint
        if (isset($_SERVER['HTTP_ECT'])) {
            $ect = \sanitize_text_field(\wp_unslash($_SERVER['HTTP_ECT']));
            // slow-2g, 2g, 3g are considered slow
            return in_array($ect, ['slow-2g', '2g', '3g'], true);
        }

        // Check Downlink (Mbps) Client Hint
        if (isset($_SERVER['HTTP_DOWNLINK'])) {
            $downlink = (float)$_SERVER['HTTP_DOWNLINK'];
            return $downlink < 1.5; // Less than 1.5 Mbps
        }

        return false;
    }
}
