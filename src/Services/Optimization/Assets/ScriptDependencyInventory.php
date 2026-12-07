<?php

namespace VNSPO\Services\Optimization\Assets;

defined('ABSPATH') || exit;

/** Local, administrator-only script handle/dependency inventory for opted-in Edge analysis. */
final class ScriptDependencyInventory
{
	private const TRANSIENT_KEY = 'vnspo_script_dependency_inventory';
	private const MAX_HANDLES = 20;
	private const MAX_DEPENDENCIES = 12;

	public function boot(): void
	{
		\add_action('wp_enqueue_scripts', [$this, 'capture'], 99999);
	}

	public function capture(): void
	{
		if (\is_admin() || !\current_user_can('manage_options')
			|| !\get_option('vnspo_telemetry_consent', false)
			|| '' === (string) \get_option('vnspeed_edge_site_ref', '')) {
			return;
		}

		global $wp_scripts;
		if (!\is_object($wp_scripts) || !isset($wp_scripts->queue, $wp_scripts->registered)
			|| !\is_array($wp_scripts->queue) || !\is_array($wp_scripts->registered)) {
			return;
		}

		$inventory = [];
		$visit = function ($rawHandle) use (&$visit, &$inventory, $wp_scripts): void {
			$handle = $this->normalizeHandle($rawHandle);
			if ('' === $handle || isset($inventory[$handle]) || count($inventory) >= self::MAX_HANDLES
				|| !isset($wp_scripts->registered[$rawHandle])) {
				return;
			}

			$registered = $wp_scripts->registered[$rawHandle];
			$src = isset($registered->src) && \is_string($registered->src) ? $registered->src : '';
			$inventory[$handle] = [
				'handle' => $handle,
				'kind' => $this->classify($handle, $src),
				'dependencies' => [],
			];
			$dependencies = [];
			$rawDependencies = isset($registered->deps) && \is_array($registered->deps) ? $registered->deps : [];
			foreach (\array_slice($rawDependencies, 0, self::MAX_DEPENDENCIES) as $dependency) {
				$dependencyHandle = $this->normalizeHandle($dependency);
				if ('' !== $dependencyHandle) {
					$dependencies[] = $dependencyHandle;
					$visit($dependency);
				}
			}

			$inventory[$handle]['dependencies'] = \array_values(\array_unique($dependencies));
		};

		foreach (\array_slice($wp_scripts->queue, 0, self::MAX_HANDLES) as $handle) {
			$visit($handle);
		}
		if (!$inventory) {
			return;
		}

		$known = \array_fill_keys(\array_keys($inventory), true);
		foreach ($inventory as &$entry) {
			$entry['dependencies'] = \array_values(\array_filter($entry['dependencies'], static function ($handle) use ($known) {
				return isset($known[$handle]);
			}));
		}
		unset($entry);
		\ksort($inventory, SORT_STRING);
		\set_transient(self::TRANSIENT_KEY, \array_values($inventory), DAY_IN_SECONDS);
	}

	private function normalizeHandle($handle): string
	{
		if (!\is_string($handle)) {
			return '';
		}
		$handle = \strtolower($handle);
		return 1 === \preg_match('/^[a-z0-9_-]{1,64}$/D', $handle) ? $handle : '';
	}

	private function classify(string $handle, string $src): string
	{
		$path = (string) \wp_parse_url($src, PHP_URL_PATH);
		if (0 === \strpos($handle, 'wp-') || false !== \strpos($path, '/wp-includes/')) {
			return 'wordpress_core';
		}

		$homeHost = \strtolower((string) \wp_parse_url(\home_url('/'), PHP_URL_HOST));
		$srcHost = \strtolower((string) \wp_parse_url($src, PHP_URL_HOST));
		return '' === $srcHost || $srcHost === $homeHost ? 'first_party' : 'third_party';
	}
}
