<?php

namespace VNSPO\Services\Cloud;

defined('ABSPATH') || exit;

/**
 * Server-to-server client for the optional VN-Nexus Edge recommendation API.
 * Credentials stay in WordPress options and are never exposed to browser code.
 */
class BrainClient
{
    private const CREDENTIAL_OPTION = 'vnspeed_edge_site_credential';
    private const SHARING_CONSENT_OPTION = 'vnspeed_edge_sharing_consent';
    private const METRICS_CONSENT_OPTION = 'vnspeed_edge_metrics_consent';
    private const ASSET_CONSENT_OPTION = 'vnspeed_edge_asset_consent';
    private const AI_CONSENT_OPTION = 'vnspeed_edge_ai_consent';
    private const POLICY_TTL = 21600;
    private const EDGE_FALLBACK_TRANSIENT = 'vnspeed_edge_fallback_until';
    private const EDGE_FALLBACK_TTL = 300;

    private string $apiBase;
    private string $assetBase;
    private PolicyStore $store;

    public function __construct(?PolicyStore $store = null)
    {
        $this->apiBase = \defined('VNSPO_BRAIN_API_URL')
            ? \rtrim(VNSPO_BRAIN_API_URL, '/')
            : 'https://edge.vn-nexus.com';
        $this->assetBase = \defined('VNSPO_ASSET_CDN_URL')
            ? \rtrim(VNSPO_ASSET_CDN_URL, '/')
            : $this->apiBase;
        $this->store = $store ?: new PolicyStore();
    }

    public function getCachedPolicy(): array
    {
        return $this->store->get();
    }

    /** Explicit admin-only Google operations. Google bearer/refresh tokens never enter WordPress. */
    public function searchConsoleRequest(string $operation, array $payload = [])
    {
        $schemas = ['status' => [], 'connect' => ['site_origin'], 'disconnect' => [], 'properties' => [], 'property' => ['property'], 'inspect' => ['url']];
        if (!isset($schemas[$operation]) || \array_diff(\array_keys($payload), $schemas[$operation]) || \array_diff($schemas[$operation], \array_keys($payload))) {
            return new \WP_Error('vnspeed_sc_invalid_request', \__('Invalid Search Console operation.', 'vn-speed-optimizer'));
        }
        foreach ($payload as $value) {
            if (!\is_string($value) || \strlen($value) > 2048) return new \WP_Error('vnspeed_sc_invalid_request', \__('Invalid Search Console input.', 'vn-speed-optimizer'));
        }
        $credential = $this->credential();
        if ('' === $credential) return new \WP_Error('vnspeed_edge_not_enrolled', \__('Pair this site with Edge before connecting Search Console.', 'vn-speed-optimizer'));
        $response = $this->remotePost($this->apiBase . '/api/v1/brain/search-console/' . $operation, [
            'timeout' => 15, 'redirection' => 0, 'blocking' => true, 'sslverify' => true, 'limit_response_size' => 65536,
            'headers' => ['Content-Type' => 'application/json', 'Authorization' => 'Bearer ' . $credential],
            'body' => \wp_json_encode((object) $payload),
        ]);
        if (\is_wp_error($response)) return new \WP_Error('vnspeed_sc_unavailable', \__('Search Console is unavailable. Local optimization continues.', 'vn-speed-optimizer'));
        $status = (int) \wp_remote_retrieve_response_code($response);
        $data = \json_decode(\wp_remote_retrieve_body($response), true);
        if (!\is_array($data) || !\in_array($status, [200, 201], true) || 1 !== ($data['contract_version'] ?? null)) {
            $code = \is_array($data) ? ($data['error'] ?? '') : '';
            $messages = [
                'search_console_disabled' => \__('Search Console is not configured on Edge yet.', 'vn-speed-optimizer'),
                'connection_required' => \__('Connect Search Console before continuing.', 'vn-speed-optimizer'),
                'connection_requires_reauthorization' => \__('Google authorization expired or was revoked. Connect again.', 'vn-speed-optimizer'),
                'site_origin_immutable' => \__('This Edge credential is bound to a different site origin. Ask the Edge operator to review the site binding.', 'vn-speed-optimizer'),
                'verified_owner_property_required' => \__('Choose a matching property where this Google account is a verified owner.', 'vn-speed-optimizer'),
                'inspection_budget_exhausted' => \__('The inspection budget is exhausted. Use cached results and retry later.', 'vn-speed-optimizer'),
            ];
            return new \WP_Error('vnspeed_sc_unavailable', $messages[$code] ?? \__('Search Console did not confirm this operation. Refresh its status and retry.', 'vn-speed-optimizer'));
        }
        // Allowlist each response. A compromised/malformed response cannot inject tokens into browser state.
        if ('connect' === $operation) {
            $launch = $data['launch_url'] ?? '';
            $base = \wp_parse_url($this->apiBase);
            $parts = \is_string($launch) ? \wp_parse_url($launch) : false;
            if (!$parts || ($parts['scheme'] ?? '') !== 'https' || ($parts['host'] ?? '') !== ($base['host'] ?? '')
                || ($parts['port'] ?? 443) !== ($base['port'] ?? 443) || isset($parts['user']) || isset($parts['pass']) || isset($parts['fragment'])
                || ($parts['path'] ?? '') !== '/api/v1/brain/search-console/oauth/launch' || !\preg_match('/^ticket=[a-f0-9]{64}$/D', $parts['query'] ?? '')) {
                return new \WP_Error('vnspeed_sc_invalid_response', \__('Edge returned an invalid authorization link.', 'vn-speed-optimizer'));
            }
            return ['contract_version' => 1, 'launch_url' => $launch, 'expires_in' => 300];
        }
        if ('status' === $operation) {
            $state = $data['status'] ?? '';
            if (!\in_array($state, ['pending', 'connected', 'reconnect_required', 'disconnected'], true)) return new \WP_Error('vnspeed_sc_invalid_response', 'Invalid connection status.');
            return ['contract_version' => 1, 'status' => $state, 'site_origin' => \is_string($data['site_origin'] ?? null) ? \substr($data['site_origin'], 0, 255) : null, 'selected_property' => \is_string($data['selected_property'] ?? null) ? \substr($data['selected_property'], 0, 512) : null];
        }
        if ('properties' === $operation) return ['contract_version' => 1, 'properties' => \array_values(\array_filter(\array_slice(\is_array($data['properties'] ?? null) ? $data['properties'] : [], 0, 100), static function ($value) { return \is_string($value) && \strlen($value) <= 512; }))];
        if ('property' === $operation) return ['contract_version' => 1, 'selected_property' => \is_string($data['selected_property'] ?? null) ? \substr($data['selected_property'], 0, 512) : null];
        if ('disconnect' === $operation) return ['contract_version' => 1, 'status' => 'disconnected', 'google_grant_revoked' => false];
        $report = ['provider' => 'google_search_console', 'indexed_version_only' => true];
        foreach (['verdict', 'coverageState', 'robotsTxtState', 'indexingState', 'lastCrawlTime', 'pageFetchState', 'crawledAs'] as $key) {
            if (\is_string($data['report'][$key] ?? null)) $report[$key] = \sanitize_text_field(\substr($data['report'][$key], 0, 300));
        }
        if (!isset($report['verdict'])) return new \WP_Error('vnspeed_sc_invalid_response', \__('Edge returned no inspection diagnostics.', 'vn-speed-optimizer'));
        $report['observed_at'] = \is_int($data['report']['observed_at'] ?? null) ? $data['report']['observed_at'] : 0;
        return ['contract_version' => 1, 'cached' => true === ($data['cached'] ?? false), 'report' => $report];
    }

    /** Read-only Google Ads reporting. The bearer/refresh token remains in Edge. */
    public function googleAdsRequest(string $operation, array $payload = [])
    {
        $allowed = ['status' => [], 'connect' => ['site_origin'], 'disconnect' => [], 'report' => ['customer_id', 'login_customer_id', 'date_range'], 'drafts' => ['customer_id', 'login_customer_id', 'date_range']];
        if (!isset($allowed[$operation]) || \array_diff(\array_keys($payload), $allowed[$operation])) {
            return new \WP_Error('vnspeed_ads_invalid_request', \__('Invalid Google Ads operation.', 'vn-speed-optimizer'));
        }
        if ('report' === $operation || 'drafts' === $operation) {
            if (!\preg_match('/^\d{10}$/D', (string) ($payload['customer_id'] ?? ''))
                || (isset($payload['login_customer_id']) && !\preg_match('/^\d{10}$/D', (string) $payload['login_customer_id']))
                || (isset($payload['date_range']) && !\in_array($payload['date_range'], ['LAST_7_DAYS', 'LAST_30_DAYS', 'LAST_90_DAYS'], true))) {
                return new \WP_Error('vnspeed_ads_invalid_request', \__('Enter a valid Google Ads customer ID and report period.', 'vn-speed-optimizer'));
            }
        } elseif ('connect' === $operation && (1 !== \count($payload) || !\is_string($payload['site_origin'] ?? null) || \strlen($payload['site_origin']) > 255)) {
            return new \WP_Error('vnspeed_ads_invalid_request', \__('Invalid Google Ads connection request.', 'vn-speed-optimizer'));
        } elseif (\array_diff(\array_keys($payload), ['customer_id', 'login_customer_id', 'date_range', 'site_origin'])) {
            return new \WP_Error('vnspeed_ads_invalid_request', \__('Invalid Google Ads input.', 'vn-speed-optimizer'));
        }
        $credential = $this->credential();
        if ('' === $credential) return new \WP_Error('vnspeed_edge_not_enrolled', \__('Pair this site with Edge before connecting Google Ads.', 'vn-speed-optimizer'));
        $response = $this->remotePost($this->apiBase . '/api/v1/brain/google-ads/' . $operation, [
            'timeout' => 15, 'redirection' => 0, 'blocking' => true, 'sslverify' => true, 'limit_response_size' => 262144,
            'headers' => ['Content-Type' => 'application/json', 'Authorization' => 'Bearer ' . $credential],
            'body' => \wp_json_encode((object) $payload),
        ]);
        if (\is_wp_error($response)) return new \WP_Error('vnspeed_ads_unavailable', \__('Google Ads is unavailable. Local optimization continues.', 'vn-speed-optimizer'));
        $status = (int) \wp_remote_retrieve_response_code($response);
        $data = \json_decode(\wp_remote_retrieve_body($response), true);
        if (!\is_array($data) || !\in_array($status, [200, 201], true) || 1 !== ($data['contract_version'] ?? null)) {
            $code = \is_array($data) ? ($data['error'] ?? '') : '';
            $messages = [
                'google_ads_disabled' => \__('Google Ads integration is not configured on Edge.', 'vn-speed-optimizer'),
                'connection_required' => \__('Connect a Google Ads account before requesting a report.', 'vn-speed-optimizer'),
                'connection_requires_reauthorization' => \__('Google Ads authorization expired or was revoked. Connect again.', 'vn-speed-optimizer'),
                'report_budget_exhausted' => \__('The Google Ads report budget is exhausted. Retry later.', 'vn-speed-optimizer'),
            ];
            return new \WP_Error('vnspeed_ads_unavailable', $messages[$code] ?? \__('Google Ads did not confirm this operation. Refresh status and retry.', 'vn-speed-optimizer'));
        }
        if ('connect' === $operation) {
            $launch = $data['launch_url'] ?? '';
            $base = \wp_parse_url($this->apiBase);
            $parts = \is_string($launch) ? \wp_parse_url($launch) : false;
            if (!$parts || ($parts['scheme'] ?? '') !== 'https' || ($parts['host'] ?? '') !== ($base['host'] ?? '')
                || ($parts['port'] ?? 443) !== ($base['port'] ?? 443) || isset($parts['user']) || isset($parts['pass']) || isset($parts['fragment'])
                || ($parts['path'] ?? '') !== '/api/v1/brain/google-ads/oauth/launch' || !\preg_match('/^ticket=[a-f0-9]{64}$/D', $parts['query'] ?? '')) {
                return new \WP_Error('vnspeed_ads_invalid_response', \__('Edge returned an invalid Google Ads authorization link.', 'vn-speed-optimizer'));
            }
            return ['contract_version' => 1, 'launch_url' => $launch, 'expires_in' => 300];
        }
        if ('status' === $operation) {
            $state = $data['status'] ?? '';
            if (!\in_array($state, ['pending', 'connected', 'reconnect_required', 'disconnected'], true)) return new \WP_Error('vnspeed_ads_invalid_response', 'Invalid Google Ads connection status.');
            return ['contract_version' => 1, 'status' => $state, 'site_origin' => \is_string($data['site_origin'] ?? null) ? \substr($data['site_origin'], 0, 255) : null];
        }
        if ('disconnect' === $operation) return ['contract_version' => 1, 'status' => 'disconnected', 'google_grant_revoked' => false];
        if ('drafts' === $operation) {
            if ('google_ads' !== ($data['provider'] ?? null) || true !== ($data['review_required'] ?? false) || !\in_array($data['generation_mode'] ?? '', ['ai', 'edge', 'rules'], true) || !\is_array($data['drafts'] ?? null)) return new \WP_Error('vnspeed_ads_invalid_response', \__('Edge returned invalid Google Ads review drafts.', 'vn-speed-optimizer'));
            $drafts = [];
            foreach (\array_slice($data['drafts'], 0, 5) as $draft) {
                if (!\is_array($draft) || !\is_int($draft['campaign_index'] ?? null) || $draft['campaign_index'] < 0 || !\in_array($draft['issue'] ?? '', ['low_ctr', 'no_conversions', 'review'], true) || true !== ($draft['review_required'] ?? false)) continue;
                $headline = \sanitize_text_field(\substr((string) ($draft['headline'] ?? ''), 0, 30));
                $description = \sanitize_text_field(\substr((string) ($draft['description'] ?? ''), 0, 90));
                $rationale = \sanitize_text_field(\substr((string) ($draft['rationale'] ?? ''), 0, 180));
                if ('' === $headline || '' === $description || '' === $rationale) continue;
                $drafts[] = ['campaign_index' => $draft['campaign_index'], 'issue' => $draft['issue'], 'headline' => $headline, 'description' => $description, 'rationale' => $rationale, 'review_required' => true];
            }
            return ['contract_version' => 1, 'provider' => 'google_ads', 'generation_mode' => $data['generation_mode'], 'review_required' => true, 'drafts' => $drafts];
        }
        if ('google_ads' !== ($data['provider'] ?? null) || true !== ($data['read_only'] ?? false) || !\is_array($data['rows'] ?? null)) return new \WP_Error('vnspeed_ads_invalid_response', \__('Edge returned an invalid Google Ads report.', 'vn-speed-optimizer'));
        $rows = [];
        foreach (\array_slice($data['rows'], 0, 100) as $row) {
            if (!\is_array($row) || !\preg_match('/^\d{1,24}$/D', (string) ($row['campaign_id'] ?? ''))) continue;
            $rows[] = [
                'campaign_id' => (string) $row['campaign_id'],
                'campaign_name' => \sanitize_text_field(\substr((string) ($row['campaign_name'] ?? ''), 0, 120)),
                'status' => \in_array($row['status'] ?? '', ['ENABLED', 'PAUSED', 'REMOVED', 'UNKNOWN'], true) ? $row['status'] : 'UNKNOWN',
                'impressions' => \preg_match('/^\d{1,20}$/D', (string) ($row['impressions'] ?? '')) ? (string) $row['impressions'] : '0',
                'clicks' => \preg_match('/^\d{1,20}$/D', (string) ($row['clicks'] ?? '')) ? (string) $row['clicks'] : '0',
                'cost_micros' => \preg_match('/^\d{1,24}$/D', (string) ($row['cost_micros'] ?? '')) ? (string) $row['cost_micros'] : '0',
                'conversions' => \is_numeric($row['conversions'] ?? null) ? \max(0, (float) $row['conversions']) : 0,
                'ctr' => \is_numeric($row['ctr'] ?? null) ? \max(0, \min(1, (float) $row['ctr'])) : 0,
                'average_cpc_micros' => \preg_match('/^\d{1,24}$/D', (string) ($row['average_cpc_micros'] ?? '')) ? (string) $row['average_cpc_micros'] : '0',
            ];
        }
        return ['contract_version' => 1, 'provider' => 'google_ads', 'read_only' => true, 'customer_id' => (string) ($data['customer_id'] ?? ''), 'date_range' => (string) ($data['date_range'] ?? ''), 'observed_at' => \is_int($data['observed_at'] ?? null) ? $data['observed_at'] : 0, 'rows' => $rows];
    }

    public function getSharingConsent(): string
    {
        $state = (string) \get_option(self::SHARING_CONSENT_OPTION, 'not_set');
        return \in_array($state, ['opted_in', 'opted_out'], true) ? $state : 'not_set';
    }

    public function getAIConsent(): bool
    {
        return (bool) \get_option(self::AI_CONSENT_OPTION, false);
    }

    public function getMetricsConsent(): bool
    {
        return (bool) \get_option(self::METRICS_CONSENT_OPTION, false);
    }

    /** Send one explicitly consented, site-level aggregate to the private Edge metrics endpoint. */
    public function sendAggregateMetrics(array $aggregate)
    {
        if (!$this->getMetricsConsent()) {
            return new \WP_Error('vnspeed_metrics_consent_required', \__('Enable anonymous metrics sharing before sending aggregate metrics.', 'vn-speed-optimizer'));
        }
        $credential = $this->credential();
        if ('' === $credential) {
            return new \WP_Error('vnspeed_edge_not_enrolled', \__('Pair this site with Cloudflare Edge before sending aggregate metrics.', 'vn-speed-optimizer'));
        }

        $allowed = ['period_start', 'plugin_version', 'lcp_ms', 'lcp_samples', 'cache_requests', 'cache_hits', 'cache_bypasses'];
        if (\array_diff(\array_keys($aggregate), $allowed) || \array_diff($allowed, \array_keys($aggregate))) {
            return new \WP_Error('vnspeed_metrics_payload_invalid', \__('The aggregate metrics payload is invalid.', 'vn-speed-optimizer'));
        }
        $today = (int) (\floor(\time() / 86400) * 86400);
        if (!\is_int($aggregate['period_start']) || $aggregate['period_start'] !== $today
            || !\is_string($aggregate['plugin_version']) || !\preg_match('/^\d{1,3}(?:\.\d{1,3}){0,2}$/D', $aggregate['plugin_version'])
            || !\is_int($aggregate['lcp_ms']) || $aggregate['lcp_ms'] < 0 || $aggregate['lcp_ms'] > 60000
            || !\is_int($aggregate['lcp_samples']) || $aggregate['lcp_samples'] < 0 || $aggregate['lcp_samples'] > 10000000
            || !\is_int($aggregate['cache_requests']) || $aggregate['cache_requests'] < 0 || $aggregate['cache_requests'] > 10000000
            || !\is_int($aggregate['cache_hits']) || $aggregate['cache_hits'] < 0 || $aggregate['cache_hits'] > $aggregate['cache_requests']
            || !\is_int($aggregate['cache_bypasses']) || $aggregate['cache_bypasses'] < 0 || $aggregate['cache_bypasses'] > 10000000
            || $aggregate['cache_hits'] + $aggregate['cache_bypasses'] > $aggregate['cache_requests']
            || (($aggregate['lcp_samples'] === 0) !== ($aggregate['lcp_ms'] === 0))) {
            return new \WP_Error('vnspeed_metrics_payload_invalid', \__('The aggregate metrics payload is invalid.', 'vn-speed-optimizer'));
        }

        $body = ['contract_version' => 1] + $aggregate;
        $response = $this->remotePost($this->apiBase . '/api/v1/brain/metrics', [
            'timeout' => 5,
            'redirection' => 0,
            'blocking' => true,
            'sslverify' => true,
            'limit_response_size' => 2048,
            'headers' => [
                'Content-Type' => 'application/json',
                'Authorization' => 'Bearer ' . $credential,
            ],
            'body' => \wp_json_encode($body),
        ]);
        if (\is_wp_error($response)) {
            return new \WP_Error('vnspeed_metrics_send_failed', \__('Cloudflare Edge could not confirm aggregate metrics delivery.', 'vn-speed-optimizer'));
        }

        $status = (int) \wp_remote_retrieve_response_code($response);
        $decoded = \json_decode((string) \wp_remote_retrieve_body($response), true);
        if (202 === $status && \is_array($decoded) && true === ($decoded['accepted'] ?? false)) {
            return true;
        }
        if (409 === $status && \is_array($decoded) && 'daily_metrics_already_received' === ($decoded['error'] ?? '')) {
            return true;
        }
        return new \WP_Error('vnspeed_metrics_send_failed', \__('Cloudflare Edge did not accept aggregate metrics.', 'vn-speed-optimizer'));
    }

    public function getAssetSharingConsent(): bool
    {
        return (bool) \get_option(self::ASSET_CONSENT_OPTION, false);
    }

    /** Patch one independently selected sharing category without overwriting its sibling or AI consent. */
    public function updateSharingConsent(string $consentField, bool $enabled, ?string $expectedRequestId = null)
    {
        $consentOptions = [
            'metrics_consent' => self::METRICS_CONSENT_OPTION,
            'assets_consent' => self::ASSET_CONSENT_OPTION,
        ];
        if (!isset($consentOptions[$consentField])) {
            return new \WP_Error('vnspeed_invalid_consent_field', \__('Choose either anonymous metrics or public asset sharing.', 'vn-speed-optimizer'));
        }
        if ('metrics_consent' === $consentField && null === $expectedRequestId) {
            $expectedRequestId = \function_exists('wp_generate_uuid4')
                ? \str_replace('-', '', (string) \wp_generate_uuid4())
                : \bin2hex(\random_bytes(16));
            \update_option('vnspeed_edge_metrics_request_id', $expectedRequestId, false);
            if (!$enabled) {
                // Local collection stops before Edge confirmation; a failed revoke stays queued.
                \update_option(self::METRICS_CONSENT_OPTION, false, false);
                \update_option('vnspeed_edge_metrics_sync_pending', true, false);
            }
        }
        $lockToken = null;
        if ('metrics_consent' === $consentField) {
            $lockToken = $this->acquireMetricsConsentLock();
            if (\is_wp_error($lockToken)) {
                return $lockToken;
            }
        }

        try {
            $metricsRequestId = 'metrics_consent' === $consentField
                ? (string) \get_option('vnspeed_edge_metrics_request_id', '')
                : '';
            if ('metrics_consent' === $consentField) {
                if (null === $expectedRequestId || !\hash_equals($expectedRequestId, $metricsRequestId)) {
                    return new \WP_Error('vnspeed_consent_superseded', \__('A newer metrics consent choice was made before this request started.', 'vn-speed-optimizer'));
                }
                if (!$enabled && !(bool) \get_option('vnspeed_edge_metrics_sync_pending', false)) {
                    // A queued revoke may have been waiting for the lock while a newer opt-in completed.
                    return [
                        'contract_version' => 2,
                        'consent_state' => $this->getSharingConsent(),
                        'metrics_consent' => $this->getMetricsConsent(),
                        'superseded' => true,
                    ];
                }
            }
            $credential = $this->credential();
            if ('' === $credential) {
                return new \WP_Error('vnspeed_edge_not_enrolled', \__('Pair this site with Cloudflare Edge before changing community sharing consent.', 'vn-speed-optimizer'));
            }

            $response = $this->remotePost($this->apiBase . '/api/v1/brain/sharing-consent', [
                'timeout' => 5,
                'blocking' => true,
                'sslverify' => true,
                'headers' => [
                    'Content-Type' => 'application/json',
                    'Authorization' => 'Bearer ' . $credential,
                ],
                'body' => \wp_json_encode(array_merge([
                    'contract_version' => 2,
                ], [$consentField => $enabled])),
            ]);

            if (\is_wp_error($response) || 200 !== (int) \wp_remote_retrieve_response_code($response)) {
                return new \WP_Error('vnspeed_sharing_consent_failed', \__('Cloudflare Edge did not confirm the sharing choice. The saved choice is unchanged.', 'vn-speed-optimizer'));
            }
            $data = \json_decode(\wp_remote_retrieve_body($response), true);
            if (!\is_array($data)) {
                return new \WP_Error('vnspeed_invalid_consent_response', \__('Cloudflare Edge returned an unsupported consent response. The saved choice is unchanged.', 'vn-speed-optimizer'));
            }
            $confirmedConsent = 'opted_in' === ($data['consent_state'] ?? '')
                ? 'opted_in'
                : ('opted_out' === ($data['consent_state'] ?? '') ? 'opted_out' : 'not_set');
            if (2 !== (int) ($data['contract_version'] ?? 0)
                || !\in_array($confirmedConsent, ['opted_in', 'opted_out'], true)
                || $enabled !== ($data[$consentField] ?? null)
            ) {
                return new \WP_Error('vnspeed_invalid_consent_response', \__('Cloudflare Edge returned an unsupported consent response. The saved choice is unchanged.', 'vn-speed-optimizer'));
            }
            if ('metrics_consent' === $consentField
                && $metricsRequestId !== (string) \get_option('vnspeed_edge_metrics_request_id', '')) {
                return new \WP_Error('vnspeed_consent_superseded', \__('A newer metrics consent choice was made while this request was in flight. Please use the latest choice.', 'vn-speed-optimizer'));
            }

            \update_option(self::SHARING_CONSENT_OPTION, $confirmedConsent, false);
            \update_option($consentOptions[$consentField], $enabled, false);
            if ('metrics_consent' === $consentField) {
                \delete_option('vnspeed_edge_metrics_sync_pending');
                \wp_clear_scheduled_hook('vnspeed_retry_metrics_revocation');
            }
            return ['contract_version' => 2, 'consent_state' => $confirmedConsent, $consentField => $enabled];
        } finally {
            if (null !== $lockToken) {
                $this->releaseMetricsConsentLock($lockToken);
            }
        }
    }

    /** Acquire a short atomic database lock so opt-in and queued opt-out cannot overtake each other. */
    private function acquireMetricsConsentLock()
    {
        $option = 'vnspeed_metrics_consent_lock';
        try {
            $token = \bin2hex(\random_bytes(16));
        } catch (\Throwable $e) {
            return new \WP_Error('vnspeed_consent_lock_unavailable', \__('Metrics consent is busy. Please try again shortly.', 'vn-speed-optimizer'));
        }
        $record = ['token' => $token, 'expires_at' => \time() + 30];
        if (\add_option($option, $record, '', 'no')) {
            return $token;
        }

        $existing = \get_option($option, false);
        if (\is_array($existing) && (int) ($existing['expires_at'] ?? 0) < \time()
            && $this->deleteMetricsConsentLockRecord($existing)) {
            if (\add_option($option, $record, '', 'no')) {
                return $token;
            }
        }
        return new \WP_Error('vnspeed_consent_busy', \__('Metrics consent is being updated. Please try again shortly.', 'vn-speed-optimizer'));
    }

    private function releaseMetricsConsentLock(string $token): void
    {
        $option = 'vnspeed_metrics_consent_lock';
        $existing = \get_option($option, false);
        if (\is_array($existing) && isset($existing['token']) && \hash_equals($token, (string) $existing['token'])) {
            $this->deleteMetricsConsentLockRecord($existing);
        }
    }

    /** Delete only the exact lock value observed, so a delayed releaser cannot remove a newer lock. */
    private function deleteMetricsConsentLockRecord(array $record): bool
    {
        global $wpdb;
        $option = 'vnspeed_metrics_consent_lock';
        if (isset($wpdb) && \is_object($wpdb) && \method_exists($wpdb, 'delete') && isset($wpdb->options)) {
            $deleted = $wpdb->delete(
                $wpdb->options,
                ['option_name' => $option, 'option_value' => \maybe_serialize($record)],
                ['%s', '%s']
            );
            if ($deleted) {
                \wp_cache_delete($option, 'options');
                return true;
            }
            return false;
        }

        // Minimal test harnesses may not provide wpdb; retain safe single-process cleanup there.
        if (\get_option($option, false) === $record) {
            return (bool) \delete_option($option);
        }
        return false;
    }

    /** Upload one administrator-selected public image/font to the shared Edge store. */
    public function uploadPublicStaticAsset(string $filePath, string $contentType, string $requestId = '')
    {
        if (!$this->getAssetSharingConsent()) {
            return new \WP_Error('vnspeed_asset_consent_required', \__('Enable community asset sharing first.', 'vn-speed-optimizer'));
        }
        $allowedTypes = ['image/jpeg', 'image/png', 'image/webp', 'image/avif', 'image/gif', 'font/woff2'];
        if (!\in_array($contentType, $allowedTypes, true)) {
            return new \WP_Error('vnspeed_asset_type_not_allowed', \__('Only public images and WOFF2 fonts can be shared.', 'vn-speed-optimizer'));
        }

        $contentRoot = \realpath(\WP_CONTENT_DIR);
        $realPath = \realpath($filePath);
        if (!$contentRoot || !$realPath || 0 !== \strpos($realPath, $contentRoot . DIRECTORY_SEPARATOR) || !\is_file($realPath) || !\is_readable($realPath)) {
            return new \WP_Error('vnspeed_asset_path_invalid', \__('The selected file must be a readable file inside wp-content.', 'vn-speed-optimizer'));
        }
        $size = \filesize($realPath);
        if (false === $size || $size < 1 || $size > 5 * 1024 * 1024) {
            return new \WP_Error('vnspeed_asset_size_invalid', \__('The selected file must be between 1 byte and 5 MiB.', 'vn-speed-optimizer'));
        }

        $credential = $this->credential();
        if ('' === $credential) {
            return new \WP_Error('vnspeed_edge_not_enrolled', \__('Pair this site with Cloudflare Edge before sharing assets.', 'vn-speed-optimizer'));
        }
        $bytes = \file_get_contents($realPath);
        $hash = \hash_file('sha256', $realPath);
        if (false === $bytes || !\is_string($hash)) {
            return new \WP_Error('vnspeed_asset_read_failed', \__('The selected asset could not be read or hashed.', 'vn-speed-optimizer'));
        }

        if ('' === $requestId) {
            $requestId = \function_exists('wp_generate_uuid4')
                ? \str_replace('-', '', \wp_generate_uuid4())
                : \bin2hex(\random_bytes(16));
        } elseif (!\preg_match('/^[a-f0-9]{32}$/D', $requestId)) {
            return new \WP_Error('vnspeed_asset_request_id_invalid', \__('The asset upload request ID is invalid.', 'vn-speed-optimizer'));
        }
        $headers = [
            'Authorization' => 'Bearer ' . $credential,
            'Content-Type' => $contentType,
            'Content-Length' => (string) \strlen($bytes),
            'X-VNSPEED-SHA256' => $hash,
            'X-VNSPEED-Asset-Attestation' => 'public-static-v1',
            'Idempotency-Key' => $requestId,
        ];
        $response = $this->remotePost($this->apiBase . '/api/v1/brain/assets', [
            'timeout' => 20,
            'blocking' => true,
            'sslverify' => true,
            'headers' => $headers,
            'body' => $bytes,
        ]);

        if (\is_wp_error($response)) {
            return new \WP_Error('vnspeed_asset_upload_failed', \__('Cloudflare Edge could not be reached. The local asset was not changed.', 'vn-speed-optimizer'));
        }
        $status = (int) \wp_remote_retrieve_response_code($response);
        $data = \json_decode(\wp_remote_retrieve_body($response), true);
        if (!\in_array($status, [200, 201], true) || !\is_array($data) || 2 !== (int) ($data['contract_version'] ?? 0) || !\hash_equals($hash, (string) ($data['asset_hash'] ?? ''))) {
            return new \WP_Error('vnspeed_asset_upload_rejected', \__('Edge did not confirm the uploaded asset hash. The local asset was not changed.', 'vn-speed-optimizer'));
        }

        return [
            'asset_hash' => $hash,
            'byte_size' => $size,
            'url' => $this->assetBase . '/api/v1/brain/assets/' . $hash,
            'duplicate' => !empty($data['duplicate']),
        ];
    }

    /** Revoke this site's ownership of one explicitly selected public asset. */
    public function revokePublicStaticAsset(string $assetHash)
    {
        $assetHash = \strtolower(\trim($assetHash));
        if (!\preg_match('/^[a-f0-9]{64}$/D', $assetHash)) {
            return new \WP_Error('vnspeed_asset_hash_invalid', \__('The selected asset could not be removed because its Edge hash is invalid.', 'vn-speed-optimizer'));
        }
        $credential = $this->credential();
        if ('' === $credential) {
            return new \WP_Error('vnspeed_edge_not_enrolled', \__('Pair this site with Cloudflare Edge before removing a shared asset.', 'vn-speed-optimizer'));
        }
        $response = $this->remotePost($this->apiBase . '/api/v1/brain/assets/revoke', [
            'timeout' => 10,
            'redirection' => 0,
            'blocking' => true,
            'sslverify' => true,
            'headers' => [
                'Authorization' => 'Bearer ' . $credential,
                'Content-Type' => 'application/json',
            ],
            'body' => \wp_json_encode(['asset_hash' => $assetHash]),
        ]);
        if (\is_wp_error($response)) {
            return new \WP_Error('vnspeed_asset_revoke_failed', \__('Edge could not confirm asset removal. The request can be retried.', 'vn-speed-optimizer'));
        }
        $data = \json_decode(\wp_remote_retrieve_body($response), true);
        if (200 !== (int) \wp_remote_retrieve_response_code($response)
            || !\is_array($data)
            || 1 !== (int) ($data['contract_version'] ?? 0)
            || !\hash_equals($assetHash, (string) ($data['asset_hash'] ?? ''))
            || true !== ($data['revoked'] ?? false)
        ) {
            return new \WP_Error('vnspeed_asset_revoke_pending', \__('Edge has not confirmed asset removal yet. Retry from Community sharing status.', 'vn-speed-optimizer'));
        }
        return ['contract_version' => 1, 'asset_hash' => $assetHash, 'revoked' => true, 'shared_object_retained' => true === ($data['shared_object_retained'] ?? false)];
    }

    public function isEnrolled(): bool
    {
        return '' !== $this->credential();
    }

    public function schedule(): void
    {
        \add_action('vnspeed_refresh_edge_policy', [$this, 'refreshPolicy']);
        \add_action('vnspo_refresh_edge_policy', [$this, 'refreshPolicy']);
        if (!\wp_next_scheduled('vnspeed_refresh_edge_policy')) {
            \wp_schedule_event(time() + 300, 'twicedaily', 'vnspeed_refresh_edge_policy');
        }
    }

    public function unschedule(): void
    {
        \wp_clear_scheduled_hook('vnspeed_refresh_edge_policy');
        \wp_clear_scheduled_hook('vnspo_refresh_edge_policy');
    }

    /**
     * Exchange an administrator-entered, one-time pairing code for a site credential.
     *
     * @return array|\WP_Error
     */
    public function enroll(string $pairingCode)
    {
        $pairingCode = \strtolower(\trim($pairingCode));
        if (!\preg_match('/^[a-f0-9]{32}$/', $pairingCode)) {
            return new \WP_Error('vnspeed_invalid_pairing_code', \__('The pairing code is invalid.', 'vn-speed-optimizer'));
        }
        if (!$this->secureStorageReady()) {
            return new \WP_Error('vnspeed_credential_storage_unavailable', \__('Secure credential storage is unavailable. Enable PHP OpenSSL and configure WordPress authentication salts before pairing.', 'vn-speed-optimizer'));
        }

        $siteRef = (string) \get_option('vnspeed_edge_site_ref', '');
        if (!\preg_match('/^[a-f0-9]{32}$/', $siteRef)) {
            $siteRef = \function_exists('wp_generate_uuid4')
                ? \str_replace('-', '', \wp_generate_uuid4())
                : \bin2hex(\random_bytes(16));
        }

        $response = $this->remotePost($this->apiBase . '/api/v1/brain/sites/enroll', [
            'timeout' => 5,
            'blocking' => true,
            'sslverify' => true,
            'headers' => ['Content-Type' => 'application/json'],
            'body' => \wp_json_encode([
                'pairing_code' => $pairingCode,
                'site_ref' => $siteRef,
                'plugin_version' => \defined('VNSPO_VERSION') ? VNSPO_VERSION : (\defined('VNSPEED_VERSION') ? VNSPEED_VERSION : '0.0.0'),
            ]),
        ]);

        if (\is_wp_error($response)) {
            return new \WP_Error('vnspeed_edge_unavailable', \__('Cloudflare Edge could not be reached. Local optimization is unchanged.', 'vn-speed-optimizer'));
        }
        if (201 !== (int) \wp_remote_retrieve_response_code($response)) {
            return new \WP_Error('vnspeed_pairing_rejected', \__('Cloudflare Edge rejected this pairing code. It may be expired or already used.', 'vn-speed-optimizer'));
        }

        $data = \json_decode(\wp_remote_retrieve_body($response), true);
        $credential = \is_array($data) ? (string) ($data['site_credential'] ?? '') : '';
        if (1 !== (int) ($data['contract_version'] ?? 0) || !\preg_match('/^vns_[a-f0-9]{64}$/', $credential)) {
            return new \WP_Error('vnspeed_invalid_edge_response', \__('Cloudflare Edge returned an unsupported response. Local optimization is unchanged.', 'vn-speed-optimizer'));
        }

        $protectedCredential = $this->encryptCredential($credential);
        if ('' === $protectedCredential) {
            return new \WP_Error('vnspeed_credential_storage_unavailable', \__('Secure credential storage is unavailable on this server. Request a new pairing code after resolving the server configuration.', 'vn-speed-optimizer'));
        }
        \update_option('vnspeed_edge_site_ref', $siteRef, false);
        \update_option(self::CREDENTIAL_OPTION, $protectedCredential, false);
        if (!\hash_equals($siteRef, (string) \get_option('vnspeed_edge_site_ref', ''))
            || !\hash_equals($protectedCredential, (string) \get_option(self::CREDENTIAL_OPTION, ''))) {
            return new \WP_Error('vnspeed_credential_storage_unavailable', \__('The site credential could not be saved securely. Request a new pairing code after resolving the server storage issue.', 'vn-speed-optimizer'));
        }
        return ['contract_version' => 1, 'enrolled' => true];
    }

    /**
     * Request a bounded policy recommendation. Failure preserves the cached policy.
     */
    public function recommend(array $signals)
    {
        if (!$this->canCallEdge()) {
            return new \WP_Error('vnspeed_edge_consent_required', \__('Enable the relevant Edge or telemetry setting before requesting remote recommendations.', 'vn-speed-optimizer'));
        }
        $credential = $this->credential();
        if ('' === $credential) {
            return new \WP_Error('vnspeed_edge_not_enrolled', \__('This site is not paired with Cloudflare Edge.', 'vn-speed-optimizer'));
        }
        if ((int) \get_transient(self::EDGE_FALLBACK_TRANSIENT) > \time()) {
            return $this->store->get();
        }

        $body = [
            'contract_version' => 1,
            'signals' => $this->sanitizeSignals($signals),
        ];
        $requestId = \function_exists('wp_generate_uuid4')
            ? \str_replace('-', '', \wp_generate_uuid4())
            : \bin2hex(\random_bytes(16));
        $requestId = \substr($requestId, 0, 80);

        $response = $this->remotePost($this->apiBase . '/api/speed/recommendations', [
            'timeout' => 2,
            'blocking' => true,
            'sslverify' => true,
            'headers' => [
                'Content-Type' => 'application/json',
                'Authorization' => 'Bearer ' . $credential,
                'X-VNSPEED-Timestamp' => (string) \time(),
                'X-VNSPEED-Request-ID' => $requestId,
            ],
            'body' => \wp_json_encode($body),
        ]);

        if (\is_wp_error($response)) {
            \set_transient(self::EDGE_FALLBACK_TRANSIENT, \time() + self::EDGE_FALLBACK_TTL, self::EDGE_FALLBACK_TTL);
            return $this->store->get();
        }

        $edgeMode = (string) \wp_remote_retrieve_header($response, 'x-edge-mode');
        $status = (int) \wp_remote_retrieve_response_code($response);
        if ('fallback-origin' === \strtolower($edgeMode) || $status >= 500) {
            \set_transient(self::EDGE_FALLBACK_TRANSIENT, \time() + self::EDGE_FALLBACK_TTL, self::EDGE_FALLBACK_TTL);
            return $this->store->get();
        }

        if (200 !== $status) {
            return $this->store->get();
        }
        \delete_transient(self::EDGE_FALLBACK_TRANSIENT);
        $data = \json_decode(\wp_remote_retrieve_body($response), true);
        if (!\is_array($data) || 1 !== (int) ($data['contract_version'] ?? 0) || !\is_array($data['policy'] ?? null)) {
            return $this->store->get();
        }

        $policy = $data['policy'];
        $policy['recommendations'] = $this->sanitizeRecommendations($policy['recommendations'] ?? []);
        $policy['script_exclusions'] = $this->sanitizeScriptExclusions(
            $policy['script_exclusions'] ?? [],
            $body['signals']['script_inventory'] ?? []
        );
        // Delay is an optional optimization, so a site-specific dependency
        // that Edge flags as interaction-sensitive must stay eligible to run
        // normally. Only handles present in the sanitized local inventory can
        // reach this cached frontend policy.
        $policy['delay_js_exclusions'] = \array_column($policy['script_exclusions'], 'handle');
        $this->store->put($policy, isset($data['ttl']) ? (int) $data['ttl'] : self::POLICY_TTL);
        return $this->store->get();
    }

    /** Revoke the site credential remotely before removing its local copy. */
    public function revoke(): bool
    {
        $credential = $this->credential();
        if ('' === $credential) {
            return true;
        }

        $response = $this->remotePost($this->apiBase . '/api/v1/brain/sites/revoke', [
            'timeout' => 3,
            'blocking' => true,
            'sslverify' => true,
            'headers' => [
                'Content-Type' => 'application/json',
                'Authorization' => 'Bearer ' . $credential,
            ],
            'body' => '{}',
        ]);
        if (\is_wp_error($response) || !\in_array((int) \wp_remote_retrieve_response_code($response), [200, 204], true)) {
            return false;
        }

        \delete_option(self::CREDENTIAL_OPTION);
        \delete_option('vnspo_edge_policy');
        \delete_option(self::SHARING_CONSENT_OPTION);
        \delete_option(self::METRICS_CONSENT_OPTION);
        \delete_option(self::ASSET_CONSENT_OPTION);
        \delete_option(self::AI_CONSENT_OPTION);
        \delete_option('vnspeed_shared_asset_map');
        return true;
    }

    public function disconnectLocally(): void
    {
        \delete_option(self::CREDENTIAL_OPTION);
        \delete_option('vnspo_edge_policy');
        \delete_option(self::SHARING_CONSENT_OPTION);
        \delete_option(self::METRICS_CONSENT_OPTION);
        \delete_option(self::ASSET_CONSENT_OPTION);
        \delete_option(self::AI_CONSENT_OPTION);
        \delete_option('vnspeed_shared_asset_map');
    }

    public function refreshPolicy(): array
    {
        return $this->evaluate($this->buildPolicySignals(), 'cron');
    }

    public function maybeRefreshAsync(): void
    {
        if (!$this->canCallEdge() || !$this->isEnrolled() || !$this->store->isExpired()) {
            return;
        }
        if (!\wp_next_scheduled('vnspeed_refresh_edge_policy')) {
            \wp_schedule_single_event(time() + 60, 'vnspeed_refresh_edge_policy');
        }
    }

    /**
     * Backward-compatible method used by legacy review callers.
     */
    public function evaluate(array $payload, string $reason = 'background'): array
    {
        if (!$this->canCallEdge() || !$this->isEnrolled()) {
            return $this->store->get();
        }

        $signals = $this->buildPolicySignals();
        $metrics = $payload['metrics'] ?? $payload['telemetry'] ?? [];
        if (\is_array($metrics)) {
            $signals['metrics'] = $metrics;
        }
        if (isset($payload['diagnostics']) && \is_array($payload['diagnostics'])) {
            $signals['diagnostics'] = $payload['diagnostics'];
        }
        $policy = $this->recommend($signals);
        if (!\is_array($policy)) {
            return $this->store->get();
        }

        // Legacy callers treat ai_rules as an informational snapshot and store it
        // for the administrator; it does not apply arbitrary remote settings.
        $policy['ai_rules'] = $policy['recommendations'] ?? [];
        return $policy;
    }

    public function recommendAutopilot(array $metrics, array $diagnostics = []): array
    {
        $policy = $this->evaluate(['metrics' => $metrics, 'diagnostics' => $diagnostics], 'autopilot');
        $recommendations = $policy['recommendations'] ?? [];
        if (!\is_array($recommendations)) {
            return [];
        }

        // Bridge only recommendations with exact, pre-existing safe local keys.
        $safeFixes = [
            'critical_css' => ['fix' => 'critical_css_enabled', 'value' => true],
            'defer_js' => ['fix' => 'defer_non_critical', 'value' => true],
        ];
        $mapped = [];
        foreach ($recommendations as $recommendation) {
            if (!\is_array($recommendation)) {
                continue;
            }
            $option = (string) ($recommendation['option'] ?? '');
            if (!isset($safeFixes[$option])) {
                continue;
            }
            $mapped[] = $safeFixes[$option] + [
                'reason' => \sanitize_text_field((string) ($recommendation['reason'] ?? '')),
            ];
        }
        return $mapped;
    }

    /** Use a site-neutral user agent; WordPress's default includes the site URL. */
    private function remotePost(string $url, array $args)
    {
        $version = \defined('VNSPO_VERSION') ? (string) VNSPO_VERSION : (\defined('VNSPEED_VERSION') ? (string) VNSPEED_VERSION : '1.2.2');
        $args['user-agent'] = 'VN-Speed-Optimizer/' . $version;
        return \wp_remote_post($url, $args);
    }

    private function canCallEdge(): bool
    {
        if (\defined('VNSPO_DISABLE_EDGE_BRAIN') && VNSPO_DISABLE_EDGE_BRAIN) {
            return false;
        }
        return $this->getAIConsent();
    }

    private function credential(): string
    {
        $stored = (string) \get_option(self::CREDENTIAL_OPTION, '');
        if ('' === $stored || 0 !== \strpos($stored, 'v1.')) {
            return '';
        }
        $credential = $this->decryptCredential($stored);
        return \preg_match('/^vns_[a-f0-9]{64}$/', $credential) ? $credential : '';
    }

    private function encryptCredential(string $credential): string
    {
        if (!\function_exists('openssl_encrypt') || !\function_exists('wp_salt')) {
            return '';
        }
        try {
            $iv = \random_bytes(12);
            $tag = '';
            $salt = (string) \wp_salt('auth');
            if (\strlen($salt) < 32) {
                return '';
            }
            $key = \hash('sha256', $salt, true);
            $ciphertext = \openssl_encrypt($credential, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag, 'vnspeed-edge-credential-v1', 16);
            if (!\is_string($ciphertext) || 16 !== \strlen($tag)) {
                return '';
            }
            return 'v1.' . \base64_encode($iv) . '.' . \base64_encode($tag) . '.' . \base64_encode($ciphertext);
        } catch (\Throwable $error) {
            return '';
        }
    }

    private function decryptCredential(string $stored): string
    {
        if (!\function_exists('openssl_decrypt') || !\function_exists('wp_salt')) {
            return '';
        }
        $parts = \explode('.', $stored);
        if (4 !== \count($parts) || 'v1' !== $parts[0]) {
            return '';
        }
        $iv = \base64_decode($parts[1], true);
        $tag = \base64_decode($parts[2], true);
        $ciphertext = \base64_decode($parts[3], true);
        if (!\is_string($iv) || 12 !== \strlen($iv) || !\is_string($tag) || 16 !== \strlen($tag) || !\is_string($ciphertext)) {
            return '';
        }
        $salt = (string) \wp_salt('auth');
        if (\strlen($salt) < 32) {
            return '';
        }
        $key = \hash('sha256', $salt, true);
        $credential = \openssl_decrypt($ciphertext, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag, 'vnspeed-edge-credential-v1');
        return \is_string($credential) ? $credential : '';
    }

    private function secureStorageReady(): bool
    {
        if (!\function_exists('openssl_encrypt') || !\function_exists('wp_salt')) {
            return false;
        }
        return \strlen((string) \wp_salt('auth')) >= 32;
    }

    private function buildPolicySignals(): array
    {
        $enabled = \get_option('vnspo_options', []);
        $enabled = \is_array($enabled) ? $enabled : [];
        $features = [];
        $featureMap = [
            'page_cache' => ['page_cache_enabled', 'html_cache_headers'],
            'browser_cache' => ['browser_cache_immutable'],
            'gzip' => ['gzip_compression'],
            'lazyload' => ['lazy_load_images'],
            'image_optimization' => ['webp_conversion', 'image_optimization'],
            'critical_css' => ['critical_css_enabled'],
            'defer_js' => ['defer_js'],
            'database_cleanup' => ['database_cleanup'],
        ];
        foreach ($featureMap as $feature => $keys) {
            foreach ($keys as $key) {
                if (!empty($enabled[$key]) || (bool) \get_option('vnspo_' . $key, false)) {
                    $features[] = $feature;
                    break;
                }
            }
        }

        $history = \get_option('vnspo_perf_history', []);
        $latest = \is_array($history) && $history ? \end($history) : [];
        $latest = \is_array($latest) ? $latest : [];
        $metrics = [];
        foreach (['ttfb_ms', 'lcp_ms', 'inp_ms', 'cls'] as $key) {
            if (isset($latest[$key]) && \is_numeric($latest[$key])) {
                $metrics[$key] = (float) $latest[$key];
            }
        }

        $signals = [
            'plugin_version' => \defined('VNSPEED_VERSION') ? VNSPEED_VERSION : '0.0.0',
            'wordpress_version' => (string) \get_bloginfo('version'),
            'php_version' => PHP_VERSION,
            'enabled_features' => \array_values(\array_unique($features)),
            'metrics' => $metrics,
        ];

        // Hash the active plugin set locally. Raw plugin slugs and file paths
        // stay on the site; Edge receives only a stable 64-character digest.
        $activePlugins = \get_option('active_plugins', []);
        $activePlugins = \is_array($activePlugins) ? $activePlugins : [];
        if (\function_exists('is_multisite') && \is_multisite() && \function_exists('get_site_option')) {
            $networkPlugins = \get_site_option('active_sitewide_plugins', []);
            if (\is_array($networkPlugins)) {
                $activePlugins = \array_merge($activePlugins, \array_keys($networkPlugins));
            }
        }
        $activePlugins = \array_values(\array_unique(\array_filter($activePlugins, static function ($plugin) {
            return \is_string($plugin) && '' !== $plugin && \strlen($plugin) <= 255;
        })));
        \sort($activePlugins, SORT_STRING);
        $signals['active_plugins_hash'] = \hash('sha256', \implode("\n", $activePlugins));

        if (\function_exists('wp_get_theme')) {
            $theme = \wp_get_theme();
            if (\is_object($theme) && \method_exists($theme, 'get_stylesheet') && \method_exists($theme, 'get')) {
                $stylesheet = \sanitize_key((string) $theme->get_stylesheet());
                $themeVersion = (string) $theme->get('Version');
                if ('' !== $stylesheet && \preg_match('/^[a-z0-9_-]{1,64}$/', $stylesheet)
                    && \preg_match('/^[A-Za-z0-9._+-]{1,32}$/', $themeVersion)) {
                    // Only a one-way fingerprint leaves the site; never send a custom theme slug.
                    $signals['theme_hash'] = \hash('sha256', $stylesheet . ':' . $themeVersion);
                }
            }
        }

        return $signals;
    }

    private function sanitizeSignals(array $signals): array
    {
        $allowed = ['plugin_version', 'wordpress_version', 'php_version', 'active_plugins_hash', 'theme_hash', 'enabled_features', 'metrics', 'script_inventory', 'diagnostics'];
        $signals = \array_intersect_key($signals, \array_flip($allowed));
        if (isset($signals['active_plugins_hash']) && (!\is_string($signals['active_plugins_hash']) || !\preg_match('/^[a-f0-9]{64}$/', $signals['active_plugins_hash']))) {
            unset($signals['active_plugins_hash']);
        }
        if (isset($signals['theme_hash']) && (!\is_string($signals['theme_hash']) || !\preg_match('/^[a-f0-9]{64}$/', $signals['theme_hash']))) {
            unset($signals['theme_hash']);
        }
        if (!isset($signals['enabled_features']) || !\is_array($signals['enabled_features'])) {
            $signals['enabled_features'] = [];
        }
        if (!isset($signals['metrics']) || !\is_array($signals['metrics'])) {
            $signals['metrics'] = [];
        }
        $metricAliases = [
            'ttfb_ms' => 'ttfb_ms',
            'ttfb' => 'ttfb_ms',
            'lcp_ms' => 'lcp_ms',
            'lcp' => 'lcp_ms',
            'inp_ms' => 'inp_ms',
            'inp' => 'inp_ms',
            'cls' => 'cls',
        ];
        $metrics = [];
        foreach ($metricAliases as $source => $target) {
            if (isset($signals['metrics'][$source]) && \is_numeric($signals['metrics'][$source])) {
                $value = (float) $signals['metrics'][$source];
                if ($value >= 0 && $value <= 120000) {
                    $metrics[$target] = $value;
                }
            }
        }
        $signals['metrics'] = $metrics;
        if (!isset($signals['script_inventory'])) {
            $signals['script_inventory'] = \get_transient('vnspo_script_dependency_inventory');
        }
        $signals['script_inventory'] = $this->sanitizeScriptInventory($signals['script_inventory']);
        if (!$signals['script_inventory']) {
            unset($signals['script_inventory']);
        }
        if (isset($signals['diagnostics'])) {
            $signals['diagnostics'] = $this->sanitizeDiagnostics($signals['diagnostics']);
            if (!$signals['diagnostics']) {
                unset($signals['diagnostics']);
            }
        }
        return $signals;
    }

    private function sanitizeDiagnostics($diagnostics): array
    {
        if (!\is_array($diagnostics) || \array_diff(\array_keys($diagnostics), ['image', 'long_tasks', 'script_loads', 'bypass_signals'])) {
            return [];
        }

        $clean = [];
        $image = $diagnostics['image'] ?? [];
        if (\is_array($image) && !\array_diff(\array_keys($image), ['tag', 'width', 'height', 'loading', 'decoding', 'fetchpriority'])) {
            $tag = \strtoupper((string) ($image['tag'] ?? 'UNKNOWN'));
            $loading = \strtolower((string) ($image['loading'] ?? ''));
            $decoding = \strtolower((string) ($image['decoding'] ?? ''));
            $priority = \strtolower((string) ($image['fetchpriority'] ?? ''));
            if (\in_array($tag, ['IMG', 'VIDEO', 'DIV', 'UNKNOWN'], true)
                && \in_array($loading, ['lazy', 'eager', ''], true)
                && \in_array($decoding, ['async', 'sync', 'auto', ''], true)
                && \in_array($priority, ['high', 'low', 'auto', ''], true)) {
                $clean['image'] = [
                    'tag' => $tag,
                    'width' => \is_numeric($image['width'] ?? null) ? \max(0, \min(50000, (int) $image['width'])) : 0,
                    'height' => \is_numeric($image['height'] ?? null) ? \max(0, \min(50000, (int) $image['height'])) : 0,
                    'loading' => $loading,
                    'decoding' => $decoding,
                    'fetchpriority' => $priority,
                ];
            }
        }

        $tasks = $diagnostics['long_tasks'] ?? [];
        if (\is_array($tasks) && !\array_diff(\array_keys($tasks), ['count', 'max_ms', 'total_ms', 'blocking_ms', 'supported'])) {
            $clean['long_tasks'] = [
                'count' => \is_numeric($tasks['count'] ?? null) ? \max(0, \min(1000, (int) $tasks['count'])) : 0,
                'max_ms' => \is_numeric($tasks['max_ms'] ?? null) ? \round(\max(0, \min(60000, (float) $tasks['max_ms'])), 2) : 0,
                'total_ms' => \is_numeric($tasks['total_ms'] ?? null) ? \round(\max(0, \min(60000, (float) $tasks['total_ms'])), 2) : 0,
                'blocking_ms' => \is_numeric($tasks['blocking_ms'] ?? null) ? \round(\max(0, \min(60000, (float) $tasks['blocking_ms'])), 2) : 0,
                'supported' => ($tasks['supported'] ?? false) === true,
            ];
        }

        $scriptLoads = $diagnostics['script_loads'] ?? [];
        if (\is_array($scriptLoads)) {
            $cleanLoads = [];
            foreach (\array_slice($scriptLoads, 0, 12) as $item) {
                if (!\is_array($item) || \array_diff(\array_keys($item), ['handle', 'duration_ms', 'transfer_bytes'])) continue;
                $handle = $item['handle'] ?? '';
                $duration = $item['duration_ms'] ?? null;
                $bytes = $item['transfer_bytes'] ?? null;
                if (!\is_string($handle) || !\preg_match('/^[a-z0-9_-]{1,64}$/D', $handle)
                    || !\is_numeric($duration) || !\is_finite((float) $duration) || $duration < 0 || $duration > 120000
                    || !\is_numeric($bytes) || !\is_finite((float) $bytes) || $bytes < 0 || $bytes > 50000000) continue;
                $cleanLoads[$handle] = [
                    'handle' => $handle,
                    'duration_ms' => \round((float) $duration, 2),
                    'transfer_bytes' => (int) $bytes,
                ];
            }
            if ($cleanLoads) $clean['script_loads'] = \array_values($cleanLoads);
        }

        $bypass = $diagnostics['bypass_signals'] ?? [];
        if (\is_array($bypass) && !\array_diff(\array_keys($bypass), ['query_present', 'cookie_categories'])) {
            $categories = \is_array($bypass['cookie_categories'] ?? null) ? $bypass['cookie_categories'] : [];
            $categories = \array_values(\array_unique(\array_filter($categories, static function ($value) {
                return \is_string($value) && \in_array($value, ['wordpress_auth', 'commerce', 'comment'], true);
            })));
            $clean['bypass_signals'] = [
                'query_present' => ($bypass['query_present'] ?? false) === true,
                'cookie_categories' => $categories,
            ];
        }
        return $clean;
    }

    private function sanitizeScriptInventory($inventory): array
    {
        if (!\is_array($inventory) || \count($inventory) > 20) {
            return [];
        }
        $clean = [];
        foreach ($inventory as $entry) {
            if (!\is_array($entry) || \array_diff(\array_keys($entry), ['handle', 'kind', 'dependencies'])
                || !\preg_match('/^[a-z0-9_-]{1,64}$/D', (string) ($entry['handle'] ?? ''))
                || !\in_array($entry['kind'] ?? '', ['wordpress_core', 'first_party', 'third_party'], true)
                || !\is_array($entry['dependencies'] ?? null) || \count($entry['dependencies']) > 12) {
                return [];
            }
            $dependencies = [];
            foreach ($entry['dependencies'] as $dependency) {
                if (!\is_string($dependency) || !\preg_match('/^[a-z0-9_-]{1,64}$/D', $dependency)) {
                    return [];
                }
                $dependencies[] = $dependency;
            }
            $clean[] = [
                'handle' => $entry['handle'],
                'kind' => $entry['kind'],
                'dependencies' => \array_values(\array_unique($dependencies)),
            ];
        }
        $handles = \array_column($clean, 'handle');
        if (\count(\array_unique($handles)) !== \count($handles)) {
            return [];
        }
        foreach ($clean as $entry) {
            if (\array_diff($entry['dependencies'], $handles)) {
                return [];
            }
        }
        return $clean;
    }

    private function sanitizeScriptExclusions($exclusions, array $inventory): array
    {
        if (!\is_array($exclusions)) {
            return [];
        }
        $known = \array_fill_keys(\array_column($inventory, 'handle'), true);
        $clean = [];
        foreach (\array_slice($exclusions, 0, 20) as $item) {
            if (!\is_array($item) || !\is_string($item['handle'] ?? null) || !isset($known[$item['handle']])) {
                continue;
            }
            $clean[$item['handle']] = [
                'handle' => $item['handle'],
                'reason' => \sanitize_text_field(\substr((string) ($item['reason'] ?? ''), 0, 240)),
            ];
        }
        return \array_values($clean);
    }

    private function sanitizeRecommendations($recommendations): array
    {
        if (!\is_array($recommendations)) {
            return [];
        }
        $allowed = ['page_cache', 'browser_cache', 'gzip', 'lazyload', 'image_optimization', 'critical_css', 'defer_js', 'database_cleanup', 'cdn', 'object_cache'];
        $clean = [];
        foreach (\array_slice($recommendations, 0, 12) as $item) {
            if (!\is_array($item) || !\in_array($item['option'] ?? '', $allowed, true)) {
                continue;
            }
            $clean[] = [
                'option' => (string) $item['option'],
                'priority' => \in_array($item['priority'] ?? '', ['low', 'medium', 'high'], true) ? $item['priority'] : 'low',
                'reason' => \sanitize_text_field((string) ($item['reason'] ?? '')),
            ];
        }
        return $clean;
    }

    /**
     * Purge cache at Edge Router for specified URLs with optional background prewarm.
     *
     * @param string[] $urls
     * @param bool $prewarm
     * @return bool|array
     */
    public function purgeEdgeCache(array $urls, bool $prewarm = true)
    {
        $credential = $this->credential();
        if ('' === $credential || !$this->isEnrolled()) {
            return false;
        }

        $validUrls = [];
        foreach ($urls as $url) {
            if (\is_string($url) && '' !== $url && \strlen($url) <= 2048) {
                $validUrls[] = \esc_url_raw($url);
            }
        }

        if (empty($validUrls)) {
            return false;
        }

        $response = $this->remotePost($this->apiBase . '/api/v1/brain/cache/purge', [
            'timeout' => 5,
            'redirection' => 0,
            'blocking' => true,
            'sslverify' => true,
            'limit_response_size' => 16384,
            'headers' => [
                'Content-Type' => 'application/json',
                'Authorization' => 'Bearer ' . $credential,
            ],
            'body' => \wp_json_encode([
                'urls' => \array_slice($validUrls, 0, 50),
                'prewarm' => $prewarm,
            ]),
        ]);

        if (\is_wp_error($response)) {
            return false;
        }

        $code = (int) \wp_remote_retrieve_response_code($response);
        if ($code !== 200) {
            return false;
        }

        $body = \json_decode(\wp_remote_retrieve_body($response), true);
        return \is_array($body) && !empty($body['success']) ? $body : false;
    }
}
