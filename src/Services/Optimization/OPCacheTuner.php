<?php

namespace VNSPO\Services\Optimization;

defined('ABSPATH') || exit;

/**
 * OPCacheTuner — Checks and provides diagnostic info for PHP Zend OPcache configuration.
 *
 * @package VNSPO\Services\Optimization
 */
class OPCacheTuner
{
    public function boot(): void
    {
    }

    public function getStatus(): array
    {
        if (!function_exists('opcache_get_status')) {
            return ['enabled' => false];
        }

        $status = @opcache_get_status(false);
        return is_array($status) ? $status : ['enabled' => false];
    }
}
