<?php
namespace VNSPO\Core;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Application Container
 */
class Application extends Container
{
    /** @var array */
    protected $providers = [];

    /** @var bool */
    protected $booted = false;

    /**
     * Constructor
     */
    public function __construct()
    {
        static::setInstance($this);
    }

    /**
     * Register a service provider
     */
    public function register($provider)
    {
        if (is_string($provider)) {
            $provider = new $provider($this);
        }

        $provider->register();
        $this->providers[] = $provider;

        if ($this->booted) {
            $this->bootProvider($provider);
        }
    }

    /**
     * Boot all providers
     */
    public function boot()
    {
        if ($this->booted) {
            return;
        }

        foreach ($this->providers as $provider) {
            $this->bootProvider($provider);
        }

        $this->booted = true;
    }

    /**
     * Boot a single provider
     */
    protected function bootProvider($provider)
    {
        if (method_exists($provider, 'boot')) {
            $provider->boot();
        }
    }
}
