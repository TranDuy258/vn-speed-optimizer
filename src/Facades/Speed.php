<?php

namespace VNSPO\Facades;

use VNSPO\Core\Facade;

/**
 * @method static mixed optimize()
 * @method static mixed status()
 */
class Speed extends Facade
{
    protected static function getFacadeAccessor()
    {
        return 'speed.optimizer';
    }
}
