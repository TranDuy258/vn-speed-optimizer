<?php

namespace VNSPO\Admin\Views\Cards;

defined('ABSPATH') || exit;

class LicenseCard
{
    public static function render()
    {
        $registered = (bool) \get_option('vnspo_gateway_registered', false);
        $registration_date = (int) \get_option('vnspo_registration_date', 0);
        $domain = \wp_parse_url(\home_url(), PHP_URL_HOST);
        ?>
        <div class="vnspo-card">
            <div class="vnspo-card-header">
                <h2><span class="dashicons dashicons-admin-site-alt3"></span> VN-Nexus Account</h2>
                <span class="vnspo-badge <?php echo $registered ? 'vnspo-badge-success' : 'vnspo-badge-info'; ?>">
                    <?php echo $registered ? \esc_html__('Connected', 'vn-speed-optimizer') : \esc_html__('Optional', 'vn-speed-optimizer'); ?>
                </span>
            </div>
            <div class="vnspo-card-body">
                <p>
                    <?php \esc_html_e('VN Speed Optimizer works locally without a paid license. Connecting VN-Nexus only enables managed policy sync, support diagnostics, and edge-assisted services when the site owner opts in.', 'vn-speed-optimizer'); ?>
                </p>
                <div class="vnspo-cname-wizard">
                    <h3><span class="dashicons dashicons-admin-links"></span> <?php \esc_html_e('Optional Managed CDN', 'vn-speed-optimizer'); ?></h3>
                    <p><?php \esc_html_e('If you use VN-Nexus managed CDN, point your asset subdomain to the managed endpoint provided in your VN-Nexus account.', 'vn-speed-optimizer'); ?></p>
                    <table class="vnspo-setup-table">
                        <tr><th><?php \esc_html_e('Example name', 'vn-speed-optimizer'); ?></th><td><code>cdn</code></td></tr>
                        <tr><th><?php \esc_html_e('Example host', 'vn-speed-optimizer'); ?></th><td><code>cdn.<?php echo \esc_html($domain); ?></code></td></tr>
                    </table>
                </div>
                <?php if ($registered && $registration_date) : ?>
                    <p class="vnspo-registration-info">
                        <span class="dashicons dashicons-calendar"></span>
                        <strong><?php \esc_html_e('Connected:', 'vn-speed-optimizer'); ?></strong>
                        <?php echo \esc_html(\date_i18n('Y-m-d H:i:s', $registration_date)); ?>
                    </p>
                <?php endif; ?>
            </div>
        </div>
        <?php
    }
}