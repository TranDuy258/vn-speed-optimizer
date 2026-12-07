<?php

namespace VNSPO\Services\Optimization;

defined('ABSPATH') || exit;

/**
 * BotIntelligence — Identifies search engine bots and tunes cache TTL accordingly.
 *
 * @package VNSPO\Services\Optimization
 */
class BotIntelligence
{
    private static $known_bots = [
        'googlebot',
        'bingbot',
        'slurp',
        'duckduckbot',
        'baiduspider',
        'yandexbot',
        'sogou',
        'facebot',
        'facebookexternalhit',
        'ia_archiver',
    ];

    public function boot(): void
    {
    }

    public static function isBot(): bool
    {
        if (empty($_SERVER['HTTP_USER_AGENT'])) {
            return false;
        }

        $ua = strtolower(\sanitize_text_field(\wp_unslash($_SERVER['HTTP_USER_AGENT'])));
        foreach (self::$known_bots as $bot) {
            if (false !== strpos($ua, $bot)) {
                return true;
            }
        }
        return false;
    }
}
