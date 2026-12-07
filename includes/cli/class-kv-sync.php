<?php

namespace VNSPO\CLI;

use WP_CLI;
use WP_CLI_Command;
use VNSPO\Services\Cloud\CloudflareAPI;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * VNSPO KV Sync Command
 *
 * Syncs asset manifests and dependency graphs directly to Cloudflare KV.
 *
 * @package VNSPO\CLI
 * @since 1.5.0
 */
class KV_Sync_Command extends WP_CLI_Command
{
    /**
     * Sync asset manifests and dependency graphs to Cloudflare KV.
     *
     * ## OPTIONS
     *
     * [--batch-size=<size>]
     * : Number of items to sync per batch.
     * ---
     * default: 50
     * ---
     *
     * [--dry-run]
     * : Perform a dry run without sending data to Cloudflare.
     *
     * ## EXAMPLES
     *
     *     wp vnspo kv-sync run
     *     wp vnspo kv-sync run --batch-size=100
     *
     * @subcommand run
     */
    public function run($args, $assoc_args)
    {
        $batch_size = isset($assoc_args['batch-size']) ? (int) $assoc_args['batch-size'] : 50;
        $dry_run    = isset($assoc_args['dry-run']) ? true : false;

        WP_CLI::line('Starting VNSPO KV Sync...');

        $manifests = $this->get_asset_manifests();
        $graphs    = $this->get_dependency_graphs();

        if (empty($manifests) && empty($graphs)) {
            WP_CLI::warning('No asset manifests or dependency graphs found to sync.');
            return;
        }

        if ($dry_run) {
            WP_CLI::success(sprintf(
                'Dry run complete. Found %d manifests and %d dependency graphs.',
                count($manifests),
                count($graphs)
            ));
            return;
        }

        $api = new CloudflareAPI();

        WP_CLI::line('Pushing data to Cloudflare KV in batches...');

        // Prepare KV bulk payload format: [{key: "...", value: "..."}, ...]
        $kv_pairs = [];

        foreach ($manifests as $key => $value) {
            $kv_pairs[] = [
                'key'   => 'vnspo_manifest:' . $key,
                'value' => is_string($value) ? $value : \wp_json_encode($value)
            ];
        }

        foreach ($graphs as $key => $value) {
            $kv_pairs[] = [
                'key'   => 'vnspo_graph:' . $key,
                'value' => is_string($value) ? $value : \wp_json_encode($value)
            ];
        }

        $batches = array_chunk($kv_pairs, $batch_size);
        $progress = \WP_CLI\Utils\make_progress_bar('Syncing batches', count($batches));

        foreach ($batches as $batch) {
            $response = $api->write_kv_bulk('vnspo_assets', $batch);

            if (\is_wp_error($response)) {
                WP_CLI::error('KV Sync failed: ' . $response->get_error_message());
            }

            $progress->tick();
        }

        $progress->finish();
        WP_CLI::success('Successfully synced assets and dependency graphs to Cloudflare KV.');
    }

    /**
     * Retrieve asset manifests from the filesystem.
     *
     * @return array
     */
    private function get_asset_manifests()
    {
        $upload_dir = \wp_upload_dir();
        $manifest_file = $upload_dir['basedir'] . '/vnspo/manifest.json';

        if (!file_exists($manifest_file)) {
            return [];
        }

        $content = file_get_contents($manifest_file);
        $data = json_decode($content, true);

        return is_array($data) ? $data : [];
    }

    /**
     * Retrieve dependency graphs from the filesystem.
     *
     * @return array
     */
    private function get_dependency_graphs()
    {
        $upload_dir = \wp_upload_dir();
        $graph_file = $upload_dir['basedir'] . '/vnspo/graph.json';

        if (!file_exists($graph_file)) {
            return [];
        }

        $content = file_get_contents($graph_file);
        $data = json_decode($content, true);

        return is_array($data) ? $data : [];
    }
}

// Register the command
if (defined('WP_CLI') && WP_CLI) {
    \WP_CLI::add_command('vnspo kv-sync', ['VNSPO\CLI\KV_Sync_Command', 'run']);
}
