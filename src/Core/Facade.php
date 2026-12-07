<?php
namespace VNSPO\Core;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Facade Base Class
 */
abstract class Facade
{
    /** @var Application|null */
    protected static $app;

    /**
     * Get the accessor name
     */
    protected static function getFacadeAccessor()
    {
        throw new \RuntimeException(
            'Facade does not implement getFacadeAccessor method.'
        );
    }

    /**
     * Handle static calls
     */
    public static function __callStatic($method, $args)
    {
        $instance = static::resolveFacadeInstance(static::getFacadeAccessor());

        if (! $instance) {
            throw new \RuntimeException('A facade root has not been set.');
        }

        return $instance->$method(...$args);
    }

    /**
     * Resolve facade instance
     */
    protected static function resolveFacadeInstance($name)
    {
        if (is_object($name)) {
            return $name;
        }

        return Container::getInstance()->make($name);
    }
}
