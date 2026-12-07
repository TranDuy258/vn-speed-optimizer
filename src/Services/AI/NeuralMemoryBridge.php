<?php

namespace VNSPO\Services\AI;

defined('ABSPATH') || exit;

/**
 * Neural Memory Bridge (v1.5)
 * 
 * Acts as the "Hippocampus" of the Adaptive Engine.
 * Stores long-term optimization experiences, network patterns, and threat intelligence.
 * 
 * Capabilities:
 * 1. LCP History: Remembers which image was LCP for a URL + Device combo.
 * 2. Asset Memory: Maps File Hashes to Optimized Cloudflare URLs (Deduplication).
 * 3. Network Patterns: Remembers average bandwidth/latency for specific Geo regions.
 * 4. The Guardian: Remembers Bot/Scraper patterns.
 * 
 * @package VNSPO\Services\AI
 * @since 1.5.0
 */
class NeuralMemoryBridge
{
    /**
     * @var string Prefix for WP Options/Transients
     */
    private $prefix = 'vnspo_neural_';

    /**
     * Store LCP Candidate for a specific URL & Device
     * 
     * @param string $url The Request URL
     * @param string $device 'mobile' or 'desktop'
     * @param string $image_selector CSS selector or Image URL/ID identifying the LCP element
     */
    public function remember_lcp($url, $device, $image_selector)
    {
        $key = $this->get_lcp_key($url, $device);
        // Store for 30 days. LCP doesn't change often.
        \set_transient($key, $image_selector, 30 * \DAY_IN_SECONDS);
    }

    /**
     * Recall LCP Candidate
     * 
     * @param string $url
     * @param string $device
     * @return string|false Image Selector/ID or false if unknown
     */
    public function recall_lcp($url, $device)
    {
        $key = $this->get_lcp_key($url, $device);
        return \get_transient($key);
    }

    /**
     * Store Optimized Asset URL (Deduplication)
     * Maps a File Hash (Content) to a Cloudflare URL
     * 
     * @param string $file_hash MD5/SHA256 of the original file content
     * @param string $optimized_url The Cloudflare/Edge URL
     * @param array $params Transformation parameters (width, quality, format)
     */
    public function remember_asset($file_hash, $optimized_url, $params = [])
    {
        // composite key: hash + serialized params
        $key = $this->prefix . 'asset_' . md5($file_hash . serialize($params));
        // Assets are immutable-ish. Store for longer.
        // Using set_transient for auto-expiration, but effectively long-term.
        \set_transient($key, $optimized_url, 60 * \DAY_IN_SECONDS);
    }

    /**
     * Recall Optimized Asset
     */
    public function recall_asset($file_hash, $params = [])
    {
        $key = $this->prefix . 'asset_' . md5($file_hash . serialize($params));
        return \get_transient($key);
    }

    /**
     * The Guardian: Check if request is from a known bad actor
     * 
     * @param string $ip
     * @param string $ua
     * @return bool True if blocked
     */
    public function is_threat($ip, $ua)
    {
        // Simple cache-based blocklist
        // In reality, this would query a shared intelligence DB or local blocking table/file
        $threat_key = $this->prefix . 'threat_' . md5($ip . $ua);
        return (bool) \get_transient($threat_key);
    }

    /**
     * Store Network Pattern (Geo-based optimization)
     * e.g., 'VN' -> '4g', 'US' -> '5g'
     */
    public function remember_network_pattern($geo, $quality)
    {
        if (empty($geo)) return;
        $key = $this->prefix . 'net_' . $geo;
        \set_transient($key, $quality, 7 * \DAY_IN_SECONDS);
    }

    public function recall_network_pattern($geo)
    {
        if (empty($geo)) return false;
        return \get_transient($this->prefix . 'net_' . $geo);
    }

    /**
     * Store User Intent (Predictive Prefetching)
     * e.g., URL / -> Next Probable URL /robot
     */
    public function remember_intent($current_url, $next_url)
    {
        $key = $this->prefix . 'intent_' . md5($current_url);
        set_transient($key, $next_url, 1 * DAY_IN_SECONDS);
    }

    public function recall_intent($current_url)
    {
        $key = $this->prefix . 'intent_' . md5($current_url);
        return get_transient($key);
    }

    /**
     * Key Generator for LCP
     */
    private function get_lcp_key($url, $device)
    {
        // Normalize URL to avoid query string noise if needed
        $url_hash = md5(strtok($url, '?'));
        return $this->prefix . 'lcp_' . $device . '_' . $url_hash;
    }
}
