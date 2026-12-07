<?php
namespace VNSPO\Core;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Simple Dependency Injection Container
 */
class Container
{
    /** @var Container|null */
    protected static $instance;

    /** @var array */
    protected $bindings = [];

    /** @var array */
    protected $instances = [];

    /** @var array */
    protected $aliases = [];

    /**
     * Register a binding
     */
    public function bind($abstract, $concrete = null, $shared = false)
    {
        if (is_null($concrete)) {
            $concrete = $abstract;
        }
        $this->bindings[$abstract] = compact('concrete', 'shared');
    }

    /**
     * Register a singleton binding
     */
    public function singleton($abstract, $concrete = null)
    {
        $this->bind($abstract, $concrete, true);
    }

    /**
     * Alias a type to a different name
     */
    public function alias($abstract, $alias)
    {
        $this->aliases[$alias] = $abstract;
    }

    /**
     * Resolve a service
     */
    public function make($abstract, $parameters = [])
    {
        if (isset($this->aliases[$abstract])) {
            $abstract = $this->aliases[$abstract];
        }
        if (! isset($this->bindings[$abstract])) {
            if (class_exists($abstract)) {
                return new $abstract();
            }
            throw new \Exception(\esc_html(
                sprintf('Target [%s] is not binding.', $abstract)
            ));
        }

        $binding = $this->bindings[$abstract];

        if ($binding['shared'] && isset($this->instances[$abstract])) {
            return $this->instances[$abstract];
        }

        $concrete = $binding['concrete'];
        $object = ($concrete instanceof \Closure) ? $concrete($this) : new $concrete();

        if ($binding['shared']) {
            $this->instances[$abstract] = $object;
        }

        return $object;
    }

    /**
     * Check if an abstract type is bound or resolved (PSR-11 compatible).
     */
    public function has($abstract)
    {
        if (isset($this->aliases[$abstract])) {
            $abstract = $this->aliases[$abstract];
        }
        return isset($this->bindings[$abstract]) || isset($this->instances[$abstract]);
    }

    /**
     * Alias of make() for PSR-11 compatibility.
     */
    public function get($abstract)
    {
        return $this->make($abstract);
    }

    /**
     * Get singleton instance
     */
    public static function getInstance()
    {
        if (is_null(static::$instance)) {
            static::$instance = new static();
        }
        return static::$instance;
    }

    /**
     * Set singleton instance
     */
    public static function setInstance(?Container $container = null)
    {
        return static::$instance = $container;
    }

    /**
     * Check if service is bound
     */
    public function bound($abstract)
    {
        if (isset($this->aliases[$abstract])) {
            $abstract = $this->aliases[$abstract];
        }
        return isset($this->bindings[$abstract]) || isset($this->instances[$abstract]);
    }
}
