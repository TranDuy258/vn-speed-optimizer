<?php namespace VNSPO\Services\Admin\Views\Cards;
 class DatabaseToolsCard {
 private $options;
 private $is_pro;
 public function __construct($options, $is_pro) {
 $this->options = $options;
 $this->is_pro = $is_pro;
 }
 public function render() {
 global $wpdb;
 // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Read-only query trên information_schema, không có input.
 $db_size = $wpdb->get_var("SELECT ROUND(SUM(data_length) / 1024 / 1024, 2) FROM information_schema.tables WHERE table_schema = DATABASE()");
 if (!$db_size) $db_size = 0;
 \ob_start();
 ?> <div class="vnspo-card"> <div class="vnspo-card-header" onclick="toggleCard(this)"> <div class="vnspo-card-header-left"> <div class="vnspo-card-icon" style="background: rgba(59,130,246,0.12); color: var(--v-info);"> <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"> <ellipse cx="12" cy="5" rx="9" ry="3"/> <path d="M21 12c0 1.66-4 3-9 3s-9-1.34-9-3"/> <path d="M3 5v14c0 1.66 4 3 9 3s9-1.34 9-3V5"/> </svg> </div> <div class="vnspo-card-title-group"> <h3>Database</h3> <p>Database size: <?php echo \esc_html($db_size);
 ?> MB</p> </div> </div> <div class="vnspo-card-toggle"> <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"> <polyline points="6 9 12 15 18 9"/> </svg> </div> </div> <div class="vnspo-card-body"> <div class="vnspo-card-section"> <div class="vnspo-card-section-title">Cleanup Actions</div> <div style="display: grid; grid-template-columns: repeat(auto-fill, minmax(200px, 1fr)); gap: 12px; margin-bottom: 16px;"> <button type="button" class="vnspo-action-btn" onclick="vnspo_db_action('clean_revisions')" style="width:100%; justify-content:center;"> <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"> <polyline points="1 4 1 10 7 10"/><path d="M3.51 15a9 9 0 1 0 2.13-9.36L1 10"/> </svg> Clean Revisions </button> <button type="button" class="vnspo-action-btn" onclick="vnspo_db_action('clean_transients')" style="width:100%; justify-content:center;"> <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"> <polyline points="1 4 1 10 7 10"/><path d="M3.51 15a9 9 0 1 0 2.13-9.36L1 10"/> </svg> Clean Transients </button> <button type="button" class="vnspo-action-btn" onclick="vnspo_db_action('optimize_tables')" style="width:100%; justify-content:center;"> <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"> <circle cx="12" cy="12" r="3"/> <path d="M19.07 4.93a10 10 0 0 1 0 14.14M4.93 4.93a10 10 0 0 0 0 14.14"/> </svg> Optimize Tables </button> </div> </div> <div class="vnspo-card-section"> <div class="vnspo-card-section-title">Automatic Schedule</div> <div class="vnspo-toggle-wrapper" style="border-bottom: none;"> <div class="vnspo-toggle-info"> <div class="vnspo-toggle-label">Auto Database Cleanup</div> <p class="vnspo-toggle-desc">Schedule automatic cleanup of revisions and transients.</p> </div> <select name="vnspo_options[db_schedule_type]" style="min-width: 160px;"> <option value="disabled" <?php selected(!isset($this->options['db_schedule_type']) || $this->options['db_schedule_type'] === 'disabled');
 ?>>Disabled</option> <option value="daily" <?php selected(!empty($this->options['db_schedule_type']) && $this->options['db_schedule_type'] === 'daily');
 ?>>Daily</option> <option value="weekly" <?php selected(!empty($this->options['db_schedule_type']) && $this->options['db_schedule_type'] === 'weekly');
 ?>>Weekly</option> </select> </div> </div> </div> </div> <?php return \ob_get_clean();
 }
 }
 