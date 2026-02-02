<?php

namespace VNSPO\Core;

class Application extends Container
{
    protected $providers = [];
    protected $booted = false;

    public function __construct()
    {
        static::setInstance($this);
    }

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

    protected function bootProvider($provider)
    {
        if (method_exists($provider, 'boot')) {
            $provider->boot();
        }
    }
}
