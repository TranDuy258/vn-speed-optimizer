<?php

namespace VNSPO\Services\Monitoring;

if (! defined('ABSPATH')) {
	exit;
}

/**
 * Network Statistics Dashboard
 *
 * Displays community-wide aggregate statistics reported by Edge.
 *
 * External Service: VN-Nexus Edge API
 * Privacy: The request retrieves aggregate figures and exposes normal connection metadata to Edge.
 * It does not send this site's URL or visitor-level telemetry.
 *
 * @package VNSPO
 * @since 1.2.0
 */
class NetworkStats
{



	private $edge_endpoint;
	private $cache_key      = 'vnspo_network_stats_v2';

	public function __construct()
	{
		// Real Cloudflare Worker API Endpoint
		$this->edge_endpoint = 'https://edge.vn-nexus.com';
	}

	/**
	 * Get current network statistics.
	 *
	 * WP.org Guideline 9 compliance: KHÔNG sinh số liệu giả khi API offline.
	 * Nếu endpoint không trả được dữ liệu → hiển thị 0 / Offline thay vì bịa.
	 *
	 * @return array Stats array with activeNodes, totalBandwidthGB, topContributors.
	 */
	public function getStats()
	{
		if (!$this->isCommunityEnabled()) {
			return $this->getFallbackStats("opted_out");
		}
		$base_stats = $this->getBaseStats();
		return "reported" === ($base_stats["_status"] ?? "") ? $this->deriveMetrics($base_stats) : $base_stats;
	}
	/**
	 * Fetch base stats from API or Cache
	 */
	private function getBaseStats()
	{
		$cached = \get_transient($this->cache_key);
		if (is_array($cached) && "reported" === ($cached["_status"] ?? "")) {
			return $cached;
		}
		$response = \wp_remote_get($this->edge_endpoint . "/stats", array(
			"timeout" => 5,
			"redirection" => 0,
			"limit_response_size" => 8192,
			"headers" => array("User-Agent" => "VNSPO-Stats/1.2"),
			"sslverify" => true,
		));
		if (\is_wp_error($response) || 200 !== (int) \wp_remote_retrieve_response_code($response)) {
			return $this->getFallbackStats("unavailable");
		}
		$data = \json_decode(\wp_remote_retrieve_body($response), true);
		if (!is_array($data) || !isset($data["active_sites"], $data["total_bandwidth_gb"], $data["regions"], $data["daily"]["contribution_count"])
			|| !is_numeric($data["active_sites"]) || !is_numeric($data["total_bandwidth_gb"])
			|| !is_array($data["regions"]) || !is_numeric($data["daily"]["contribution_count"])) {
			return $this->getFallbackStats("unavailable");
		}
		$regions = array_values(array_unique(array_filter(array_map(static function ($region) {
			return is_string($region) ? sanitize_key($region) : "";
		}, $data["regions"]))));
		$stats = array(
			"activeNodes" => max(0, (int) $data["active_sites"]),
			"totalBandwidthGB" => max(0, (float) $data["total_bandwidth_gb"]),
			"activeRegions" => count($regions),
			"dailyContributions" => max(0, (int) $data["daily"]["contribution_count"]),
			"_status" => "reported",
		);
		\set_transient($this->cache_key, $stats, 300);
		return $stats;
	}
	/**
	 * Derive display metrics strictly from real API data.
	 *
	 * WP.org Guideline 9 — KHÔNG sinh random / fake data.
	 * Chỉ tính toán deterministic: offload = log(nodes), savings = bandwidth × 0.12.
	 *
	 * @param array $stats Base stats fetched from API.
	 * @return array Derived stats for display (honest, deterministic).
	 */
	private function deriveMetrics($stats)
	{
		return array(
			"activeNodes" => max(0, (int) ($stats["activeNodes"] ?? 0)),
			"totalBandwidthGB" => round(max(0, (float) ($stats["totalBandwidthGB"] ?? 0)), 2),
			"activeRegions" => max(0, (int) ($stats["activeRegions"] ?? 0)),
			"dailyContributions" => max(0, (int) ($stats["dailyContributions"] ?? 0)),
			"_status" => "reported",
		);
	}
	/**
	 * Render stats card for Admin Dashboard
	 * Safe HTML output with proper escaping
	 */
	public function renderStatsCard()
	{
		$stats = $this->getStats();
		$status = $stats["_status"] ?? "unavailable";
		?>
		<div class="vnspo-card">
			<h2><?php echo \esc_html__("Community Edge metrics", "vn-speed-optimizer"); ?></h2>
			<?php if ("opted_out" === $status) : ?>
				<p><?php echo \esc_html__("Aggregate metrics are off. No request was made to the Edge stats service.", "vn-speed-optimizer"); ?></p>
			<?php elseif ("unavailable" === $status) : ?>
				<p><?php echo \esc_html__("The Edge stats service is temporarily unavailable. No live values are shown.", "vn-speed-optimizer"); ?></p>
			<?php else : ?>
				<p><?php echo \esc_html__("Figures below are aggregate values reported by VN-Nexus Edge; they do not measure this site's individual speed gain.", "vn-speed-optimizer"); ?></p>
				<div class="vnspo-stat-row"><span><?php echo \esc_html__("Sites seen in the last 24 hours", "vn-speed-optimizer"); ?>:</span><strong><?php echo \esc_html(number_format_i18n($stats["activeNodes"])); ?></strong></div>
				<div class="vnspo-stat-row"><span><?php echo \esc_html__("Reported asset traffic", "vn-speed-optimizer"); ?>:</span><strong><?php echo \esc_html(number_format_i18n($stats["totalBandwidthGB"], 2)); ?> GB</strong></div>
				<div class="vnspo-stat-row"><span><?php echo \esc_html__("Regions with active sites", "vn-speed-optimizer"); ?>:</span><strong><?php echo \esc_html(number_format_i18n($stats["activeRegions"])); ?></strong></div>
				<div class="vnspo-stat-row"><span><?php echo \esc_html__("Reported contributions in the last 24 hours", "vn-speed-optimizer"); ?>:</span><strong><?php echo \esc_html(number_format_i18n($stats["dailyContributions"])); ?></strong></div>
			<?php endif; ?>
		</div>
		<?php
	}
	/**
	 * Check whether aggregate metrics were explicitly enabled.
	 */
	private function isCommunityEnabled()
	{
		return (bool) \get_option("vnspeed_edge_metrics_consent", false);
	}
	/**
	 * Fallback stats when API is unavailable
	 */
	private function getFallbackStats($status = "unavailable")
	{
		return array(
			"activeNodes" => 0,
			"totalBandwidthGB" => 0,
			"activeRegions" => 0,
			"dailyContributions" => 0,
			"_status" => $status,
		);
	}
}
