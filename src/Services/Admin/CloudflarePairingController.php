<?php

namespace VNSPO\Services\Admin;

use VNSPO\Services\Cloud\BrainClient;

defined('ABSPATH') || exit;

/** Admin-only Edge pairing and consent controls; visitor hooks stay local and opt-in gated. */
class CloudflarePairingController
{
    private BrainClient $client;
    private bool $booted = false;

    private const ASSET_MIMES = ['image/jpeg', 'image/png', 'image/webp', 'image/avif', 'image/gif', 'font/woff2'];

    public function __construct(?BrainClient $client = null)
    {
        $this->client = $client ?: new BrainClient();
        $this->registerAssetFilters();
    }

    public function boot(): void
    {
        if ($this->booted) return;
        $this->booted = true;
        \add_action('admin_menu', [$this, 'addMenu']);
        \add_action('wp_ajax_vnspeed_edge_pairing', [$this, 'ajax']);
    }

    public function addMenu(): void
    {
        \add_submenu_page(
            'vn-speed-optimizer',
            \__('Cloudflare Edge', 'vn-speed-optimizer'),
            \__('Cloudflare Edge', 'vn-speed-optimizer'),
            'manage_options',
            'vnspeed-edge-pairing',
            [$this, 'render']
        );
    }

    public function ajax(): void
    {
        if (!\current_user_can('manage_options')) {
            \wp_send_json_error(['message' => \__('Administrator access required.', 'vn-speed-optimizer')], 403);
            return;
        }

        $operation = isset($_POST['operation']) && \is_string($_POST['operation']) ? \wp_unslash($_POST['operation']) : '';
        $nonce = isset($_POST['nonce']) && \is_string($_POST['nonce']) ? \wp_unslash($_POST['nonce']) : '';
        if (!\in_array($operation, ['enroll', 'revoke', 'consent'], true)
            || !\wp_verify_nonce($nonce, 'vnspeed_edge_pairing:' . $operation)) {
            \wp_send_json_error(['message' => \__('Invalid Edge pairing request.', 'vn-speed-optimizer')], 403);
            return;
        }

        if ('enroll' === $operation) {
            $code = isset($_POST['pairing_code']) && \is_string($_POST['pairing_code'])
                ? \strtolower(\trim(\wp_unslash($_POST['pairing_code'])))
                : '';
            if (!\preg_match('/^[a-f0-9]{32}$/D', $code)) {
                \wp_send_json_error(['message' => \__('Enter a valid one-time pairing code.', 'vn-speed-optimizer')], 400);
                return;
            }
            $result = $this->client->enroll($code);
            if (\is_wp_error($result)) {
                \wp_send_json_error(['message' => $result->get_error_message()], 503);
                return;
            }
            \wp_send_json_success(['enrolled' => true]);
            return;
        }

        if ('revoke' === $operation) {
            if (!$this->client->revoke()) {
                \wp_send_json_error(['message' => \__('Edge did not confirm revocation. The local credential remains so you can retry.', 'vn-speed-optimizer')], 503);
                return;
            }
            \wp_send_json_success(['revoked' => true, 'credential' => null]);
            return;
        }

        $field = isset($_POST['consent_field']) && \is_string($_POST['consent_field']) ? \wp_unslash($_POST['consent_field']) : '';
        $enabled = isset($_POST['enabled']) && '1' === (string) \wp_unslash($_POST['enabled']);
        if (!\in_array($field, ['metrics_consent', 'assets_consent'], true)) {
            \wp_send_json_error(['message' => \__('Choose a community consent category.', 'vn-speed-optimizer')], 400);
            return;
        }

        $expectedRequestId = null;
        if ('metrics_consent' === $field) {
            $expectedRequestId = \function_exists('wp_generate_uuid4')
                ? \str_replace('-', '', (string) \wp_generate_uuid4())
                : \bin2hex(\random_bytes(16));
            \update_option('vnspeed_edge_metrics_request_id', $expectedRequestId, false);
            if (!$enabled) {
                // Stop local telemetry before asking Edge to revoke the site consent.
                \update_option('vnspeed_edge_metrics_consent', false, false);
                \update_option('vnspeed_edge_metrics_sync_pending', true, false);
            }
        } elseif (!$enabled && 'assets_consent' === $field) {
            // PublicAssetSharing observes this option and queues shared-object revocations.
            \update_option('vnspeed_edge_asset_consent', false, false);
        }

        $result = $this->client->updateSharingConsent($field, $enabled, $expectedRequestId);
        if (\is_wp_error($result)) {
            if (!$enabled && 'metrics_consent' === $field
                && !\wp_next_scheduled('vnspeed_retry_metrics_revocation')) {
                \wp_schedule_single_event(\time() + 300, 'vnspeed_retry_metrics_revocation');
            }
            $error = ['message' => $result->get_error_message()];
            if (!$enabled && 'assets_consent' === $field) {
                \do_action('vnspeed_queue_asset_consent_revocation');
            }
            if (!$enabled) {
                $error['local_disabled'] = true;
                $error['revoke_pending'] = true;
            }
            \wp_send_json_error($error, 503);
            return;
        }
        \wp_send_json_success(['consent_field' => $field, 'enabled' => $enabled]);
    }

    public function render(): void
    {
        if (!\current_user_can('manage_options')) return;
        $enrolled = $this->client->isEnrolled();
        $metricsConsent = $this->client->getMetricsConsent();
        $assetConsent = $this->client->getAssetSharingConsent();
        $baseUrl = \defined('VNSPO_PLUGIN_URL') ? VNSPO_PLUGIN_URL : (\defined('VNSPEED_PLUGIN_URL') ? VNSPEED_PLUGIN_URL : '');
        $version = \defined('VNSPO_VERSION') ? VNSPO_VERSION : (\defined('VNSPEED_VERSION') ? VNSPEED_VERSION : '1.2.2');

        if (\function_exists('wp_enqueue_script') && '' !== $baseUrl) {
            \wp_enqueue_script('vnspeed-edge-pairing', $baseUrl . 'assets/js/edge-pairing.js', [], $version, true);
        }

        echo '<div class="wrap"><h1>' . \esc_html__('Cloudflare Edge', 'vn-speed-optimizer') . '</h1>';
        echo '<section id="vnspeed-edge-pairing" data-endpoint="' . \esc_url(\admin_url('admin-ajax.php')) . '">';
        echo '<p class="vnspeed-edge-status" role="status" aria-live="polite">' . \esc_html($enrolled ? \__('This site is paired with Edge.', 'vn-speed-optimizer') : \__('This site is not paired. Local cache and optimization continue without Edge.', 'vn-speed-optimizer')) . '</p>';
        foreach (['enroll', 'revoke', 'consent'] as $operation) {
            $nonce = \function_exists('wp_create_nonce') ? \wp_create_nonce('vnspeed_edge_pairing:' . $operation) : '';
            echo '<input type="hidden" data-edge-nonce="' . \esc_attr($operation) . '" value="' . \esc_attr($nonce) . '">';
        }

        if (!$enrolled) {
            echo '<p><label>' . \esc_html__('One-time pairing code', 'vn-speed-optimizer') . ' <input type="password" autocomplete="one-time-code" maxlength="32" data-edge-pairing-code></label> ';
            echo '<button type="button" class="button button-primary" data-edge-action="enroll">' . \esc_html__('Pair this site', 'vn-speed-optimizer') . '</button></p>';
        } else {
            echo '<p><button type="button" class="button" data-edge-action="revoke">' . \esc_html__('Revoke and disconnect this site', 'vn-speed-optimizer') . '</button></p>';
        }

        echo '<h2>' . \esc_html__('Optional community sharing', 'vn-speed-optimizer') . '</h2>';
        echo '<p>' . \esc_html__('Community sharing covers anonymous aggregate metrics and individually selected public image or WOFF2 assets. Each choice is separate and optional.', 'vn-speed-optimizer') . '</p>';
        echo '<p>' . \esc_html__('Public asset sharing requires an additional explicit confirmation for every selected file. Public bytes already fetched, browser-cached, or copied cannot be recalled; stopping sharing prevents new delivery and requests Edge removal where supported.', 'vn-speed-optimizer') . '</p>';
        echo '<label><input type="checkbox" data-edge-consent="metrics_consent"' . ($metricsConsent ? ' checked="checked"' : '') . '> ' . \esc_html__('Share anonymous aggregate performance metrics', 'vn-speed-optimizer') . '</label><br>';
        echo '<label><input type="checkbox" data-edge-consent="assets_consent"' . ($assetConsent ? ' checked="checked"' : '') . '> ' . \esc_html__('Enable individually selected public asset sharing', 'vn-speed-optimizer') . '</label>';

        if ($enrolled && $assetConsent) {
            $assets = $this->eligibleAttachments();
            echo '<h2>' . \esc_html__('Eligible public assets', 'vn-speed-optimizer') . '</h2>';
            echo '<p>' . \esc_html__('Select only files you have permission to redistribute. Each selection is uploaded separately after explicit confirmation in Community assets.', 'vn-speed-optimizer') . '</p>';
            echo '<select multiple size="6" aria-label="' . \esc_html__('Eligible community assets', 'vn-speed-optimizer') . '">';
            foreach ($assets as $asset) {
                echo '<option value="' . \esc_attr($asset['id'] . ':original') . '">' . \esc_html($asset['title'] . ('font/woff2' === $asset['mime'] ? ' (WOFF2 font)' : ' (' . $asset['mime'] . ')')) . '</option>';
            }
            echo '</select> <a class="button" href="' . \esc_url(\admin_url('admin.php?page=vnspo-public-assets')) . '">' . \esc_html__('Manage explicit asset selections', 'vn-speed-optimizer') . '</a>';
        }
        echo '</section></div>';
    }

    public function rewriteSharedAttachmentUrl($url, $attachmentId)
    {
        if (!$this->sharingIsEnabled() || !\is_string($url)) return $url;
        $entry = $this->sharedAssetEntry((int) $attachmentId);
        return $entry ? $entry['url'] : $url;
    }

    public function rewriteSharedImageDownsize($image, $attachmentId, $size)
    {
        if (!$this->sharingIsEnabled() || !\is_array($image) || !isset($image[0])) return $image;
        $entry = $this->sharedAssetEntry((int) $attachmentId);
        if (!$entry) return $image;
        $variantKey = \is_string($size) ? $size : '';
        $variant = $entry['variants'][$variantKey] ?? null;
        if (!\is_array($variant) || !$this->verifiedAssetUrl($variant)) return $image;
        $image[0] = $variant['url'];
        return $image;
    }

    public function rewriteSharedImageSrcset($sources, $sizeArray, $imageSrc, $imageMeta, $attachmentId)
    {
        if (!$this->sharingIsEnabled() || !\is_array($sources)) return $sources;
        $entry = $this->sharedAssetEntry((int) $attachmentId);
        if (!$entry) return $sources;
        foreach ($sources as $width => $source) {
            if (!\is_array($source) || !\is_string($source['url'] ?? null)) continue;
            foreach (($entry['variants'] ?? []) as $variant) {
                if (!\is_array($variant) || !$this->verifiedAssetUrl($variant)) continue;
                $sameFile = isset($variant['file']) && \basename((string) \wp_parse_url($source['url'], PHP_URL_PATH)) === \basename((string) $variant['file']);
                $sameWidth = (int) $width > 0 && (int) ($variant['width'] ?? 0) === (int) $width;
                if ($sameFile || $sameWidth) {
                    $sources[$width]['url'] = $variant['url'];
                    break;
                }
            }
        }
        return $sources;
    }

    private function registerAssetFilters(): void
    {
        \add_filter('wp_get_attachment_url', [$this, 'rewriteSharedAttachmentUrl'], 20, 2);
        \add_filter('image_downsize', [$this, 'rewriteSharedImageDownsize'], 20, 3);
        \add_filter('wp_calculate_image_srcset', [$this, 'rewriteSharedImageSrcset'], 20, 5);
    }

    private function sharingIsEnabled(): bool
    {
        return (bool) \get_option('vnspeed_edge_asset_consent', false);
    }

    private function sharedAssetEntry(int $attachmentId): ?array
    {
        $map = \get_option('vnspeed_shared_asset_map', []);
        if (!\is_array($map) || !\is_array($map[$attachmentId] ?? null)) return null;
        $entry = $map[$attachmentId];
        return $this->verifiedAssetUrl($entry) ? $entry : null;
    }

    private function verifiedAssetUrl(array $entry): bool
    {
        $hash = (string) ($entry['hash'] ?? '');
        $url = (string) ($entry['url'] ?? '');
        if (!\preg_match('/^[a-f0-9]{64}$/D', $hash)) return false;
        $parts = \wp_parse_url($url);
        return \is_array($parts) && 'https' === ($parts['scheme'] ?? '') && !empty($parts['host'])
            && !isset($parts['user']) && !isset($parts['pass']) && !isset($parts['query'])
            && !isset($parts['fragment']) && !isset($parts['port'])
            && '/api/v1/brain/assets/' . $hash === ($parts['path'] ?? '');
    }

    private function eligibleAttachments(): array
    {
        if (!\function_exists('get_posts') || !\function_exists('get_attached_file') || !\function_exists('wp_upload_dir')) return [];
        $upload = \wp_upload_dir();
        $base = \is_array($upload) ? \realpath((string) ($upload['basedir'] ?? '')) : false;
        if (!$base) return [];
        $posts = \get_posts([
            'post_type' => 'attachment',
            'post_status' => 'inherit',
            'post_mime_type' => self::ASSET_MIMES,
            'posts_per_page' => 100,
            'orderby' => 'date',
            'order' => 'DESC',
        ]);
        $eligible = [];
        foreach (\is_array($posts) ? $posts : [] as $post) {
            $id = (int) ($post->ID ?? 0);
            $mime = (string) ($post->post_mime_type ?? '');
            $path = $id ? \realpath((string) \get_attached_file($id)) : false;
            if (!$id || !\in_array($mime, self::ASSET_MIMES, true) || !$path
                || 0 !== \strpos($path, $base . DIRECTORY_SEPARATOR) || !\is_file($path) || !\is_readable($path)) continue;
            if ('font/woff2' === $mime) {
                // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Read exactly four bytes from a canonical, readable uploads file; avoid loading a whole font for its signature.
                $handle = @\fopen($path, 'rb');
                // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread -- Bounded four-byte WOFF2 signature inspection, not a remote or executable payload.
                $signature = $handle ? \fread($handle, 4) : false;
                // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Close the local signature inspection handle.
                if ($handle) \fclose($handle);
                if ('wOF2' !== $signature) continue;
            }
            $relative = \str_replace(DIRECTORY_SEPARATOR, '/', \substr($path, \strlen($base) + 1));
            $url = \rtrim((string) ($upload['baseurl'] ?? ''), '/') . '/' . \str_replace('%2F', '/', \rawurlencode($relative));
            $parts = \wp_parse_url($url);
            if (!$parts || 'https' !== ($parts['scheme'] ?? '') || empty($parts['host'])
                || isset($parts['user']) || isset($parts['pass']) || isset($parts['query']) || isset($parts['fragment'])
                || isset($parts['port'])
                || !\function_exists('wp_http_validate_url') || !\wp_http_validate_url($url)) continue;
            $eligible[] = ['id' => $id, 'mime' => $mime, 'title' => \function_exists('get_the_title') ? (string) \get_the_title($id) : ''];
        }
        return $eligible;
    }

    private function getPublicPeerSourceUrl(string $filePath): string
    {
        if (!$this->sharingIsEnabled()) return '';
        $upload = \wp_upload_dir();
        $base = \is_array($upload) ? \realpath((string) ($upload['basedir'] ?? '')) : false;
        $realPath = \realpath($filePath);
        if (!$base || !$realPath || 0 !== \strpos($realPath, $base . DIRECTORY_SEPARATOR)
            || !\is_file($realPath) || !\is_readable($realPath)) return '';
        $baseUrl = (string) ($upload['baseurl'] ?? '');
        $baseParts = \wp_parse_url($baseUrl);
        if (!$baseParts || 'https' !== ($baseParts['scheme'] ?? '') || empty($baseParts['host'])) return '';
        $home = \wp_parse_url(\home_url('/'));
        if (!\is_array($home) || \strtolower((string) ($home['host'] ?? '')) !== \strtolower((string) $baseParts['host'])) return '';
        $relative = \str_replace(DIRECTORY_SEPARATOR, '/', \substr($realPath, \strlen($base) + 1));
        $url = \rtrim($baseUrl, '/') . '/' . \str_replace('%2F', '/', \rawurlencode($relative));
        return \function_exists('wp_http_validate_url') && \wp_http_validate_url($url) ? $url : '';
    }
}
