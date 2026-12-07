<?php

namespace VNSPO\Admin;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Analytics Dashboard
 * 
 * Displays RUM metrics, LCP improvements, and Edge Worker status
 * using cached data from VN-Nexus Edge when available.
 * 
 * @package VNSPO\Admin
 * @since 1.5.0
 */
class AnalyticsDashboard
{

    public function __construct()
    {

        \add_action('admin_menu', [$this, 'register_menu'], 50);
        \add_action('admin_enqueue_scripts', [$this, 'enqueue_assets']);
    }

    /**
     * Register Analytics submenu
     */
    public function register_menu()
    {
        \add_submenu_page(
            'vn-speed-optimizer',
            'Analytics & RUM',
            'Analytics',
            'manage_options',
            'vnspo-analytics',
            [$this, 'render_dashboard']
        );
    }

    /**
     * Enqueue Chart.js and custom styles
     */
    public function enqueue_assets($hook)
    {
        if ($hook !== 'vn-speed-optimizer_page_vnspo-analytics') {
            return;
        }
        // Charts use the static HTML fallback in the WordPress.org build.

        // Custom dashboard styles
        \wp_add_inline_style('wp-admin', $this->get_inline_css());
    }

    /**
     * Render Analytics Dashboard
     */
    public function render_dashboard()
    {
        // Fetch local cached data only. The WordPress.org build must never require a live external API to render admin.
        $rum_summary = get_transient('vnspo_rum_summary') ?: [
            'total_pageviews' => 0,
            'avg_lcp' => 0,
            'avg_fcp' => 0,
            'avg_cls' => 0,
        ];
        $top_pages = get_transient('vnspo_top_pages') ?: [];
        $prefetch_stats = get_transient('vnspo_prefetch_stats') ?: [
            'total_prefetches' => 0,
            'prefetch_hits' => 0,
            'total_navigations' => 0,
            'hit_rate' => 0,
        ];
        $lcp_elements = get_transient('vnspo_lcp_elements') ?: [];

        // Edge Worker status
        $edge_active = defined('VNSPO_EDGE_MODE') && VNSPO_EDGE_MODE;

?>
        <div class="wrap vnspo-analytics-dashboard">
            <h1>
                VN Speed Optimizer - Analytics Dashboard
                <?php if ($edge_active): ?>
                    <span class="vnspo-badge vnspo-badge-success">
                        <span class="dashicons dashicons-cloud"></span> Edge Mode Active
                    </span>
                <?php else: ?>
                    <span class="vnspo-badge vnspo-badge-warning">
                        <span class="dashicons dashicons-warning"></span> Standalone Mode
                    </span>
                <?php endif; ?>
            </h1>

            <?php if (isset($rum_summary['error'])): ?>
                <div class="notice notice-error">
                    <p>
                        <strong>VN-Nexus Edge data unavailable:</strong> <?php echo esc_html($rum_summary['error']); ?>
                    </p>
                    <p>The plugin is using local analytics/fallback mode. Core optimization is not affected.</p>
                </div>
            <?php else: ?>

                <!-- Summary Cards -->
                <div class="vnspo-cards-grid">
                    <!-- Total Pageviews -->
                    <div class="vnspo-card">
                        <div class="vnspo-card-icon vnspo-card-icon-blue">
                            <span class="dashicons dashicons-chart-line"></span>
                        </div>
                        <div class="vnspo-card-content">
                            <h3><?php echo number_format((int)$rum_summary['total_pageviews']); ?></h3>
                            <p>Total Pageviews (7 days)</p>
                        </div>
                    </div>

                    <!-- Avg LCP -->
                    <div class="vnspo-card">
                        <div class="vnspo-card-icon vnspo-card-icon-green">
                            <span class="dashicons dashicons-clock"></span>
                        </div>
                        <div class="vnspo-card-content">
                            <h3><?php echo number_format((float)$rum_summary['avg_lcp'] / 1000, 2); ?>s</h3>
                            <p>Average LCP</p>
                            <?php if ((float)$rum_summary['avg_lcp'] < 2500): ?>
                                <span class="vnspo-status-good">âœ“ Good</span>
                            <?php elseif ((float)$rum_summary['avg_lcp'] < 4000): ?>
                                <span class="vnspo-status-needs-improvement">â  Needs Improvement</span>
                            <?php else: ?>
                                <span class="vnspo-status-poor">âœ— Poor</span>
                            <?php endif; ?>
                        </div>
                    </div>

                    <!-- Avg FCP -->
                    <div class="vnspo-card">
                        <div class="vnspo-card-icon vnspo-card-icon-purple">
                            <span class="dashicons dashicons-admin-appearance"></span>
                        </div>
                        <div class="vnspo-card-content">
                            <h3><?php echo number_format((float)$rum_summary['avg_fcp'] / 1000, 2); ?>s</h3>
                            <p>Average FCP</p>
                        </div>
                    </div>

                    <!-- Prefetch Hit Rate -->
                    <div class="vnspo-card">
                        <div class="vnspo-card-icon vnspo-card-icon-orange">
                            <span class="dashicons dashicons-performance"></span>
                        </div>
                        <div class="vnspo-card-content">
                            <h3><?php echo number_format($prefetch_stats['hit_rate'], 1); ?>%</h3>
                            <p>Prefetch Hit Rate</p>
                            <small><?php echo number_format($prefetch_stats['prefetch_hits']); ?> / <?php echo number_format($prefetch_stats['total_navigations']); ?> navigations</small>
                        </div>
                    </div>
                </div>

                <!-- Charts Row -->
                <div class="vnspo-charts-row">
                    <!-- Top Pages Chart -->
                    <div class="vnspo-chart-container">
                        <h2>Top Pages by Traffic (24h)</h2>
                        <canvas id="vnspo-top-pages-chart"></canvas>
                    </div>

                    <!-- LCP Performance Chart -->
                    <div class="vnspo-chart-container">
                        <h2>LCP Performance Distribution</h2>
                        <canvas id="vnspo-lcp-chart"></canvas>
                    </div>
                </div>

                <!-- LCP Elements Table -->
                <div class="vnspo-table-container">
                    <h2>
                        Visual Brain - LCP Elements Detected
                        <span class="vnspo-help-tip" title="Elements automatically identified as LCP by analyzing RUM data">
                            <span class="dashicons dashicons-info"></span>
                        </span>
                    </h2>
                    <?php if (!empty($lcp_elements)): ?>
                        <table class="widefat">
                            <thead>
                                <tr>
                                    <th>URL</th>
                                    <th>Element Type</th>
                                    <th>Frequency</th>
                                    <th>Priority Status</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($lcp_elements as $item): ?>
                                    <tr>
                                        <td><code><?php echo esc_html($item['url']); ?></code></td>
                                        <td><strong><?php echo esc_html($item['element']); ?></strong></td>
                                        <td><?php echo number_format((int)$item['frequency']); ?> samples</td>
                                        <td>
                                            <?php if ($edge_active): ?>
                                                <span class="vnspo-status-good">
                                                    âœ“ fetchpriority="high" injected
                                                </span>
                                            <?php else: ?>
                                                <span class="vnspo-status-needs-improvement">
                                                    â  Enable Edge Mode to activate
                                                </span>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    <?php else: ?>
                        <p class="vnspo-empty-state">
                            <span class="dashicons dashicons-chart-area"></span>
                            No LCP data available yet. Data will populate after 7 days of RUM collection.
                        </p>
                    <?php endif; ?>
                </div>

                <!-- Chart.js Scripts -->
                <script>
                    document.addEventListener('DOMContentLoaded', function() {
                        // Top Pages Chart
                        const topPagesData = <?php echo json_encode(array_slice($top_pages, 0, 10)); ?>;
                        const topPagesLabels = topPagesData.map(item => item.url.substring(0, 30) + '...');
                        const topPagesValues = topPagesData.map(item => parseInt(item.pageviews));

                        new Chart(document.getElementById('vnspo-top-pages-chart'), {
                            type: 'bar',
                            data: {
                                labels: topPagesLabels,
                                datasets: [{
                                    label: 'Pageviews',
                                    data: topPagesValues,
                                    backgroundColor: 'rgba(59, 130, 246, 0.5)',
                                    borderColor: 'rgba(59, 130, 246, 1)',
                                    borderWidth: 2
                                }]
                            },
                            options: {
                                responsive: true,
                                maintainAspectRatio: false,
                                plugins: {
                                    legend: {
                                        display: false
                                    }
                                },
                                scales: {
                                    y: {
                                        beginAtZero: true,
                                        ticks: {
                                            precision: 0
                                        }
                                    }
                                }
                            }
                        });

                        // LCP Performance Chart
                        const avgLcp = <?php echo (float)$rum_summary['avg_lcp'] / 1000; ?>;
                        const lcpData = [
                            avgLcp < 2.5 ? avgLcp : 2.5, // Good
                            avgLcp >= 2.5 && avgLcp < 4 ? avgLcp - 2.5 : (avgLcp >= 4 ? 1.5 : 0), // Needs Improvement
                            avgLcp >= 4 ? avgLcp - 4 : 0 // Poor
                        ];

                        new Chart(document.getElementById('vnspo-lcp-chart'), {
                            type: 'doughnut',
                            data: {
                                labels: ['Good (<2.5s)', 'Needs Improvement (2.5-4s)', 'Poor (>4s)'],
                                datasets: [{
                                    data: lcpData,
                                    backgroundColor: [
                                        'rgba(34, 197, 94, 0.5)',
                                        'rgba(251, 191, 36, 0.5)',
                                        'rgba(239, 68, 68, 0.5)'
                                    ],
                                    borderColor: [
                                        'rgba(34, 197, 94, 1)',
                                        'rgba(251, 191, 36, 1)',
                                        'rgba(239, 68, 68, 1)'
                                    ],
                                    borderWidth: 2
                                }]
                            },
                            options: {
                                responsive: true,
                                maintainAspectRatio: false,
                                plugins: {
                                    legend: {
                                        position: 'bottom'
                                    }
                                }
                            }
                        });
                    });
                </script>

            <?php endif; ?>
        </div>
<?php
    }

    /**
     * Inline CSS for Dashboard
     */
    private function get_inline_css()
    {
        return "
        .vnspo-analytics-dashboard h1 {
            display: flex;
            align-items: center;
            gap: 15px;
            margin-bottom: 30px;
        }

        .vnspo-badge {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            padding: 5px 12px;
            border-radius: 6px;
            font-size: 13px;
            font-weight: 600;
        }

        .vnspo-badge-success {
            background: #dcfce7;
            color: #166534;
        }

        .vnspo-badge-warning {
            background: #fef3c7;
            color: #92400e;
        }

        .vnspo-cards-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 20px;
            margin-bottom: 30px;
        }

        .vnspo-card {
            background: white;
            border: 1px solid #e5e7eb;
            border-radius: 8px;
            padding: 20px;
            display: flex;
            align-items: flex-start;
            gap: 15px;
            box-shadow: 0 1px 3px rgba(0, 0, 0, 0.1);
        }

        .vnspo-card-icon {
            width: 50px;
            height: 50px;
            border-radius: 8px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 24px;
        }

        .vnspo-card-icon-blue {
            background: rgba(59, 130, 246, 0.1);
            color: #2563eb;
        }

        .vnspo-card-icon-green {
            background: rgba(34, 197, 94, 0.1);
            color: #16a34a;
        }

        .vnspo-card-icon-purple {
            background: rgba(168, 85, 247, 0.1);
            color: #9333ea;
        }

        .vnspo-card-icon-orange {
            background: rgba(251, 146, 60, 0.1);
            color: #ea580c;
        }

        .vnspo-card-content h3 {
            margin: 0 0 5px 0;
            font-size: 28px;
            font-weight: 700;
            line-height: 1;
        }

        .vnspo-card-content p {
            margin: 0 0 5px 0;
            color: #6b7280;
            font-size: 14px;
        }

        .vnspo-card-content small {
            color: #9ca3af;
            font-size: 12px;
        }

        .vnspo-status-good {
            color: #16a34a;
            font-weight: 600;
            font-size: 12px;
        }

        .vnspo-status-needs-improvement {
            color: #d97706;
            font-weight: 600;
            font-size: 12px;
        }

        .vnspo-status-poor {
            color: #dc2626;
            font-weight: 600;
            font-size: 12px;
        }

        .vnspo-charts-row {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(400px, 1fr));
            gap: 20px;
            margin-bottom: 30px;
        }

        .vnspo-chart-container {
            background: white;
            border: 1px solid #e5e7eb;
            border-radius: 8px;
            padding: 20px;
            box-shadow: 0 1px 3px rgba(0, 0, 0, 0.1);
        }

        .vnspo-chart-container h2 {
            margin-top: 0;
            margin-bottom: 20px;
            font-size: 16px;
            font-weight: 600;
        }

        .vnspo-chart-container canvas {
            max-height: 300px;
        }

        .vnspo-table-container {
            background: white;
            border: 1px solid #e5e7eb;
            border-radius: 8px;
            padding: 20px;
            box-shadow: 0 1px 3px rgba(0, 0, 0, 0.1);
        }

        .vnspo-table-container h2 {
            margin-top: 0;
            margin-bottom: 15px;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .vnspo-help-tip {
            color: #6b7280;
            cursor: help;
        }

        .vnspo-empty-state {
            text-align: center;
            padding: 40px;
            color: #9ca3af;
        }

        .vnspo-empty-state .dashicons {
            font-size: 48px;
            width: 48px;
            height: 48px;
            opacity: 0.3;
        }
        ";
    }
}
