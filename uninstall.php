<?php

/**
 * Fired when the plugin is uninstalled.
 *
 * @package VNSPO
 */

// If uninstall not called from WordPress, then exit.
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

// 1. Delete Plugin Options
delete_option( 'vnspo_options' );
delete_option( 'vnspo_version' );

// 2. Delete Transients
delete_transient( 'vnspo_critical_css_meta' );
delete_transient( 'vnspo_license_status' );

// 3. Drop Custom Tables
global $wpdb;
$table_name = $wpdb->prefix . 'vnspo_404_logs';
$wpdb->query( "DROP TABLE IF EXISTS {$table_name}" );

// 4. Clean up Post Meta (Critical CSS)
// Note: Running a direct SQL delete for meta keys is efficient but aggressive.
// We only do this because we want a clean uninstall.
$wpdb->query(
	$wpdb->prepare(
		"DELETE FROM {$wpdb->postmeta} WHERE meta_key LIKE %s",
		'_vnspo_%'
	)
);

// 5. Clear Scheduled Hooks
wp_clear_scheduled_hook( 'vnspo_daily_maintenance' );
wp_clear_scheduled_hook( 'vnspo_hourly_event' );
