<?php

namespace VNSPO\Core;

abstract class ServiceProvider {


	protected $app;

	public function __construct( $app ) {
		$this->app = $app;
	}

	abstract public function register();

	public function boot() {}

	/**
	 * Get option value from WordPress options table
	 *
	 * @param string $key Option key with VNSPO_ prefix
	 * @param mixed  $default Default value if option doesn't exist
	 * @return mixed Option value
	 */
	protected function getOption( $key, $default = null ) {
		$option_key = 'VNSPO_' . $key;
		return get_option( $option_key, $default );
	}
}
