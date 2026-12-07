<?php
namespace VNSPO\Core;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Base Service Provider
 */
abstract class ServiceProvider
{
    /** @var Application */
    protected $app;

    /**
     * Constructor
     */
    public function __construct($app)
    {
        $this->app = $app;
    }

    /**
     * Register services
     */
    abstract public function register();

    /**
     * Boot services
     */
    public function boot()
    {
        // Override in subclasses
    }

    /**
     * Get option value
     */
    protected function getOption($key, $default = null)
    {
        $option_key = 'VNSPO_' . $key;
        return get_option($option_key, $default);
    }
}
