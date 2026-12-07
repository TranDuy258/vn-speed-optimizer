<?php namespace VNSPO\Services\Core;
 defined('ABSPATH') || exit;
 /** * SmartFacade - Static Proxy to Service Container * * Allows static access to registered services (e.g. 'community.network', 'r2.storage') * from anywhere in the codebase without passing dependencies manually. */
 class SmartFacade {
 /** * @var mixed The Application/Container instance */
 private static $app;
 /** * Set the application container * * @param mixed $app */
 public static function setApplication($app) {
 self::$app = $app;
 }
 /** * Resolve a service from the container * * @param string $service Service ID (e.g. 'community.network') * @return mixed|null Service instance or null if not found */
 public static function make($service) {
 if (!self::$app) {
 return null;
 }
 // 1. Try method make()
 if (method_exists(self::$app, 'make')) {
 try {
 return self::$app->make($service);
 }
 catch (\Exception $e) {
 return null;
 }
 }
 // 2. Try array access
 if (isset(self::$app[$service])) {
 return self::$app[$service];
 }
 return null;
 }
 }
 