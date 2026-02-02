<?php

namespace VNSPO\Services;

if (!defined('ABSPATH')) {
    exit;
}

class DatabaseOptimizer
{
    public function optimize()
    {
        global $wpdb;

        // Clean Post Revisions
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        $wpdb->query("DELETE FROM $wpdb->posts WHERE post_type = 'revision'");

        // Clean Auto Drafts
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        $wpdb->query("DELETE FROM $wpdb->posts WHERE post_status = 'auto-draft'");

        // Clean Spam Comments
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        $wpdb->query("DELETE FROM $wpdb->comments WHERE comment_approved = 'spam'");

        // Clean Trashed Comments
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        $wpdb->query("DELETE FROM $wpdb->comments WHERE comment_approved = 'trash'");

        // Clean Transients
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        $wpdb->query("DELETE FROM $wpdb->options WHERE option_name LIKE ('_transient_%') OR option_name LIKE ('_site_transient_%')");

        \wp_cache_flush();

        return true;
    }
}
