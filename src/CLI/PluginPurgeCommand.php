<?php

namespace VNSPO\CLI;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

use VNSPO\Services\System\PluginConflictDetector;
use WP_CLI;

if (!defined('WP_CLI') || !WP_CLI) {
    return;
}

/**
 * WP-CLI Commands for Plugin Conflict Management
 * 
 * Usage:
 *   wp vnspo scan         - Scan for redundant plugins
 *   wp vnspo purge        - Remove HIGH priority plugins
 *   wp vnspo purge --all  - Remove HIGH + MEDIUM priority plugins
 *   wp vnspo restore      - Restore from latest backup
 * 
 * @package VNSPO\CLI
 * @since 1.5.0
 */
class PluginPurgeCommand
{
    private PluginConflictDetector $detector;

    public function __construct()
    {
        $this->detector = new PluginConflictDetector();
    }

    /**
     * Scan for redundant plugins
     * 
     * ## EXAMPLES
     * 
     *     wp vnspo scan
     * 
     * @when after_wp_load
     */
    public function scan($args, $assoc_args)
    {
        WP_CLI::log('🔍 Scanning for redundant plugins...');

        $report = $this->detector->generate_report();

        WP_CLI::success(sprintf(
            'Found %d redundant plugins (%d active)',
            $report['total_detected'],
            $report['active_redundant']
        ));

        if ($report['estimated_savings_mb'] > 0) {
            WP_CLI::warning(sprintf(
                'Estimated RAM savings: %d MB',
                $report['estimated_savings_mb']
            ));
        }

        // Display table
        $table_data = [];
        foreach ($report['plugins'] as $file => $meta) {
            $table_data[] = [
                'Plugin' => $meta['name'],
                'Priority' => $meta['priority'],
                'Status' => $meta['active'] ? 'ACTIVE' : 'inactive',
                'Savings' => $meta['savings'],
                'Reason' => $meta['reason']
            ];
        }

        if (!empty($table_data)) {
            \WP_CLI\Utils\format_items('table', $table_data, ['Plugin', 'Priority', 'Status', 'Savings', 'Reason']);
        } else {
            WP_CLI::success('✅ No redundant plugins detected!');
        }
    }

    /**
     * Purge redundant plugins
     * 
     * ## OPTIONS
     * 
     * [--all]
     * : Remove both HIGH and MEDIUM priority plugins
     * 
     * [--dry-run]
     * : Simulate removal without actually deleting
     * 
     * [--yes]
     * : Skip confirmation prompts
     * 
     * ## EXAMPLES
     * 
     *     wp vnspo purge
     *     wp vnspo purge --all --yes
     *     wp vnspo purge --dry-run
     * 
     * @when after_wp_load
     */
    public function purge($args, $assoc_args)
    {
        $all = isset($assoc_args['all']);
        $dry_run = isset($assoc_args['dry-run']);
        $skip_confirm = isset($assoc_args['yes']);

        $priority = 'HIGH';

        if ($dry_run) {
            WP_CLI::warning('🧪 DRY RUN MODE - No actual changes will be made');
        }

        // Scan first
        $report = $this->detector->generate_report();

        if ($report['active_redundant'] === 0) {
            WP_CLI::success('✅ No active redundant plugins to remove!');
            return;
        }

        WP_CLI::log(sprintf(
            'Found %d active redundant plugins (Savings: %d MB)',
            $report['active_redundant'],
            $report['estimated_savings_mb']
        ));

        // Confirmation
        if (!$skip_confirm && !$dry_run) {
            WP_CLI::confirm('⚠️  This will permanently delete plugins. Continue?', $assoc_args);
        }

        // Remove HIGH priority
        WP_CLI::log('🗑️  Removing HIGH priority plugins...');
        $results = $this->detector->bulk_remove('HIGH', $dry_run);

        $this->display_results($results);

        // Remove MEDIUM priority if --all
        if ($all) {
            WP_CLI::log('');
            WP_CLI::log('🗑️  Removing MEDIUM priority plugins...');
            $results_medium = $this->detector->bulk_remove('MEDIUM', $dry_run);
            $this->display_results($results_medium);
        }

        if (!$dry_run) {
            WP_CLI::success('');
            WP_CLI::success('🎉 Plugin cleanup complete!');
            WP_CLI::log('');
            WP_CLI::log('📊 Check RAM usage: free -h');
            WP_CLI::log('💾 Backup saved: ' . ($results['backup'] ?? 'N/A'));
        }
    }

    /**
     * Restore plugins from backup
     * 
     * ## OPTIONS
     * 
     * <backup-file>
     * : Path to backup JSON file
     * 
     * ## EXAMPLES
     * 
     *     wp vnspo restore /path/to/backup.json
     * 
     * @when after_wp_load
     */
    public function restore($args, $assoc_args)
    {
        if (empty($args[0])) {
            WP_CLI::error('Please specify backup file path');
        }

        $backup_file = $args[0];

        WP_CLI::log('🔄 Restoring from backup...');

        $success = $this->detector->restore_backup($backup_file);

        if ($success) {
            WP_CLI::success('✅ Active plugins list restored!');
            WP_CLI::warning('⚠️  Note: Deleted plugin files must be reinstalled manually via WP Admin');
        } else {
            WP_CLI::error('❌ Restore failed! Check backup file path.');
        }
    }

    /**
     * Display removal results
     */
    private function display_results(array $results)
    {
        if (isset($results['error'])) {
            WP_CLI::error($results['error']);
            return;
        }

        $results = $results['results'] ?? $results;

        foreach ($results['removed'] as $plugin => $message) {
            WP_CLI::success('✓ ' . $message);
        }

        foreach ($results['failed'] as $plugin => $message) {
            WP_CLI::warning('✗ ' . $plugin . ': ' . $message);
        }

        if (!empty($results['skipped'])) {
            WP_CLI::log('');
            WP_CLI::log('Skipped ' . count($results['skipped']) . ' plugins');
        }
    }
}

// Register WP-CLI command
WP_CLI::add_command('vnspo', PluginPurgeCommand::class);
