<?php

namespace VNSPO\Providers;

use VNSPO\Core\ServiceProvider;
use VNSPO\Services\OptimizationService;
use VNSPO\Services\BrowserCache;
use VNSPO\Services\YouTubeLazy;
use VNSPO\Services\PageCache;
use VNSPO\Services\AssetOptimizer;

class OptimizationServiceProvider extends ServiceProvider
{
    public function register()
    {
        // Bind Core Services
        $this->app->singleton('browser.cache', function () {
            return new BrowserCache();
        });

        $this->app->singleton('youtube.lazy', function () {
            return new YouTubeLazy();
        });

        $this->app->singleton('page.cache', function () {
            return new PageCache();
        });

        $this->app->singleton('asset.optimizer', function () {
            return new AssetOptimizer();
        });
    }

    public function boot()
    {
        // Init services that need to hook immediately
        $this->app->make('browser.cache');
        $this->app->make('youtube.lazy');
        $this->app->make('page.cache');
        $this->app->make('asset.optimizer');
    }
}
