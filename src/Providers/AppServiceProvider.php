<?php

namespace VNSPO\Providers;

if (!defined('ABSPATH')) {
    exit;
}

use VNSPO\Core\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register()
    {
        // Bind Core Services
        $this->app->singleton('config', function () {
            // Placeholder: In a real app, this would load config files
            return [];
        });

        // Register other providers here if needed
    }

    public function boot()
    {
        // Hook into WordPress here
        add_action('init', function () {
            // Boot logic
        });
    }
}
