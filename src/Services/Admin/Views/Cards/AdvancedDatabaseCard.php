<?php
namespace VNSPO\Services\Admin\Views\Cards;

if (! defined('ABSPATH')) {
    exit;
}

/**
 * AdvancedDatabaseCard
 *
 * Advanced database cleanup panel covering:
 * - Auto-cleanup schedules (revisions, drafts, spam, transients)
 * - Cleanup frequency settings
 * - One-click cleanup buttons with counts
 * - Background processing status
 *
 * @since 1.3.0
 */
class AdvancedDatabaseCard
{
    private $options;

    public function __construct($options)
    {
        $this->options = $options;
    }

    private function checked($name, $default = 0)
    {
        $val = isset($this->options[$name]) ? (int) $this->options[$name] : $default;
        return $val ? 'checked' : '';
    }

    private function selected($name, $value)
    {
        return isset($this->options[$name]) && $this->options[$name] === $value ? ' selected' : '';
    }

    public function render()
    {
        global $wpdb;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.PreparedSQL.NotPrepared
        $revisions_count = (int) $wpdb->get_var("SELECT COUNT(ID) FROM {$wpdb->posts} WHERE post_type = 'revision'");
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.PreparedSQL.NotPrepared
        $drafts_count = (int) $wpdb->get_var("SELECT COUNT(ID) FROM {$wpdb->posts} WHERE post_status = 'auto-draft'");
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.PreparedSQL.NotPrepared
        $trash_count = (int) $wpdb->get_var("SELECT COUNT(ID) FROM {$wpdb->posts} WHERE post_status = 'trash'");
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.PreparedSQL.NotPrepared
        $spam_count = (int) $wpdb->get_var("SELECT COUNT(comment_ID) FROM {$wpdb->comments} WHERE comment_approved = 'spam'");
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.PreparedSQL.NotPrepared
        $trashed_comments_count = (int) $wpdb->get_var("SELECT COUNT(comment_ID) FROM {$wpdb->comments} WHERE comment_approved IN ('trash','post-trashed')");
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.PreparedSQL.NotPrepared
        $transients_count = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(option_id) FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s", $wpdb->esc_like('_transient_') . '%', $wpdb->esc_like('_site_transient_') . '%'));
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.PreparedSQL.NotPrepared
        $autoload_bytes = (int) $wpdb->get_var("SELECT SUM(LENGTH(option_value)) FROM {$wpdb->options} WHERE autoload = 'yes'");

        $autoload_kb = round($autoload_bytes / 1024, 1);
        $autoload_color = $autoload_kb > 800 ? '#ef4444' : ($autoload_kb > 400 ? '#f59e0b' : '#10b981');
        $autoload_badge = $autoload_kb > 800
            ? __('High (>800KB)', 'vn-speed-optimizer')
            : ($autoload_kb > 400
                ? __('Moderate (>400KB)', 'vn-speed-optimizer')
                : __('Healthy (<400KB)', 'vn-speed-optimizer'));

        ob_start();
        ?>
        <div class="vnspo-card">
            <div class="vnspo-card-header" onclick="toggleCard(this)">
                <div class="vnspo-card-header-left">
                    <div class="vnspo-card-icon" style="background:rgba(139,92,246,0.12);color:#8b5cf6;">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <ellipse cx="12" cy="5" rx="9" ry="3"/>
                            <path d="M21 12c0 1.66-4 3-9 3s-9-1.34-9-3"/>
                            <path d="M3 5v14c0 1.66 4 3 9 3s9-1.34 9-3V5"/>
                        </svg>
                    </div>
                    <div class="vnspo-card-title-group">
                        <h3><?php echo esc_html__('Advanced Database', 'vn-speed-optimizer'); ?></h3>
                        <p><?php echo esc_html__('Autoload:', 'vn-speed-optimizer'); ?> <strong style="color:<?php echo esc_attr($autoload_color); ?>"><?php echo esc_html($autoload_kb); ?> KB</strong> (<?php echo esc_html($autoload_badge); ?>) • <?php echo esc_html__('Schedules, Background sweep', 'vn-speed-optimizer'); ?></p>
                    </div>
                </div>
                <div class="vnspo-card-toggle">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <polyline points="6 9 12 15 18 9"/>
                    </svg>
                </div>
            </div>
            <div class="vnspo-card-body">
                <div class="vnspo-card-section">
                    <div class="vnspo-card-section-title"><?php echo esc_html__('Manual Cleanup & Health', 'vn-speed-optimizer'); ?></div>
                    <div style="margin-bottom:12px;padding:10px 14px;background:rgba(0,0,0,0.03);border-radius:6px;font-size:12px;display:flex;justify-content:space-between;align-items:center;">
                        <span><?php echo esc_html__('Autoload Options Memory:', 'vn-speed-optimizer'); ?> <strong><?php echo esc_html($autoload_kb); ?> KB</strong></span>
                        <span style="font-weight:600;color:<?php echo esc_attr($autoload_color); ?>"><?php echo esc_html($autoload_badge); ?></span>
                    </div>
                    <div class="vnspo-db-cleanup-grid">
                        <div class="vnspo-db-cleanup-item">
                            <div class="vnspo-db-cleanup-info">
                                <div class="vnspo-db-cleanup-label"><?php echo esc_html__('Post Revisions', 'vn-speed-optimizer'); ?></div>
                                <div class="vnspo-db-cleanup-count" id="count-revisions"><?php echo number_format($revisions_count); ?></div>
                            </div>
                            <button type="button" class="vnspo-action-btn-sm" onclick="vnspo_db_bulk('clean_revisions')">
                                <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="1 4 1 10 7 10"/><path d="M3.51 15a9 9 0 1 0 2.13-9.36L1 10"/></svg> <?php echo esc_html__('Clean', 'vn-speed-optimizer'); ?>
                            </button>
                        </div>
                        <div class="vnspo-db-cleanup-item">
                            <div class="vnspo-db-cleanup-info">
                                <div class="vnspo-db-cleanup-label"><?php echo esc_html__('Auto Drafts', 'vn-speed-optimizer'); ?></div>
                                <div class="vnspo-db-cleanup-count" id="count-drafts"><?php echo number_format($drafts_count); ?></div>
                            </div>
                            <button type="button" class="vnspo-action-btn-sm" onclick="vnspo_db_bulk('clean_auto_drafts')">
                                <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="1 4 1 10 7 10"/><path d="M3.51 15a9 9 0 1 0 2.13-9.36L1 10"/></svg> <?php echo esc_html__('Clean', 'vn-speed-optimizer'); ?>
                            </button>
                        </div>
                        <div class="vnspo-db-cleanup-item">
                            <div class="vnspo-db-cleanup-info">
                                <div class="vnspo-db-cleanup-label"><?php echo esc_html__('Trashed Posts', 'vn-speed-optimizer'); ?></div>
                                <div class="vnspo-db-cleanup-count" id="count-trash"><?php echo number_format($trash_count); ?></div>
                            </div>
                            <button type="button" class="vnspo-action-btn-sm" onclick="vnspo_db_bulk('clean_trashed_posts')">
                                <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="1 4 1 10 7 10"/><path d="M3.51 15a9 9 0 1 0 2.13-9.36L1 10"/></svg> <?php echo esc_html__('Clean', 'vn-speed-optimizer'); ?>
                            </button>
                        </div>
                        <div class="vnspo-db-cleanup-item">
                            <div class="vnspo-db-cleanup-info">
                                <div class="vnspo-db-cleanup-label"><?php echo esc_html__('Spam Comments', 'vn-speed-optimizer'); ?></div>
                                <div class="vnspo-db-cleanup-count" id="count-spam"><?php echo number_format($spam_count); ?></div>
                            </div>
                            <button type="button" class="vnspo-action-btn-sm" onclick="vnspo_db_bulk('clean_spam_comments')">
                                <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="1 4 1 10 7 10"/><path d="M3.51 15a9 9 0 1 0 2.13-9.36L1 10"/></svg> <?php echo esc_html__('Clean', 'vn-speed-optimizer'); ?>
                            </button>
                        </div>
                        <div class="vnspo-db-cleanup-item">
                            <div class="vnspo-db-cleanup-info">
                                <div class="vnspo-db-cleanup-label"><?php echo esc_html__('Trashed Comments', 'vn-speed-optimizer'); ?></div>
                                <div class="vnspo-db-cleanup-count" id="count-comments"><?php echo number_format($trashed_comments_count); ?></div>
                            </div>
                            <button type="button" class="vnspo-action-btn-sm" onclick="vnspo_db_bulk('clean_trashed_comments')">
                                <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="1 4 1 10 7 10"/><path d="M3.51 15a9 9 0 1 0 2.13-9.36L1 10"/></svg> <?php echo esc_html__('Clean', 'vn-speed-optimizer'); ?>
                            </button>
                        </div>
                        <div class="vnspo-db-cleanup-item">
                            <div class="vnspo-db-cleanup-info">
                                <div class="vnspo-db-cleanup-label"><?php echo esc_html__('Transients', 'vn-speed-optimizer'); ?></div>
                                <div class="vnspo-db-cleanup-count" id="count-transients"><?php echo number_format($transients_count); ?></div>
                            </div>
                            <button type="button" class="vnspo-action-btn-sm" onclick="vnspo_db_bulk('clean_transients')">
                                <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="1 4 1 10 7 10"/><path d="M3.51 15a9 9 0 1 0 2.13-9.36L1 10"/></svg> <?php echo esc_html__('Clean', 'vn-speed-optimizer'); ?>
                            </button>
                        </div>
                    </div>
                    <div class="vnspo-field-row" style="margin-top:12px;gap:8px;">
                        <button type="button" class="vnspo-btn-outline" onclick="vnspo_db_bulk('optimize_tables')">
                            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="3"/><path d="M19.07 4.93a10 10 0 0 1 0 14.14M4.93 4.93a10 10 0 0 0 0 14.14"/></svg> <?php echo esc_html__('Optimize Tables', 'vn-speed-optimizer'); ?>
                        </button>
                        <button type="button" class="vnspo-btn-danger" onclick="vnspo_db_bulk('clean_all')">
                            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="1 4 1 10 7 10"/><path d="M3.51 15a9 9 0 1 0 2.13-9.36L1 10"/></svg> <?php echo esc_html__('Clean Everything', 'vn-speed-optimizer'); ?>
                        </button>
                    </div>
                </div>

                <div class="vnspo-card-section">
                    <div class="vnspo-card-section-title"><?php echo esc_html__('Auto Cleanup Schedules', 'vn-speed-optimizer'); ?></div>
                    <p style="font-size:12px;color:var(--v-text-muted);margin-bottom:12px;">
                        <?php echo esc_html__('Schedule automatic database cleanup to keep your site lean without manual intervention.', 'vn-speed-optimizer'); ?>
                    </p>
                    <div class="vnspo-toggle-wrapper">
                        <div class="vnspo-toggle-info">
                            <div class="vnspo-toggle-label"><?php echo esc_html__('Auto-clean Revisions', 'vn-speed-optimizer'); ?></div>
                            <p class="vnspo-toggle-desc"><?php echo esc_html__('Automatically delete old post revisions.', 'vn-speed-optimizer'); ?></p>
                        </div>
                        <label class="vnspo-switch">
                            <input type="checkbox" name="vnspo_options[db_auto_revisions]" value="1" <?php echo wp_kses_post($this->checked('db_auto_revisions')); ?>>
                            <span class="vnspo-slider"></span>
                        </label>
                    </div>
                    <div class="vnspo-toggle-wrapper">
                        <div class="vnspo-toggle-info">
                            <div class="vnspo-toggle-label"><?php echo esc_html__('Auto-clean Auto-drafts', 'vn-speed-optimizer'); ?></div>
                            <p class="vnspo-toggle-desc"><?php echo esc_html__('Automatically delete abandoned auto-drafts.', 'vn-speed-optimizer'); ?></p>
                        </div>
                        <label class="vnspo-switch">
                            <input type="checkbox" name="vnspo_options[db_auto_drafts]" value="1" <?php echo wp_kses_post($this->checked('db_auto_drafts')); ?>>
                            <span class="vnspo-slider"></span>
                        </label>
                    </div>
                    <div class="vnspo-toggle-wrapper">
                        <div class="vnspo-toggle-info">
                            <div class="vnspo-toggle-label"><?php echo esc_html__('Auto-clean Trash (30+ days)', 'vn-speed-optimizer'); ?></div>
                            <p class="vnspo-toggle-desc"><?php echo esc_html__('Automatically delete trashed posts older than 30 days.', 'vn-speed-optimizer'); ?></p>
                        </div>
                        <label class="vnspo-switch">
                            <input type="checkbox" name="vnspo_options[db_auto_trash]" value="1" <?php echo wp_kses_post($this->checked('db_auto_trash')); ?>>
                            <span class="vnspo-slider"></span>
                        </label>
                    </div>
                    <div class="vnspo-toggle-wrapper">
                        <div class="vnspo-toggle-info">
                            <div class="vnspo-toggle-label"><?php echo esc_html__('Auto-clean Spam Comments', 'vn-speed-optimizer'); ?></div>
                            <p class="vnspo-toggle-desc"><?php echo esc_html__('Automatically delete comments marked as spam.', 'vn-speed-optimizer'); ?></p>
                        </div>
                        <label class="vnspo-switch">
                            <input type="checkbox" name="vnspo_options[db_auto_spam]" value="1" <?php echo wp_kses_post($this->checked('db_auto_spam')); ?>>
                            <span class="vnspo-slider"></span>
                        </label>
                    </div>
                    <div class="vnspo-toggle-wrapper">
                        <div class="vnspo-toggle-info">
                            <div class="vnspo-toggle-label"><?php echo esc_html__('Auto-clean Expired Transients', 'vn-speed-optimizer'); ?></div>
                            <p class="vnspo-toggle-desc"><?php echo esc_html__('Automatically delete expired transient cache entries.', 'vn-speed-optimizer'); ?></p>
                        </div>
                        <label class="vnspo-switch">
                            <input type="checkbox" name="vnspo_options[db_auto_transients]" value="1" <?php echo wp_kses_post($this->checked('db_auto_transients')); ?>>
                            <span class="vnspo-slider"></span>
                        </label>
                    </div>
                    <div class="vnspo-field-row" style="margin-top:8px;">
                        <div class="vnspo-field">
                            <label><?php echo esc_html__('Cleanup Frequency', 'vn-speed-optimizer'); ?></label>
                            <select name="vnspo_options[db_schedule_frequency]" class="vnspo-select">
                                <option value="daily" <?php echo wp_kses_post($this->selected('db_schedule_frequency', 'daily')); ?>><?php echo esc_html__('Daily', 'vn-speed-optimizer'); ?></option>
                                <option value="twicedaily" <?php echo wp_kses_post($this->selected('db_schedule_frequency', 'twicedaily')); ?>><?php echo esc_html__('Twice Daily', 'vn-speed-optimizer'); ?></option>
                                <option value="weekly" <?php echo wp_kses_post($this->selected('db_schedule_frequency', 'weekly')); ?>><?php echo esc_html__('Weekly', 'vn-speed-optimizer'); ?></option>
                                <option value="monthly" <?php echo wp_kses_post($this->selected('db_schedule_frequency', 'monthly')); ?>><?php echo esc_html__('Monthly', 'vn-speed-optimizer'); ?></option>
                            </select>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <?php
        return ob_get_clean();
    }
}
