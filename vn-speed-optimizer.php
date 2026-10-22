<?php

/**
 * Plugin Name:       VN Speed Optimizer
 * Plugin URI:        https://vnnexus.com/vn-speed-optimizer
 * Description:       High-performance optimization suite: Static HTML Cache, Async Assets, and LCP Fixer.
 * Version:           1.1.0
 * Author:            TranDuy258
 * Author URI:        https://profiles.wordpress.org/tranduy258
 * License:           GPL v2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       vn-speed-optimizer
 * Domain Path:       /languages
 *
 * phpcs:disable WordPress.WP.I18n.TextDomainMismatch -- Text domain matches plugin slug per WordPress.org requirements, not folder name
 * Requires at least: 5.8
 * Requires PHP: 7.4
 *
 * @package           VNSPO
 */

namespace VNSPO;

use VNSPO\Core\Application;
use VNSPO\Providers\AppServiceProvider;
use VNSPO\Providers\OptimizationServiceProvider;

if (! defined('ABSPATH')) {
	exit;
}

// Plugin constants
// Plugin constants
define('VNSPO_VERSION', '1.1.0');
define('VNSPO_P2P_ENABLED', true); // Feature flag for v1.1
define('VNSPO_PLUGIN_FILE', __FILE__); // Main plugin file path
define('VNSPO_PATH', \plugin_dir_path(__FILE__));
define('VNSPO_URL', \plugin_dir_url(__FILE__));
define('VNSPO_PLUGIN_URL', \plugin_dir_url(__FILE__)); // Alias for consistency

// 1. PSR-4 Autoloader
spl_autoload_register(
	function ($class) {
		// Project-specific namespace prefix
		$prefix = 'VNSPO\\';

		// Base directory for the namespace prefix
		$base_dir = VNSPO_PATH . 'src/';

		// Does the class use the namespace prefix?
		$len = strlen($prefix);
		if (strncmp($prefix, $class, $len) !== 0) {
			return;
		}

		// Get the relative class name
		$relative_class = substr($class, $len);

		// Replace the namespace prefix with the base directory, replace namespace
		// separators with directory separators in the relative class name, append
		// with .php
		$file = $base_dir . str_replace('\\', '/', $relative_class) . '.php';

		// If the file exists, require it
		if (file_exists($file)) {
			require $file;
		}
	}
);

/**
 * Service initialization is now handled by MainServiceProvider.php
 * Legacy direct instantiation has been removed to prevent "Class Not Found" errors
 * due to namespace refactoring.
 */


// AdminPage is initialized via AdminServiceProvider

// 2. Bootstrap Application
$vnspo_app = Application::getInstance();

// 3. Register Providers
$vnspo_app->register(AppServiceProvider::class);
$vnspo_app->register(OptimizationServiceProvider::class);
$vnspo_app->register(\VNSPO\Providers\AdminServiceProvider::class);
$vnspo_app->register(\VNSPO\Providers\MainServiceProvider::class);

// 4. Boot Application (on plugins_loaded)
// Boot Plugin
// 4. Boot Application (on plugins_loaded)
// Boot Plugin
\add_action(
	'plugins_loaded',
	function () use ($vnspo_app) {
		// Text Domain loaded via header

		if (method_exists($vnspo_app, 'boot')) {
			$vnspo_app->boot();
		}
	}
);

/**
 * Helper function to access the container or resolve dependencies.
 *
 * @param string|null $service_name Service name or null.
 * @return mixed|\VNSPO\Core\Application
 */
if (! function_exists('vnspo')) {
	function vnspo($service_name = null)
	{
		if (is_null($service_name)) {
			return Application::getInstance();
		}
		return Application::getInstance()->make($service_name);
	}
}
