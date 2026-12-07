<?php

namespace VNSPO\Services\Optimization\Network;

use VNSPO\Services\Core\BaseService;

defined('ABSPATH') || exit;

/**
 * CachePreloader — Multi-sitemap cache crawler and warm-up engine.
 *
 * Automatically detects sitemaps across WordPress Core, Yoast, RankMath, and SEOPress,
 * maintaining a persistent queue to warm up static caches (HTML, Gzip, Brotli) before
 * real visitors arrive.
 *
 * @package VNSPO\Services\Optimization\Network
 * @since 1.2.2
 */
class CachePreloader extends BaseService
{
    const BATCH_SIZE = 20;

    public function __construct()
    {
        parent::__construct('cache_preloader');
    }

    protected function init()
    {
        $options = \get_option('vnspo_options', array());

        // Always register cron action so background runs work
        \add_action('vnspo_run_preloader', array($this, 'run_preload_batch'));

        // Instant pre-warm when posts or pages are published
        \add_action('publish_post', array($this, 'prewarm_post'), 25, 1);
        \add_action('publish_page', array($this, 'prewarm_post'), 25, 1);

        if (empty($options['preloader_enabled'])) {
            \wp_clear_scheduled_hook('vnspo_run_preloader');
            return;
        }

        // Schedule periodic warmup (twice daily or hourly)
        if (!\wp_next_scheduled('vnspo_run_preloader')) {
            \wp_schedule_event(\time() + 300, 'twicedaily', 'vnspo_run_preloader');
        }
    }

    /**
     * Instantly pre-warm single post and homepage on publish.
     *
     * @param int $post_id
     */
    public function prewarm_post($post_id): void
    {
        $url = \get_permalink($post_id);
        if (empty($url) || \is_wp_error($url)) {
            return;
        }

        $targets = array($url, \home_url('/'));
        foreach ($targets as $target) {
            if (!$this->is_local_site_url($target)) {
                continue;
            }
            \wp_remote_get($target, array(
                'timeout'   => 5,
                'blocking'  => false,
                'sslverify' => true,
                'headers'   => array('X-VNSPO-Preload' => '1'),
            ));
        }
    }

    /**
     * Run Preload Batch.
     *
     * @return int Number of URLs queued for warm-up.
     */
    public function run_preload_batch(): int
    {
        $queue = \get_transient('vnspo_preloader_queue');

        // If queue is empty, repopulate from all detected sitemaps
        if (empty($queue) || !is_array($queue)) {
            $queue = $this->discover_site_urls();
            if (empty($queue)) {
                return 0;
            }
        }

        // Pop next batch
        $batch = array_values(array_filter(
            array_splice($queue, 0, self::BATCH_SIZE),
            array($this, 'is_local_site_url')
        ));
        \set_transient('vnspo_preloader_queue', $queue, \DAY_IN_SECONDS);

        // Preload each URL asynchronously
        foreach ($batch as $url) {
            \wp_safe_remote_get($url, array(
                'timeout'    => 5,
                'blocking'   => false,
                'sslverify'  => true,
                'user-agent' => 'VNSPO-Preloader/1.2',
                'headers'    => array(
                    'X-VNSPO-Preload' => '1',
                ),
            ));
        }

        return count($batch);
    }

    /**
     * Discover all site URLs across standard sitemaps and recent content.
     *
     * @return string[]
     */
    private function discover_site_urls(): array
    {
        $urls = array();

        // 1. Check custom configured sitemap
        $custom_sitemap = \get_option('vnspo_sitemap_url');
        if (!empty($custom_sitemap)) {
            $urls = $this->get_sitemap_urls($custom_sitemap);
        }

        // 2. Auto-detect popular sitemap endpoints
        if (empty($urls)) {
            $candidates = array(
                \home_url('/wp-sitemap.xml'),       // WordPress Core 5.5+
                \home_url('/sitemap_index.xml'),   // RankMath / Yoast SEO
                \home_url('/sitemap.xml'),         // All in One SEO / SEOPress
            );

            foreach ($candidates as $candidate) {
                $discovered = $this->get_sitemap_urls($candidate);
                if (!empty($discovered)) {
                    $urls = $discovered;
                    break;
                }
            }
        }

        // 3. Fallback: Query 50 most recent public posts and pages
        if (empty($urls)) {
            $recent_posts = \get_posts(array(
                'post_type'      => array('post', 'page'),
                'post_status'    => 'publish',
                'posts_per_page' => 50,
                'fields'         => 'ids',
            ));

            $urls[] = \home_url('/');
            foreach ($recent_posts as $post_id) {
                $permalink = \get_permalink($post_id);
                if (!empty($permalink)) {
                    $urls[] = $permalink;
                }
            }
        }

        return array_unique(array_filter($urls));
    }

    /**
     * Extract URLs from an XML Sitemap.
     *
     * @param string $sitemap_url
     * @return string[]
     */
    private function get_sitemap_urls(string $sitemap_url): array
    {
        if (!$this->is_local_site_url($sitemap_url)) {
            return array();
        }

        $response = \wp_safe_remote_get($sitemap_url, array('timeout' => 8, 'sslverify' => true));
        if (\is_wp_error($response)) {
            return array();
        }

        $code = \wp_remote_retrieve_response_code($response);
        if ($code !== 200) {
            return array();
        }

        $body = \wp_remote_retrieve_body($response);
        if (empty($body)) {
            return array();
        }

        $urls = array();

        // If it's a sitemap index, fetch child sitemaps (depth 1)
        if (stripos($body, '<sitemap>') !== false) {
            preg_match_all('/<loc>(.*?)<\/loc>/i', $body, $matches);
            if (!empty($matches[1])) {
                foreach (array_slice($matches[1], 0, 5) as $sub_sitemap) {
                    $sub_sitemap = trim($sub_sitemap);
                    if (!$this->is_local_site_url($sub_sitemap)) {
                        continue;
                    }
                    $sub_res = \wp_safe_remote_get($sub_sitemap, array('timeout' => 6, 'sslverify' => true));
                    if (!\is_wp_error($sub_res) && 200 === \wp_remote_retrieve_response_code($sub_res)) {
                        $sub_body = \wp_remote_retrieve_body($sub_res);
                        preg_match_all('/<loc>(.*?)<\/loc>/i', $sub_body, $sub_matches);
                        if (!empty($sub_matches[1])) {
                            $urls = array_merge($urls, $sub_matches[1]);
                        }
                    }
                }
            }
        } else {
            // Direct sitemap
            preg_match_all('/<loc>(.*?)<\/loc>/i', $body, $matches);
            if (!empty($matches[1])) {
                $urls = $matches[1];
            }
        }

        // Limit to 300 URLs maximum for memory safety
        $urls = array_map('trim', $urls);
        $urls = array_filter($urls, array($this, 'is_local_site_url'));
        return array_slice(array_values(array_unique($urls)), 0, 300);
    }

    private function is_local_site_url($url): bool
    {
        if (!is_string($url) || '' === $url) {
            return false;
        }
        $parts = \wp_parse_url($url);
        $home = \wp_parse_url(\home_url('/'));
        if (!is_array($parts) || !is_array($home)
            || !isset($parts['scheme'], $parts['host'], $home['scheme'], $home['host'])
            || '' !== (string) ($parts['user'] ?? '')
            || '' !== (string) ($parts['pass'] ?? '')) {
            return false;
        }

        $scheme = strtolower((string) $parts['scheme']);
        if (!in_array($scheme, array('http', 'https'), true)
            || $scheme !== strtolower((string) $home['scheme'])
            || strtolower((string) $parts['host']) !== strtolower((string) $home['host'])) {
            return false;
        }

        $default_port = 'https' === $scheme ? 443 : 80;
        return (int) ($parts['port'] ?? $default_port) === (int) ($home['port'] ?? $default_port);
    }
}
