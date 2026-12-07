<?php

namespace VNSPO\Services\Cloud;

defined('ABSPATH') || exit;

/** Sends only a fresh, local site-level LCP aggregate after independent metrics opt-in. */
class AggregateMetricsSender
{
    private const CRON_HOOK = 'vnspeed_send_aggregate_metrics';

    /** @var object */
    private $brainClient;

    /** @param object $brainClient A BrainClient-compatible paired-site client. */
    public function __construct($brainClient)
    {
        $this->brainClient = $brainClient;
        \add_action(self::CRON_HOOK, [$this, 'send']);
        \add_action('vnspeed_retry_metrics_revocation', [$this, 'retryMetricsRevocation']);
    }

    public function schedule(): void
    {
        if ((bool) \get_option('vnspeed_edge_metrics_sync_pending', false)
            && !\wp_next_scheduled('vnspeed_retry_metrics_revocation')) {
            \wp_schedule_single_event(\time() + 300, 'vnspeed_retry_metrics_revocation');
        }
        if (!$this->isEnabled()) {
            $this->unschedule();
            return;
        }
        if (!\wp_next_scheduled(self::CRON_HOOK)) {
            \wp_schedule_event(\time() + 300, 'daily', self::CRON_HOOK);
        }
    }

    /** Retry a previously requested metrics opt-out without ever reopening local collection. */
    public function retryMetricsRevocation(): bool
    {
        if (!(bool) \get_option('vnspeed_edge_metrics_sync_pending', false)) {
            return true;
        }
        if (!\method_exists($this->brainClient, 'updateSharingConsent')) {
            $this->scheduleRevocationRetry();
            return false;
        }

        $requestId = (string) \get_option('vnspeed_edge_metrics_request_id', '');
        $result = $this->brainClient->updateSharingConsent('metrics_consent', false, $requestId);
        if (\is_wp_error($result)) {
            if ('vnspeed_consent_superseded' === $result->get_error_code()
                && !(bool) \get_option('vnspeed_edge_metrics_sync_pending', false)
            ) {
                // A newer consent choice already completed while this retry was waiting.
                return true;
            }
            $this->scheduleRevocationRetry();
            return false;
        }
        \delete_option('vnspeed_edge_metrics_sync_pending');
        return true;
    }

    private function scheduleRevocationRetry(): void
    {
        if (!\wp_next_scheduled('vnspeed_retry_metrics_revocation')) {
            \wp_schedule_single_event(\time() + 900, 'vnspeed_retry_metrics_revocation');
        }
    }

    public function unschedule(): void
    {
        \wp_clear_scheduled_hook(self::CRON_HOOK);
    }

    /** Returns true only when Edge confirmed the aggregate or an idempotent daily duplicate. */
    public function send(): bool
    {
        if (!$this->isEnabled()) {
            return false;
        }

        $lcpMs = (int) \get_option('vnspo_rum_lcp_ms', 0);
        $lcpUpdatedAt = (int) \get_option('vnspo_rum_lcp_updated_at', 0);
        $lastSentAt = (int) \get_option('vnspeed_edge_metrics_last_lcp_sent_at', 0);
        if ($lcpMs < 50 || $lcpMs > 60000 || $lcpUpdatedAt < 1 || $lcpUpdatedAt <= $lastSentAt) {
            return false;
        }

        $aggregate = [
            'period_start' => (int) (\floor(\time() / 86400) * 86400),
            'plugin_version' => \defined('VNSPO_VERSION') ? (string) VNSPO_VERSION : (\defined('VNSPEED_VERSION') ? (string) VNSPEED_VERSION : '1.2.2'),
            // This is one smoothed site-level LCP summary, not an individual visit record.
            'lcp_ms' => $lcpMs,
            'lcp_samples' => 1,
            // No trusted origin-wide cache-hit counter exists yet; do not infer one from PHP misses.
            'cache_requests' => 0,
            'cache_hits' => 0,
            'cache_bypasses' => 0,
        ];

        if (!\method_exists($this->brainClient, 'sendAggregateMetrics')
            || true !== $this->brainClient->sendAggregateMetrics($aggregate)) {
            return false;
        }
        \update_option('vnspeed_edge_metrics_last_lcp_sent_at', $lcpUpdatedAt, false);
        return true;
    }

    private function isEnabled(): bool
    {
        $options = \get_option('vnspo_options', []);
        return \is_array($options)
            && !empty($options['rum_enabled'])
            && \method_exists($this->brainClient, 'getMetricsConsent')
            && $this->brainClient->getMetricsConsent()
            && \method_exists($this->brainClient, 'isEnrolled')
            && $this->brainClient->isEnrolled();
    }
}
