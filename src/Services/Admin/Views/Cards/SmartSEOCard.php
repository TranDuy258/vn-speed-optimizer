<?php namespace VNSPO\Services\Admin\Views\Cards;
 class SmartSEOCard {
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
 ?> <div class="vnspo-card"> <div class="vnspo-card-header" onclick="toggleCard(this)"> <div class="vnspo-card-header-left"> <div class="vnspo-card-icon" style="background: rgba(245,158,11,0.12); color: var(--v-warning);"> <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"> <circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/> <line x1="11" y1="8" x2="11" y2="14"/><line x1="8" y1="11" x2="14" y2="11"/> </svg> </div> <div class="vnspo-card-title-group"> <h3>SEO & Accessibility</h3> <p>Meta tags, schema markup, and accessibility fixes</p> </div> </div> <div class="vnspo-card-toggle"> <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"> <polyline points="6 9 12 15 18 9"/> </svg> </div> </div> <div class="vnspo-card-body"> <div class="vnspo-card-section"> <div class="vnspo-card-section-title">SEO</div> <div class="vnspo-toggle-wrapper"> <div class="vnspo-toggle-info"> <div class="vnspo-toggle-label">Auto Meta Description</div> <p class="vnspo-toggle-desc">Automatically generate meta descriptions to fix missing warnings.</p> </div> <label class="vnspo-switch"> <input type="checkbox" name="vnspo_options[auto_meta_desc]" value="1" <?php echo wp_kses_post($this->checked('auto_meta_desc'));
 ?> <?php echo !$this->is_pro ? 'disabled' : '';
 ?>> <span class="vnspo-slider"></span> </label> </div> <div class="vnspo-toggle-wrapper"> <div class="vnspo-toggle-info"> <div class="vnspo-toggle-label">AEO Answer Engine</div> <p class="vnspo-toggle-desc">Enable AI-powered Quick Answers for search engines.</p> </div> <label class="vnspo-switch"> <input type="checkbox" name="vnspo_options[aeo_engine]" value="1" <?php echo wp_kses_post($this->checked('aeo_engine'));
 ?> <?php echo !$this->is_pro ? 'disabled' : '';
 ?>> <span class="vnspo-slider"></span> </label> </div> <div class="vnspo-toggle-wrapper" style="border-bottom: none;"> <div class="vnspo-toggle-info"> <div class="vnspo-toggle-label">Speakable Schema</div> <p class="vnspo-toggle-desc">Add speakable markup for voice search optimization.</p> </div> <label class="vnspo-switch"> <input type="checkbox" name="vnspo_options[aeo_speakable]" value="1" <?php echo wp_kses_post($this->checked('aeo_speakable'));
 ?> <?php echo !$this->is_pro ? 'disabled' : '';
 ?>> <span class="vnspo-slider"></span> </label> </div> </div> <div class="vnspo-card-section"> <div class="vnspo-card-section-title">Accessibility</div> <div class="vnspo-toggle-wrapper"> <div class="vnspo-toggle-info"> <div class="vnspo-toggle-label">Fix Image Dimensions</div> <p class="vnspo-toggle-desc">Add width/height attributes to prevent layout shifts (CLS).</p> </div> <label class="vnspo-switch"> <input type="checkbox" name="vnspo_options[fix_img_dimensions]" value="1" <?php echo wp_kses_post($this->checked('fix_img_dimensions'));
 ?> <?php echo !$this->is_pro ? 'disabled' : '';
 ?>> <span class="vnspo-slider"></span> </label> </div> <div class="vnspo-toggle-wrapper"> <div class="vnspo-toggle-info"> <div class="vnspo-toggle-label">Mobile Touch Targets</div> <p class="vnspo-toggle-desc">Expand small clickable areas for better mobile usability.</p> </div> <label class="vnspo-switch"> <input type="checkbox" name="vnspo_options[fix_touch_targets]" value="1" <?php echo wp_kses_post($this->checked('fix_touch_targets'));
 ?> <?php echo !$this->is_pro ? 'disabled' : '';
 ?>> <span class="vnspo-slider"></span> </label> </div> <div class="vnspo-toggle-wrapper" style="border-bottom: none;"> <div class="vnspo-toggle-info"> <div class="vnspo-toggle-label">Fix Empty Links</div> <p class="vnspo-toggle-desc">Add aria-label to icon-only links for screen readers.</p> </div> <label class="vnspo-switch"> <input type="checkbox" name="vnspo_options[fix_empty_links]" value="1" <?php echo wp_kses_post($this->checked('fix_empty_links'));
 ?> <?php echo !$this->is_pro ? 'disabled' : '';
 ?>> <span class="vnspo-slider"></span> </label> </div> </div> <div class="vnspo-card-section"> <div class="vnspo-card-section-title">Webmaster Verification</div> <div style="display: flex; flex-direction: column; gap: 10px;"> <div> <label style="display:block; font-size:0.85rem; font-weight:500; margin-bottom:4px; color:var(--v-text);">Google Verification</label> <input type="text" name="vnspo_options[google_verify]" value="<?php echo esc_attr(!empty($this->options['google_verify']) ? $this->options['google_verify'] : ''); ?>" placeholder="Google Search Console verification ID" style="width:100%;max-width:360px;"> </div> <div> <label style="display:block; font-size:0.85rem; font-weight:500; margin-bottom:4px; color:var(--v-text);">Bing Verification</label> <input type="text" name="vnspo_options[bing_verify]" value="<?php echo esc_attr(!empty($this->options['bing_verify']) ? $this->options['bing_verify'] : ''); ?>" placeholder="Bing Webmaster verification ID" style="width:100%;max-width:360px;"> </div> </div> </div> </div> </div> <?php return \ob_get_clean();
 }
 }
 