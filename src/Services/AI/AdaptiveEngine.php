<?php

namespace VNSPO\Services\AI;

defined('ABSPATH') || exit;

/**
 * Adaptive Engine (The "Brain" of v1.4)
 * 
 * Responsible for context-aware decision making based on:
 * - Device Type (Mobile/Tablet/Desktop)
 * - Network Conditions (Save-Data, ECT, CF-Network-Type)
 * - Hardware Concurrency / Device Memory
 * - User Behavior Patterns
 * 
 * @package VNSPO\Services\AI
 * @since 1.4.0
 */
class AdaptiveEngine
{
    /**
     * @var array Context data
     */
    private $context = [];

    /**
     * @var array Plugin Options
     */
    private $options;

    /**
     * @var NeuralMemoryBridge|null
     */
    private $memory = null;

    /**
     * Cached Edge policy; never fetched live during frontend requests.
     *
     * @var array
     */
    private $policy = [];

    /**
     * @var AdaptiveEngine|null
     */
    private static $instance = null;

    /**
     * Get Singleton Instance
     * @return AdaptiveEngine
     */
    public static function instance()
    {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    public function __construct()
    {
        $this->options = \get_option('vnspo_options', []);
        $this->memory = new NeuralMemoryBridge();
        $this->policy = (new \VNSPO\Services\Cloud\PolicyStore())->getSection('adaptive');
        $this->analyze_context();

        // v1.4.1: Cache Variance (Crucial for Mobile/Desktop split)
        if ($this->is_active()) {
            \add_action('send_headers', [$this, 'send_vary_headers']);
            $this->init_hooks();
        }
    }

    /**
     * Initialize WordPress Hooks & Filters (v1.5 Standard)
     */
    private function init_hooks()
    {
        // Allow external modification of quality
        \add_filter('vnspo_ai_quality', [$this, 'decide_image_quality'], 10, 1);

        // Allow external modification of lazy load logic
        // Note: Accepting 2 args (default, index)
        \add_filter('vnspo_should_lazy_load', [$this, 'filter_should_lazy_load'], 10, 2);
    }

    /**
     * Filter Wrapper for Lazy Load
     * @param bool $default_decision
     * @param int $image_index
     * @return bool
     */
    public function filter_should_lazy_load($default_decision, $image_index)
    {
        // If AI says "Eager Load" (false), return false.
        // If AI says "Lazy Load" (true), return true (unless default was false?).
        // Actually, our logic is definitive for top images.
        return $this->should_lazy_load($image_index);
    }

    /**
     * Send Vary & Client Hint Headers
     * Tells Cloudflare & Browsers to key cache by Device Type/Network.
     */
    public function send_vary_headers()
    {
        if (headers_sent()) return;

        // 1. Request Client Hints (So browser sends them in next request)
        header('Accept-CH: Device-Memory, ECT, Sec-CH-UA-Mobile, Save-Data');

        // 2. Vary Cache (Crucial)
        // Note: 'User-Agent' is broad, but 'Sec-CH-UA-Mobile' is binary (0/1).
        // specific to Cloudflare: They typically strip Vary unless Enterprise, 
        // BUT they respect 'Vary: User-Agent' for mobile redirection if enabled.
        // We send a composite Vary to be safe.
        $vary = 'Sec-CH-UA-Mobile, Save-Data, Device-Memory, ECT, User-Agent';
        header("Vary: $vary", false);
    }

    /**
     * Analyze current request context
     */
    private function analyze_context()
    {
        // 1. Device Type
        $ua = isset($_SERVER['HTTP_USER_AGENT']) ? \sanitize_text_field(\wp_unslash($_SERVER['HTTP_USER_AGENT'])) : '';
        $is_mobile = function_exists('wp_is_mobile') ? \wp_is_mobile() : false;

        // Refined Mobile Detection (Tablet vs Phone)
        $is_tablet = false;
        if (stripos($ua, 'tablet') !== false || stripos($ua, 'ipad') !== false) {
            $is_tablet = true;
            $is_mobile = false;
        }

        // 2. Network Quality
        $net_quality = $this->get_network_quality();

        // 3. Low-End Device Detection
        $is_low_end = $this->detect_low_end_device($net_quality);

        $this->context = [
            'device'      => $is_mobile ? 'mobile' : ($is_tablet ? 'tablet' : 'desktop'),
            'net_quality' => $net_quality,
            'is_low_end'  => $is_low_end,
            'user_agent'  => $ua
        ];
    }

    /**
     * Get Network Quality (4g, 3g, 2g, slow-2g)
     * Prioritizes Cloudflare headers -> ECT -> Save-Data
     */
    public function get_network_quality()
    {
        // 1. Cloudflare Network Type (Most Accurate)
        if (!empty($_SERVER['HTTP_CF_NETWORK_TYPE'])) {
            return strtolower(\sanitize_text_field(\wp_unslash($_SERVER['HTTP_CF_NETWORK_TYPE'])));
        }

        // 2. ECT (Effective Connection Type)
        if (!empty($_SERVER['HTTP_ECT'])) {
            return strtolower(\sanitize_text_field(\wp_unslash($_SERVER['HTTP_ECT'])));
        }

        // 3. Save-Data (Fallback)
        if (!empty($_SERVER['HTTP_SAVE_DATA']) && strtolower(\sanitize_text_field(\wp_unslash($_SERVER['HTTP_SAVE_DATA']))) === 'on') {
            return 'slow-2g';
        }

        // Default assumption
        return '4g';
    }

    /**
     * Detect Low-End Device
     * Logic: RAM < 4GB or Network is 3G/Slow
     */
    private function detect_low_end_device($net_quality)
    {
        // 1. Check Device Memory (via Client Hint or Cookie)
        // Header: Device-Memory: 0.5, 1, 2, 4, 8
        if (isset($_SERVER['HTTP_DEVICE_MEMORY'])) {
            $ram = floatval($_SERVER['HTTP_DEVICE_MEMORY']);
            if ($ram < 4) {
                return true;
            }
        }

        // 2. Network Check
        // If network is bad, treat as "low capability" context
        if (in_array($net_quality, ['3g', '2g', 'slow-2g'])) {
            return true;
        }

        return false;
    }

    /**
     * Get validated context
     * @return array
     */
    public function get_context()
    {
        return $this->context;
    }

    /**
     * AI Decision: Best Image Quality for current user
     * 
     * 4G/Wifi -> 85
     * 3G/Low-End -> 40
     * 
     * @param int $default_quality Base quality (e.g. 82)
     * @return int Adjusted quality
     */
    public function decide_image_quality($default_quality = 82)
    {
        if (!$this->is_active()) {
            return $default_quality;
        }

        if (!empty($this->policy['image_quality']) && is_array($this->policy['image_quality'])) {
            $quality_policy = $this->policy['image_quality'];
            $device = $this->context['device'] ?? 'desktop';
            if (isset($quality_policy[$device])) {
                return max(30, min(95, (int) $quality_policy[$device]));
            }
        }

        // 0. Check Network Memory (Geo-based optimization)
        // If we know this region has poor connectivity, override immediately.
        if ($this->memory) {
            // Context 'geo' would need to be populated in analyze_context() first
            // For now, let's assume we might get it from Cloudflare headers
            $geo = isset($_SERVER['HTTP_CF_IPCOUNTRY']) ? \sanitize_text_field(\wp_unslash($_SERVER['HTTP_CF_IPCOUNTRY'])) : '';
            $mem_quality = $this->memory->recall_network_pattern($geo);
            if ($mem_quality) {
                return (int) $mem_quality;
            }
        }

        // 1. Low-End / Poor Network -> Aggressive Compression
        if ($this->context['is_low_end']) {
            // If explicit Save-Data 'on'
            if (isset($_SERVER['HTTP_SAVE_DATA']) && strtolower(\sanitize_text_field(\wp_unslash($_SERVER['HTTP_SAVE_DATA']))) === 'on') {
                return 40;
            }
            if ($this->context['net_quality'] === '3g') {
                return 50;
            }
            return 40; // 2g/slow-2g/low-ram
        }

        // 2. Mobile (Good Network)
        if ($this->context['device'] === 'mobile') {
            return min($default_quality, 75); // Cap at 75
        }

        // 3. Desktop / High-End (4G/Wifi)
        return 85; // User requested 85 for high-end
    }

    /**
     * Intelligent Lazy Load Decision (LCP Heuristics)
     * 
     * Rule: First 3 images (Above the Fold candidates) MUST be Eager.
     * 
     * @param int $index Index of image on page (0 = LCP candidate)
     * @return bool True if should lazy load, False if eager
     */
    public function should_lazy_load($index)
    {
        if (!$this->is_active()) {
            return true; // Default behavior if AI is off
        }

        $eager_count = isset($this->policy['eager_images']) ? (int) $this->policy['eager_images'] : 3;
        $eager_count = max(1, min(5, $eager_count));

        // Force Eager for top images to fix LCP.
        if ($index < $eager_count) {
            return false;
        }

        return true;
    }

    /**
     * Is Low End Device? (Public accessor)
     */
    public function is_low_end()
    {
        return $this->context['is_low_end'] ?? false;
    }

    /**
     * Detect Legacy Browsers (IE, Old Edge)
     * Useful for disabling AVIF/WebP or modern CSS.
     */
    public function is_legacy_browser()
    {
        $ua = isset($_SERVER['HTTP_USER_AGENT']) ? \sanitize_text_field(\wp_unslash($_SERVER['HTTP_USER_AGENT'])) : '';
        return preg_match('/MSIE|Trident|Edge\/1[2-8]/i', $ua);
    }

    /**
     * Should we apply Smart Crop?
     * @return bool
     */
    public function should_smart_crop()
    {
        if (!$this->is_active()) return false;

        // Only Crop on Mobile (Desktop usually wants full aspect)
        return $this->context['device'] === 'mobile';
    }

    /**
     * Is Auto-Pilot Enabled?
     * Global kill-switch for AI features.
     * @return bool
     */
    public function is_active()
    {
        return !empty($this->options['enable_autopilot']);
    }

    /**
     * Access Neural Memory
     * @return NeuralMemoryBridge|null
     */
    public function get_memory()
    {
        return $this->memory;
    }

    /**
     * Threat Intelligence Wrapper
     */
    public function is_threat($ip, $ua)
    {
        if ($this->memory) {
            return $this->memory->is_threat($ip, $ua);
        }
        return false;
    }
}
