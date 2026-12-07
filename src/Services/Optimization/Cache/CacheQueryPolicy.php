<?php

namespace VNSPO\Services\Optimization\Cache;

if (! defined('ABSPATH')) {
	exit;
}

/** Cache-key-neutral query parameters shared by PHP and server rewrites. */
final class CacheQueryPolicy
{
	private const TRACKING_QUERY_PATTERN = '^(?:(?:utm_[a-z0-9_]+|fbclid|gclid)=[a-zA-Z0-9._~%+\\-]*)(?:&(?:utm_[a-z0-9_]+|fbclid|gclid)=[a-zA-Z0-9._~%+\\-]*)*$';

	public static function trackingQueryPattern(): string
	{
		return self::TRACKING_QUERY_PATTERN;
	}

	public static function isCacheSafe(string $query): bool
	{
		if ('' === $query) {
			return true;
		}
		if (1 === preg_match('#\\A' . substr(self::TRACKING_QUERY_PATTERN, 1, -1) . '\\z#iD', $query)) {
			return true;
		}
		if (function_exists('apply_filters')) {
			$ignored = \apply_filters('vnspo_cache_ignored_query_params', array('fbclid', 'gclid'));
			if (is_array($ignored) && ! empty($ignored)) {
				parse_str($query, $params);
				if (is_array($params) && ! empty($params)) {
					foreach (array_keys($params) as $key) {
						if (! in_array((string) $key, $ignored, true) && 0 !== strpos((string) $key, 'utm_')) {
							return false;
						}
					}
					return true;
				}
			}
		}
		return false;
	}
}
