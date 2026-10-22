<?php
/*
Plugin Name: VN Speed Optimizer - Redis Object Cache
Description: Redis backend for the WordPress Object Cache.
Version: 1.1.0
Author: VN Speed Optimizer
*/

if ( ! defined( 'ABSPATH' ) ) {
	die();
}

if ( ! defined( 'WP_REDIS_HOST' ) ) {
	define( 'WP_REDIS_HOST', '127.0.0.1' );
}

if ( ! defined( 'WP_REDIS_PORT' ) ) {
	define( 'WP_REDIS_PORT', 6379 );
}

/**
 * VN Speed Optimizer Object Cache Class
 */
class VNSPO_Object_Cache {


	private $redis;
	private $cache                 = array();
	private $global_groups         = array( 'users', 'userlogins', 'usermeta', 'user_meta', 'site-transient', 'site-options', 'site-lookup', 'blog-lookup', 'blog-details', 'rss', 'global-posts', 'blog-id-cache' );
	private $non_persistent_groups = array( 'comment', 'counts', 'plugins' );

	public $cache_hits   = 0;
	public $cache_misses = 0;

	public function __construct() {
		if ( class_exists( 'Redis' ) ) {
			try {
				$this->redis = new Redis();
				$this->redis->connect( WP_REDIS_HOST, WP_REDIS_PORT, 1 ); // 1s timeout
				// Optional: Auth
				if ( defined( 'WP_REDIS_PASSWORD' ) ) {
					$this->redis->auth( WP_REDIS_PASSWORD );
				}
				if ( defined( 'WP_REDIS_DATABASE' ) ) {
					$this->redis->select( WP_REDIS_DATABASE );
				}
			} catch ( Exception $e ) {
				$this->redis = null;
			}
		}
	}

	public function get( $key, $group = 'default', $force = false, &$found = null ) {
		if ( ! $this->redis ) {
			$found = false;
			return false;
		}

		$derived_key = $this->build_key( $key, $group );

		if ( isset( $this->cache[ $derived_key ] ) && ! $force ) {
			$found = true;
			++$this->cache_hits;
			return $this->cache[ $derived_key ];
		}

		$result = $this->redis->get( $derived_key );

		if ( $result === false ) {
			$found = false;
			++$this->cache_misses;
			return false;
		}

		$found = true;
		++$this->cache_hits;
		$value                       = maybe_unserialize( $result );
		$this->cache[ $derived_key ] = $value;
		return $value;
	}

	public function set( $key, $data, $group = 'default', $expire = 0 ) {
		if ( ! $this->redis ) {
			return false;
		}

		$derived_key = $this->build_key( $key, $group );
		$value       = maybe_serialize( $data );

		if ( $expire > 0 ) {
			$result = $this->redis->setex( $derived_key, $expire, $value );
		} else {
			$result = $this->redis->set( $derived_key, $value );
		}

		if ( $result ) {
			$this->cache[ $derived_key ] = $data;
		}

		return $result;
	}

	public function delete( $key, $group = 'default' ) {
		if ( ! $this->redis ) {
			return false;
		}
		$derived_key = $this->build_key( $key, $group );
		unset( $this->cache[ $derived_key ] );
		return $this->redis->del( $derived_key );
	}

	public function flush() {
		if ( $this->redis ) {
			$this->cache = array();
			return $this->redis->flushDb();
		}
		return false;
	}

	public function add_global_groups( $groups ) {
		$groups              = (array) $groups;
		$this->global_groups = array_merge( $this->global_groups, $groups );
		$this->global_groups = array_unique( $this->global_groups );
	}

	public function add_non_persistent_groups( $groups ) {
		$groups                      = (array) $groups;
		$this->non_persistent_groups = array_merge( $this->non_persistent_groups, $groups );
		$this->non_persistent_groups = array_unique( $this->non_persistent_groups );
	}

	private function build_key( $key, $group = 'default' ) {
		if ( empty( $group ) ) {
			$group = 'default';
		}
		$prefix = 'wp_:'; // Default prefix
		if ( is_multisite() ) {
			$prefix = 'wp_' . get_current_blog_id() . ':';
		}
		return $prefix . $group . ':' . $key;
	}
}

/**
 * Standard WordPress Object Cache API
 */
function wp_cache_add( $key, $data, $group = '', $expire = 0 ) {
	global $wp_object_cache;
	if ( ! $wp_object_cache->get( $key, $group ) ) {
		return $wp_object_cache->set( $key, $data, $group, $expire );
	}
	return false;
}

function wp_cache_close() {
	return true;
}

function wp_cache_decr( $key, $offset = 1, $group = '' ) {
	// Not implemented directly in this simple version
	return true;
}

function wp_cache_delete( $key, $group = '' ) {
	global $wp_object_cache;
	return $wp_object_cache->delete( $key, $group );
}

function wp_cache_flush() {
	global $wp_object_cache;
	return $wp_object_cache->flush();
}

function wp_cache_get( $key, $group = '', $force = false, &$found = null ) {
	global $wp_object_cache;
	return $wp_object_cache->get( $key, $group, $force, $found );
}

function wp_cache_incr( $key, $offset = 1, $group = '' ) {
	// Not implemented directly
	return true;
}

function wp_cache_init() {
	global $wp_object_cache;
	$wp_object_cache = new VNSPO_Object_Cache();
}

function wp_cache_replace( $key, $data, $group = '', $expire = 0 ) {
	global $wp_object_cache;
	return $wp_object_cache->set( $key, $data, $group, $expire );
}

function wp_cache_set( $key, $data, $group = '', $expire = 0 ) {
	global $wp_object_cache;
	return $wp_object_cache->set( $key, $data, $group, $expire );
}

function wp_cache_switch_to_blog( $blog_id ) {
	return true;
}

function wp_cache_add_global_groups( $groups ) {
	global $wp_object_cache;
	$wp_object_cache->add_global_groups( $groups );
}

function wp_cache_add_non_persistent_groups( $groups ) {
	global $wp_object_cache;
	$wp_object_cache->add_non_persistent_groups( $groups );
}
