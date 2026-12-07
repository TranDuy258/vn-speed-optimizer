<?php

namespace VNSPO\Services\System\Security;

defined('ABSPATH') || exit;

/**
 * Immutable Audit Log
 * 
 * Implements a tamper-evident log system using a hash chain.
 * Each log entry contains the hash of the previous entry, forming a "block".
 * Modifying any past entry invalidates the entire subsequent chain.
 * 
 * @package VNSPO\Services\Security
 * @since 1.5.0
 */
class ImmutableLog
{
    private $table_name;

    public function __construct()
    {
        global $wpdb;
        $this->table_name = $wpdb->prefix . 'vnspo_immutable_log';

        // Logging also runs from CLI and background jobs, where is_admin() is false.
        // Ensure storage exists before any caller can read or append a record.
        $this->ensure_table();
    }

    /**
     * Record an action (Mine a Block)
     * 
     * @param string $action Action name (e.g., 'update_option')
     * @param string $details JSON or string details
     * @param int $user_id User prompting the action
     * @return int|false Insert ID or false
     */
    public function log($action, $details, $user_id = 0)
    {
        global $wpdb;

        // 1. Get Previous Hash (Genesis or Last Block)
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $last_block = $wpdb->get_row("SELECT * FROM `{$this->table_name}` ORDER BY id DESC LIMIT 1");

        $prev_hash = $last_block ? $last_block->block_hash : '0000000000000000000000000000000000000000000000000000000000000000'; // Genesis Hash
        $timestamp = current_time('mysql');

        if (!$user_id) {
            $user_id = get_current_user_id();
        }

        // 2. Proof of Integrity
        // Hash = SHA256(PrevHash + Timestamp + User + Action + Details)
        $payload = $prev_hash . $timestamp . $user_id . $action . $details;
        $block_hash = hash('sha256', $payload);

        // 3. Store Block
        return $wpdb->insert($this->table_name, [
            'timestamp'   => $timestamp,
            'user_id'     => $user_id,
            'action'      => $action,
            'details'     => $details,
            'prev_hash'   => $prev_hash,
            'block_hash'  => $block_hash
        ]);
    }

    /**
     * Verify Chain Integrity (Audit)
     * 
     * @return bool|int True if valid, or ID of first broken block
     */
    public function verify_chain()
    {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $chain = $wpdb->get_results("SELECT * FROM `{$this->table_name}` ORDER BY id ASC");

        if (empty($chain)) return true; // Empty chain is valid

        $expected_prev_hash = '0000000000000000000000000000000000000000000000000000000000000000';

        foreach ($chain as $block) {
            // 1. Check Link
            if ($block->prev_hash !== $expected_prev_hash) {
                return $block->id; // Broken Link
            }

            // 2. Re-calculate Hash
            $payload = $block->prev_hash . $block->timestamp . $block->user_id . $block->action . $block->details;
            $calculated_hash = hash('sha256', $payload);

            if ($calculated_hash !== $block->block_hash) {
                return $block->id; // Tampered Data
            }

            // Advance
            $expected_prev_hash = $block->block_hash;
        }

        return true;
    }

    /**
     * Schema Setup
     */
    private function ensure_table()
    {
        if (function_exists('get_option') && get_option('vnspo_immutable_log_table_created')) {
            return;
        }

        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($this->table_name))) != $this->table_name) {
            $charset_collate = $wpdb->get_charset_collate();
            $sql = "CREATE TABLE {$this->table_name} (
                id mediumint(9) NOT NULL AUTO_INCREMENT,
                timestamp datetime DEFAULT '0000-00-00 00:00:00' NOT NULL,
                user_id bigint(20) UNSIGNED NOT NULL,
                action varchar(255) NOT NULL,
                details text NOT NULL,
                prev_hash char(64) NOT NULL,
                block_hash char(64) NOT NULL,
                PRIMARY KEY  (id),
                INDEX block_hash (block_hash)
            ) $charset_collate;";
            require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
            dbDelta($sql);
        }

        if (function_exists('update_option')) {
            update_option('vnspo_immutable_log_table_created', 1, false);
        }
    }
}
