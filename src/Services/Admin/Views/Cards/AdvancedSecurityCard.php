<?php namespace VNSPO\Services\Admin\Views\Cards;
 if (! defined('ABSPATH')) {
 exit;
 }
 /** * AdvancedSecurityCard * * Advanced security and heartbeat panel covering: * - Security headers (HSTS, CSP, X-Frame, Referrer-Policy, Permissions-Policy) * - Heartbeat control (frontend, editor, dashboard intervals) * * @since 1.3.0 */
 class AdvancedSecurityCard {
 private $options;
 public function __construct($options) {
 $this->options = $options;
 }
 private function checked($name, $default = 0) {
 $val = isset($this->options[$name]) ? (int) $this->options[$name] : $default;
 return $val ? 'checked' : '';
 }
 private function selected($name, $value) {
 return isset($this->options[$name]) && $this->options[$name] === $value ? ' selected' : '';
 }
 private function val($name, $default = '') {
 return isset($this->options[$name]) ? esc_attr($this->options[$name]) : $default;
 }
 public function render() {
 ob_start();
 ?> <div class="vnspo-card"> <div class="vnspo-card-header" onclick="toggleCard(this)"> <div class="vnspo-card-header-left"> <div class="vnspo-card-icon" style="background:rgba(239,68,68,0.12);color:#ef4444;"> <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"> <path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/> </svg> </div> <div class="vnspo-card-title-group"> <h3>Advanced Security</h3> <p>HTTP Security Headers, Heartbeat Control — </div> </div> <div class="vnspo-card-toggle"> <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"> <polyline points="6 9 12 15 18 9"/> </svg> </div> </div> <div class="vnspo-card-body"> <?php /* Core Security Headers */
 ?> <div class="vnspo-card-section"> <div class="vnspo-card-section-title">Security Headers</div> <div class="vnspo-toggle-wrapper"> <div class="vnspo-toggle-info"> <div class="vnspo-toggle-label">Enable Security Headers</div> <p class="vnspo-toggle-desc">Master toggle for all HTTP security headers.</p> </div> <label class="vnspo-switch"> <input type="checkbox" name="vnspo_options[security_headers_enabled]" value="1" <?php echo wp_kses_post($this->checked('security_headers_enabled'));
 ?>> <span class="vnspo-slider"></span> </label> </div> <div class="vnspo-toggle-wrapper"> <div class="vnspo-toggle-info"> <div class="vnspo-toggle-label">X-Content-Type-Options</div> <p class="vnspo-toggle-desc">Prevent MIME-type sniffing (nosniff).</p> </div> <label class="vnspo-switch"> <input type="checkbox" name="vnspo_options[security_x_content_type]" value="1" <?php echo wp_kses_post($this->checked('security_x_content_type', 1));
 ?>> <span class="vnspo-slider"></span> </label> </div> <div class="vnspo-toggle-wrapper"> <div class="vnspo-toggle-info"> <div class="vnspo-toggle-label">Hide X-Powered-By</div> <p class="vnspo-toggle-desc">Remove server signature from HTTP headers.</p> </div> <label class="vnspo-switch"> <input type="checkbox" name="vnspo_options[security_hide_powered_by]" value="1" <?php echo wp_kses_post($this->checked('security_hide_powered_by', 1));
 ?>> <span class="vnspo-slider"></span> </label> </div> <div class="vnspo-field-row"> <div class="vnspo-field"> <label>X-Frame-Options</label> <select name="vnspo_options[security_xframe]" class="vnspo-select"> <option value="sameorigin" <?php echo wp_kses_post($this->selected('security_xframe', 'sameorigin'));
 ?>>SameOrigin (Recommended)</option> <option value="deny" <?php echo wp_kses_post($this->selected('security_xframe', 'deny'));
 ?>>Deny (Most restrictive)</option> </select> <span class="vnspo-field-hint">Prevent clickjacking via iframe embedding.</span> </div> </div> </div> <?php /* HSTS Section */
 ?> <div class="vnspo-card-section"> <div class="vnspo-card-section-title">HSTS (Strict Transport Security)</div> <p style="font-size:12px;color:var(--v-text-muted);margin-bottom:12px;"> <span style="color:var(--v-warning);">Warning:</span> Only enable HSTS if your site is fully HTTPS. Incorrect settings may lock out visitors. </p> <div class="vnspo-toggle-wrapper"> <div class="vnspo-toggle-info"> <div class="vnspo-toggle-label">Enable HSTS</div> <p class="vnspo-toggle-desc">Force browsers to connect via HTTPS only.</p> </div> <label class="vnspo-switch"> <input type="checkbox" name="vnspo_options[security_hsts]" value="1" <?php echo wp_kses_post($this->checked('security_hsts'));
 ?>> <span class="vnspo-slider"></span> </label> </div> <div class="vnspo-field-row"> <div class="vnspo-field"> <label>Max-Age</label> <select name="vnspo_options[security_hsts_max_age]" class="vnspo-select"> <option value="15768000" <?php echo wp_kses_post($this->selected('security_hsts_max_age', '15768000'));
 ?>>6 months</option> <option value="31536000" <?php echo wp_kses_post($this->selected('security_hsts_max_age', '31536000'));
 ?>>1 year (Recommended)</option> <option value="63072000" <?php echo wp_kses_post($this->selected('security_hsts_max_age', '63072000'));
 ?>>2 years (Max security)</option> </select> </div> </div> <div class="vnspo-toggle-wrapper"> <div class="vnspo-toggle-info"> <div class="vnspo-toggle-label">Include Subdomains</div> <p class="vnspo-toggle-desc">Apply HSTS to all subdomains.</p> </div> <label class="vnspo-switch"> <input type="checkbox" name="vnspo_options[security_hsts_subdomains]" value="1" <?php echo wp_kses_post($this->checked('security_hsts_subdomains'));
 ?>> <span class="vnspo-slider"></span> </label> </div> </div> <?php /* Advanced Headers */
 ?> <div class="vnspo-card-section"> <div class="vnspo-card-section-title">Advanced Headers</div> <div class="vnspo-field-row"> <div class="vnspo-field"> <label>Referrer-Policy</label> <select name="vnspo_options[security_referrer_policy]" class="vnspo-select"> <option value="no-referrer-when-downgrade" <?php echo wp_kses_post($this->selected('security_referrer_policy', 'no-referrer-when-downgrade'));
 ?>>no-referrer-when-downgrade (Default)</option> <option value="strict-origin-when-cross-origin" <?php echo wp_kses_post($this->selected('security_referrer_policy', 'strict-origin-when-cross-origin'));
 ?>>strict-origin-when-cross-origin</option> <option value="same-origin" <?php echo wp_kses_post($this->selected('security_referrer_policy', 'same-origin'));
 ?>>same-origin</option> <option value="no-referrer" <?php echo wp_kses_post($this->selected('security_referrer_policy', 'no-referrer'));
 ?>>no-referrer</option> <option value="strict-origin" <?php echo wp_kses_post($this->selected('security_referrer_policy', 'strict-origin'));
 ?>>strict-origin</option> </select> <span class="vnspo-field-hint">Controls information sent in the Referer header.</span> </div> </div> <div class="vnspo-toggle-wrapper"> <div class="vnspo-toggle-info"> <div class="vnspo-toggle-label">Permissions-Policy</div> <p class="vnspo-toggle-desc">Control browser features (camera, mic, geolocation, payments).</p> </div> <label class="vnspo-switch"> <input type="checkbox" name="vnspo_options[security_permissions_policy]" value="1" <?php echo wp_kses_post($this->checked('security_permissions_policy'));
 ?>> <span class="vnspo-slider"></span> </label> </div> <div class="vnspo-toggle-wrapper"> <div class="vnspo-toggle-info"> <div class="vnspo-toggle-label">Content-Security-Policy (CSP)</div> <p class="vnspo-toggle-desc">Advanced control over resource loading. May break site if misconfigured.</p> </div> <label class="vnspo-switch"> <input type="checkbox" name="vnspo_options[security_csp]" value="1" <?php echo wp_kses_post($this->checked('security_csp'));
 ?>> <span class="vnspo-slider"></span> </label> </div> </div> <?php /* Heartbeat Section */
 ?> <div class="vnspo-card-section"> <div class="vnspo-card-section-title">Heartbeat Control</div> <p style="font-size:12px;color:var(--v-text-muted);margin-bottom:12px;"> WordPress Heartbeat runs AJAX requests periodically (autosave, post lock). Reducing its frequency saves server resources. </p> <div class="vnspo-field-row"> <div class="vnspo-field"> <label>Frontend Interval (seconds)</label> <select name="vnspo_options[heartbeat_interval_frontend]" class="vnspo-select"> <option value="0" <?php echo wp_kses_post($this->selected('heartbeat_interval_frontend', '0'));
 ?>>Disable</option> <option value="30" <?php echo wp_kses_post($this->selected('heartbeat_interval_frontend', '30'));
 ?>>30 seconds</option> <option value="60" <?php echo wp_kses_post($this->selected('heartbeat_interval_frontend', '60'));
 ?>>60 seconds (Recommended)</option> <option value="120" <?php echo wp_kses_post($this->selected('heartbeat_interval_frontend', '120'));
 ?>>120 seconds</option> </select> </div> </div> <div class="vnspo-field-row"> <div class="vnspo-field"> <label>Post Editor Interval (seconds)</label> <select name="vnspo_options[heartbeat_interval_editor]" class="vnspo-select"> <option value="0" <?php echo wp_kses_post($this->selected('heartbeat_interval_editor', '0'));
 ?>>Disable</option> <option value="15" <?php echo wp_kses_post($this->selected('heartbeat_interval_editor', '15'));
 ?>>15 seconds</option> <option value="30" <?php echo wp_kses_post($this->selected('heartbeat_interval_editor', '30'));
 ?>>30 seconds (Recommended)</option> <option value="60" <?php echo wp_kses_post($this->selected('heartbeat_interval_editor', '60'));
 ?>>60 seconds</option> </select> </div> </div> <div class="vnspo-field-row"> <div class="vnspo-field"> <label>Dashboard Interval (seconds)</label> <select name="vnspo_options[heartbeat_interval_dashboard]" class="vnspo-select"> <option value="0" <?php echo wp_kses_post($this->selected('heartbeat_interval_dashboard', '0'));
 ?>>Disable</option> <option value="30" <?php echo wp_kses_post($this->selected('heartbeat_interval_dashboard', '30'));
 ?>>30 seconds</option> <option value="60" <?php echo wp_kses_post($this->selected('heartbeat_interval_dashboard', '60'));
 ?>>60 seconds (Recommended)</option> <option value="120" <?php echo wp_kses_post($this->selected('heartbeat_interval_dashboard', '120'));
 ?>>120 seconds</option> </select> </div> </div> </div> </div> </div> <?php return ob_get_clean();
 }
 }
 