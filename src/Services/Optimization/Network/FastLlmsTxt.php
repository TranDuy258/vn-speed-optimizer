<?php

namespace VNSPO\Services\Optimization\Network;

defined('ABSPATH') || exit;

/**
 * FastLlmsTxt
 *
 * Serves a lightweight, spec-compliant /llms.txt (llmstxt.org) cached in
 * a 24h transient so AI agents & Lighthouse never time out on heavy dynamic
 * SEO-plugin generators. Skips if a physical ABSPATH/llms.txt file exists.
 *
 * @package VNSPO\Services\Optimization\Network
 */
class FastLlmsTxt
{
    const TRANSIENT_KEY = 'vnspo_fast_llms_txt_v1';

    public function __construct()
    {
        $options = \get_option('vnspo_options', array());
        if (empty($options['fast_llms_txt'])) {
            return;
        }

        // Run early on init so heavy SEO plugins cannot hijack /llms.txt with slow 70KB dynamic output
        \add_action('init', array($this, 'maybe_serve_llms_txt'), 1);
        \add_action('save_post', array($this, 'flush_cache'));
    }

    public function flush_cache()
    {
        \delete_transient(self::TRANSIENT_KEY);
    }

    public function maybe_serve_llms_txt()
    {
        if (\is_admin()) {
            return;
        }

        $request_uri = isset($_SERVER['REQUEST_URI']) ? (string) $_SERVER['REQUEST_URI'] : '';
        $path = (string) \wp_parse_url($request_uri, PHP_URL_PATH);

        if (0 === strpos($path, '/api/v1/') && class_exists('\VNSPO\Services\Cloud\LocalHubResponder')) {
            if (\VNSPO\Services\Cloud\LocalHubResponder::maybeServeHubEndpoint($path)) {
                return;
            }
        }

        if ($path === '/robots.txt') {
            $this->maybe_serve_robots_txt();
            return;
        }

        if ($path === '/.well-known/ai-catalog.json' || $path === '/.well-known/ard.json') {
            $this->maybe_serve_ai_catalog();
            return;
        }

        if ($path !== '/llms.txt') {
            return;
        }

        // Physical file on disk takes precedence.
        if (defined('ABSPATH') && file_exists(ABSPATH . 'llms.txt')) {
            return;
        }

        $content = \get_transient(self::TRANSIENT_KEY);
        if (!is_string($content) || $content === '') {
            $content = $this->build_llms_markdown();
            \set_transient(self::TRANSIENT_KEY, $content, DAY_IN_SECONDS);
        }

        \status_header(200);
        if (!headers_sent()) {
            header('Content-Type: text/plain; charset=utf-8');
            header('Cache-Control: public, max-age=3600');
            header('X-VNSPO-LLMS: cached');
        }
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
        echo $content;
        exit;
    }

    private function maybe_serve_robots_txt()
    {
        if (defined('ABSPATH') && file_exists(ABSPATH . 'robots.txt')) {
            return;
        }

        $robots = \get_transient('vnspo_fast_robots_txt_v1');
        if (!is_string($robots) || $robots === '') {
            $sitemap_url = file_exists(ABSPATH . 'sitemap_index.xml')
                ? \home_url('/sitemap_index.xml')
                : \home_url('/wp-sitemap.xml');
            $robots = "User-agent: *\nDisallow: /wp-admin/\nAllow: /wp-admin/admin-ajax.php\n\nSitemap: " . \esc_url_raw($sitemap_url) . "\n";
            \set_transient('vnspo_fast_robots_txt_v1', $robots, 12 * HOUR_IN_SECONDS);
        }

        \status_header(200);
        if (!headers_sent()) {
            header('Content-Type: text/plain; charset=utf-8');
            header('Cache-Control: public, max-age=3600');
            header('X-VNSPO-ROBOTS: cached');
        }
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
        echo $robots;
        exit;
    }

    /**
     * Serve ARD-compliant /.well-known/ai-catalog.json and /.well-known/ard.json
     * per https://agenticresourcediscovery.org/spec/
     */
    private function maybe_serve_ai_catalog()
    {
        if (defined('ABSPATH') && file_exists(ABSPATH . '.well-known/ai-catalog.json')) {
            return;
        }

        $cache_key = 'vnspo_fast_ai_catalog_v2';
        $json = \get_transient($cache_key);
        if (!is_string($json) || $json === '') {
            $host = (string) \wp_parse_url(\home_url('/'), PHP_URL_HOST);
            $site_name = trim(\wp_strip_all_tags(\get_bloginfo('name')));
            if ($site_name === '') {
                $site_name = $host;
            }
            $site_desc = trim(\wp_strip_all_tags(\get_bloginfo('description')));
            if ($site_desc === '') {
                $site_desc = $site_name . ' public documentation and resources.';
            }
            $llms_url = \esc_url_raw(\home_url('/llms.txt'));
            $sitemap_url = file_exists(ABSPATH . 'sitemap_index.xml')
                ? \home_url('/sitemap_index.xml')
                : \home_url('/wp-sitemap.xml');

            $payload = array(
                // phpcs:ignore PluginCheck.CodeAnalysis.Offloading.OffloadedContent -- URL pattern used for localizing/preconnect/blocking, not offloading.
                '$schema'     => 'https://raw.githubusercontent.com/ards-project/ard-spec/main/spec/schemas/ai-catalog.schema.json',
                'specVersion' => '0.91',
                'host'        => array(
                    'displayName' => $site_name,
                    'identifier'  => $host,
                ),
                'entries'     => array(
                    array(
                        '@context'            => 'https://agenticresourcediscovery.org/context/v1',
                        'identifier'          => 'urn:air:' . $host . ':document:llms-txt',
                        'displayName'         => $site_name . ' — llms.txt',
                        'type'                => 'text/markdown; profile="urn:air:agent-skills"',
                        'url'                 => $llms_url,
                        'description'         => $site_desc,
                        'representativeQueries' => array(
                            'overview of ' . $site_name,
                            'key pages and products on ' . $host,
                        ),
                        'trustManifest'       => array(
                            'identity'    => $host,
                            'publisher'   => $site_name,
                            'canonical'   => $llms_url,
                            'lastUpdated' => gmdate('Y-m-d'),
                        ),
                    ),
                    array(
                        '@context'            => 'https://agenticresourcediscovery.org/context/v1',
                        'identifier'          => 'urn:air:' . $host . ':document:sitemap',
                        'displayName'         => $site_name . ' — XML Sitemap',
                        'type'                => 'application/xml',
                        'url'                 => \esc_url_raw($sitemap_url),
                        'description'         => 'Primary XML sitemap index of public pages, articles, and products.',
                        'representativeQueries' => array(
                            'all public URLs on ' . $host,
                            'find articles and pages on ' . $site_name,
                        ),
                        'trustManifest'       => array(
                            'identity'    => $host,
                            'publisher'   => $site_name,
                            'canonical'   => \esc_url_raw($sitemap_url),
                            'lastUpdated' => gmdate('Y-m-d'),
                        ),
                    ),
                ),
            );

            $json = \wp_json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
            \set_transient($cache_key, $json, 12 * HOUR_IN_SECONDS);
        }

        \status_header(200);
        if (!headers_sent()) {
            header('Content-Type: application/json; charset=utf-8');
            header('Cache-Control: public, max-age=3600');
            header('X-VNSPO-ARD: cached');
        }
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
        echo $json;
        exit;
    }

    private function build_llms_markdown()
    {
        $site_name = trim(\wp_strip_all_tags(\get_bloginfo('name')));
        if ($site_name === '') {
            $site_name = (string) \wp_parse_url(\home_url('/'), PHP_URL_HOST);
        }
        $site_desc = trim(\wp_strip_all_tags(\get_bloginfo('description')));

        $lines   = array();
        $lines[] = '# ' . $site_name;
        if ($site_desc !== '') {
            $lines[] = '';
            $lines[] = '> ' . $site_desc;
        }

        $lines[] = '';
        $lines[] = '## Sitemaps';
        $sitemap_url = file_exists(ABSPATH . 'sitemap_index.xml')
            ? \home_url('/sitemap_index.xml')
            : \home_url('/wp-sitemap.xml');
        $lines[] = '- [XML Sitemap](' . \esc_url_raw($sitemap_url) . '): Primary index of public pages and posts.';

        $pages = \get_posts(array(
            'post_type'      => array('page'),
            'post_status'    => 'publish',
            'posts_per_page' => 10,
            'orderby'        => 'menu_order date',
            'order'          => 'ASC',
            'no_found_rows'  => true,
        ));
        if (!empty($pages)) {
            $lines[] = '';
            $lines[] = '## Key Pages';
            foreach ($pages as $p) {
                $title = trim(\wp_strip_all_tags($p->post_title));
                if ($title !== '') {
                    $lines[] = '- [' . $title . '](' . \esc_url_raw(\get_permalink($p)) . ')';
                }
            }
        }

        $posts = \get_posts(array(
            'post_type'      => array('post', 'product'),
            'post_status'    => 'publish',
            'posts_per_page' => 12,
            'orderby'        => 'date',
            'order'          => 'DESC',
            'no_found_rows'  => true,
        ));
        if (!empty($posts)) {
            $lines[] = '';
            $lines[] = '## Recent Articles & Products';
            foreach ($posts as $p) {
                $title = trim(\wp_strip_all_tags($p->post_title));
                if ($title !== '') {
                    $lines[] = '- [' . $title . '](' . \esc_url_raw(\get_permalink($p)) . ')';
                }
            }
        }

        return implode("\n", $lines) . "\n";
    }
}
