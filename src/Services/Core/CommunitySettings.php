<?php

namespace VNSPO\Services\Core;

defined('ABSPATH') || exit;

/** Canonical opt-in policy for community acceleration. */
final class CommunitySettings
{
    /**
     * Read the canonical option, falling back to the legacy option only when
     * the canonical key is absent. An explicit false must always win.
     */
    public static function isEnabled($options): bool
    {
        if (!\is_array($options)) {
            return false;
        }

        // Legacy feature flags are not consent. Require the independent public
        // asset/Edge consent before any legacy community service can boot.
        $assetConsent = !empty($options['vnspeed_edge_asset_consent'])
            || (\function_exists('get_option') && (bool) \get_option('vnspeed_edge_asset_consent', false));
        if (!$assetConsent) {
            return false;
        }

        if (\array_key_exists('community_acceleration', $options)) {
            return !empty($options['community_acceleration']);
        }

        return !empty($options['community_cdn']);
    }
}
