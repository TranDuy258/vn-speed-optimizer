<?php

namespace VNSPO\Providers;

use VNSPO\Core\ServiceProvider;
use VNSPO\Services\AssetManager;
use VNSPO\Services\DatabaseOptimizer;

class MainServiceProvider extends ServiceProvider
{
    public function register()
    {
        $this->app->singleton('asset.manager', function () {
            return new AssetManager();
        });

        $this->app->singleton('db.optimizer', function () {
            return new DatabaseOptimizer();
        });
    }

    public function boot()
    {
        // Instantiate AssetManager to run hooks automatically
        $this->app->make('asset.manager');
    }
}
