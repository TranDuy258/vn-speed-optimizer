<?php

namespace VNSPO\Services\Admin\Views\Cards;

defined('ABSPATH') || exit;

/**
 * VN-Nexus account card for the WordPress.org build.
 *
 * This card intentionally avoids trialware/locked-feature language. The free
 * plugin remains functional offline; account connection is reserved for managed
 * services outside the public plugin package.
 */
class LicenseActivationCard
{
    public function __construct()
    {
    }

    public function render()
    {
        ob_start();
        ?>
        <div class="vnspo-card">
            <div class="vnspo-card-header">
                <h2>VN-Nexus Account</h2>
            </div>
            <div class="vnspo-card-body">
                <div class="vnspo-license-status active">
                    <h3 style="margin-top:0;">Local optimizer is fully available</h3>
                    <p>All bundled optimization features run without a license key or external API dependency.</p>
                    <p>Managed Edge services can add policy updates, compatibility intelligence, and background analysis when the administrator explicitly opts in.</p>
                </div>
            </div>
        </div>
        <style>
            .vnspo-license-status { padding:15px;border-radius:8px;margin:15px 0;background:#f0fdf4;border-left:4px solid #10b981; }
        </style>
        <?php
        return ob_get_clean();
    }
}