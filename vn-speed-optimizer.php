<?php

/**
 * Plugin Name:       VN Speed Optimizer
 * Plugin URI:        https://vn-speed.ttpdn.com/
 * Description:       High-performance optimization suite: Static HTML Cache, Async Assets, and LCP Fixer.
 * Version:           1.0.0
 * Author:            TranDuy258
 * Author URI:        https://vn-speed.ttpdn.com/
 * License:           GPL v2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       vn-speed-optimizer
 * Requires at least: 5.8
 * Requires PHP: 7.4
 */

namespace VNSPO;

use VNSPO\Core\Application;
use VNSPO\Providers\AppServiceProvider;
use VNSPO\Providers\OptimizationServiceProvider;

if (!defined('ABSPATH')) {
    exit;
}

// Plugin constants
define('VNSPO_VERSION', '1.0.0');
define('VNSPO_PATH', \plugin_dir_path(__FILE__));
define('VNSPO_URL', \plugin_dir_url(__FILE__));

// 1. PSR-4 Autoloader
spl_autoload_register(function ($class) {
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
});

// 2. Bootstrap Application
$vnspo_app = Application::getInstance();

// 3. Register Providers
$vnspo_app->register(AppServiceProvider::class);
$vnspo_app->register(OptimizationServiceProvider::class);
$vnspo_app->register(\VNSPO\Providers\AdminServiceProvider::class);
$vnspo_app->register(\VNSPO\Providers\MainServiceProvider::class);

// 4. Boot Application (on plugins_loaded)
// Boot Plugin
\add_action('plugins_loaded', function () use ($vnspo_app) {
    if (method_exists($vnspo_app, 'boot')) {
        $vnspo_app->boot();
    }
});

/**
 * Helper function to access the container or resolve dependencies.
 *
 * @param string|null $abstract
 * @return mixed|\VNSPO\Core\Application
 */
if (!function_exists('vnspo')) {
    function vnspo($abstract = null)
    {
        if (is_null($abstract)) {
            return Application::getInstance();
        }
        return Application::getInstance()->make($abstract);
    }
}
