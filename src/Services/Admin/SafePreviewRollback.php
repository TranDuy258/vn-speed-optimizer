<?php
/**
 * Safe-Preview, Auto-Rollback & Core Web Vitals Weekly Monitor.
 *
 * @package VNSPO\Services\Admin
 */

namespace VNSPO\Services\Admin;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class SafePreviewRollback
{
    const CHECKPOINTS_OPTION = 'vnspo_safe_rollback_checkpoints';
    const CWV_HISTORY_OPTION = 'vnspo_rum_history';
    const LAST_ROLLBACK_OPTION = 'vnspo_last_auto_rollback';
    const BASELINE_OPTION = 'vnspo_speed_baseline';
    const MAX_CHECKPOINTS = 5;
    const MAX_HISTORY_SAMPLES = 30;

    /**
     * Save up to 5 recent option snapshots before enabling risky JS/CSS optimizations.
     *
     * @param array<string, mixed> $options
     * @param string               $trigger
     */
    public static function saveCheckpoint(array $options, string $trigger = 'manual'): void
    {
        $checkpoints = \get_option(self::CHECKPOINTS_OPTION, array());
        if (!\is_array($checkpoints)) {
            $checkpoints = array();
        }

        $checkpoints[] = array(
            'created_at' => \time(),
            'trigger'    => \sanitize_key($trigger),
            'options'    => $options,
        );

        if (\count($checkpoints) > self::MAX_CHECKPOINTS) {
            $checkpoints = \array_slice($checkpoints, -self::MAX_CHECKPOINTS);
        }

        \update_option(self::CHECKPOINTS_OPTION, $checkpoints, false);
    }

    /**
     * Restore the latest saved options checkpoint.
     *
     * @return array<string, mixed>|null Restored checkpoint metadata, or null if none available.
     */
    public static function rollbackLatest(): ?array
    {
        $checkpoints = \get_option(self::CHECKPOINTS_OPTION, array());
        if (!\is_array($checkpoints) || empty($checkpoints)) {
            return null;
        }

        $latest = \array_pop($checkpoints);
        if (!\is_array($latest) || empty($latest['options']) || !\is_array($latest['options'])) {
            return null;
        }

        \update_option('vnspo_options', $latest['options'], false);
        \update_option(self::CHECKPOINTS_OPTION, $checkpoints, false);
        \update_option(self::LAST_ROLLBACK_OPTION, array(
            'rolled_back_at' => \time(),
            'trigger'        => isset($latest['trigger']) ? \sanitize_key((string) $latest['trigger']) : 'manual',
        ), false);

        if (\function_exists('wp_cache_flush')) {
            \wp_cache_flush();
        }

        return $latest;
    }

    /**
     * Generate a signed admin-only Safe-Preview URL for testing JS/CSS optimization.
     */
    public static function buildPreviewUrl(string $target_url = ''): string
    {
        $base = !empty($target_url) ? \esc_url_raw($target_url) : \home_url('/');
        $nonce = \wp_create_nonce('vnspo_safe_preview');
        return \add_query_arg(
            array(
                'vnspo_preview' => '1',
                'vnspo_pnonce'  => $nonce,
            ),
            $base
        );
    }

    /**
     * Check whether the current frontend request is an authorized Safe-Preview session.
     */
    public static function isSafePreviewRequest(): bool
    {
        if (empty($_GET['vnspo_preview']) || empty($_GET['vnspo_pnonce'])) {
            return false;
        }
        if (!\current_user_can('manage_options')) {
            return false;
        }
        $nonce = \sanitize_text_field((string) \wp_unslash($_GET['vnspo_pnonce']));
        return false !== \wp_verify_nonce($nonce, 'vnspo_safe_preview');
    }

    /**
     * Store the first valid real RUM LCP sample as the baseline benchmark.
     */
    public static function recordBaselineIfMissing(int $lcp_ms): void
    {
        if ($lcp_ms < 50 || $lcp_ms > 60000) {
            return;
        }
        $existing = \get_option(self::BASELINE_OPTION, null);
        if (\is_array($existing) && !empty($existing['lcp_ms'])) {
            return;
        }
        \update_option(self::BASELINE_OPTION, array(
            'lcp_ms'      => $lcp_ms,
            'recorded_at' => \time(),
        ), false);
    }

    /**
     * Record a real RUM LCP sample and trigger auto-rollback if severe regression is detected.
     *
     * @return array{recorded: bool, auto_rolled_back: bool}
     */
    public static function recordCwvSample(int $lcp_ms): array
    {
        self::recordBaselineIfMissing($lcp_ms);

        $history = \get_option(self::CWV_HISTORY_OPTION, array());
        if (!\is_array($history)) {
            $history = array();
        }

        $now = \time();
        $history[] = array(
            'ts'     => $now,
            'lcp_ms' => $lcp_ms,
        );

        if (\count($history) > self::MAX_HISTORY_SAMPLES) {
            $history = \array_slice($history, -self::MAX_HISTORY_SAMPLES);
        }
        \update_option(self::CWV_HISTORY_OPTION, $history, false);

        $auto_rolled_back = false;
        $options = \get_option('vnspo_options', array());
        if (\is_array($options) && !empty($options['auto_rollback_enabled']) && \count($history) >= 4) {
            $baseline_samples = \array_slice($history, 0, \count($history) - 1);
            $baseline_sum = 0;
            foreach ($baseline_samples as $s) {
                $baseline_sum += (int) ($s['lcp_ms'] ?? 0);
            }
            $baseline_avg = \count($baseline_samples) > 0 ? ($baseline_sum / \count($baseline_samples)) : 0;

            if ($baseline_avg > 0 && $lcp_ms > 2500 && $lcp_ms > ($baseline_avg * 1.25)) {
                $checkpoints = \get_option(self::CHECKPOINTS_OPTION, array());
                $latest = \is_array($checkpoints) && !empty($checkpoints) ? \end($checkpoints) : null;
                if (\is_array($latest) && ($now - (int) ($latest['created_at'] ?? 0)) <= 3600) {
                    $restored = self::rollbackLatest();
                    $auto_rolled_back = null !== $restored;
                }
            }
        }

        return array(
            'recorded'         => true,
            'auto_rolled_back' => $auto_rolled_back,
        );
    }

    /**
     * Build weekly Core Web Vitals trend report strictly from recorded RUM samples.
     *
     * @return array<string, mixed>
     */
    public static function getWeeklyCwvReport(): array
    {
        $history = \get_option(self::CWV_HISTORY_OPTION, array());
        if (!\is_array($history)) {
            $history = array();
        }

        $now = \time();
        $week_ago = $now - (7 * 86400);
        $prev_week_start = $week_ago - (7 * 86400);

        $current_samples = array();
        $previous_samples = array();
        foreach ($history as $sample) {
            $ts = (int) ($sample['ts'] ?? 0);
            $lcp = (int) ($sample['lcp_ms'] ?? 0);
            if ($lcp <= 0) {
                continue;
            }
            if ($ts >= $week_ago) {
                $current_samples[] = $lcp;
            } elseif ($ts >= $prev_week_start) {
                $previous_samples[] = $lcp;
            }
        }

        $current_avg = !empty($current_samples) ? (int) \round(\array_sum($current_samples) / \count($current_samples)) : null;
        $prev_avg = !empty($previous_samples) ? (int) \round(\array_sum($previous_samples) / \count($previous_samples)) : null;
        $delta_pct = (null !== $current_avg && null !== $prev_avg && $prev_avg > 0)
            ? \round((($current_avg - $prev_avg) / $prev_avg) * 100, 1)
            : null;

        $status = 'no_data';
        if (null !== $current_avg) {
            if ($current_avg > 2500 || (null !== $delta_pct && $delta_pct > 20.0)) {
                $status = 'regression_alert';
            } else {
                $status = 'healthy';
            }
        }

        return array(
            'status'          => $status,
            'sample_count_7d' => \count($current_samples),
            'avg_lcp_7d_ms'   => $current_avg,
            'avg_lcp_prev_ms' => $prev_avg,
            'delta_pct'       => $delta_pct,
            'last_rollback'   => \get_option(self::LAST_ROLLBACK_OPTION, null),
        );
    }

    /**
     * Build Before/After RUM Speed Proof strictly from real captured baseline & history samples.
     *
     * @return array<string, mixed>
     */
    public static function getBeforeAfterSpeedProof(): array
    {
        $baseline = \get_option(self::BASELINE_OPTION, null);
        $history  = \get_option(self::CWV_HISTORY_OPTION, array());
        $valid    = array();
        if (\is_array($history)) {
            foreach ($history as $sample) {
                $lcp = isset($sample['lcp_ms']) ? (int) $sample['lcp_ms'] : 0;
                if ($lcp >= 50 && $lcp <= 60000) {
                    $valid[] = $lcp;
                }
            }
        }

        if (!\is_array($baseline) || empty($baseline['lcp_ms']) || \count($valid) < 2) {
            return array(
                'has_data'             => false,
                'baseline_lcp_ms'      => null,
                'current_lcp_ms'       => null,
                'lcp_delta_ms'         => null,
                'lcp_improvement_pct'  => null,
                'sample_count'         => \count($valid),
                'baseline_recorded_at' => null,
            );
        }

        $baseline_ms = (int) $baseline['lcp_ms'];
        $recent      = \array_slice($valid, -10);
        $current_ms  = (int) \round(\array_sum($recent) / \count($recent));
        $delta_ms    = $current_ms - $baseline_ms;
        $improve_pct = $baseline_ms > 0
            ? \round((($baseline_ms - $current_ms) / $baseline_ms) * 100, 1)
            : 0.0;

        return array(
            'has_data'             => true,
            'baseline_lcp_ms'      => $baseline_ms,
            'current_lcp_ms'       => $current_ms,
            'lcp_delta_ms'         => $delta_ms,
            'lcp_improvement_pct'  => $improve_pct,
            'sample_count'         => \count($valid),
            'baseline_recorded_at' => isset($baseline['recorded_at']) ? (int) $baseline['recorded_at'] : null,
        );
    }
}
