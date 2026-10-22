<?php

namespace VNSPO\Providers;

use VNSPO\Core\ServiceProvider;
use VNSPO\Services\AdminPage;

class AdminServiceProvider extends ServiceProvider {


	public function register() {
		// Only load admin logic if in admin area
		if ( is_admin() ) {
			$this->app->singleton(
				'admin.page',
				function () {
					return new AdminPage();
				}
			);
		}
	}

	public function boot() {
		if ( is_admin() ) {
			$admin_page = $this->app->make( 'admin.page' );
			if ( method_exists( $admin_page, 'boot' ) ) {
				$admin_page->boot();
			}
		}
	}
}
