<?php namespace VNSPO\Services\Admin\Views\Cards;
 if (! defined('ABSPATH')) {
 exit;
 }
 /** * PerformanceMonitorCard * * Performance insights dashboard with Core Web Vitals monitoring, * local benchmarking, optimization recommendations, and history tracking. * * @since 1.2.1 */
 class PerformanceMonitorCard {
 private $options;
 public function __construct($options) {
 $this->options = $options;
 }
 private function val($name, $default = '') {
 return isset($this->options[$name]) ? esc_attr($this->options[$name]) : esc_attr($default);
 }
 public function render() {
 ob_start();
 ?> <div class="vnspo-card"> <div class="vnspo-card-header" onclick="toggleCard(this)"> <div class="vnspo-card-header-left"> <div class="vnspo-card-icon" style="background:rgba(34,197,94,0.12);color:#22c55e;"> <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"> <polyline points="22 12 18 12 15 21 9 3 6 12 2 12"/> </svg> </div> <div class="vnspo-card-title-group"> <h3>Performance Insights</h3> <p>Core Web Vitals monitoring, benchmarking, and optimization recommendations</p> </div> </div> <div class="vnspo-card-toggle"> <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"> <polyline points="6 9 12 15 18 9"/> </svg> </div> </div> <div class="vnspo-card-body"> <?php /* Core Web Vitals Score */
 ?> <div class="vnspo-card-section"> <div class="vnspo-card-section-title">Overall Performance</div> <div style="display:flex;align-items:center;gap:16px;margin-bottom:16px;"> <div id="perf-score-ring" style="position:relative;width:80px;height:80px;flex-shrink:0;"> <svg width="80" height="80" viewBox="0 0 80 80" style="transform:rotate(-90deg);"> <circle cx="40" cy="40" r="34" fill="none" stroke="var(--v-bg-secondary)" stroke-width="8"/> <circle id="perf-score-arc" cx="40" cy="40" r="34" fill="none" stroke="var(--v-info)" stroke-width="8" stroke-linecap="round" stroke-dasharray="213.6" stroke-dashoffset="213.6" style="transition:stroke-dashoffset 1s ease;"/> </svg> <div style="position:absolute;inset:0;display:flex;align-items:center;justify-content:center;flex-direction:column;"> <span id="perf-score-num" style="font-size:1.3rem;font-weight:700;color:var(--v-text);">—</span> <span style="font-size:9px;color:var(--v-text-muted);text-transform:uppercase;">Score</span> </div> </div> <div style="flex:1;"> <div id="perf-grade" style="font-size:2rem;font-weight:800;color:var(--v-text);margin-bottom:4px;">—</div> <div id="perf-grade-label" style="font-size:12px;color:var(--v-text-muted);">Run a benchmark to see your score</div> </div> </div> <div style="display:grid;grid-template-columns:repeat(3,1fr);gap:8px;margin-bottom:12px;"> <div style="background:var(--v-bg-secondary);border-radius:6px;padding:8px;text-align:center;"> <div id="cwv-ttfb" style="font-size:1.1rem;font-weight:700;color:var(--v-info);">—</div> <div style="font-size:10px;color:var(--v-text-muted);text-transform:uppercase;">TTFB</div> <div style="font-size:9px;color:var(--v-text-muted);">ms</div> </div> <div style="background:var(--v-bg-secondary);border-radius:6px;padding:8px;text-align:center;"> <div id="cwv-lcp" style="font-size:1.1rem;font-weight:700;color:var(--v-success);">—</div> <div style="font-size:10px;color:var(--v-text-muted);text-transform:uppercase;">LCP</div> <div style="font-size:9px;color:var(--v-text-muted);">ms</div> </div> <div style="background:var(--v-bg-secondary);border-radius:6px;padding:8px;text-align:center;"> <div id="cwv-cls" style="font-size:1.1rem;font-weight:700;color:var(--v-warning);">—</div> <div style="font-size:10px;color:var(--v-text-muted);text-transform:uppercase;">CLS</div> <div style="font-size:9px;color:var(--v-text-muted);"></div> </div> </div> <div style="display:grid;grid-template-columns:repeat(3,1fr);gap:8px;"> <div style="background:var(--v-bg-secondary);border-radius:6px;padding:8px;text-align:center;"> <div id="cwv-fcp" style="font-size:1.1rem;font-weight:700;color:var(--v-info);">—</div> <div style="font-size:10px;color:var(--v-text-muted);text-transform:uppercase;">FCP</div> <div style="font-size:9px;color:var(--v-text-muted);">ms</div> </div> <div style="background:var(--v-bg-secondary);border-radius:6px;padding:8px;text-align:center;"> <div id="cwv-tbt" style="font-size:1.1rem;font-weight:700;color:var(--v-warning);">—</div> <div style="font-size:10px;color:var(--v-text-muted);text-transform:uppercase;">TBT</div> <div style="font-size:9px;color:var(--v-text-muted);">ms</div> </div> <div style="background:var(--v-bg-secondary);border-radius:6px;padding:8px;text-align:center;"> <div id="cwv-inp" style="font-size:1.1rem;font-weight:700;color:var(--v-danger);">—</div> <div style="font-size:10px;color:var(--v-text-muted);text-transform:uppercase;">INP</div> <div style="font-size:9px;color:var(--v-text-muted);">ms</div> </div> </div> </div> <?php /* Resource Breakdown */
 ?> <div class="vnspo-card-section"> <div class="vnspo-card-section-title">Resource Payload</div> <div style="display:grid;grid-template-columns:repeat(4,1fr);gap:6px;margin-bottom:8px;"> <div style="background:var(--v-bg-secondary);border-radius:6px;padding:8px;text-align:center;"> <div id="res-total" style="font-size:0.9rem;font-weight:700;color:var(--v-text);">—</div> <div style="font-size:10px;color:var(--v-text-muted);">Total (KB)</div> </div> <div style="background:var(--v-bg-secondary);border-radius:6px;padding:8px;text-align:center;"> <div id="res-css" style="font-size:0.9rem;font-weight:700;color:#8b5cf6;">—</div> <div style="font-size:10px;color:var(--v-text-muted);">CSS</div> </div> <div style="background:var(--v-bg-secondary);border-radius:6px;padding:8px;text-align:center;"> <div id="res-js" style="font-size:0.9rem;font-weight:700;color:#f59e0b;">—</div> <div style="font-size:10px;color:var(--v-text-muted);">JS</div> </div> <div style="background:var(--v-bg-secondary);border-radius:6px;padding:8px;text-align:center;"> <div id="res-img" style="font-size:0.9rem;font-weight:700;color:#22c55e;">—</div> <div style="font-size:10px;color:var(--v-text-muted);">Images</div> </div> </div> <div style="background:var(--v-bg-secondary);border-radius:6px;padding:8px;font-size:12px;color:var(--v-text-muted);text-align:center;"> <span id="res-requests">—</span> requests &nbsp;
&middot;
&nbsp;
 <span id="res-dom">—</span> DOM elements &nbsp;
&middot;
&nbsp;
 Page size: <span id="res-page-size">—</span> </div> </div> <?php /* Benchmark Controls */
 ?> <div class="vnspo-card-section"> <div class="vnspo-card-section-title">Benchmark</div> <div class="vnspo-field-row" style="gap:8px;margin-bottom:12px;"> <input type="url" id="perf-test-url" value="<?php echo esc_attr(home_url('/')); ?>" placeholder="https://yoursite.com/page" class="vnspo-input" style="flex:1;font-size:13px;"> <button type="button" class="vnspo-btn-primary" onclick="vnspo_perf_benchmark()" id="btn-perf-benchmark" style="white-space:nowrap;"> <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"> <polygon points="13 2 3 14 12 14 11 22 21 10 12 10 13 2"/> </svg> Run Benchmark </button> </div> <div class="vnspo-field-row" style="gap:8px;flex-wrap:wrap;"> <button type="button" class="vnspo-btn-outline" onclick="vnspo_perf_history()" style="font-size:12px;"> <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"> <circle cx="12" cy="12" r="10"/> <polyline points="12 6 12 12 16 14"/> </svg> History </button> <button type="button" class="vnspo-btn-outline" onclick="vnspo_perf_recommendations()" style="font-size:12px;"> <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"> <circle cx="12" cy="12" r="10"/> <line x1="12" y1="8" x2="12" y2="12"/> <line x1="12" y1="16" x2="12.01" y2="16"/> </svg> Get Recommendations </button> <button type="button" class="vnspo-btn-outline" onclick="vnspo_perf_clear_history()" style="font-size:12px;"> <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"> <polyline points="1 4 1 10 7 10"/><path d="M3.51 15a9 9 0 1 0 2.13-9.36L1 10"/> </svg> Clear History </button> <span id="perf-msg" style="font-size:12px;color:var(--v-text-muted);align-self:center;"></span> </div> <div id="perf-recommendations" style="display:none;margin-top:12px;"></div> <div id="perf-history" style="display:none;margin-top:12px;"></div> </div> <?php /* External API Keys (optional) */
 ?> <div class="vnspo-card-section"> <div class="vnspo-card-section-title">External API Integration (Optional)</div> <div class="vnspo-field" style="margin-bottom:8px;"> <label>WebPageTest API Key</label> <input type="text" name="vnspo_options[perf_wpt_api_key]" value="<?php /* phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped */ echo $this->val('perf_wpt_api_key'); ?>" placeholder="Get free key at webpagetest.org" class="vnspo-input" style="width:100%;font-size:13px;"> <span class="vnspo-field-hint">Free key available at <a href="https://webpagetest.org/getkey.php" target="_blank" rel="noopener noreferrer">webpagetest.org/getkey.php</a></span> </div>  <div class="vnspo-notice vnspo-notice-info" style="margin-top:8px;font-size:12px;"> Without a WebPageTest API key, benchmarking uses local measurements. When requested, WebPageTest receives the public page URL. </div> </div> </div> </div> <script> (function($) {
 function setScore(score) {
 if (!score) return;
 var $arc = $('#perf-score-arc');
 var circumference = 213.6;
 var offset = circumference - (circumference * score / 100);
 $arc.css('stroke-dashoffset', offset);
 var color = score >= 80 ? 'var(--v-success)' : score >= 60 ? 'var(--v-warning)' : 'var(--v-danger)';
 $arc.css('stroke', color);
 $('#perf-score-num').text(score).css('color', color);
 var grade = score >= 90 ? 'A' : score >= 80 ? 'B' : score >= 70 ? 'C' : score >= 60 ? 'D' : 'F'; var gradeColor = score >= 90 ? 'var(--v-success)' : score >= 70 ? 'var(--v-warning)' : 'var(--v-danger)';
 $('#perf-grade').text(grade).css('color', gradeColor);
 $('#perf-grade-label').text(score >= 80 ? 'Good' : score >= 60 ? 'Needs Work' : 'Poor');
 }
 function renderRecommendations(recs) {
 if (!recs || !recs.length) {
 return '<p style="color:var(--v-text-muted);font-size:13px;">All major optimizations are enabled. Great job!</p>';
 }
 var html = '<div style="display:flex;flex-direction:column;gap:8px;">';
 var priorityColors = {
high: 'var(--v-danger)', medium: 'var(--v-warning)', low: 'var(--v-info)'}
;
 var priorityBg = {
high: 'rgba(239,68,68,0.08)', medium: 'rgba(245,158,11,0.08)', low: 'rgba(59,130,246,0.08)'}
;
 recs.forEach(function(r) {
 var color = priorityColors[r.priority] || 'var(--v-text-muted)';
 var bg = priorityBg[r.priority] || 'var(--v-bg-secondary)';
 html += '<div style="padding:10px;background:' + bg + ';border-left:3px solid ' + color + ';border-radius:4px;font-size:12px;">' + '<div style="font-weight:600;color:' + color + ';margin-bottom:2px;">' + r.title + '</div>' + '<div style="color:var(--v-text-muted);margin-bottom:4px;">' + r.desc + '</div>' + '<div style="font-size:11px;color:var(--v-text);"><strong>Impact:</strong> ' + (r.impact || '—') + '</div>' + '</div>';
 });
 html += '</div>';
 return html;
 }
 window.vnspo_perf_benchmark = function() {
 var url = $('#perf-test-url').val();
 var $btn = $('#btn-perf-benchmark');
 $btn.prop('disabled', true).find('svg').addClass('spin');
 $('#perf-msg').text('Running benchmark...').css('color', 'var(--v-info)');
 $.post(vnspo_vars.ajax_url, {
 action: 'vnspo_perf_run_benchmark', nonce: vnspo_vars.nonce, url: url }, function(res) {
 if (res.success && res.data) {
 var d = res.data;
 // Update metrics
 if (d.local) {
 $('#cwv-ttfb').text(d.local.ttfb_ms || '—');
 $('#cwv-fcp').text(d.local.fcp_ms || '—');
 $('#res-total').text(d.local.content_length ? Math.round(d.local.content_length / 1024) + ' KB' : '—');
 $('#res-css').text(d.local.css_count || '—');
 $('#res-js').text(d.local.js_count || '—');
 $('#res-img').text(d.local.img_count || '—');
 $('#res-dom').text(d.local.dom_elements || '—');
 $('#res-requests').text((d.local.css_count || 0) + (d.local.js_count || 0) + (d.local.img_count || 0));
 $('#res-page-size').text(d.local.content_length ? Math.round(d.local.content_length / 1024) + ' KB' : '—');
 }
 if (d.webpagetest) {
 $('#cwv-lcp').text(d.webpagetest.lcp_ms || '—');
 $('#cwv-cls').text(d.webpagetest.cls ? (Math.round(d.webpagetest.cls * 100) / 100) : '—');
 $('#cwv-tbt').text(d.webpagetest.tbt_ms || '—');
 }
 if (d.score) {
 setScore(d.score.score);
 }
 var recs = d.recommendations || [];
 $('#perf-recommendations').html(renderRecommendations(recs)).show();
 $('#perf-msg').text('Benchmark complete — ' + url).css('color', 'var(--v-success)');
 }
 else {
 $('#perf-msg').text('Benchmark failed').css('color', 'var(--v-danger)');
 }
 }).fail(function() {
 $('#perf-msg').text('Benchmark failed').css('color', 'var(--v-danger)');
 }).always(function() {
 $btn.prop('disabled', false).find('svg').removeClass('spin');
 setTimeout(function() {
 $('#perf-msg').text('');
 }, 5000);
 });
 }
;
 window.vnspo_perf_recommendations = function() {
 $.post(vnspo_vars.ajax_url, {
 action: 'vnspo_perf_get_current', nonce: vnspo_vars.nonce }, function(res) {
 if (res.success && res.data && res.data.recommendations) {
 $('#perf-recommendations').html( '<div style="margin-bottom:8px;font-weight:600;font-size:12px;color:var(--v-text);">Optimization Recommendations</div>' + renderRecommendations(res.data.recommendations) ).toggle();
 }
 });
 }
;
 window.vnspo_perf_history = function() {
 $.post(vnspo_vars.ajax_url, {
 action: 'vnspo_perf_get_history', nonce: vnspo_vars.nonce }, function(res) {
 if (res.success && res.data && res.data.history && res.data.history.length) {
 var hist = res.data.history;
 var html = '<div style="margin-bottom:8px;font-weight:600;font-size:12px;color:var(--v-text);">Recent History (' + hist.length + ' runs)</div>';
 html += '<table style="width:100%;font-size:11px;border-collapse:collapse;">' + '<thead><tr style="color:var(--v-text-muted);text-align:left;"><th>Date</th><th>TTFB</th><th>Score</th></tr></thead><tbody>';
 hist.slice(-10).reverse().forEach(function(h) {
 var date = h.tested_at || h.ts ? new Date(h.tested_at || h.ts * 1000).toLocaleDateString() : '—';
 var ttfb = h.local ? h.local.ttfb_ms + 'ms' : (h.ttfb ? h.ttfb + 'ms' : '—');
 var score = h.score ? h.score.score : '—';
 html += '<tr style="border-top:1px solid var(--v-border);"><td style="padding:4px 0;">' + date + '</td><td>' + ttfb + '</td><td>' + score + '</td></tr>';
 });
 html += '</tbody></table>';
 $('#perf-history').html(html).toggle();
 }
 else {
 $('#perf-history').html('<p style="font-size:12px;color:var(--v-text-muted);">No history yet. Run a benchmark first.</p>').toggle();
 }
 });
 }
;
 window.vnspo_perf_clear_history = function() {
 if (!confirm('Clear all performance history?')) return;
 $.post(vnspo_vars.ajax_url, {
 action: 'vnspo_perf_clear_history', nonce: vnspo_vars.nonce }, function(res) {
 $('#perf-msg').text('History cleared').css('color', 'var(--v-success)');
 $('#perf-history').hide();
 setTimeout(function() {
 $('#perf-msg').text('');
 }, 3000);
 });
 }
;
 // Load current on card open
 $(document).on('click', '.vnspo-card-header', function() {
 if ($(this).text().indexOf('Performance Insights') !== -1) {
 $.post(vnspo_vars.ajax_url, {
 action: 'vnspo_perf_get_current', nonce: vnspo_vars.nonce }, function(res) {
 if (res.success && res.data && res.data.current) {
 var c = res.data.current;
 if (c.ttfb) $('#cwv-ttfb').text(c.ttfb);
 if (c.lcp) $('#cwv-lcp').text(c.lcp);
 if (c.fcp) $('#cwv-fcp').text(c.fcp);
 if (c.cls) $('#cwv-cls').text((Math.round(c.cls * 100) / 100));
 if (c.tbt) $('#cwv-tbt').text(c.tbt);
 if (c.inp) $('#cwv-inp').text(c.inp);
 if (c.css_kb) $('#res-css').text(c.css_kb + ' KB');
 if (c.js_kb) $('#res-js').text(c.js_kb + ' KB');
 if (c.img_kb) $('#res-img').text(c.img_kb + ' KB');
 if (c.total_kb) $('#res-total').text(c.total_kb + ' KB');
 if (c.resources) {
 var r = c.resources;
 $('#res-requests').text((r.css || 0) + (r.js || 0) + (r.img || 0));
 }
 }
 // Render recommendations
  if (res.success && res.data && res.data.recommendations) {
 $('#perf-recommendations').html( '<div style="margin-bottom:8px;font-weight:600;font-size:12px;color:var(--v-text);">Optimization Recommendations</div>' + renderRecommendations(res.data.recommendations) ).show();
 }
 });
 }
 });
 })(jQuery);
 </script> <?php return ob_get_clean();
 }
 }
 
