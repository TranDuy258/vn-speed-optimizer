<?php

namespace VNSPO\Services\Admin;

use VNSPO\Services\Cloud\BrainClient;

defined('ABSPATH') || exit;

/** Admin-selected public media sharing over a bounded server-side cron queue. */
class PublicAssetSharing
{
    private const OPTION = 'vnspeed_public_assets';
    private const LOCK_OPTION = 'vnspeed_public_assets_lock';
    private const CRON_HOOK = 'vnspeed_upload_public_assets';
    private const CONSENT_SYNC_OPTION = 'vnspeed_public_assets_consent_sync';
    private const MAX_ASSETS = 30;
    private const MAX_FILE_BYTES = 5 * 1024 * 1024;
    private const MAX_ATTEMPTS = 8;
    private const LOCK_TTL = 600;

    private $client;
    private $clock;

    public function __construct($client = null, ?callable $clock = null)
    {
        $this->client = $client ?: new BrainClient();
        $this->clock = $clock ?: static function () { return \time(); };
    }

    public function boot(): void
    {
        \add_action('wp_ajax_vnspeed_save_public_assets', [$this, 'ajaxSaveSelection']);
        \add_action('wp_ajax_vnspeed_remove_public_asset', [$this, 'ajaxRemoveAsset']);
        \add_action('wp_ajax_vnspeed_retry_public_asset', [$this, 'ajaxRetryAsset']);
        \add_action('wp_ajax_vnspeed_stop_public_asset_sharing', [$this, 'ajaxStopSharing']);
        \add_action(self::CRON_HOOK, [$this, 'runBatch'], 100);
        \add_action('admin_menu', [$this, 'registerSubmenu'], 20);
        \add_action('admin_enqueue_scripts', [$this, 'enqueueAssets']);
        \add_action('update_option_vnspeed_edge_asset_consent', [$this, 'onConsentChanged'], 10, 2);
        \add_action('add_option_vnspeed_edge_asset_consent', [$this, 'onConsentAdded'], 10, 2);
        \add_action('vnspeed_queue_asset_consent_revocation', [$this, 'queueConsentRevocation']);
    }

    public function registerSubmenu(): void
    {
        \add_submenu_page('vn-speed-optimizer', \__('Community assets', 'vn-speed-optimizer'), \__('Community assets', 'vn-speed-optimizer'), 'manage_options', 'vnspo-public-assets', [$this, 'renderAssetsPage']);
    }

    public function enqueueAssets($hook): void
    {
        if ('vn-speed-optimizer_page_vnspo-public-assets' !== $hook) return;
        \wp_enqueue_media();
        $version = \defined('VNSPO_VERSION') ? VNSPO_VERSION : (\defined('VNSPEED_VERSION') ? VNSPEED_VERSION : '1.2.2');
        $baseUrl = \defined('VNSPO_PLUGIN_URL') ? VNSPO_PLUGIN_URL : (\defined('VNSPEED_PLUGIN_URL') ? VNSPEED_PLUGIN_URL : '');
        \wp_enqueue_script(
            'vnspo-public-assets',
            $baseUrl . 'assets/community-assets.js',
            ['jquery', 'media-editor', 'media-views'],
            $version,
            true
        );
        \wp_localize_script('vnspo-public-assets', 'vnspoPublicAssets', [
            'ajaxUrl' => \admin_url('admin-ajax.php'),
            'nonce' => \wp_create_nonce('vnspo_public_assets'),
            'assets' => $this->selectedAssets(),
            'strings' => [
                'title' => \__('Community asset sharing', 'vn-speed-optimizer'),
                'description' => \__('Choose public images or WOFF2 fonts. Each file is shared only after you confirm that it is public and may be redistributed.', 'vn-speed-optimizer'),
                'choose' => \__('Choose media', 'vn-speed-optimizer'),
                'save' => \__('Save selected files', 'vn-speed-optimizer'),
                'rights' => \__('I confirm this file is public and I have permission to redistribute it.', 'vn-speed-optimizer'),
                'remove' => \__('Remove from community', 'vn-speed-optimizer'),
                'retry' => \__('Retry', 'vn-speed-optimizer'),
                'empty' => \__('No files selected.', 'vn-speed-optimizer'),
                'saved' => \__('Selection saved. Uploads run in small background batches.', 'vn-speed-optimizer'),
                'peerUnavailable' => \__('Peer delivery is unavailable until a verified origin ownership challenge is implemented.', 'vn-speed-optimizer'),
                'consentOff' => \__('Asset sharing is off. New uploads are stopped; selected shared assets are queued for Edge revocation.', 'vn-speed-optimizer'),
                'loading' => \__('Loading selected files…', 'vn-speed-optimizer'),
                'stopSharing' => \__('Stop sharing now', 'vn-speed-optimizer'),
                'retryOptOut' => \__('Retry Edge opt-out', 'vn-speed-optimizer'),
                'remotePending' => \__('Local sharing is off. Edge confirmation is pending; cleanup retries in the background.', 'vn-speed-optimizer'),
            ],
            'consentEnabled' => $this->assetConsentEnabled(),
            'consentSync' => $this->consentSyncState(),
        ]);
    }

    public function renderAssetsPage(): void
    {
        if (!\current_user_can('manage_options')) return;
        echo '<div class="wrap"><h1>' . \esc_html(\__('Community assets', 'vn-speed-optimizer')) . '</h1>';
        echo '<p>' . \esc_html(\__('Only files you select in the Media Library are considered. Confirm redistribution rights for every file. Uploads run in bounded low-priority background jobs.', 'vn-speed-optimizer')) . '</p>';
        echo '<p>' . \esc_html(\__('Peer delivery is unavailable until a verified origin ownership challenge is implemented.', 'vn-speed-optimizer')) . '</p>';
        echo '<div id="vnspo-public-assets" aria-live="polite"></div></div>';
    }

    public function ajaxSaveSelection()
    {
        if (!$this->authorizedRequest()) return $this->jsonError(\__('You are not allowed to manage community assets.', 'vn-speed-optimizer'), 403);
        if (false === \check_ajax_referer('vnspo_public_assets', 'nonce', false)) return $this->jsonError(\__('The security token expired. Reload this page and try again.', 'vn-speed-optimizer'), 403);
        $lock = $this->acquireMutationLock();
        if ('' === $lock) return $this->jsonError(\__('A background asset job is running. Retry this change in a moment.', 'vn-speed-optimizer'), 409);
        try {

        $ids = isset($_POST['attachment_ids']) ? (array) \wp_unslash($_POST['attachment_ids']) : [];
        $rights = isset($_POST['rights_confirmed']) ? (array) \wp_unslash($_POST['rights_confirmed']) : [];
        $ids = \array_values(\array_unique(\array_filter(\array_map('absint', $ids))));
        if (\count($ids) > self::MAX_ASSETS) return $this->lockedJsonError($lock, \__('Select no more than 30 files at a time.', 'vn-speed-optimizer'), 400);

        $previous = $this->selectedAssets();
        $selection = [];
        foreach ($ids as $attachmentId) {
            if ('1' !== (string) ($rights[$attachmentId] ?? '')) {
                return $this->lockedJsonError($lock, \__('Confirm public redistribution rights for every selected file.', 'vn-speed-optimizer'), 400);
            }
            $attachment = $this->inspectAttachment($attachmentId);
            if (\is_wp_error($attachment)) return $this->lockedJsonError($lock, $attachment->get_error_message(), 400);

            $old = $previous[$attachmentId] ?? [];
            $selection[$attachmentId] = \array_merge($old, [
                'attachment_id' => $attachmentId,
                'title' => $attachment['title'],
                'mime' => $attachment['mime'],
                'byte_size' => $attachment['size'],
                'content_hash' => $attachment['sha256'],
                'status' => !empty($old['asset_hash']) ? ($old['status'] ?? 'uploaded') : (\in_array($old['status'] ?? '', ['uploading', 'uploading_cancelled'], true) ? $old['status'] : 'queued'),
                'rights_confirmed' => true,
                'confirmed_at' => !empty($old['confirmed_at']) ? (int) $old['confirmed_at'] : $this->now(),
                'attempts' => (int) ($old['attempts'] ?? 0),
                'next_attempt' => (int) ($old['next_attempt'] ?? 0),
                'last_error' => (string) ($old['last_error'] ?? ''),
            ]);
        }

        foreach ($previous as $attachmentId => $asset) {
            if (isset($selection[$attachmentId])) continue;
            if (!empty($asset['asset_hash'])) {
                $asset['status'] = 'revoking';
                $asset['attempts'] = 0;
                $asset['next_attempt'] = 0;
                $asset['last_error'] = '';
                $selection[$attachmentId] = $asset;
            } elseif ('uploading' === ($asset['status'] ?? '')) {
                $asset['status'] = 'uploading_cancelled';
                $selection[$attachmentId] = $asset;
            }
        }
        \update_option(self::OPTION, $selection, false);
        $this->scheduleBatch();
        return $this->lockedJsonSuccess($lock, ['assets' => $this->selectedAssets()]);
        } finally {
            $this->releaseLock($lock);
        }
    }

    public function ajaxRemoveAsset()
    {
        if (!$this->authorizedRequest()) return $this->jsonError(\__('You are not allowed to manage community assets.', 'vn-speed-optimizer'), 403);
        if (false === \check_ajax_referer('vnspo_public_assets', 'nonce', false)) return $this->jsonError(\__('The security token expired. Reload this page and try again.', 'vn-speed-optimizer'), 403);
        $lock = $this->acquireMutationLock();
        if ('' === $lock) return $this->jsonError(\__('A background asset job is running. Retry this change in a moment.', 'vn-speed-optimizer'), 409);
        try {
        $attachmentId = isset($_POST['attachment_id']) ? \absint(\wp_unslash($_POST['attachment_id'])) : 0;
        $assets = $this->selectedAssets();
        if (!$attachmentId || !isset($assets[$attachmentId])) return $this->lockedJsonError($lock, \__('That selected file was not found.', 'vn-speed-optimizer'), 404);
        $asset = $assets[$attachmentId];
        if (empty($asset['asset_hash']) && 'uploading' !== ($asset['status'] ?? '')) {
            unset($assets[$attachmentId]);
            \update_option(self::OPTION, $assets, false);
            $this->scheduleBatch();
            return $this->lockedJsonSuccess($lock, ['assets' => $this->selectedAssets()]);
        }

        if (empty($asset['asset_hash'])) $this->markCancellationRequested($attachmentId);
        $asset['status'] = !empty($asset['asset_hash']) ? 'revoking' : 'uploading_cancelled';
        if (!empty($asset['asset_hash'])) $asset['attempts'] = 0;
        $asset['next_attempt'] = 0;
        $asset['last_error'] = '';
        $assets[$attachmentId] = $asset;
        \update_option(self::OPTION, $assets, false);
        $this->scheduleBatch();
        return $this->lockedJsonSuccess($lock, ['assets' => $this->selectedAssets()]);
        } finally {
            $this->releaseLock($lock);
        }
    }

    public function ajaxRetryAsset()
    {
        if (!$this->authorizedRequest()) return $this->jsonError(\__('You are not allowed to manage community assets.', 'vn-speed-optimizer'), 403);
        if (false === \check_ajax_referer('vnspo_public_assets', 'nonce', false)) return $this->jsonError(\__('The security token expired. Reload this page and try again.', 'vn-speed-optimizer'), 403);
        $lock = $this->acquireMutationLock();
        if ('' === $lock) return $this->jsonError(\__('A background asset job is running. Retry this change in a moment.', 'vn-speed-optimizer'), 409);
        try {
        $attachmentId = isset($_POST['attachment_id']) ? \absint(\wp_unslash($_POST['attachment_id'])) : 0;
        $assets = $this->selectedAssets();
        if (!$attachmentId || !isset($assets[$attachmentId])) return $this->lockedJsonError($lock, \__('That selected file was not found.', 'vn-speed-optimizer'), 404);
        $asset = $assets[$attachmentId];
        $asset['status'] = !empty($asset['asset_hash']) ? 'uploaded' : 'queued';
        if (!empty($asset['asset_hash'])) {
            $asset['status'] = 'revoking';
        } else {
            $asset['attempts'] = 0;
            $asset['upload_request_id'] = '';
        }
        $asset['attempts'] = 0;
        $asset['next_attempt'] = 0;
        $asset['last_error'] = '';
        $assets[$attachmentId] = $asset;
        \update_option(self::OPTION, $assets, false);
        $this->scheduleBatch();
        return $this->lockedJsonSuccess($lock, ['assets' => $this->selectedAssets()]);
        } finally {
            $this->releaseLock($lock);
        }
    }

    /** Locally stop new uploads immediately, then retry Edge opt-out in cron. */
    public function ajaxStopSharing()
    {
        if (!$this->authorizedAdmin()) return $this->jsonError(\__('You are not allowed to manage community assets.', 'vn-speed-optimizer'), 403);
        if (false === \check_ajax_referer('vnspo_public_assets', 'nonce', false)) return $this->jsonError(\__('The security token expired. Reload this page and try again.', 'vn-speed-optimizer'), 403);

        $this->saveConsentSyncState(['pending' => true, 'attempts' => 0, 'next_attempt' => 0, 'last_error' => '']);
        \update_option('vnspeed_edge_asset_consent', false, false);
        $this->scheduleBatch();
        return \wp_send_json_success([
            'consent_enabled' => false,
            'remote_opt_out_pending' => (bool) ($this->consentSyncState()['pending'] ?? false),
            'assets' => $this->selectedAssets(),
        ]);
    }

    /** Process at most one selected attachment per low-priority cron invocation. */
    public function runBatch(): void
    {
        $lock = $this->acquireLock();
        if ('' === $lock) {
            $this->scheduleBatch(60);
            return;
        }
        try {
            if (!$this->assetConsentEnabled()) $this->reconcileLocalOptOut();
            $assets = $this->selectedAssets();
            $now = $this->now();
            $sync = $this->consentSyncState();
            if (!empty($sync['pending']) && (int) ($sync['next_attempt'] ?? 0) <= $now) {
                $result = $this->client->updateSharingConsent('assets_consent', false);
                if (\is_wp_error($result) || !\is_array($result) || false !== ($result['assets_consent'] ?? null)) {
                    $message = \is_wp_error($result) ? $result->get_error_message() : \__('Edge did not confirm that asset sharing is off.', 'vn-speed-optimizer');
                    $this->recordConsentSyncFailure($sync, $message);
                } else {
                    $this->saveConsentSyncState(['pending' => false, 'attempts' => 0, 'next_attempt' => 0, 'last_error' => '']);
                }
                $assets = $this->selectedAssets();
            }
            foreach ($assets as $attachmentId => $asset) {
                if (empty($asset['asset_hash']) || !\in_array($asset['status'] ?? '', ['revoking', 'failed'], true) || (int) ($asset['next_attempt'] ?? 0) > $now || (int) ($asset['attempts'] ?? 0) >= self::MAX_ATTEMPTS) continue;
                $this->attemptRevoke($attachmentId, $asset);
                $this->scheduleBatch();
                return;
            }

            if (!$this->assetConsentEnabled()) {
                if (!empty($this->consentSyncState()['pending'])) {
                    $this->scheduleBatch();
                } else {
                    \wp_clear_scheduled_hook(self::CRON_HOOK);
                }
                return;
            }

            foreach ($assets as $attachmentId => $asset) {
                if (!\in_array($asset['status'] ?? '', ['queued', 'failed'], true) || !empty($asset['asset_hash'])) continue;
                if ((int) ($asset['next_attempt'] ?? 0) > $now || (int) ($asset['attempts'] ?? 0) >= self::MAX_ATTEMPTS) continue;
                $this->attemptUpload($attachmentId, $asset);
                $this->scheduleBatch();
                return;
            }
            if (!empty($this->consentSyncState()['pending'])) {
                $this->scheduleBatch();
            } else {
                \wp_clear_scheduled_hook(self::CRON_HOOK);
            }
        } finally {
            $this->releaseLock($lock);
        }
    }

    public function scheduleBatch(int $delay = 30): void
    {
        $assets = $this->selectedAssets();
        $sync = $this->consentSyncState();
        $pending = !empty($sync['pending']);
        $now = $this->now();
        $next = $now + \max(1, $delay);
        $earliestDue = !empty($sync['pending']) ? \max($now + 1, (int) ($sync['next_attempt'] ?? 0)) : null;
        foreach ($assets as $asset) {
            $status = $asset['status'] ?? '';
            $hasHash = !empty($asset['asset_hash']);
            $eligible = ($hasHash && \in_array($status, ['revoking', 'failed'], true))
                || (!$hasHash && $this->assetConsentEnabled() && \in_array($status, ['queued', 'failed'], true));
            if ($eligible
                && (int) ($asset['attempts'] ?? 0) < self::MAX_ATTEMPTS
            ) {
                $pending = true;
                $due = \max($now + 1, (int) ($asset['next_attempt'] ?? 0));
                $earliestDue = null === $earliestDue ? $due : \min($earliestDue, $due);
            }
        }
        if (!$pending) {
            \wp_clear_scheduled_hook(self::CRON_HOOK);
            return;
        }
        $next = $earliestDue ?? $next;
        $scheduled = \wp_next_scheduled(self::CRON_HOOK);
        if (!$scheduled || (int) $scheduled > $next) {
            if ($scheduled) \wp_clear_scheduled_hook(self::CRON_HOOK);
            \wp_schedule_single_event($next, self::CRON_HOOK);
        }
    }

    public function onConsentChanged($oldValue, $newValue): void
    {
        if ((bool) $oldValue && !(bool) $newValue) {
            // Do not rewrite the shared asset map here: a cron worker may own it.
            // runBatch reconciles hashes under the lifecycle lock.
            $this->scheduleBatch();
        } elseif (!(bool) $oldValue && (bool) $newValue) {
            $sync = $this->consentSyncState();
            if (!empty($sync['pending'])) $this->saveConsentSyncState(['pending' => false, 'attempts' => 0, 'next_attempt' => 0, 'last_error' => '']);
            $this->scheduleBatch();
        }
    }

    public function onConsentAdded($option, $value): void
    {
        if ((bool) $value) {
            $this->scheduleBatch();
        } else {
            $this->scheduleBatch();
        }
    }

    /** Persist and schedule Edge consent revocation after the local asset gate has closed. */
    public function queueConsentRevocation(): void
    {
        if ($this->assetConsentEnabled()) return;
        $this->saveConsentSyncState(['pending' => true, 'attempts' => 0, 'next_attempt' => 0, 'last_error' => '']);
        $this->scheduleBatch();
    }

    private function attemptUpload(int $attachmentId, array $asset): void
    {
        $inspection = $this->inspectAttachment($attachmentId);
        if (\is_wp_error($inspection)) {
            $this->storeFailure($attachmentId, $asset, $inspection->get_error_message(), true);
            return;
        }
        $requestId = (string) ($asset['upload_request_id'] ?? '');
        if (!\preg_match('/^[a-f0-9]{32}$/D', $requestId)) $requestId = \bin2hex(\random_bytes(16));
        $asset['status'] = 'uploading';
        $asset['upload_request_id'] = $requestId;
        $asset['attempts'] = (int) ($asset['attempts'] ?? 0) + 1;
        $asset['last_error'] = '';
        $this->saveAsset($attachmentId, $asset);

        if (!$this->assetConsentEnabled()) {
            $latest = $this->selectedAssets();
            if (isset($latest[$attachmentId]) && empty($latest[$attachmentId]['asset_hash'])
                && \in_array($latest[$attachmentId]['status'] ?? '', ['uploading', 'uploading_cancelled'], true)
            ) {
                unset($latest[$attachmentId]);
                \update_option(self::OPTION, $latest, false);
                $this->clearCancellationRequested($attachmentId);
                $this->scheduleBatch();
            }
            return;
        }
        $currentAssets = $this->selectedAssets();
        if (!isset($currentAssets[$attachmentId])
            || 'uploading' !== ($currentAssets[$attachmentId]['status'] ?? '')
            || !\hash_equals($requestId, (string) ($currentAssets[$attachmentId]['upload_request_id'] ?? ''))
        ) {
            if (isset($currentAssets[$attachmentId]) && 'uploading_cancelled' === ($currentAssets[$attachmentId]['status'] ?? '') && empty($currentAssets[$attachmentId]['asset_hash'])) {
                unset($currentAssets[$attachmentId]);
                \update_option(self::OPTION, $currentAssets, false);
                $this->clearCancellationRequested($attachmentId);
                $this->scheduleBatch();
            }
            return;
        }
        $result = $this->client->uploadPublicStaticAsset($inspection['path'], $inspection['mime'], $requestId);
        if (\is_wp_error($result)) {
            $latest = $this->selectedAssets();
            $current = $latest[$attachmentId] ?? $asset;
            if (!$this->assetConsentEnabled() || $this->cancellationRequested($attachmentId) || 'uploading_cancelled' === ($current['status'] ?? '')) {
                $current['asset_hash'] = (string) ($asset['content_hash'] ?? $inspection['sha256']);
                $current['status'] = 'revoking';
                $current['attempts'] = 0;
                $current['next_attempt'] = 0;
                $current['last_error'] = '';
                $latest[$attachmentId] = $current;
                \update_option(self::OPTION, $latest, false);
                $this->scheduleBatch();
                return;
            }
            $rotateRequestId = 'vnspeed_asset_retry_new_id' === $result->get_error_code();
            $this->storeFailure($attachmentId, $asset, $result->get_error_message(), false, $rotateRequestId);
            return;
        }
        $latest = $this->selectedAssets();
        $current = $latest[$attachmentId] ?? $asset;
        $cancelled = !$this->assetConsentEnabled()
            || $this->cancellationRequested($attachmentId)
            || !isset($latest[$attachmentId])
            || \in_array($current['status'] ?? '', ['uploading_cancelled', 'revoking'], true)
            || !\hash_equals($requestId, (string) ($current['upload_request_id'] ?? ''));
        $current['asset_hash'] = (string) $result['asset_hash'];
        $current['byte_size'] = (int) $result['byte_size'];
        $current['asset_url'] = (string) ($result['url'] ?? '');
        $current['next_attempt'] = 0;
        $current['last_error'] = '';
        if ($cancelled) {
            $current['attachment_id'] = $attachmentId;
            $current['title'] = $asset['title'] ?? '';
            $current['mime'] = $asset['mime'] ?? $inspection['mime'];
            $current['status'] = 'revoking';
            $current['uploaded_at'] = $this->now();
            $latest[$attachmentId] = $current;
            \update_option(self::OPTION, $latest, false);
            $this->scheduleBatch();
            return;
        }
        $current['status'] = 'uploaded';
        $current['uploaded_at'] = $this->now();
        $latest[$attachmentId] = $current;
        \update_option(self::OPTION, $latest, false);
        if ($this->cancellationRequested($attachmentId) && 'uploaded' === $current['status']) {
            $latest = $this->selectedAssets();
            if (isset($latest[$attachmentId])) {
                $latest[$attachmentId]['status'] = 'revoking';
                $latest[$attachmentId]['attempts'] = 0;
                $latest[$attachmentId]['next_attempt'] = 0;
                \update_option(self::OPTION, $latest, false);
                $this->scheduleBatch();
            }
        }
    }

    private function attemptRevoke(int $attachmentId, array $asset): void
    {
        $result = $this->client->revokePublicStaticAsset((string) ($asset['asset_hash'] ?? ''));
        if (\is_wp_error($result)) {
            $this->storeFailure($attachmentId, $asset, $result->get_error_message(), false);
            // storeFailure owns both the backoff and terminal failure status.
            return;
        }
        $assets = $this->selectedAssets();
        unset($assets[$attachmentId]);
        \update_option(self::OPTION, $assets, false);
        $this->clearCancellationRequested($attachmentId);
    }

    private function storeFailure(int $attachmentId, array $asset, string $message, bool $permanent, bool $rotateRequestId = false): void
    {
        $asset['attempts'] = (int) ($asset['attempts'] ?? 0) + ($asset['status'] === 'uploading' ? 0 : 1);
        $asset['status'] = $permanent || $asset['attempts'] >= self::MAX_ATTEMPTS ? 'failed' : (!empty($asset['asset_hash']) ? 'revoking' : 'failed');
        $asset['last_error'] = \sanitize_text_field(\substr($message, 0, 240));
        if ($rotateRequestId) $asset['upload_request_id'] = '';
        $delay = \min(21600, 60 * (2 ** \min(8, \max(0, $asset['attempts'] - 1))));
        $asset['next_attempt'] = $permanent || $asset['attempts'] >= self::MAX_ATTEMPTS ? 0 : $this->now() + $delay;
        $this->saveAsset($attachmentId, $asset);
    }

    private function inspectAttachment(int $attachmentId)
    {
        $post = \get_post($attachmentId);
        if (!$post || 'attachment' !== \get_post_type($attachmentId) || !\in_array(\get_post_status($attachmentId), ['inherit', 'publish'], true)) {
            return new \WP_Error('vnspeed_asset_attachment_invalid', \__('Choose an existing public Media Library attachment.', 'vn-speed-optimizer'));
        }
        $mime = (string) \get_post_mime_type($attachmentId);
        $allowed = ['image/jpeg', 'image/png', 'image/webp', 'image/avif', 'image/gif', 'font/woff2'];
        if (!\in_array($mime, $allowed, true)) return new \WP_Error('vnspeed_asset_type_not_allowed', \__('Only raster images and WOFF2 fonts can be shared.', 'vn-speed-optimizer'));

        $upload = \wp_upload_dir();
        $base = isset($upload['basedir']) ? \realpath($upload['basedir']) : false;
        $path = \realpath((string) \get_attached_file($attachmentId));
        if (!$base || !$path || 0 !== \strpos($path, $base . DIRECTORY_SEPARATOR) || !\is_file($path) || !\is_readable($path)) {
            return new \WP_Error('vnspeed_asset_file_not_public', \__('The attachment must be a readable file in the public WordPress uploads directory.', 'vn-speed-optimizer'));
        }
        $size = \filesize($path);
        if (false === $size || $size < 1 || $size > self::MAX_FILE_BYTES) {
            return new \WP_Error('vnspeed_asset_size_invalid', \__('Selected files must be between 1 byte and 5 MiB.', 'vn-speed-optimizer'));
        }
        $hash = \hash_file('sha256', $path);
        if (!\is_string($hash)) return new \WP_Error('vnspeed_asset_hash_failed', \__('The attachment could not be hashed.', 'vn-speed-optimizer'));
        $url = (string) \wp_get_attachment_url($attachmentId);
        $parts = \wp_parse_url($url);
        if (!\function_exists('wp_http_validate_url') || !\wp_http_validate_url($url) || !$parts
            || 'https' !== ($parts['scheme'] ?? '') || empty($parts['host'])
            || isset($parts['user']) || isset($parts['pass']) || isset($parts['query']) || isset($parts['fragment'])
            || \preg_match('~(?:^|/)(?:private|tmp|temp|cache)(?:/|$)~i', (string) ($parts['path'] ?? ''))
        ) {
            return new \WP_Error('vnspeed_asset_url_not_public', \__('The attachment URL must be a public HTTPS URL without credentials or query parameters.', 'vn-speed-optimizer'));
        }
        return ['path' => $path, 'mime' => $mime, 'size' => $size, 'sha256' => $hash, 'title' => \sanitize_text_field((string) \get_the_title($attachmentId))];
    }

    private function selectedAssets(): array
    {
        $assets = \get_option(self::OPTION, []);
        if (!\is_array($assets)) return [];
        $clean = [];
        foreach ($assets as $id => $asset) {
            $id = \absint($id);
            if ($id && \is_array($asset) && $id === (int) ($asset['attachment_id'] ?? $id)) $clean[$id] = $asset;
        }
        return $clean;
    }

    private function saveAsset(int $attachmentId, array $asset): void
    {
        $assets = $this->selectedAssets();
        if (isset($assets[$attachmentId])) {
            $assets[$attachmentId] = $asset;
            \update_option(self::OPTION, $assets, false);
        }
    }

    private function authorizedRequest(): bool
    {
        return \current_user_can('manage_options') && \current_user_can('upload_files');
    }

    private function authorizedAdmin(): bool
    {
        return \current_user_can('manage_options');
    }

    private function assetConsentEnabled(): bool
    {
        return (bool) \get_option('vnspeed_edge_asset_consent', false);
    }

    private function reconcileLocalOptOut(): void
    {
        $assets = $this->selectedAssets();
        foreach ($assets as $id => $asset) {
            if (!empty($asset['asset_hash'])) {
                if (!\in_array($asset['status'] ?? '', ['revoking', 'failed'], true)) {
                    $asset['status'] = 'revoking';
                    $asset['attempts'] = 0;
                    $asset['next_attempt'] = 0;
                    $asset['last_error'] = '';
                }
                $assets[$id] = $asset;
            } elseif ('uploading' === ($asset['status'] ?? '')) {
                $this->markCancellationRequested((int) $id);
                $asset['status'] = 'uploading_cancelled';
                $assets[$id] = $asset;
            } elseif ('uploading_cancelled' !== ($asset['status'] ?? '')) {
                unset($assets[$id]);
            }
        }
        \update_option(self::OPTION, $assets, false);
    }

    private function consentSyncState(): array
    {
        $state = \get_option(self::CONSENT_SYNC_OPTION, []);
        return \is_array($state) ? $state : [];
    }

    private function saveConsentSyncState(array $state): void
    {
        \update_option(self::CONSENT_SYNC_OPTION, $state, false);
    }

    private function recordConsentSyncFailure(array $state, string $message): void
    {
        $attempts = (int) ($state['attempts'] ?? 0) + 1;
        $delay = \min(21600, 60 * (2 ** \min(8, \max(0, $attempts - 1))));
        $this->saveConsentSyncState([
            'pending' => true,
            'attempts' => $attempts,
            'next_attempt' => $this->now() + $delay,
            'last_error' => \sanitize_text_field(\substr($message, 0, 240)),
        ]);
    }

    private function cancellationOption(int $attachmentId): string
    {
        return 'vnspeed_public_asset_cancel_' . $attachmentId;
    }

    private function markCancellationRequested(int $attachmentId): void
    {
        \update_option($this->cancellationOption($attachmentId), 1, false);
    }

    private function cancellationRequested(int $attachmentId): bool
    {
        return (bool) \get_option($this->cancellationOption($attachmentId), false);
    }

    private function clearCancellationRequested(int $attachmentId): void
    {
        \delete_option($this->cancellationOption($attachmentId));
    }

    private function now(): int
    {
        return (int) \call_user_func($this->clock);
    }

    private function jsonError(string $message, int $status)
    {
        return \wp_send_json_error(['message' => $message], $status);
    }

    private function lockedJsonSuccess(string $lock, array $data)
    {
        $this->releaseLock($lock);
        return \wp_send_json_success($data);
    }

    private function lockedJsonError(string $lock, string $message, int $status)
    {
        $this->releaseLock($lock);
        return $this->jsonError($message, $status);
    }

    private function acquireLock(): string
    {
        $token = \bin2hex(\random_bytes(16));
        $value = ['token' => $token, 'expires' => $this->now() + self::LOCK_TTL];
        if (\add_option(self::LOCK_OPTION, $value, '', false)) return $token;
        $existing = \get_option(self::LOCK_OPTION, []);
        if (!\is_array($existing) || (int) ($existing['expires'] ?? PHP_INT_MAX) > $this->now()) return '';
        global $wpdb;
        if (!isset($wpdb->options, $wpdb->delete) || !\method_exists($wpdb, 'delete')) return '';
        $deleted = $wpdb->delete($wpdb->options, [
            'option_name' => self::LOCK_OPTION,
            'option_value' => \maybe_serialize($existing),
        ], ['%s', '%s']);
        return 1 === (int) $deleted && \add_option(self::LOCK_OPTION, $value, '', false) ? $token : '';
    }

    private function acquireMutationLock(): string
    {
        return $this->acquireLock();
    }

    private function releaseLock(string $token): void
    {
        $existing = \get_option(self::LOCK_OPTION, []);
        if (!\is_array($existing) || !\hash_equals($token, (string) ($existing['token'] ?? ''))) return;
        global $wpdb;
        if (isset($wpdb->options) && \method_exists($wpdb, 'delete')) {
            $wpdb->delete($wpdb->options, ['option_name' => self::LOCK_OPTION, 'option_value' => \maybe_serialize($existing)], ['%s', '%s']);
        } else {
            \delete_option(self::LOCK_OPTION);
        }
    }
}
