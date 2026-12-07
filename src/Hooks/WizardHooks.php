<?php
/**
 * Wizard Hooks — v1.8.1
 *
 * Adds redirect to setup wizard on plugin activation.
 * Must be included after plugin constants are defined.
 */

if (! defined('ABSPATH')) { exit; }

// Redirect to wizard after activation (runs once on admin_init)
add_action('admin_init', function () {
    // Check if we should redirect
    if (! get_transient('vnspo_should_redirect_to_wizard')) {
        return;
    }
    delete_transient('vnspo_should_redirect_to_wizard');

    // Only redirect admins
    if (! current_user_can('manage_options')) {
        return;
    }

    // Check if wizard already completed (legacy users)
    $options = get_option('vnspo_options', []);
    if (! empty($options['wizard_completed'])) {
        return;
    }

    // Check for legacy configuration
    if (! empty($options['smart_images']) || ! empty($options['page_cache'])) {
        $options['wizard_completed'] = 1;
        update_option('vnspo_options', $options);
        return;
    }

    // Redirect to wizard
    wp_safe_redirect(admin_url('admin.php?page=vnspo-setup-wizard'));
    exit;
});
