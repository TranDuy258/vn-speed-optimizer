<?php namespace VNSPO\Services\Admin\Views\Cards;
 if (! defined('ABSPATH')) {
 exit;
 }
 /** * WooCommerceCard * * Admin panel for WooCommerce optimization settings. * Currency plugins, tax awareness, AJAX cart, and script optimization. * * @since 1.2.1 */
 class WooCommerceCard {
 private $options;
 private $woo_active;
 public function __construct($options) {
 $this->options = $options;
 $this->woo_active = class_exists('WooCommerce');
 }
 private function checked($name, $default = 0) {
 $val = isset($this->options[$name]) ? (int) $this->options[$name] : $default;
 return $val ? 'checked' : '';
 }
 private function val($name, $default = '') {
 return isset($this->options[$name]) ? esc_attr($this->options[$name]) : esc_attr($default);
 }
 public function render() {
 if (!$this->woo_active) {
 return '<div class="vnspo-card"> <div class="vnspo-card-header no-cursor"> <div class="vnspo-card-header-left"> <div class="vnspo-card-icon" style="background:rgba(100,116,139,0.12);color:#64748b;"> <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"> <circle cx="9" cy="21" r="1"/><circle cx="20" cy="21" r="1"/> <path d="M1 1h4l2.68 13.39a2 2 0 0 0 2 1.61h9.72a2 2 0 0 0 2-1.61L23 6H6"/> </svg> </div> <div class="vnspo-card-title-group"> <h3>WooCommerce Optimization</h3> <p>WooCommerce not detected — install to enable e-commerce optimization</p> </div> </div> </div> </div>';
 }
 // Detect currency plugins
 $has_aelia = class_exists('WC_Aelia_CurrencySwitcher');
 $has_woocs = class_exists('WOOCS');
 $has_taxjar = class_exists('WC_Taxjar_Integration');
 $currency_plugin = 'none';
 if ($has_aelia) $currency_plugin = 'Aelia Currency Switcher';
 elseif ($has_woocs) $currency_plugin = 'WOOCS';
 ob_start();
 ?> <div class="vnspo-card"> <div class="vnspo-card-header" onclick="toggleCard(this)"> <div class="vnspo-card-header-left"> <div class="vnspo-card-icon" style="background:rgba(239,68,68,0.12);color:#ef4444;"> <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"> <circle cx="9" cy="21" r="1"/><circle cx="20" cy="21" r="1"/> <path d="M1 1h4l2.68 13.39a2 2 0 0 0 2 1.61h9.72a2 2 0 0 0 2-1.61L23 6H6"/> </svg> </div> <div class="vnspo-card-title-group"> <h3>WooCommerce Optimization</h3> <p> <?php if ($currency_plugin !== 'none') : ?> <span style="color:var(--v-success);"> &mdash;
 Detected: <?php echo esc_html($currency_plugin);
 ?></span> <?php endif;
 ?> </p> </div> </div> <div class="vnspo-card-toggle"> <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"> <polyline points="6 9 12 15 18 9"/> </svg> </div> </div> <div class="vnspo-card-body"> <?php /* Script Optimization */
 ?> <div class="vnspo-card-section"> <div class="vnspo-card-section-title">Script &amp;
 Asset Optimization</div> <div class="vnspo-toggle-wrapper"> <div class="vnspo-toggle-info"> <div class="vnspo-toggle-label">Smart WooCommerce Scripts</div> <p class="vnspo-toggle-desc"> Remove WooCommerce scripts and styles on non-shop pages. Loads only product/checkout scripts on relevant pages. </p> </div> <label class="vnspo-switch"> <input type="checkbox" name="vnspo_options[woo_optimize]" value="1" <?php echo wp_kses_post($this->checked('woo_optimize'));
 ?>> <span class="vnspo-slider"></span> </label> </div> <div class="vnspo-toggle-wrapper"> <div class="vnspo-toggle-info"> <div class="vnspo-toggle-label">Disable AJAX Cart Fragments</div> <p class="vnspo-toggle-desc"> Remove wc-cart-fragments.js from pages without a shopping cart. Reduces frontend JavaScript overhead significantly. </p> </div> <label class="vnspo-switch"> <input type="checkbox" name="vnspo_options[woo_disable_cart_fragments]" value="1" <?php echo wp_kses_post($this->checked('woo_disable_cart_fragments'));
 ?>> <span class="vnspo-slider"></span> </label> </div> <div class="vnspo-toggle-wrapper"> <div class="vnspo-toggle-info"> <div class="vnspo-toggle-label">Mini-Cart AJAX Re-init</div> <p class="vnspo-toggle-desc"> Re-bind cart fragments when mini-cart is present. Enable if your theme has a persistent mini-cart widget. </p> </div> <label class="vnspo-switch"> <input type="checkbox" name="vnspo_options[woo_mini_cart_ajax]" value="1" <?php echo wp_kses_post($this->checked('woo_mini_cart_ajax'));
 ?>> <span class="vnspo-slider"></span> </label> </div> <div class="vnspo-toggle-wrapper"> <div class="vnspo-toggle-info"> <div class="vnspo-toggle-label">Disable Mini-Cart AJAX Updates</div> <p class="vnspo-toggle-desc"> Prevent mini-cart from making background AJAX requests on every page. Cart updates only on cart/checkout pages. </p> </div> <label class="vnspo-switch"> <input type="checkbox" name="vnspo_options[woo_disable_mini_cart_ajax]" value="1" <?php echo wp_kses_post($this->checked('woo_disable_mini_cart_ajax'));
 ?>> <span class="vnspo-slider"></span> </label> </div> </div> <?php /* Currency Plugins */
 ?> <div class="vnspo-card-section"> <div class="vnspo-card-section-title">Currency Plugin Support</div> <?php if ($currency_plugin !== 'none') : ?> <div class="vnspo-notice vnspo-notice-success" style="margin-bottom:12px;font-size:12px;"> <strong>Detected:</strong> <?php echo esc_html($currency_plugin);
 ?>. Cache variants will include currency for accurate multi-currency caching. </div> <?php else : ?> <div class="vnspo-notice vnspo-notice-info" style="margin-bottom:12px;font-size:12px;"> No currency plugin detected. Supported: Aelia Currency Switcher, WOOCS. Multi-currency caching will use default currency only. </div> <?php endif;
 ?> <div class="vnspo-toggle-wrapper"> <div class="vnspo-toggle-info"> <div class="vnspo-toggle-label">Currency-Aware Cache Keys</div> <p class="vnspo-toggle-desc"> Include currency in page cache key for multi-currency sites. Ensures correct prices in cached pages when currency changes. </p> </div> <label class="vnspo-switch"> <input type="checkbox" name="vnspo_options[woo_currency_cache]" value="1" <?php echo wp_kses_post($this->checked('woo_currency_cache'));
 ?>> <span class="vnspo-slider"></span> </label> </div> </div> <?php /* Geolocation */
 ?> <div class="vnspo-card-section"> <div class="vnspo-card-section-title">Geolocation &amp;
 Tax Awareness</div> <div class="vnspo-toggle-wrapper"> <div class="vnspo-toggle-info"> <div class="vnspo-toggle-label">Geo-Based Cache Variants</div> <p class="vnspo-toggle-desc"> Create separate cache variants based on visitor country (via GeoIP). Ensures correct prices, shipping, and tax display for each region. </p> </div> <label class="vnspo-switch"> <input type="checkbox" name="vnspo_options[woo_geo_cache]" value="1" <?php echo wp_kses_post($this->checked('woo_geo_cache'));
 ?>> <span class="vnspo-slider"></span> </label> </div> <div style="padding:10px;background:var(--v-bg-secondary);border-radius:6px;font-size:12px;color:var(--v-text-muted);margin-top:4px;"> <strong>Supported GeoIP sources:</strong> Cloudflare HTTP_CF_IPCOUNTRY header, MaxMind GeoLite2, WordPress.com VIP GeoIP. GeoIP must be configured on your server or via a plugin. </div> </div> <?php /* Cart/Checkout Exclusions */
 ?> <div class="vnspo-card-section"> <div class="vnspo-card-section-title">Cache Exclusions</div> <p style="font-size:12px;color:var(--v-text-muted);margin:0 0 12px 0;"> These pages are automatically excluded from page cache. Custom patterns can be added below. </p> <div style="display:flex;flex-wrap:wrap;gap:6px;margin-bottom:12px;"> <?php $auto_excludes = array('/cart/', '/checkout/', '/my-account/', '/add-to-cart/', '/order-received/');
 foreach ($auto_excludes as $ex) {
 echo '<span style="background:var(--v-bg-secondary);padding:3px 8px;border-radius:4px;font-size:11px;font-family:monospace;color:var(--v-text-muted);">' . esc_html($ex) . ' <span style="color:var(--v-success);">auto</span></span>';
 }
 ?> </div> <div class="vnspo-field"> <label>Additional Exclusion Patterns (one per line, fnmatch patterns)</label> <textarea name="vnspo_options[woo_cache_exclusions]" rows="3" class="vnspo-textarea" style="width:100%;font-family:monospace;font-size:0.8rem;" placeholder="/special-offer&#10;/product-category/sale*"><?php $woo_excl = isset($this->options['woo_cache_exclusions']) ? $this->options['woo_cache_exclusions'] : '';
 echo esc_textarea($woo_excl);
 ?></textarea> </div> </div> <?php /* Stats */
 ?> <div class="vnspo-card-section"> <div class="vnspo-card-section-title">Status</div> <div style="display:grid;grid-template-columns:1fr 1fr;gap:8px;"> <div style="background:var(--v-bg-secondary);border-radius:6px;padding:10px;text-align:center;"> <div style="font-size:1.2rem;font-weight:700;color:var(--v-info);" id="woo-pages-optimized">0</div> <div style="font-size:10px;color:var(--v-text-muted);text-transform:uppercase;">Scripts Optimized</div> </div> <div style="background:var(--v-bg-secondary);border-radius:6px;padding:10px;text-align:center;"> <div style="font-size:1.2rem;font-weight:700;color:var(--v-success);" id="woo-cart-fragments"><?php echo !empty($this->options['woo_disable_cart_fragments']) ? 'Disabled' : 'Active';
 ?></div> <div style="font-size:10px;color:var(--v-text-muted);text-transform:uppercase;">Cart Fragments</div> </div> </div> <div class="vnspo-field-row" style="margin-top:12px;gap:8px;"> <button type="button" class="vnspo-btn-outline" onclick="vnspo_woo_stats()" style="font-size:12px;"> <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"> <polyline points="22 12 18 12 15 21 9 3 6 12 2 12"/> </svg> Refresh Status </button> <span id="woo-status-msg" style="font-size:12px;color:var(--v-text-muted);align-self:center;"></span> </div> </div> </div> </div> <script> (function($) {
 window.vnspo_woo_stats = function() {
 $.post(vnspo_vars.ajax_url, {
 action: 'vnspo_woo_stats', nonce: vnspo_vars.nonce }, function(res) {
 if (res.success && res.data) {
 var d = res.data;
 $('#woo-pages-optimized').text(d.scripts_removed || 0);
 $('#woo-cart-fragments').text(d.cart_fragments_disabled ? 'Disabled' : 'Active');
 var msg = 'Currency: ' + (d.currency_plugin || 'none') + ' | Tax: ' + (d.tax_plugin || 'none');
 $('#woo-status-msg').text(msg).css('color', 'var(--v-success)');
 }
 }).fail(function() {
 $('#woo-status-msg').text('Failed to load stats').css('color', 'var(--v-danger)');
 });
 }
;
 $(document).on('click', '.vnspo-card-header', function() {
 if ($(this).text().indexOf('WooCommerce') !== -1) {
 setTimeout(vnspo_woo_stats, 200);
 }
 });
 })(jQuery);
 </script> <?php return ob_get_clean();
 }
 }
 