<?php

namespace VNSPO\Providers;

use VNSPO\Core\ServiceProvider;
use VNSPO\Services\Cloud\BrainClient;
use VNSPO\Services\Cloud\PolicyStore;
use VNSPO\Services\Cloud\AggregateMetricsSender;

defined('ABSPATH') || exit;

/**
 * Monitoring Service Provider.
 */
class MonitoringServiceProvider extends ServiceProvider
{
    public function register()
    {
        $this->app->singleton('edge.policy', function () {
            return class_exists(PolicyStore::class) ? new PolicyStore() : new \stdClass();
        });

        $this->app->singleton('edge.brain', function () {
            return class_exists(BrainClient::class) ? new BrainClient($this->app->make('edge.policy')) : new \stdClass();
        });
    }

    public function boot()
    {
        $brain = $this->app->make('edge.brain');
        if (method_exists($brain, 'schedule')) {
            $brain->schedule();
        }
        if (method_exists($brain, 'maybeRefreshAsync')) {
            $brain->maybeRefreshAsync();
        }

        $metrics = new AggregateMetricsSender($brain);
        $metrics->schedule();
    }
}
