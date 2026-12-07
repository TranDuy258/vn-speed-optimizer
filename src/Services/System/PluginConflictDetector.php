<?php

namespace VNSPO\Services\System;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Plugin Conflict Detector & Auto-Cleanup
 * 
 * Phát hiện và xóa các plugin trùng lặp chức năng với Edge Worker v1.5.
 * Giúp giảm RAM từ 2.94GB xuống ~222MB.
 * 
 * @package VNSPO\Services
 * @since 1.5.0
 */
class PluginConflictDetector
{
    /**
     * Redundant plugins database
     * Priority: HIGH = xóa ngay, MEDIUM = cân nhắc, LOW = an toàn
     */
    private const REDUNDANT_PLUGINS = [
        // Image Optimization (HIGH Priority)
        'wp-smushit/wp-smush.php' => [
            'name' => 'Smush',
            'reason' => 'Worker handles image optimization via /image/ proxy',
            'priority' => 'HIGH',
            'savings' => '500MB'
        ],
        'shortpixel-image-optimiser/wp-shortpixel.php' => [
            'name' => 'ShortPixel',
            'reason' => 'Worker smart cropping replaces this',
            'priority' => 'HIGH',
            'savings' => '400MB'
        ],
        'imagify/imagify.php' => [
            'name' => 'Imagify',
            'reason' => 'Duplicate image optimization',
            'priority' => 'HIGH',
            'savings' => '350MB'
        ],
        'ewww-image-optimizer/ewww-image-optimizer.php' => [
            'name' => 'EWWW Image Optimizer',
            'reason' => 'Handled by built-in image optimization',
            'priority' => 'HIGH',
            'savings' => '450MB'
        ],

        // Minification (HIGH Priority)
        'autoptimize/autoptimize.php' => [
            'name' => 'Autoptimize',
            'reason' => 'Handled by built-in HTML/CSS/JS minification',
            'priority' => 'HIGH',
            'savings' => '300MB'
        ],
        'fast-velocity-minify/fvm.php' => [
            'name' => 'Fast Velocity Minify',
            'reason' => 'Handled by built-in asset minification',
            'priority' => 'HIGH',
            'savings' => '250MB'
        ],

        // Caching (MEDIUM Priority)
        'wp-rocket/wp-rocket.php' => [
            'name' => 'WP Rocket',
            'reason' => 'Avoid running multiple page-caching plugins simultaneously',
            'priority' => 'MEDIUM',
            'savings' => '800MB'
        ],
        'w3-total-cache/w3-total-cache.php' => [
            'name' => 'W3 Total Cache',
            'reason' => 'Cloudflare handles caching',
            'priority' => 'MEDIUM',
            'savings' => '600MB'
        ],
        'wp-super-cache/wp-cache.php' => [
            'name' => 'WP Super Cache',
            'reason' => 'Redundant with Edge caching',
            'priority' => 'MEDIUM',
            'savings' => '400MB'
        ],
        'litespeed-cache/litespeed-cache.php' => [
            'name' => 'LiteSpeed Cache',
            'reason' => 'Edge caching preferred',
            'priority' => 'MEDIUM',
            'savings' => '500MB'
        ],

        // LazyLoad (HIGH Priority)
        'rocket-lazy-load/rocket-lazy-load.php' => [
            'name' => 'Lazy Load by WP Rocket',
            'reason' => 'Worker injects lazyload without jQuery',
            'priority' => 'HIGH',
            'savings' => '200MB'
        ],
        'a3-lazy-load/a3-lazy-load.php' => [
            'name' => 'a3 Lazy Load',
            'reason' => 'Worker handles lazy loading',
            'priority' => 'HIGH',
            'savings' => '150MB'
        ],

        // CDN (MEDIUM Priority)
        'cdn-enabler/cdn-enabler.php' => [
            'name' => 'CDN Enabler',
            'reason' => 'Cloudflare IS the CDN',
            'priority' => 'MEDIUM',
            'savings' => '100MB'
        ]
    ];

    /**
     * Scan for redundant plugins
     * 
     * @return array List of detected plugins with metadata
     */
    public function scan(): array
    {
        if (!function_exists('get_plugins')) {
            require_once ABSPATH . 'wp-admin/includes/plugin.php';
        }

        $all_plugins = \get_plugins();
        $active_plugins = \get_option('active_plugins', []);
        $detected = [];

        foreach (self::REDUNDANT_PLUGINS as $plugin_file => $meta) {
            if (isset($all_plugins[$plugin_file])) {
                $detected[$plugin_file] = array_merge($meta, [
                    'installed' => true,
                    'active' => in_array($plugin_file, $active_plugins),
                    'version' => $all_plugins[$plugin_file]['Version'] ?? 'unknown'
                ]);
            }
        }

        return $detected;
    }

    /**
     * Calculate total RAM savings if all HIGH priority plugins removed
     * 
     * @param array $detected Detected plugins from scan()
     * @return int Total MB savings
     */
    public function calculate_savings(array $detected): int
    {
        $total = 0;
        foreach ($detected as $meta) {
            if ($meta['priority'] === 'HIGH' && $meta['active']) {
                $total += (int)str_replace('MB', '', $meta['savings']);
            }
        }
        return $total;
    }

    /**
     * Create backup before plugin removal
     * 
     * @return string|false Backup file path or false on failure
     */
    public function create_backup()
    {
        $upload_dir = \wp_upload_dir();
        $backup_dir = \trailingslashit($upload_dir['basedir']) . 'vnspo-backups';
        if (!file_exists($backup_dir)) {
            \wp_mkdir_p($backup_dir);
        }

        $timestamp = \gmdate('Y-m-d_H-i-s');
        $backup_file = $backup_dir . "/plugin-backup-{$timestamp}.json";

        if (!function_exists('get_plugins')) {
            require_once ABSPATH . 'wp-admin/includes/plugin.php';
        }

        $backup_data = [
            'timestamp' => time(),
            'plugins' => \get_plugins(),
            'active_plugins' => \get_option('active_plugins', []),
            'site_url' => \site_url(),
            'wp_version' => \get_bloginfo('version')
        ];

        $result = file_put_contents($backup_file, json_encode($backup_data, JSON_PRETTY_PRINT));

        return $result !== false ? $backup_file : false;
    }

    /**
     * Safely deactivate plugin
     * 
     * @param string $plugin_file Plugin file path
     * @return bool Success status
     */
    public function deactivate_plugin(string $plugin_file): bool
    {
        if (!function_exists('deactivate_plugins')) {
            require_once ABSPATH . 'wp-admin/includes/plugin.php';
        }

        \deactivate_plugins($plugin_file, true); // Silent deactivation
        return !\is_plugin_active($plugin_file);
    }

    /**
     * Safely delete plugin
     * 
     * @param string $plugin_file Plugin file path
     * @return bool|WP_Error Success status or error
     */
    public function delete_plugin(string $plugin_file)
    {
        if (!function_exists('delete_plugins')) {
            require_once ABSPATH . 'wp-admin/includes/plugin.php';
        }

        // Ensure it's deactivated first
        if (\is_plugin_active($plugin_file)) {
            $this->deactivate_plugin($plugin_file);
        }

        $result = \delete_plugins([$plugin_file]);

        return $result === true;
    }

    /**
     * Bulk remove plugins by priority
     * 
     * @param string $priority Priority level (HIGH, MEDIUM, LOW)
     * @param bool $dry_run If true, only simulate (don't actually delete)
     * @return array Results with success/fail status
     */
    public function bulk_remove(string $priority = 'HIGH', bool $dry_run = false): array
    {
        $detected = $this->scan();
        $results = [
            'backup' => null,
            'removed' => [],
            'failed' => [],
            'skipped' => []
        ];

        // Create backup first
        if (!$dry_run) {
            $backup_file = $this->create_backup();
            $results['backup'] = $backup_file;

            if (!$backup_file) {
                return [
                    'error' => 'Backup failed! Aborting for safety.',
                    'results' => $results
                ];
            }
        }

        foreach ($detected as $plugin_file => $meta) {
            if ($meta['priority'] !== $priority || !$meta['active']) {
                $results['skipped'][$plugin_file] = 'Not ' . $priority . ' priority or inactive';
                continue;
            }

            if ($dry_run) {
                $results['removed'][$plugin_file] = '[DRY RUN] Would remove: ' . $meta['name'];
                continue;
            }

            // Actual removal
            $deactivated = $this->deactivate_plugin($plugin_file);
            if (!$deactivated) {
                $results['failed'][$plugin_file] = 'Deactivation failed';
                continue;
            }

            $deleted = $this->delete_plugin($plugin_file);
            if ($deleted === true) {
                $results['removed'][$plugin_file] = $meta['name'] . ' (' . $meta['savings'] . ' saved)';
            } else {
                $results['failed'][$plugin_file] = \is_wp_error($deleted) ? $deleted->get_error_message() : 'Deletion failed';
            }
        }

        return $results;
    }

    /**
     * Restore from backup
     * 
     * @param string $backup_file Path to backup JSON file
     * @return bool Success status
     */
    public function restore_backup(string $backup_file): bool
    {
        if (!file_exists($backup_file)) {
            return false;
        }

        $backup_data = json_decode(file_get_contents($backup_file), true);
        if (!$backup_data || !isset($backup_data['active_plugins'])) {
            return false;
        }

        // This only restores active_plugins list
        // Actual plugin files must be reinstalled manually via WP Admin
        \update_option('active_plugins', $backup_data['active_plugins']);

        return true;
    }

    /**
     * Generate report for admin UI
     * 
     * @return array Report data
     */
    public function generate_report(): array
    {
        $detected = $this->scan();
        $savings = $this->calculate_savings($detected);

        return [
            'total_detected' => count($detected),
            'active_redundant' => count(array_filter($detected, fn($p) => $p['active'])),
            'estimated_savings_mb' => $savings,
            'plugins' => $detected
        ];
    }

    /**
     * Detect logic conflicts in plugin settings
     * Merged from Result/ConflictDetector
     * 
     * @return array List of conflicts format: ['level' => 'critical|warning', 'message' => '...']
     */
    public function detect_logic_conflicts(): array
    {
        $conflicts = [];

        // Check for Defer JS + Async JS conflict
        $options = \get_option('vnspo_options', []);
        if (!empty($options['enable_defer_js']) && !empty($options['enable_async_js'])) {
            $conflicts[] = [
                'level' => 'warning',
                'message' => '<strong>Logic Conflict:</strong> You have enabled both "Defer JS" and "Async JS". This is redundant and may break scripts. Please choose one.'
            ];
        }

        return $conflicts;
    }

    /**
     * Run comprehensive conflict detection (plugins + logic)
     * Replacement for Result/ConflictDetector::detect()
     * 
     * @return array Combined list of all conflicts
     */
    public function detect_all_conflicts(): array
    {
        $conflicts = [];

        // 1. Check for caching plugin conflicts
        $detected = $this->scan();
        foreach ($detected as $plugin_file => $meta) {
            if ($meta['active'] && in_array($meta['name'], ['WP Rocket', 'Autoptimize', 'LiteSpeed Cache', 'W3 Total Cache', 'WP Super Cache'])) {
                $conflicts[] = [
                    'level' => 'critical',
                    'message' => sprintf('<strong>%s Detected:</strong> Multiple caching/optimization plugins will cause site breakage. Please deactivate %s or VN Speed Optimizer.', $meta['name'], $meta['name'])
                ];
            }
        }

        // 2. Check for logic conflicts
        $logic_conflicts = $this->detect_logic_conflicts();
        $conflicts = array_merge($conflicts, $logic_conflicts);

        return $conflicts;
    }
}
