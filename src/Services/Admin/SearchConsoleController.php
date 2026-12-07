<?php

namespace VNSPO\Services\Admin;

use VNSPO\Services\Cloud\BrainClient;

defined('ABSPATH') || exit;

/** Optional site-level read-only Google connection. All Google tokens stay at Edge. */
class SearchConsoleController
{
    private BrainClient $client;
    private const OPERATIONS = ['connect', 'status', 'properties', 'property', 'inspect', 'disconnect'];

    public function __construct(?BrainClient $client = null) { $this->client = $client ?: new BrainClient(); }

    public function boot(): void { \add_action('wp_ajax_vnspeed_search_console', [$this, 'ajax']); }

    public function ajax(): void
    {
        if (!\current_user_can('manage_options')) { \wp_send_json_error(['message' => 'Administrator access required.'], 403); return; }
        $operation = isset($_POST['operation']) && \is_string($_POST['operation']) ? \sanitize_key(\wp_unslash($_POST['operation'])) : '';
        $nonce = isset($_POST['nonce']) && \is_string($_POST['nonce']) ? \sanitize_text_field(\wp_unslash($_POST['nonce'])) : '';
        if (!\in_array($operation, self::OPERATIONS, true) || !\wp_verify_nonce($nonce, 'vnspeed_search_console:' . $operation)) {
            \wp_send_json_error(['message' => 'Invalid Search Console request.'], 403); return;
        }
        $home = \wp_parse_url(\home_url('/'));
        $siteOrigin = ($home['scheme'] ?? '') . '://' . ($home['host'] ?? '') . (isset($home['port']) ? ':' . $home['port'] : '');
        $payload = [];
        if ('connect' === $operation) $payload = ['site_origin' => $siteOrigin];
        if ('property' === $operation) {
            $property = isset($_POST['property']) && \is_string($_POST['property']) ? \sanitize_text_field(\wp_unslash($_POST['property'])) : '';
            if ('' === $property || \strlen($property) > 512) { \wp_send_json_error(['message' => 'Choose a property.'], 400); return; }
            $payload = ['property' => $property];
        }
        if ('inspect' === $operation) {
            $url = isset($_POST['url']) && \is_string($_POST['url']) ? \esc_url_raw(\wp_unslash($_POST['url'])) : '';
            $parsed = \wp_parse_url($url);
            if (!$parsed || \strlen($url) > 2048 || \strpos($url, '?') !== false || \strpos($url, '#') !== false || isset($parsed['user']) || isset($parsed['pass'])
                || ($parsed['scheme'] ?? '') !== 'https' || ($parsed['host'] ?? '') !== ($home['host'] ?? '') || ($parsed['port'] ?? 443) !== ($home['port'] ?? 443)) {
                \wp_send_json_error(['message' => 'Enter a queryless HTTPS URL on this site.'], 400); return;
            }
            $payload = ['url' => $url];
        }
        $result = $this->client->searchConsoleRequest($operation, $payload);
        if (\is_wp_error($result)) { \wp_send_json_error(['message' => $result->get_error_message()], 503); return; }
        \wp_send_json_success($result);
    }

    public function render(): string
    {
        if (!\current_user_can('manage_options')) return '';
        \wp_enqueue_script('vnspeed-search-console', VNSPEED_PLUGIN_URL . 'assets/js/search-console.js', [], \defined('VNSPEED_VERSION') ? VNSPEED_VERSION : '1.2.9', true);
        $html = '<section class="vnspeed-search-console" data-endpoint="' . \esc_url(\admin_url('admin-ajax.php')) . '"><h3>' . \esc_html__('Google Search Console', 'vn-speed-optimizer') . '</h3>';
        $html .= '<p>' . \esc_html__('Optional read-only connection for this site. Choose a matching verified-owner property. URL Inspection describes Google’s indexed version; it cannot force indexing or promise a ranking change. Local optimization continues if Google or Edge is unavailable.', 'vn-speed-optimizer') . '</p>';
        $html .= '<p class="vnspeed-sc-status" role="status" aria-live="polite">' . \esc_html__('Connection not checked. Refresh status to begin.', 'vn-speed-optimizer') . '</p><div>';
        foreach (self::OPERATIONS as $operation) $html .= '<input type="hidden" data-sc-nonce="' . \esc_attr($operation) . '" value="' . \esc_attr(\wp_create_nonce('vnspeed_search_console:' . $operation)) . '">';
        $labels = [
            'connect'    => \__('Connect Google account', 'vn-speed-optimizer'),
            'status'     => \__('Refresh status', 'vn-speed-optimizer'),
            'properties' => \__('Load verified properties', 'vn-speed-optimizer'),
            'disconnect' => \__('Disconnect this site', 'vn-speed-optimizer'),
        ];
        foreach ($labels as $operation => $label) $html .= '<button type="button" class="button" data-sc-action="' . \esc_attr($operation) . '">' . \esc_html($label) . '</button> ';
        $html .= '</div><p><label>' . \esc_html__('Verified property', 'vn-speed-optimizer') . ' <select class="vnspeed-sc-property"><option value="">' . \esc_html__('Load properties first', 'vn-speed-optimizer') . '</option></select></label> <button type="button" class="button" data-sc-action="property">' . \esc_html__('Use property', 'vn-speed-optimizer') . '</button></p>';
        $html .= '<p><label>' . \esc_html__('URL Inspection', 'vn-speed-optimizer') . ' <input type="url" class="regular-text vnspeed-sc-url" maxlength="2048" placeholder="https://example.com/page/"></label> <button type="button" class="button" data-sc-action="inspect">' . \esc_html__('Inspect indexed version', 'vn-speed-optimizer') . '</button></p><pre class="vnspeed-sc-report" aria-live="polite"></pre>';
        return $html . '<p class="description">' . \esc_html__('Disconnect removes this site’s encrypted tokens and reports from Edge. It does not revoke the Google application grant, which may be shared by other sites. To revoke that grant, review third-party access in your Google Account. Google data is not added to community telemetry or AI prompts.', 'vn-speed-optimizer') . '</p></section>';
    }
}
