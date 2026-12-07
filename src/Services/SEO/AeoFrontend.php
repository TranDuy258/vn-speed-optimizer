<?php
/**
 * AEO Frontend Injection Service
 *
 * Injects structured Quick Answer summary blocks when enabled.
 * - Injects AI-generated Quick Answer box into post content.
 * - Optimized for AI Overviews (data-nosnippet).
 * - Clean accessible card styling using plugin accent tokens.
 *
 * @package VNSPO\Services\SEO
 * @since 1.5.0
 */

namespace VNSPO\Services\SEO;

defined('ABSPATH') || exit;

class AeoFrontend
{
    /**
     * Plugin options
     * @var array
     */
    private $options;

    public function __construct()
    {
        $this->options = \get_option('vnspo_options', []);
    }

    /**
     * Initialize the service
     */
    public function init()
    {
        // Only run if AEO Engine and Display are enabled
        if (empty($this->options['aeo_engine']) || empty($this->options['aeo_display_qa'])) {
            return;
        }

        // Hook into the content at a higher priority to appear early
        \add_filter('the_content', [$this, 'inject_quick_answer'], 5);

        // Inject Battery Check for Soft Limit (Phase 4)
        \add_action('wp_footer', [$this, 'inject_battery_check']);
    }

    /**
     * Inject the Quick Answer box if summary exists in meta
     *
     * @param string $content The post content.
     * @return string Modified content.
     */
    public function inject_quick_answer($content)
    {
        // Only inject on single posts/pages and main query
        if (!\is_singular() || !\in_the_loop() || !\is_main_query()) {
            return $content;
        }

        $post_id = \get_the_ID();
        $summary = \get_post_meta($post_id, '_vnspo_aeo_summary', true);

        if (empty($summary)) {
            return $content;
        }

        $html = $this->render_box($summary);

        // Prepend the box to the content
        return $html . $content;
    }

    /**
     * Render the Quick Answer box HTML and CSS
     *
     * @param string $summary The AI summary text.
     * @return string HTML output.
     */
    private function render_box($summary)
    {
        \ob_start();
        ?>
        <!-- VN Speed Optimizer AEO Quick Summary -->
        <section id="vnspo-aeo-summary" aria-label="Quick Summary" data-nosnippet class="vnspo-aeo-box">
            <div class="vnspo-aeo-header">
                <span class="vnspo-aeo-icon">⚡</span>
                <span class="vnspo-aeo-label">Quick Insight</span>
            </div>
            <div class="vnspo-aeo-content">
                <?php echo \esc_html($summary); ?>
            </div>
        </section>

        <style>
            .vnspo-aeo-box {
                margin: 25px 0 35px 0;
                padding: 24px;
                background: linear-gradient(135deg, rgba(255, 107, 53, 0.05) 0%, rgba(255, 255, 255, 1) 100%);
                border-radius: 16px;
                border: 1px solid rgba(255, 107, 53, 0.15);
                box-shadow: 0 10px 40px rgba(0, 0, 0, 0.04);
                backdrop-filter: blur(10px);
                -webkit-backdrop-filter: blur(10px);
                font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Oxygen-Sans, Ubuntu, Cantarell, "Helvetica Neue", sans-serif;
                position: relative;
                overflow: hidden;
                line-height: 1;
                transition: transform 0.3s ease;
            }
            .vnspo-aeo-box:hover {
                transform: translateY(-2px);
            }
            .vnspo-aeo-box::before {
                content: "";
                position: absolute;
                top: 0;
                left: 0;
                width: 4px;
                height: 100%;
                background: #FF6B35;
                border-radius: 4px 0 0 4px;
            }
            .vnspo-aeo-header {
                display: flex;
                align-items: center;
                gap: 8px;
                margin-bottom: 14px;
            }
            .vnspo-aeo-icon {
                font-size: 20px;
                color: #FF6B35;
                filter: drop-shadow(0 2px 4px rgba(255, 107, 53, 0.2));
            }
            .vnspo-aeo-label {
                font-size: 12px;
                font-weight: 800;
                text-transform: uppercase;
                letter-spacing: 1.2px;
                color: #FF6B35;
            }
            .vnspo-aeo-content {
                font-size: 17px;
                line-height: 1.6;
                color: #1e293b;
                font-style: italic;
                font-weight: 500;
            }
            @media (max-width: 768px) {
                .vnspo-aeo-box {
                    padding: 20px;
                    margin: 20px 0 30px 0;
                }
                .vnspo-aeo-content {
                    font-size: 16px;
                }
            }
        </style>
        <?php
        return \ob_get_clean();
    }

    /**
     * Inject Battery Check JS for Soft Limit (v6.3)
     */
    public function inject_battery_check()
    {
        // Only if FB Boost is enabled globally
        if (empty($this->options['fb_boost'])) {
            return;
        }
        ?>
        <script id="vnspo-battery-status">
            (function() {
                if ('getBattery' in navigator) {
                    navigator.getBattery().then(function(battery) {
                        function updateStatus() {
                            const isLow = (battery.level <= 0.2 && !battery.charging) ? '1' : '0';
                            document.cookie = "vnspo_low_battery=" + isLow + "; path=/; max-age=3600; SameSite=Lax";
                        }
                        updateStatus();
                        battery.onlevelchange = updateStatus;
                        battery.onchargingchange = updateStatus;
                    });
                }
            })();
        </script>
        <?php
    }
}
