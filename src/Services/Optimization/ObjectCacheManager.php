<?php

namespace VNSPO\Services\Optimization;

defined('ABSPATH') || exit;

/**
 * ObjectCacheManager — Coordinates WordPress persistent object caching.
 *
 * @package VNSPO\Services\Optimization
 */
class ObjectCacheManager
{
    private $options;

    public function __construct()
    {
        $this->options = \get_option('vnspo_options', []);
    }

    public function boot(): void
    {
        if (empty($this->options['object_cache_manager_enabled'])) {
            return;
        }

        \add_action('admin_notices', [$this, 'checkObjectCacheStatus']);
    }

    public function checkObjectCacheStatus(): void
    {
        if (!\current_user_can('manage_options')) {
            return;
        }

        if (\wp_using_ext_object_cache()) {
            return;
        }

        // Inform admin about available object-cache drop-in
    }

    public function is_active(): bool
    {
        return \wp_using_ext_object_cache();
    }
}
