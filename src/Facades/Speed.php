<?php

namespace VNSPO\Facades;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use VNSPO\Core\Facade;

/**
 * @method static mixed optimize()
 * @method static mixed status()
 */
class Speed extends Facade {

	protected static function getFacadeAccessor() {
		return 'speed.optimizer';
	}
}
