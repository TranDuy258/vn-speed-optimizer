<?php

namespace VNSPO\Providers;

use VNSPO\Core\ServiceProvider;
use VNSPO\Services\Database\BackupManager;

defined( 'ABSPATH' ) || exit;

/**
 * Backup Service Provider (v1.0.0)
 * Registers BackupManager into the VN-Nexus container.
 */
class BackupServiceProvider extends ServiceProvider {

	public function register() {
		$this->app->singleton( 'backup.manager', function () {
			return class_exists( BackupManager::class ) ? new BackupManager() : null;
		} );
	}

	public function boot() {
		if ( ! class_exists( BackupManager::class ) ) {
			return;
		}
		if ( ! \wp_next_scheduled( 'vnspo_scheduled_database_backup' ) ) {
			\wp_schedule_event( time(), 'twicedaily', 'vnspo_scheduled_database_backup' );
		}
	}
}
