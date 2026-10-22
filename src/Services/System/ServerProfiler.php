<?php

namespace VNSPO\Services\System;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Smart Server Profiler
 * Detects hardware capabilities and assigns a Performance Tier.
 */
class ServerProfiler {

	private $cache_key = 'vnspo_server_profile';
	private $cache_ttl = 604800; // 7 Days (Weekly Check)

	/**
	 * Get current server profile (Cached or Fresh)
	 */
	public function get_profile( $force_refresh = false ) {
		$profile = get_site_transient( $this->cache_key );

		if ( $force_refresh || false === $profile ) {
			$profile = $this->run_fresh_scan();
			set_site_transient( $this->cache_key, $profile, $this->cache_ttl );
		}

		return $profile;
	}

	/**
	 * Run a fresh hardware scan & benchmark
	 */
	private function run_fresh_scan() {
		$cores  = $this->detect_cpu_cores();
		$ram_mb = $this->detect_ram();
		$score  = $this->run_cpu_benchmark();

		// Tier Classification Logic
		// Ultra: > 4 Cores OR Score > 80 (Strong VPS/Dedicated)
		// Pro:   2-4 Cores OR Score > 40 (Standard VPS)
		// Basic: < 2 Cores (Shared Hosting)

		$tier = 'basic';
		if ( $cores >= 4 || $score > 80 ) {
			$tier = 'ultra';
		} elseif ( $cores >= 2 || $score > 40 ) {
			$tier = 'pro';
		}

		return array(
			'tier'      => $tier,
			'cores'     => $cores,
			'ram_mb'    => $ram_mb,
			'cpu_score' => $score,
			'software'  => isset( $_SERVER['SERVER_SOFTWARE'] ) ? \sanitize_text_field( \wp_unslash( $_SERVER['SERVER_SOFTWARE'] ) ) : 'Unknown',
			'last_scan' => current_time( 'mysql' ),
		);
	}

	/**
	 * Micro-Benchmark (CPU Score)
	 * Hashes strings in a loop to test single-core native speed.
	 * Takes ~100-200ms to run.
	 */
	private function run_cpu_benchmark() {
		$start = microtime( true );
		for ( $i = 0; $i < 200000; $i++ ) {
			hash( 'md5', 'vn_speed_benchmark_' . $i );
		}
		$end      = microtime( true );
		$duration = $end - $start;

		// Inverse score: Lower duration = Higher Score
		// 0.1s => 100 points
		// 0.5s => 20 points
		if ( $duration <= 0 ) {
			$duration = 0.0001;
		}
		$score = round( 10 / $duration ); // Normalized roughly 0-100+

		return $score;
	}

	/**
	 * Detect CPU Cores
	 */
	private function detect_cpu_cores() {
		// Try nproc (Linux)
		if ( function_exists( 'shell_exec' ) ) {
			// $cores = @shell_exec('nproc'); // Blocked by WP.org policy rules
			$cores = 1; // Default safe fallback
			if ( is_numeric( $cores ) ) {
				return intval( $cores );
			}
		}

		// Try /proc/cpuinfo
		if ( @is_readable( '/proc/cpuinfo' ) ) {
			$cpuinfo = @file_get_contents( '/proc/cpuinfo' );
			preg_match_all( '/^processor/m', $cpuinfo, $matches );
			$count = count( $matches[0] );
			if ( $count > 0 ) {
				return $count;
			}
		}

		// Default fallback (Safe)
		return 1;
	}

	/**
	 * Detect Total RAM (MB)
	 */
	private function detect_ram() {
		if ( @is_readable( '/proc/meminfo' ) ) {
			$meminfo = @file_get_contents( '/proc/meminfo' );
			if ( preg_match( '/MemTotal:\s+(\d+)\s+kB/', $meminfo, $matches ) ) {
				return round( $matches[1] / 1024 );
			}
		}

		// Fallback to PHP limit if OS info unavailable
		return $this->parse_memory_limit( ini_get( 'memory_limit' ) );
	}

	private function parse_memory_limit( $size ) {
		$unit = preg_replace( '/[^bkmgtpezy]/i', '', $size );
		$size = preg_replace( '/[^0-9\.]/', '', $size );
		if ( $unit ) {
			return round( $size * pow( 1024, stripos( 'bkmgtpezy', $unit[0] ) ) );
		}
		return round( $size );
	}
}
