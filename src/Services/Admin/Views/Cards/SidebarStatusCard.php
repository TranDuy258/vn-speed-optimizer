<?php

namespace VNSPO\Services\Admin\Views\Cards;

use VNSPO\Services\Admin\Views\Components\BaseComponent;

class SidebarStatusCard extends BaseComponent
{
    private $cache_count;

    public function __construct($options, $is_pro, $data = array())
    {
        parent::__construct($options, $is_pro);
        $this->cache_count = isset($data['cache_count']) ? (int) $data['cache_count'] : 0;
    }

    public function render()
    {
        \ob_start();
        $edge_active = (bool) \get_option('vnspo_edge_mode_active', false);
        ?>
        <div class="vnspo-card vnspo-license-card">
            <h2>VN-Nexus Access</h2>
            <div class="vnspo-status-box success">
                <strong>Full Local Access</strong><br>
                <span>All optimization modules in this WordPress.org release are available without a license or trial.</span>
            </div>
        </div>

        <div class="vnspo-card">
            <h2>Edge Policy</h2>
            <div class="vnspo-status-box <?php echo $edge_active ? 'success' : 'warning'; ?>" id="vnspo-edge-status-box">
                <strong><?php echo $edge_active ? 'Connected' : 'Local Mode'; ?></strong><br>
                <span id="vnspo-edge-status-text"><?php echo $edge_active ? 'Managed policy sync is available.' : 'Optimization runs locally with cached policy fallback.'; ?></span>
            </div>
            <button type="button" id="vnspo-check-edge" class="vnspo-btn-secondary" style="width:100%; margin-top:10px; padding:8px; border:1px solid var(--vnspo-border); border-radius:6px; background:var(--vnspo-bg-input); cursor:pointer;">Check Policy Sync</button>
        </div>

        <?php
        if (class_exists('\\VNSPO\\Services\\Monitoring\\NetworkStats')) {
            try {
                $networkStats = new \VNSPO\Services\Monitoring\NetworkStats();
                echo $networkStats->renderStatsCard(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
            } catch (\Throwable $e) {
            }
        }
        ?>

        <div class="vnspo-card vnspo-community-card">
            <h2>Smart Policy</h2>
            <div class="vnspo-toggle-wrapper" style="border:none; padding:0;">
                <div>
                    <div class="vnspo-toggle-label" style="color: var(--vnspo-primary);">Optional Edge Enhancement</div>
                    <span class="vnspo-toggle-desc">Uses cached VN-Nexus policy only after the site owner opts in. Visitor requests do not wait for remote policy calls.</span>
                </div>
            </div>
        </div>

        <div class="vnspo-card">
            <h2>Cache Status</h2>
            <p style="color: var(--vnspo-text-muted);">
                Status:
                <?php echo isset($this->options['page_cache']) && $this->options['page_cache'] ? \wp_kses_post('<span style="color:var(--vnspo-success)">Active</span>') : \wp_kses_post('<span style="color:var(--vnspo-danger)">Inactive</span>'); ?>
            </p>
            <p style="color: var(--vnspo-text-muted);">Cached Pages: <strong><?php echo \esc_html($this->cache_count); ?></strong></p>
            <button type="submit" form="vnspo-clear-cache-form" class="vnspo-btn-primary" style="width:100%; padding:10px; margin-top:10px;">Clear All Cache</button>
        </div>

        <script>
            jQuery(function($) {
                $('#vnspo-check-edge').on('click', function(e) {
                    e.preventDefault();
                    const btn = $(this);
                    const originalText = btn.text();
                    btn.prop('disabled', true).text('Checking...');
                    $.post(ajaxurl, {
                        action: 'vnspo_check_edge_status',
                        nonce: '<?php echo \esc_js(\wp_create_nonce('vnspo_db_action')); ?>'
                    }).always(function() {
                        btn.prop('disabled', false).text(originalText);
                    }).done(function(response) {
                        const isActive = !!(response && response.success && response.data && response.data.status === 'active');
                        const box = $('#vnspo-edge-status-box');
                        box.removeClass('success warning').addClass(isActive ? 'success' : 'warning');
                        box.find('strong').text(isActive ? 'Connected' : 'Local Mode');
                        $('#vnspo-edge-status-text').text(isActive ? 'Managed policy sync is available.' : 'Optimization runs locally with cached policy fallback.');
                    });
                });
            });
        </script>
        <?php
        return \ob_get_clean();
    }
}