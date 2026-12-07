<?php

namespace VNSPO\Services\Compliance;

defined('ABSPATH') || exit;

/**
 * PrivacyCompliance — WordPress Privacy Policy and GDPR/PDPA compliance hooks.
 *
 * @package VNSPO\Services\Compliance
 */
class PrivacyCompliance
{
    public function __construct()
    {
        \add_action('admin_init', [$this, 'addPrivacyPolicyContent']);
        \add_filter('wp_privacy_personal_data_exporters', [$this, 'registerExporter']);
        \add_filter('wp_privacy_personal_data_erasers', [$this, 'registerEraser']);
    }

    public function addPrivacyPolicyContent(): void
    {
        if (!function_exists('wp_add_privacy_policy_content')) {
            return;
        }

        $content = sprintf(
            '<p>%s</p><p>%s</p>',
            \esc_html__('VN Speed Optimizer optimizes website delivery and caching. By default, it does not collect or share any personal visitor data.', 'vn-speed-optimizer'),
            \esc_html__('When anonymous telemetry or Community Acceleration is enabled with administrator consent, only public static assets (CSS, JS, images, fonts) and aggregate performance metrics are processed. No personally identifiable information (PII) is collected or stored.', 'vn-speed-optimizer')
        );

        \wp_add_privacy_policy_content(
            __('VN Speed Optimizer', 'vn-speed-optimizer'),
            $content
        );
    }

    public function registerExporter(array $exporters): array
    {
        $exporters['vnspo'] = [
            'exporter_friendly_name' => __('VN Speed Optimizer', 'vn-speed-optimizer'),
            'callback' => [$this, 'exportData'],
        ];
        return $exporters;
    }

    public function registerEraser(array $erasers): array
    {
        $erasers['vnspo'] = [
            'eraser_friendly_name' => __('VN Speed Optimizer', 'vn-speed-optimizer'),
            'callback' => [$this, 'eraseData'],
        ];
        return $erasers;
    }

    public function exportData(string $email_address, int $page = 1): array
    {
        return [
            'data' => [],
            'done' => true,
        ];
    }

    public function eraseData(string $email_address, int $page = 1): array
    {
        return [
            'items_removed' => false,
            'items_retained' => false,
            'messages' => [],
            'done' => true,
        ];
    }
}
