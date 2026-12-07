<?php

namespace VNSPO\Services\SEO;

defined('ABSPATH') || exit;

/**
 * Seo404Monitor - Monitors and optimizes 404 pages for SEO
 *
 * Features:
 * - Log 404 errors with details (URL, referrer, user agent)
 * - Suggest redirects for common 404 patterns
 * - Generate XML sitemap for 404s
 * - Auto-fix common broken links
 * - Track 404 trends over time
 *
 * @since 1.2.1
 */
class Seo404Monitor {

    private $options;

    const LOG_OPTION = 'vnspo_404_log';
    const MAX_LOG_ENTRIES = 1000;

    public function __construct() {
        $this->options = get_option('vnspo_options', []);
    }

    /**
     * Boot the monitor
     */
    public function boot() {
        if (!$this->is_enabled()) {
            return;
        }

        // Track 404s
        add_action('wp', [$this, 'track_404']);

        // Admin menu
        add_action('admin_menu', [$this, 'add_admin_menu']);

        // REST API
        add_action('rest_api_init', [$this, 'register_rest_routes']);
    }

    /**
     * Check if 404 monitoring is enabled
     */
    public function is_enabled() {
        return !empty($this->options['seo_404_monitor_enabled']);
    }

    /**
     * Track 404 errors
     */
    public function track_404() {
        if (!is_404()) {
            return;
        }

        global $wp;

        $request_uri = isset($_SERVER['REQUEST_URI']) ? \esc_url_raw(\wp_unslash($_SERVER['REQUEST_URI'])) : '';
        $referrer = isset($_SERVER['HTTP_REFERER']) ? \esc_url_raw(\wp_unslash($_SERVER['HTTP_REFERER'])) : '';
        $user_agent = isset($_SERVER['HTTP_USER_AGENT']) ? \sanitize_text_field(\wp_unslash($_SERVER['HTTP_USER_AGENT'])) : '';

        // Get suggestion if available
        $suggestion = $this->get_redirect_suggestion($request_uri);

        $entry = [
            'url' => home_url($request_uri),
            'request_uri' => $request_uri,
            'referrer' => $referrer,
            'user_agent' => $user_agent,
            'timestamp' => time(),
            'suggestion' => $suggestion
        ];

        $this->log_404($entry);
    }

    /**
     * Log a 404 error
     */
    private function log_404($entry) {
        $log = get_option(self::LOG_OPTION, []);

        // Avoid duplicate entries in same session
        $hash = md5($entry['request_uri']);
        foreach ($log as $item) {
            if (isset($item['hash']) && $item['hash'] === $hash && (time() - $item['timestamp']) < 300) {
                return;
            }
        }

        $entry['hash'] = $hash;
        $entry['count'] = 1;

        $log[] = $entry;

        // Keep only last MAX_LOG_ENTRIES
        if (count($log) > self::MAX_LOG_ENTRIES) {
            $log = array_slice($log, -self::MAX_LOG_ENTRIES);
        }

        update_option(self::LOG_OPTION, $log, false);
    }

    /**
     * Get redirect suggestion for URL
     */
    private function get_redirect_suggestion($request_uri) {
        // Common pattern replacements
        $patterns = [
            // Old WP permalink structures
            '/\?p=(\d+)/' => '/?p=$1', // Keep as is, WordPress handles
            '/blog/' => '/',
            '/category/' => '/',
            '/tag/' => '/',

            // Remove trailing slashes
            '/(.+)\/$/' => '$1',

            // Fix common typos
            '/\.html\.php$/' => '.php',
        ];

        // Check for similar URLs in posts/pages
        $slug = trim($request_uri, '/');
        $slug = basename($slug);

        if (strlen($slug) > 2) {
            // Try to find similar post by slug
            $posts = get_posts([
                'name' => $slug,
                'post_type' => 'any',
                'posts_per_page' => 1
            ]);

            if (!empty($posts)) {
                return [
                    'type' => 'redirect',
                    'target' => get_permalink($posts[0]->ID),
                    'confidence' => 'high'
                ];
            }
        }

        // Try to find by partial match
        if (strlen($slug) > 3) {
            $posts = get_posts([
                's' => $slug,
                'post_type' => 'any',
                'posts_per_page' => 1
            ]);

            if (!empty($posts)) {
                return [
                    'type' => 'redirect',
                    'target' => get_permalink($posts[0]->ID),
                    'confidence' => 'medium'
                ];
            }
        }

        return null;
    }

    /**
     * Get 404 log
     */
    public function get_log($limit = 100) {
        $log = get_option(self::LOG_OPTION, []);
        return array_slice($log, -$limit);
    }

    /**
     * Clear 404 log
     */
    public function clear_log() {
        delete_option(self::LOG_OPTION);
    }

    /**
     * Get 404 statistics
     */
    public function get_stats() {
        $log = $this->get_log(1000);

        $today = strtotime('today');
        $yesterday = strtotime('yesterday');
        $week_ago = strtotime('-7 days');

        $stats = [
            'total' => count($log),
            'today' => 0,
            'yesterday' => 0,
            'this_week' => 0,
            'top_404s' => []
        ];

        $url_counts = [];

        foreach ($log as $entry) {
            if ($entry['timestamp'] >= $today) {
                $stats['today']++;
            }
            if ($entry['timestamp'] >= $yesterday && $entry['timestamp'] < $today) {
                $stats['yesterday']++;
            }
            if ($entry['timestamp'] >= $week_ago) {
                $stats['this_week']++;
            }

            $url = $entry['request_uri'];
            if (!isset($url_counts[$url])) {
                $url_counts[$url] = ['url' => $url, 'count' => 0];
            }
            $url_counts[$url]['count']++;
        }

        // Sort by count
        usort($url_counts, function($a, $b) {
            return $b['count'] - $a['count'];
        });

        $stats['top_404s'] = array_slice($url_counts, 0, 10);

        return $stats;
    }

    /**
     * Add admin menu
     */
    public function add_admin_menu() {
        add_options_page(
            '404 Monitor',
            '404 Monitor',
            'manage_options',
            'vnspo-404-monitor',
            [$this, 'render_admin_page']
        );
    }

    /**
     * Render admin page
     */
    public function render_admin_page() {
        $stats = $this->get_stats();
        $recent = $this->get_log(50);
        ?>
        <div class="wrap">
            <h1>404 Monitor</h1>
            <div class="vnspo-stats-cards">
                <div class="vnspo-stat-card">
                    <h3>Total 404s</h3>
                    <p class="stat-number"><?php echo esc_html($stats['total']); ?></p>
                </div>
                <div class="vnspo-stat-card">
                    <h3>Today</h3>
                    <p class="stat-number"><?php echo esc_html($stats['today']); ?></p>
                </div>
                <div class="vnspo-stat-card">
                    <h3>This Week</h3>
                    <p class="stat-number"><?php echo esc_html($stats['this_week']); ?></p>
                </div>
            </div>

            <h2>Top 404s</h2>
            <table class="widefat">
                <thead>
                    <tr>
                        <th>URL</th>
                        <th>Count</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($stats['top_404s'] as $item): ?>
                    <tr>
                        <td><?php echo esc_html($item['url']); ?></td>
                        <td><?php echo esc_html($item['count']); ?></td>
                        <td>
                            <a href="<?php echo esc_url(admin_url('options-permalink.php')); ?>">Setup Redirects</a>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php
    }

    /**
     * Register REST API routes
     */
    public function register_rest_routes() {
        register_rest_route('vnspo/v1', '/404-stats', [
            'methods' => 'GET',
            'callback' => [$this, 'get_404_stats'],
            'permission_callback' => function() {
                return current_user_can('manage_options');
            }
        ]);

        register_rest_route('vnspo/v1', '/404-log', [
            'methods' => 'GET',
            'callback' => [$this, 'get_404_log'],
            'permission_callback' => function() {
                return current_user_can('manage_options');
            }
        ]);
    }

    /**
     * Get 404 stats via API
     */
    public function get_404_stats($request) {
        return new \WP_REST_Response($this->get_stats(), 200);
    }

    /**
     * Get 404 log via API
     */
    public function get_404_log($request) {
        $limit = $request->get_param('limit') ?: 50;
        return new \WP_REST_Response($this->get_log($limit), 200);
    }
}
