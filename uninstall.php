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

// 1. Remove every option whose name starts with vnspo_ or legacy vnspeed_ (site + transients).
$wpdb->query(
	$wpdb->prepare(
		"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
		$wpdb->esc_like( 'vnspo_' ) . '%',
		$wpdb->esc_like( 'vnspeed_' ) . '%'
	)
);
$wpdb->query(
	$wpdb->prepare(
		"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s",
		$wpdb->esc_like( '_transient_vnspo_' ) . '%',
		$wpdb->esc_like( '_transient_timeout_vnspo_' ) . '%',
		$wpdb->esc_like( '_transient_vnspeed_' ) . '%',
		$wpdb->esc_like( '_transient_timeout_vnspeed_' ) . '%'
	)
);

// 2. Multisite support — also clean sitemeta and site transients if present.
if ( is_multisite() ) {
	$wpdb->query(
		$wpdb->prepare(
			"DELETE FROM {$wpdb->sitemeta} WHERE meta_key LIKE %s OR meta_key LIKE %s OR meta_key LIKE %s OR meta_key LIKE %s OR meta_key LIKE %s OR meta_key LIKE %s",
			$wpdb->esc_like( 'vnspo_' ) . '%',
			$wpdb->esc_like( 'vnspeed_' ) . '%',
			$wpdb->esc_like( '_site_transient_vnspo_' ) . '%',
			$wpdb->esc_like( '_site_transient_timeout_vnspo_' ) . '%',
			$wpdb->esc_like( '_site_transient_vnspeed_' ) . '%',
			$wpdb->esc_like( '_site_transient_timeout_vnspeed_' ) . '%'
		)
	);
}

// 3. Drop custom tables owned by the plugin.
foreach ( array( 'vnspo_404_logs', 'vnspo_rum', 'vnspo_immutable_log', 'vnspo_preload_queue', 'vnspo_redirect_logs' ) as $vnspo_table ) {
	$vnspo_table_name = esc_sql( $wpdb->prefix . $vnspo_table );
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange
	$wpdb->query( "DROP TABLE IF EXISTS `{$vnspo_table_name}`" );
}

// 4. Clean post meta and user meta.
$wpdb->query(
	$wpdb->prepare(
		"DELETE FROM {$wpdb->postmeta} WHERE meta_key LIKE %s",
		$wpdb->esc_like( '_vnspo_' ) . '%'
	)
);
$wpdb->query(
	$wpdb->prepare(
		"DELETE FROM {$wpdb->usermeta} WHERE meta_key LIKE %s",
		$wpdb->esc_like( 'vnspo_' ) . '%'
	)
);

// 5. Clear scheduled hooks (current vnspo_* and legacy vnspeed_*).
$vnspo_cron_hooks = array(
	'vnspo_daily_maintenance',
	'vnspo_hourly_event',
	'vnspo_hive_mind_daily_tune',
	'vnspo_scheduled_database_backup',
	'vnspo_autopilot_analysis',
	'vnspeed_ai_review_verify',
	'vnspo_async_ai_caption_job',
	'vnspeed_retry_metrics_revocation',
	'vnspeed_upload_public_assets',
	'vnspo_performance_check',
	'vnspeed_send_aggregate_metrics',
	'vnspeed_refresh_edge_policy',
	'vnspo_cf_devmode_deactivate',
	'vnspo_database_cleanup',
	'vnspo_database_optimize_cron',
	'vnspo_update_external_assets',
	'vnspo_batch_media_sync',
	'vnspo_cache_warm_top_urls',
	'vnspo_single_warm',
	'vnspo_run_preloader',
	'vnspo_r2_verify_upload',
	'vnspo_async_push_snapshot',
	'vnspo_webp_batch_process',
	'vnspo_daily_pagespeed_check',
	'vnspo_daily_asset_update',
	'vnspo_refresh_local_gtag',
	'vnspo_preload_process',
	'vnspo_cpcss_cleanup',
	'vnspo_sync_threat_shield_event',
	'vnspo_send_telemetry',
	'vnspo_generate_post_critical_css',
);
foreach ( $vnspo_cron_hooks as $vnspo_hook ) {
	wp_clear_scheduled_hook( $vnspo_hook );
}

// 6. Delete the current and legacy cache directories from disk without following symlinks.
if ( ! function_exists( 'vnspo_uninstall_remove_directory' ) ) {
	/**
	 * Recursively remove a cache directory using lexical paths only.
	 *
	 * @param string                    $vnspo_dir           Target directory path.
	 * @param WP_Filesystem_Base|null   $vnspo_wp_filesystem Optional filesystem instance.
	 * @return void
	 */
	function vnspo_uninstall_remove_directory( $vnspo_dir, $vnspo_wp_filesystem = null ) {
		if ( is_link( $vnspo_dir ) ) {
			\wp_delete_file( $vnspo_dir );
			return;
		}
		if ( ! is_dir( $vnspo_dir ) ) {
			return;
		}

		$vnspo_iterator = new RecursiveIteratorIterator(
			new RecursiveDirectoryIterator( $vnspo_dir, FilesystemIterator::SKIP_DOTS ),
			RecursiveIteratorIterator::CHILD_FIRST
		);

		foreach ( $vnspo_iterator as $vnspo_fileinfo ) {
			if ( $vnspo_fileinfo->isLink() ) {
				\wp_delete_file( $vnspo_fileinfo->getPathname() );
				continue;
			}
			if ( $vnspo_fileinfo->isDir() ) {
				if ( $vnspo_wp_filesystem instanceof WP_Filesystem_Base ) {
					$vnspo_wp_filesystem->rmdir( $vnspo_fileinfo->getPathname(), false );
				} else {
					@rmdir( $vnspo_fileinfo->getPathname() ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir
				}
				continue;
			}
			\wp_delete_file( $vnspo_fileinfo->getPathname() );
		}

		if ( $vnspo_wp_filesystem instanceof WP_Filesystem_Base ) {
			$vnspo_wp_filesystem->rmdir( $vnspo_dir, false );
		} else {
			@rmdir( $vnspo_dir ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir
		}
	}
}

$vnspo_upload_dir = wp_upload_dir();
if ( ! function_exists( 'WP_Filesystem' ) ) {
	require_once ABSPATH . 'wp-admin/includes/file.php';
}
WP_Filesystem();
global $wp_filesystem;

$vnspo_base_upload_dir = trailingslashit( $vnspo_upload_dir['basedir'] );
foreach ( array( 'vnspo-cache', 'vnspo-page-cache' ) as $vnspo_cache_directory ) {
	vnspo_uninstall_remove_directory( $vnspo_base_upload_dir . $vnspo_cache_directory, $wp_filesystem );
}
foreach ( array( 'vnspo/min', 'vnspo' ) as $vnspo_extra_cache_directory ) {
	vnspo_uninstall_remove_directory( $vnspo_base_upload_dir . $vnspo_extra_cache_directory, $wp_filesystem );
}
