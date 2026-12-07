<?php
/**
 * Fired when the plugin is uninstalled.
 *
 * Hardened: wipe ALL vnspo_* options including encrypted credentials,
 * license keys, edge worker config, transient cache, DB tables, and disk cache.
 * Nothing survives the uninstall.
 *
 * @package VNSPO
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

$vnspo_dropin_manager = __DIR__ . '/src/Services/Optimization/Cache/DropInManager.php';
if ( file_exists( $vnspo_dropin_manager ) ) {
	require_once $vnspo_dropin_manager;
	if ( class_exists( '\\VNSPO\\Services\\Optimization\\Cache\\DropInManager' ) ) {
		\VNSPO\Services\Optimization\Cache\DropInManager::uninstall();
	}
}

global $wpdb;

// 1. Remove every option whose name starts with vnspo_ (site + transients).
$wpdb->query(
	$wpdb->prepare(
		"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s",
		$wpdb->esc_like( 'vnspo_' ) . '%'
	)
);
$wpdb->query(
	$wpdb->prepare(
		"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
		$wpdb->esc_like( '_transient_vnspo_' ) . '%',
		$wpdb->esc_like( '_transient_timeout_vnspo_' ) . '%'
	)
);

// 2. Multisite support — also clean sitemeta if present.
if ( is_multisite() ) {
	$wpdb->query(
		$wpdb->prepare(
			"DELETE FROM {$wpdb->sitemeta} WHERE meta_key LIKE %s",
			$wpdb->esc_like( 'vnspo_' ) . '%'
		)
	);
}

// 3. Drop custom tables owned by the plugin.
foreach ( array( 'vnspo_404_logs', 'vnspo_rum', 'vnspo_immutable_log' ) as $vnspo_table ) {
	$vnspo_table_name = esc_sql( $wpdb->prefix . $vnspo_table );
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange
	$wpdb->query( "DROP TABLE IF EXISTS `{$vnspo_table_name}`" );
}

// 4. Clean post meta.
$wpdb->query(
	$wpdb->prepare(
		"DELETE FROM {$wpdb->postmeta} WHERE meta_key LIKE %s",
		$wpdb->esc_like( '_vnspo_' ) . '%'
	)
);

// 5. Clear scheduled hooks.
foreach ( array( 'vnspo_daily_maintenance', 'vnspo_hourly_event', 'vnspo_hive_mind_daily_tune' ) as $vnspo_hook ) {
	wp_clear_scheduled_hook( $vnspo_hook );
}

// 6. Delete the current and legacy cache directories from disk.
$vnspo_upload_dir = wp_upload_dir();
if ( ! function_exists( 'WP_Filesystem' ) ) {
	require_once ABSPATH . 'wp-admin/includes/file.php';
}
WP_Filesystem();
global $wp_filesystem;

foreach ( array( 'vnspo-cache', 'vnspo-page-cache' ) as $vnspo_cache_directory ) {
	$vnspo_cache_dir = trailingslashit( $vnspo_upload_dir['basedir'] ) . $vnspo_cache_directory;
	if ( is_link( $vnspo_cache_dir ) ) {
		@\wp_delete_file( $vnspo_cache_dir );
		continue;
	}
	if ( is_dir( $vnspo_cache_dir ) && $wp_filesystem instanceof WP_Filesystem_Base ) {
		$wp_filesystem->rmdir( $vnspo_cache_dir, true );
	}
}
