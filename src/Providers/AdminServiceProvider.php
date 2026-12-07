<?php

namespace VNSPO\Providers;

use VNSPO\Core\ServiceProvider;
use VNSPO\Services\Admin\AdminPage;
use VNSPO\Services\Admin\CloudflarePairingController;
use VNSPO\Services\Admin\PublicAssetSharing;
use VNSPO\Services\Admin\SetupWizard;

class AdminServiceProvider extends ServiceProvider {

	public function register() {
		// Register without is_admin() guard — is_admin() is not reliable
		// during register() which runs before plugins_loaded.
		$this->app->singleton( 'admin.page', function () {
			return new AdminPage();
		} );

		$this->app->singleton( 'admin.conflict_manager', function () {
			$class = '\\VNSPO\\Admin\\ConflictManager';
			return \class_exists( $class ) ? new $class() : null;
		} );

		$this->app->singleton( 'admin.bar_widget', function () {
			$class = '\\VNSPO\\Admin\\AdminBarWidget';
			return \class_exists( $class ) ? new $class() : null;
		} );

		$this->app->singleton( 'admin.analytics', function () {
			$class = '\\VNSPO\\Admin\\AnalyticsDashboard';
			return \class_exists( $class ) ? new $class() : null;
		} );

		$this->app->singleton( 'admin.cloudflare', function () {
			$class = '\\VNSPO\\Admin\\CloudflareSettingsPage';
			return \class_exists( $class ) ? new $class() : null;
		} );

		// SetupWizard: registered unconditionally so its admin_init hook
		// (priority 1) fires reliably when ?page=vnspo-setup-wizard is requested.
		$this->app->singleton( 'admin.setup_wizard', function () {
			return new SetupWizard();
		} );

		$this->app->singleton( 'admin.public_asset_sharing', function () {
			return new PublicAssetSharing();
		} );

		$this->app->singleton( 'admin.edge_pairing', function () {
			return new CloudflarePairingController();
		} );
	}

	public function boot() {
		// Admin Bar is also rendered on public pages for authenticated admins,
		// so its hooks must be registered on both frontend and wp-admin requests.
		$this->app->make( 'admin.bar_widget' );

		// Register the opt-in asset queue in both web and cron contexts. The
		// service performs no upload until asset consent and selection exist.
		$asset_sharing = $this->app->make( 'admin.public_asset_sharing' );
		if ( $asset_sharing && method_exists( $asset_sharing, 'boot' ) ) {
			$asset_sharing->boot();
		}

		$edge_pairing = $this->app->make( 'admin.edge_pairing' );
		if ( $edge_pairing && method_exists( $edge_pairing, 'boot' ) ) {
			$edge_pairing->boot();
		}

		// Instantiate other admin services only in admin context
		if ( \is_admin() ) {
			$admin_page = $this->app->make( 'admin.page' );
			if ( method_exists( $admin_page, 'boot' ) ) {
				$admin_page->boot();
			}

			// Instantiate SetupWizard — registers add_action('admin_init', ..., 1)
			$this->app->make( 'admin.setup_wizard' );
		}
	}
}
