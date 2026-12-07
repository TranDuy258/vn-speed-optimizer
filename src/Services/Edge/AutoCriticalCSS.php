<?php

namespace VNSPO\Services\Edge;

defined('ABSPATH') || exit;

/**
 * Auto Critical CSS
 *
 * Automatically generates critical CSS when posts/pages are published
 *
 * @package VNSPO\\Services\\Edge
 * @since 1.2.0
 */
class AutoCriticalCSS
{

    /**
     * Boot the service
     */
    public function boot()
    {
        // Automatic generation depends on the external /api/critical-css service,
        // which is not part of the supported WordPress.org Free release.
        // Keep existing saved CSS usable, but do not schedule requests that cannot succeed.
    }

    /**
     * Generate critical CSS on post publish
     *
     * @param int     $post_id Post ID
     * @param WP_Post $post    Post object
     */
    public function generate_on_publish($post_id, $post)
    {
        // Skip autosave
        if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) {
            return;
        }

        // Skip revisions
        if (wp_is_post_revision($post_id)) {
            return;
        }

        // Check if auto-optimization is enabled
        $options = get_option('vnspo_options', array());
        if (empty($options['auto_optimization'])) {
            return;
        }

        // Check if already generated recently
        $last_generated = get_post_meta($post_id, '_vnspo_critical_css_generated', true);
        if ($last_generated && (time() - $last_generated) < HOUR_IN_SECONDS) {
            return; // Don't regenerate within 1 hour
        }

        // Generate asynchronously
        $this->schedule_generation($post_id);
    }

    /**
     * Maybe regenerate if post slug changed
     *
     * @param int     $post_id     Post ID
     * @param WP_Post $post_after  Post object after update
     * @param WP_Post $post_before Post object before update
     */
    public function maybe_regenerate($post_id, $post_after, $post_before)
    {
        // Check if slug changed
        if ($post_after->post_name !== $post_before->post_name) {
            $this->schedule_generation($post_id);
        }
    }

    /**
     * Schedule generation as async task
     *
     * @param int $post_id Post ID
     */
    private function schedule_generation($post_id)
    {
        // Use wp-cron single event
        wp_schedule_single_event(
            time() + 30, // 30 seconds delay
            'vnspo_generate_post_critical_css',
            array($post_id)
        );

        // Register the hook if not already
        if (! has_action('vnspo_generate_post_critical_css')) {
            add_action('vnspo_generate_post_critical_css', array($this, 'generate_async'));
        }
    }

    /**
     * Generate critical CSS asynchronously
     *
     * @param int $post_id Post ID
     */
    public function generate_async($post_id)
    {
        if (! class_exists('\\VNSPO\\Services\\Edge\\CriticalCSSGenerator')) {
            return;
        }

        $generator = new CriticalCSSGenerator();
        $result    = $generator->generate_for_post($post_id);

        // Add admin notice for next page load
        if ($result) {
            $this->add_admin_notice($post_id, 'success');
        } else {
            $this->add_admin_notice($post_id, 'error');
        }
    }

    /**
     * Add admin notice (stored in transient)
     *
     * @param int    $post_id Post ID
     * @param string $type    Notice type (success/error)
     */
    private function add_admin_notice($post_id, $type)
    {
        $notices = get_transient('vnspo_admin_notices') ?: array();

        $notices[] = array(
            'type'    => $type,
            'post_id' => $post_id,
            'message' => $type === 'success'
                ? 'Critical CSS generated successfully!'
                : 'Failed to generate critical CSS. Check VN-Speed Worker API.',
        );

        set_transient('vnspo_admin_notices', $notices, 5 * MINUTE_IN_SECONDS);
    }

    /**
     * Display admin notices
     */
    public static function display_notices()
    {
        $notices = get_transient('vnspo_admin_notices');

        if (empty($notices)) {
            return;
        }

        foreach ($notices as $notice) {
            $class = $notice['type'] === 'success' ? 'notice-success' : 'notice-error';
?>
            <div class="notice <?php echo esc_attr($class); ?> is-dismissible">
                <p><strong>VN-Speed Optimizer:</strong> <?php echo esc_html($notice['message']); ?></p>
            </div>
<?php
        }

        // Clear notices after display
        delete_transient('vnspo_admin_notices');
    }
}

// Hook admin notices
add_action('admin_notices', array('\\VNSPO\\Services\\Edge\\AutoCriticalCSS', 'display_notices'));
