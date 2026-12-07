<?php

namespace VNSPO\Admin;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Detect overlapping optimization plugins and explain the cache handoff.
 * @package VNSPO\Admin
 * @since 1.5.0
 */
class ConflictManager
{
    /**
     * Overlaps are informational; this class never deactivates or deletes plugins.
     */
    private const CONFLICTS = [
        // HIGH Priority - Image Optimization
        'wp-smushit/wp-smush.php' => [
            'name' => 'Smush',
            'reason' => 'Image optimization may overlap; review both plugins settings.'
        ],
        'shortpixel-image-optimiser/wp-shortpixel.php' => [
            'name' => 'ShortPixel',
            'reason' => 'Image optimization may overlap; review both plugins settings.'
        ],
        'imagify/imagify.php' => [
            'name' => 'Imagify',
            'reason' => 'Image optimization may overlap; review both plugins settings.'
        ],
        'ewww-image-optimizer/ewww-image-optimizer.php' => [
            'name' => 'EWWW Image Optimizer',
            'reason' => 'Image optimization may overlap; review both plugins settings.'
        ],

        // HIGH Priority - Minification
        'autoptimize/autoptimize.php' => [
            'name' => 'Autoptimize',
            'reason' => 'Asset optimization may overlap; review both plugins settings.'
        ],
        'fast-velocity-minify/fvm.php' => [
            'name' => 'Fast Velocity Minify',
            'reason' => 'Asset optimization may overlap; review both plugins settings.'
        ],

        // Page-cache owners are detected separately and VNSPO yields its page cache.
        'wp-rocket/wp-rocket.php' => [
            'name' => 'WP Rocket',
            'reason' => 'Page-cache ownership overlaps with VNSPO; VNSPO temporarily yields its page cache.'
        ],
        'w3-total-cache/w3-total-cache.php' => [
            'name' => 'W3 Total Cache',
            'reason' => 'Page-cache ownership may overlap; VNSPO temporarily yields its page cache.'
        ],
        'wp-super-cache/wp-cache.php' => [
            'name' => 'WP Super Cache',
            'reason' => 'Page-cache ownership may overlap; VNSPO temporarily yields its page cache.'
        ],
        'litespeed-cache/litespeed-cache.php' => [
            'name' => 'LiteSpeed Cache',
            'reason' => 'Page-cache ownership may overlap; VNSPO temporarily yields its page cache.'
        ]
    ];

    public function __construct()
    {
        // Check on activation
        $plugin_file = defined('VNSPO_PLUGIN_FILE')
            ? VNSPO_PLUGIN_FILE
            : (defined('VNSPEED_PLUGIN_FILE') ? VNSPEED_PLUGIN_FILE : dirname(__DIR__, 2) . '/vn-speed-optimizer.php');
        register_activation_hook($plugin_file, [$this, 'check_on_activation']);

        // Show admin notice
        add_action('admin_notices', [$this, 'show_conflict_notice']);

    }

    /**
     * Check conflicts on plugin activation
     */
    public function check_on_activation()
    {
        $conflicts = $this->detect_conflicts();

        if (!empty($conflicts)) {
            // Store conflicts in transient
            set_transient('vnspo_conflicts_detected', $conflicts, HOUR_IN_SECONDS);
        }
    }

    /**
     * Detect conflicting plugins
     * 
     * @return array Detected conflicts
     */
    private function detect_conflicts(): array
    {
        if (!function_exists('get_plugins')) {
            require_once ABSPATH . 'wp-admin/includes/plugin.php';
        }

        $all_plugins = get_plugins();
        $active = get_option('active_plugins', []);
        $network_active = function_exists('get_site_option') ? get_site_option('active_sitewide_plugins', []) : [];
        $detected = [];

        foreach (self::CONFLICTS as $file => $meta) {
            if (isset($all_plugins[$file]) && (in_array($file, (array) $active, true) || isset($network_active[$file]))) {
                $detected[$file] = $meta;
            }
        }

        return $detected;
    }

    /**
     * Show admin notice for conflicts
     */
    public function show_conflict_notice()
    {
        $conflicts = get_transient('vnspo_conflicts_detected');

        if (empty($conflicts)) {
            $conflicts = $this->detect_conflicts();
        }

        if (empty($conflicts)) {
            return;
        }

?>
        <div class="notice notice-warning is-dismissible vnspo-conflict-notice">
            <h3><?php echo esc_html__('VN Speed Optimizer: overlapping optimization plugins', 'vn-speed-optimizer'); ?></h3>
            <p>
                <?php echo esc_html__('Review the plugins listed below for overlapping features. VNSPO only yields page-cache ownership when a supported page-cache plugin is active; it does not deactivate or delete other plugins.', 'vn-speed-optimizer'); ?>
            </p>
            <?php if ('' !== \VNSPO\Services\Optimization\Cache\PageCacheCompatibility::activeExternalOwner()): ?>
                <p><strong>Page Cache:</strong> VN Speed Optimizer sẽ tạm nhường cache trang và rewrite trong <code>.htaccess</code> khi một plugin cache khác đang hoạt động. Các tối ưu khác vẫn giữ nguyên.</p>
            <?php endif; ?>

            <table class="widefat" style="max-width: 800px; margin: 10px 0;">
                <thead>
                    <tr>
                        <th>Plugin</th>
                        <th>Lý Do</th>
                        <th>VNSPO behavior</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($conflicts as $file => $meta): ?>
                        <tr>
                            <td><strong><?php echo esc_html($meta['name']); ?></strong></td>
                            <td><?php echo esc_html($meta['reason']); ?></td>
                            <td>
                                <?php echo esc_html__('Review manually; no plugin settings are changed.', 'vn-speed-optimizer'); ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>

        </div>

        <style>
            .vnspo-conflict-notice table th {
                background: #f0f0f1;
                padding: 8px;
            }

            .vnspo-conflict-notice table td {
                padding: 8px;
                border-top: 1px solid #ddd;
            }
        </style>
<?php
    }

}
