<?php 
namespace  VNSPO\Services\Admin\Views\Cards;
 if  (! defined('ABSPATH'))  {
 exit ;
 }
 /** * PreloadQueueStatusCard * * Live status display for the Persistent Preload Queue. * Shows pending/running/completed/failed counts, last run time, * and provides manual controls for starting/canceling preload. * * @since 1.2.1 */ class  PreloadQueueStatusCard  {
 private  $options;
 public  function  __construct($options)  {
 $this->options = $options;
 }
 private  function  checked($name, $default = 0)  {
 $val = isset($this->options[$name]) ? (int) $this->options[$name] : $default;
 return  $val ? 'checked' : '';
 }
 private  function  val($name, $default = '')  {
 return  isset($this->options[$name]) ? esc_attr($this->options[$name]) : $default;
 }
 public  function  render()  {
 $is_enabled = !empty($this->options['preload_queue_enabled']);
 // Get queue status if available $queue_status = array( 'total' => 0, 'pending' => 0, 'running' => 0, 'completed' => 0, 'failed' => 0, 'is_running' => false, ); if (class_exists('VNSPO\\Services\\Optimization\\Preload\\PreloadQueue') && $is_enabled) { try { $pq = new \VNSPO\Services\Optimization\Preload\PreloadQueue(); $queue_status = $pq->getStatus(); } catch (\Throwable $e) { // Service not fully initialized yet } } $last_run = get_option('vnspo_preload_last_run', false); $last_run_text = $last_run ? human_time_diff($last_run, time()) . ' ago' : 'Never'; $status_color = $queue_status['is_running'] ? 'var(--v-info)' : 'var(--v-success)'; $status_text = $queue_status['is_running'] ? 'Running' : 'Idle'; $progress_pct = $queue_status['total'] > 0 ? round(($queue_status['completed'] / $queue_status['total']) * 100) : 0; ob_start(); 
?>
 <div class="vnspo-card"> <div class="vnspo-card-header" onclick="toggleCard(this)"> <div class="vnspo-card-header-left"> <div class="vnspo-card-icon" style="background:rgba(16,185,129,0.12);color:#10b981;"> <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"> <polygon points="5 3 19 12 5 21 5 3"/> </svg> </div> <div class="vnspo-card-title-group"> <h3>Preload Queue Status</h3> <p>Persistent queue — sitemap crawling, URL prioritization, retry logic</p> </div> </div> <div class="vnspo-card-toggle"> <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"> <polyline points="6 9 12 15 18 9"/> </svg> </div> </div> <div class="vnspo-card-body"> <?php 
/* Queue Status Display */ ?>
 <div class="vnspo-card-section"> <div class="vnspo-card-section-title">Live Status</div> <div style="display:grid;grid-template-columns:1fr 1fr;gap:12px;margin-bottom:16px;"> <div style="background:var(--v-bg-secondary);border-radius:8px;padding:12px;text-align:center;"> <div style="font-size:1.5rem;font-weight:700;color:var(--v-info);" id="pq-total"><?php 
echo  number_format($queue_status['total']);
 ?>
</div> <div style="font-size:11px;color:var(--v-text-muted);text-transform:uppercase;letter-spacing:0.05em;">Total URLs</div> </div> <div style="background:var(--v-bg-secondary);border-radius:8px;padding:12px;text-align:center;"> <div style="font-size:1.5rem;font-weight:700;color:var(--v-warning);" id="pq-pending"><?php 
echo  number_format($queue_status['pending']);
 ?>
</div> <div style="font-size:11px;color:var(--v-text-muted);text-transform:uppercase;letter-spacing:0.05em;">Pending</div> </div> <div style="background:var(--v-bg-secondary);border-radius:8px;padding:12px;text-align:center;"> <div style="font-size:1.5rem;font-weight:700;color:var(--v-success);" id="pq-completed"><?php 
echo  number_format($queue_status['completed']);
 ?>
</div> <div style="font-size:11px;color:var(--v-text-muted);text-transform:uppercase;letter-spacing:0.05em;">Completed</div> </div> <div style="background:var(--v-bg-secondary);border-radius:8px;padding:12px;text-align:center;"> <div style="font-size:1.5rem;font-weight:700;color:var(--v-danger);" id="pq-failed"><?php 
echo  number_format($queue_status['failed']);
 ?>
</div> <div style="font-size:11px;color:var(--v-text-muted);text-transform:uppercase;letter-spacing:0.05em;">Failed</div> </div> </div> <?php 
if  ($queue_status['total'] > 0) : ?>
 <div style="margin-bottom:12px;"> <div style="display:flex;justify-content:space-between;font-size:12px;color:var(--v-text-muted);margin-bottom:4px;"> <span>Progress</span> <span><?php 
echo  esc_html((string) $progress_pct);
 ?>
% (<?php 
echo  esc_html(number_format($queue_status['completed']));
 ?>
/<?php 
echo  esc_html(number_format($queue_status['total']));
 ?>
)</span> </div> <div style="background:var(--v-bg-secondary);border-radius:4px;height:8px;overflow:hidden;"> <div style="background:linear-gradient(90deg,var(--v-info),var(--v-success));height:100%;width:<?php 
echo  esc_attr((string) $progress_pct);
 ?>
%;border-radius:4px;transition:width 0.5s ease;"></div> </div> </div> <?php 
endif;
 ?>
 <div style="display:flex;align-items:center;gap:8px;margin-bottom:12px;"> <span style="width:8px;height:8px;border-radius:50%;background:<?php 
echo  esc_attr($status_color);
 ?>
;display:inline-block;"></span> <span style="font-size:13px;color:var(--v-text);font-weight:500;" id="pq-status-text"><?php 
echo  esc_html($status_text);
 ?>
</span> <span style="font-size:12px;color:var(--v-text-muted);margin-left:auto;">Last run: <?php 
echo  esc_html($last_run_text);
 ?>
</span> </div> </div> <?php 
/* Queue Settings */ ?>
 <div class="vnspo-card-section"> <div class="vnspo-card-section-title">Queue Settings</div> <div class="vnspo-toggle-wrapper"> <div class="vnspo-toggle-info"> <div class="vnspo-toggle-label">Enable Persistent Preload Queue</div> <p class="vnspo-toggle-desc">Database-backed queue with retry logic and priority ordering.</p> </div> <label class="vnspo-switch"> <input type="checkbox" name="vnspo_options[preload_queue_enabled]" value="1" <?php 
echo  wp_kses_post($this->checked('preload_queue_enabled'));
 ?>
> <span class="vnspo-slider"></span> </label> </div> <div class="vnspo-field-row" style="margin-top:12px;"> <div class="vnspo-field"> <label>Concurrent Requests</label> <input type="number" name="vnspo_options[preload_queue_concurrent]" value="<?php 
echo  (int) $this->val('preload_queue_concurrent', 3);
 ?>
" min="1" max="20" class="vnspo-input" style="width:80px;"> <span class="vnspo-field-hint">Max simultaneous preload requests. Default: 3.</span> </div> </div> <div class="vnspo-field-row"> <div class="vnspo-field"> <label>Batch Size</label> <input type="number" name="vnspo_options[preload_queue_batch_size]" value="<?php 
echo  (int) $this->val('preload_queue_batch_size', 20);
 ?>
" min="1" max="100" class="vnspo-input" style="width:80px;"> <span class="vnspo-field-hint">URLs per cron run. Default: 20. Max: 100.</span> </div> </div> </div> <?php 
/* Manual Controls */ ?>
 <div class="vnspo-card-section"> <div class="vnspo-card-section-title">Manual Controls</div> <div class="vnspo-field-row" style="gap:8px;flex-wrap:wrap;"> <button type="button" class="vnspo-btn-primary" onclick="vnspo_pq_start()" id="btn-pq-start" <?php 
echo  !$is_enabled ? 'disabled' : '';
 ?>
> <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"> <polygon points="5 3 19 12 5 21 5 3"/> </svg> Start Preload </button> <button type="button" class="vnspo-btn-outline" onclick="vnspo_pq_pause()"> <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"> <rect x="6" y="4" width="4" height="16"/><rect x="14" y="4" width="4" height="16"/> </svg> Pause </button> <button type="button" class="vnspo-btn-outline" onclick="vnspo_pq_clear()"> <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"> <polyline points="1 4 1 10 7 10"/><path d="M3.51 15a9 9 0 1 0 2.13-9.36L1 10"/> </svg> Clear Queue </button> <button type="button" class="vnspo-btn-outline" onclick="vnspo_pq_refresh()"> <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"> <polyline points="23 4 23 10 17 10"/><path d="M20.49 15a9 9 0 1 1-2.12-9.36L23 10"/> </svg> Refresh </button> <span id="pq-action-msg" style="font-size:12px;color:var(--v-text-muted);align-self:center;"></span> </div> <div style="margin-top:12px;padding:10px;background:var(--v-bg-secondary);border-radius:6px;font-size:12px;color:var(--v-text-muted);"> <strong>How it works:</strong> The preload queue crawls your XML sitemap and warms the page cache for each URL. Priority: homepage first, then by URL depth. Failed URLs retry with exponential backoff (max 3 attempts). Preload runs via WP Cron — trigger manually or wait for hourly schedule. </div> </div> </div> </div> <script> (function($) { function refreshPQ() { $.post(vnspo_vars.ajax_url, { action: 'vnspo_pq_status', nonce: vnspo_vars.nonce }, function(res) { if (res.success && res.data) { var d = res.data; $('#pq-total').text(d.total || 0); $('#pq-pending').text(d.pending || 0); $('#pq-completed').text(d.completed || 0); $('#pq-failed').text(d.failed || 0); var pct = d.total > 0 ? Math.round((d.completed / d.total) * 100) : 0; var $bar = $('#pq-total').closest('.vnspo-card-body').find('.vnspo-card-section .progress-bar-inner'); var $statusText = $('#pq-status-text'); if (d.is_running) { $statusText.text('Running').css('color', 'var(--v-info)'); } else { $statusText.text('Idle').css('color', 'var(--v-success)'); } } }); } window.vnspo_pq_start = function() { $.post(vnspo_vars.ajax_url, { action: 'vnspo_pq_start', nonce: vnspo_vars.nonce }, function(res) { var msg = res.success ? res.data.message : 'Failed: ' + (res.data && res.data.message || 'error'); $('#pq-action-msg').text(msg).css('color', res.success ? 'var(--v-success)' : 'var(--v-danger)'); if (res.success) { setTimeout(refreshPQ, 1000); } }); }; window.vnspo_pq_pause = function() { $.post(vnspo_vars.ajax_url, { action: 'vnspo_pq_pause', nonce: vnspo_vars.nonce }, function(res) { var msg = res.success ? res.data.message : 'Failed'; $('#pq-action-msg').text(msg); }); }; window.vnspo_pq_clear = function() { if (!confirm('Clear all pending URLs from the preload queue?')) return; $.post(vnspo_vars.ajax_url, { action: 'vnspo_pq_clear', nonce: vnspo_vars.nonce }, function(res) { var msg = res.success ? res.data.message : 'Failed'; $('#pq-action-msg').text(msg); if (res.success) refreshPQ(); }); }; window.vnspo_pq_refresh = function() { refreshPQ(); $('#pq-action-msg').text('Refreshed').css('color', 'var(--v-text-muted)'); }; // Refresh on card open $(document).on('click', '.vnspo-card-header', function() { if ($(this).text().indexOf('Preload Queue') !== -1) { setTimeout(refreshPQ, 200); } }); })(jQuery); </script> <?php 
return  ob_get_clean();
 }
 }
