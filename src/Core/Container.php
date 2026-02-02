<?php

namespace VNSPO\Core;

class Container
{
    protected static $instance;
    protected $bindings = [];
    protected $instances = [];

    public function bind($abstract, $concrete = null, $shared = false)
    {
        if (is_null($concrete)) {
            $concrete = $abstract;
        }

        $this->bindings[$abstract] = compact('concrete', 'shared');
    }

    public function singleton($abstract, $concrete = null)
    {
        $this->bind($abstract, $concrete, true);
    }

    public function make($abstract, $parameters = [])
    {
        if (!isset($this->bindings[$abstract])) {
            // Simple auto-wiring or return new instance if class exists
            if (class_exists($abstract)) {
                return new $abstract();
            }
            /* translators: %s: Class or Interface name */
            throw new \Exception(sprintf(\esc_html__('Target [%s] is not binding.', 'vn-speed-optimizer'), \esc_html($abstract)));
        }

        $binding = $this->bindings[$abstract];

        if ($binding['shared'] && isset($this->instances[$abstract])) {
            return $this->instances[$abstract];
        }

        $concrete = $binding['concrete'];
        $object = ($concrete instanceof \Closure) ? $concrete($this) : new $concrete;

        if ($binding['shared']) {
            $this->instances[$abstract] = $object;
        }

        return $object;
    }

    public static function getInstance()
    {
        if (is_null(static::$instance)) {
            static::$instance = new static;
        }
        return static::$instance;
    }

    public static function setInstance(Container $container = null)
    {
        return static::$instance = $container;
    }
}
