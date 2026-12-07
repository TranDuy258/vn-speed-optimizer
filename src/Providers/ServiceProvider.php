<?php

namespace VNSPO\Providers;

defined('ABSPATH') || exit;

/**
 * Service Provider Base Class
 *
 * This file exists to satisfy PSR-4 autoloader requirements.
 * The actual implementation is in VNSPO\Core\ServiceProvider.
 *
 * @package VNSPO\Providers
 */

// Load the Core implementation first
require_once __DIR__ . '/../Core/ServiceProvider.php';

/**
 * Extend from Core implementation to satisfy autoloader.
 *
 * @internal This class simply extends VNSPO\Core\ServiceProvider
 *           to make it available in the VNSPO\Providers namespace.
 */
class ServiceProvider extends \VNSPO\Core\ServiceProvider
{
    /**
     * Register services - implemented as empty stub.
     *
     * Child classes override this with their own registration logic.
     *
     * @return void
     */
    public function register()
    {
        // Stub - actual providers override this method
    }
}
