<?php /** * Smart Cleanup Card * * @package VNSPO\Services\Admin\Views\Cards */
 namespace VNSPO\Services\Admin\Views\Cards;
 if (! defined('ABSPATH')) {
 exit;
 }
 class SmartCleanupCard {
 private $options;
 private $is_pro;
 public function __construct($options, $is_pro) {
 $this->options = $options;
 $this->is_pro = $is_pro;
 }
 private function checked($name, $default = 0) {
 $val = isset($this->options[$name]) ? (int) $this->options[$name] : $default;
 return $val ? 'checked' : '';
 }
 public function render() {
 \ob_start();
 ?><div class="vnspo-card"> <div class="vnspo-card-header" onclick="toggleCard(this)"> <div class="vnspo-card-header-left"> <div class="vnspo-card-icon"> <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"> <polyline points="1 4 1 10 7 10"/> <path d="M3.51 15a9 9 0 1 0 2.13-9.36L1 10"/> </svg> </div> <div class="vnspo-card-title-group"> <h3>Smart Cleanup</h3> <p>Remove bloat, clean head, reduce frontend load</p> </div> </div> <div class="vnspo-card-toggle"> <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"> <polyline points="6 9 12 15 18 9"/> </svg> </div> </div> <div class="vnspo-card-body"> <div class="vnspo-card-section"> <div class="vnspo-toggle-wrapper"> <div class="vnspo-toggle-info"> <div class="vnspo-toggle-label">Disable Emojis</div> <p class="vnspo-toggle-desc">Remove wp-emoji.js from frontend. Saves ~5KB.</p> </div> <label class="vnspo-switch"> <input type="checkbox" name="vnspo_options[disable_emojis]" value="1" <?php echo wp_kses_post($this->checked('disable_emojis'));
 ?>> <span class="vnspo-slider"></span> </label> </div> <div class="vnspo-toggle-wrapper"> <div class="vnspo-toggle-info"> <div class="vnspo-toggle-label">Disable Embeds</div> <p class="vnspo-toggle-desc">Prevent others from embedding your site (oEmbed).</p> </div> <label class="vnspo-switch"> <input type="checkbox" name="vnspo_options[disable_embeds]" value="1" <?php echo wp_kses_post($this->checked('disable_embeds'));
 ?>> <span class="vnspo-slider"></span> </label> </div> <div class="vnspo-toggle-wrapper"> <div class="vnspo-toggle-info"> <div class="vnspo-toggle-label">Smart Head Cleanup</div> <p class="vnspo-toggle-desc">Remove Shortlink, RSD, WLW manifest, Windows Live Writer.</p> </div> <label class="vnspo-switch"> <input type="checkbox" name="vnspo_options[smart_cleanup_head]" value="1" <?php echo wp_kses_post($this->checked('smart_cleanup_head'));
 ?>> <span class="vnspo-slider"></span> </label> </div> <div class="vnspo-toggle-wrapper"> <div class="vnspo-toggle-info"> <div class="vnspo-toggle-label">Disable Dashicons</div> <p class="vnspo-toggle-desc">Remove dashicons.min.css from frontend.</p> </div> <label class="vnspo-switch"> <input type="checkbox" name="vnspo_options[disable_dashicons]" value="1" <?php echo wp_kses_post($this->checked('disable_dashicons'));
 ?>> <span class="vnspo-slider"></span> </label> </div> </div> <div class="vnspo-card-section"> <div class="vnspo-card-section-title">Advanced Bloat</div> <div class="vnspo-toggle-wrapper"> <div class="vnspo-toggle-info"> <div class="vnspo-toggle-label">Disable XML-RPC</div> <p class="vnspo-toggle-desc">Block XML-RPC pingbacks and trackbacks (Security).</p> </div> <label class="vnspo-switch"> <input type="checkbox" name="vnspo_options[disable_xmlrpc]" value="1" <?php echo wp_kses_post($this->checked('disable_xmlrpc'));
 ?>> <span class="vnspo-slider"></span> </label> </div> <div class="vnspo-toggle-wrapper"> <div class="vnspo-toggle-info"> <div class="vnspo-toggle-label">Disable jQuery Migrate</div> <p class="vnspo-toggle-desc">Remove legacy jQuery migration script.</p> </div> <label class="vnspo-switch"> <input type="checkbox" name="vnspo_options[disable_jquery_migrate]" value="1" <?php echo wp_kses_post($this->checked('disable_jquery_migrate'));
 ?>> <span class="vnspo-slider"></span> </label> </div> <div class="vnspo-toggle-wrapper"> <div class="vnspo-toggle-info"> <div class="vnspo-toggle-label">Disable Block CSS</div> <p class="vnspo-toggle-desc">Remove Gutenberg block library CSS if using Page Builder.</p> </div> <label class="vnspo-switch"> <input type="checkbox" name="vnspo_options[disable_block_css]" value="1" <?php echo wp_kses_post($this->checked('disable_block_css'));
 ?>> <span class="vnspo-slider"></span> </label> </div> <div class="vnspo-toggle-wrapper"> <div class="vnspo-toggle-info"> <div class="vnspo-toggle-label">Disable RSS Feeds</div> <p class="vnspo-toggle-desc">Disable site feeds to save CPU cycles.</p> </div> <label class="vnspo-switch"> <input type="checkbox" name="vnspo_options[disable_rss_feeds]" value="1" <?php echo wp_kses_post($this->checked('disable_rss_feeds'));
 ?>> <span class="vnspo-slider"></span> </label> </div> <?php if (class_exists('WooCommerce')) : ?> <div class="vnspo-toggle-wrapper"> <div class="vnspo-toggle-info"> <div class="vnspo-toggle-label">Smart WooCommerce</div> <p class="vnspo-toggle-desc">Unload WooCommerce scripts on non-shop pages.</p> </div> <label class="vnspo-switch"> <input type="checkbox" name="vnspo_options[woo_optimize]" value="1" <?php echo wp_kses_post($this->checked('woo_optimize'));
 ?>> <span class="vnspo-slider"></span> </label> </div> <?php endif;
 ?> </div> <div class="vnspo-card-section"> <div class="vnspo-card-section-title">Heartbeat Control</div> <div class="vnspo-toggle-wrapper" style="border-bottom: none;"> <div class="vnspo-toggle-info"> <div class="vnspo-toggle-label">Heartbeat Frequency</div> <p class="vnspo-toggle-desc">Control WordPress heartbeat (admin-ajax.php usage).</p> </div> <select name="vnspo_options[heartbeat_control]"> <option value="">Default (WP)</option> <option value="limit" <?php selected(!empty($this->options['heartbeat_control']) && $this->options['heartbeat_control'] === 'limit');
 ?>>Limit (60s)</option> <option value="aggressive" <?php selected(!empty($this->options['heartbeat_control']) && $this->options['heartbeat_control'] === 'aggressive');
 ?>>Aggressive (120s)</option> <option value="disable_dashboard" <?php selected(!empty($this->options['heartbeat_control']) && $this->options['heartbeat_control'] === 'disable_dashboard');
 ?>>Disable Dashboard</option> </select> </div> </div> </div> </div> <script> function toggleCard(header) {
 var body = header.nextElementSibling;
 var toggle = header.querySelector('.vnspo-card-toggle');
 body.classList.toggle('collapsed');
 toggle.classList.toggle('collapsed');
 }
 </script> <?php return \ob_get_clean();
 }
 }
 