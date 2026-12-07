<?php

namespace VNSPO\Services\Cloud;

defined('ABSPATH') || exit;

/**
 * Stores Edge Brain policy locally so frontend requests never wait on the API.
 */
class PolicyStore
{
    private const OPTION_KEY = 'vnspo_edge_policy';
    private const DEFAULT_TTL = 21600; // 6 hours.
    private const STALE_TTL = 86400; // 24 hours.

    public function get(): array
    {
        $policy = \get_option(self::OPTION_KEY, []);
        if (!is_array($policy)) {
            return [];
        }

        $expires = isset($policy['_expires']) ? (int) $policy['_expires'] : 0;
        $stale_until = isset($policy['_stale_until']) ? (int) $policy['_stale_until'] : 0;

        if ($stale_until > 0 && $stale_until < time()) {
            return [];
        }

        $policy['_stale'] = $expires > 0 && $expires < time();
        return $policy;
    }

    public function getSection(string $section): array
    {
        $policy = $this->get();
        return isset($policy[$section]) && is_array($policy[$section]) ? $policy[$section] : [];
    }

    public function isExpired(): bool
    {
        $policy = \get_option(self::OPTION_KEY, []);
        if (!is_array($policy) || empty($policy)) {
            return true;
        }

        $expires = isset($policy['_expires']) ? (int) $policy['_expires'] : 0;
        return $expires > 0 && $expires < time();
    }

    public function status(): array
    {
        $policy = $this->get();
        return [
            'available' => !empty($policy),
            'stale' => !empty($policy['_stale']),
            'updated' => isset($policy['_updated']) ? (int) $policy['_updated'] : 0,
            'expires' => isset($policy['_expires']) ? (int) $policy['_expires'] : 0,
        ];
    }

    public function put(array $policy, int $ttl = self::DEFAULT_TTL): void
    {
        $clean = $this->sanitizePolicy($policy);
        $now = time();
        $clean['_updated'] = $now;
        $clean['_expires'] = $now + max(300, $ttl);
        $clean['_stale_until'] = $now + self::STALE_TTL;
        \update_option(self::OPTION_KEY, $clean, false);
    }

    private function sanitizePolicy(array $policy): array
    {
        $allowed = [
            'recommendations',
            'delay_js_exclusions',
            'script_exclusions',
            'adaptive',
            'prefetch_rules',
            'ai_rules',
            'critical_css',
            'rucss',
            'meta',
        ];

        $clean = [];
        foreach ($allowed as $key) {
            if (isset($policy[$key])) {
                $clean[$key] = $this->sanitizeValue($policy[$key]);
            }
        }

        return $clean;
    }

    private function sanitizeValue($value)
    {
        if (is_array($value)) {
            $out = [];
            foreach ($value as $key => $item) {
                $safe_key = is_int($key) ? $key : \sanitize_key((string) $key);
                $out[$safe_key] = $this->sanitizeValue($item);
            }
            return $out;
        }

        if (is_bool($value) || is_int($value) || is_float($value) || null === $value) {
            return $value;
        }

        return \sanitize_text_field((string) $value);
    }
}
