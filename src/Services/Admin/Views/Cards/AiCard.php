<?php namespace VNSPO\Services\Admin\Views\Cards;
 class AiCard {
 private $options;
 private $is_pro;
 public function __construct($options, $is_pro) {
 $this->options = $options;
 $this->is_pro = $is_pro;
 }
 public function render() {
 $smart_eyes = (bool) \get_option('vnspo_smart_eyes_enabled');
 $neural_core = (bool) \get_option('vnspo_neural_core_enabled');
 $ai_rules = \get_option('vnspo_ai_rules', []);
 $prefetch_rules = \get_option('vnspo_ai_prefetch_rules', []);
 $last_opt = \get_transient('vnspo_last_ai_optimize');
 $opt_time = $last_opt ? human_time_diff($last_opt, time()) . ' ago' : 'Never';
 \ob_start();
 ?> <div class="vnspo-card"> <div class="vnspo-card-header" onclick="toggleCard(this)"> <div class="vnspo-card-header-left"> <div class="vnspo-card-icon" style="background: rgba(139,92,246,0.12); color: var(--v-accent);"> <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"> <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/> <circle cx="12" cy="12" r="3"/> </svg> </div> <div class="vnspo-card-title-group"> <h3>AI — Neural Core</h3> <p>Adaptive optimization engine powered by AI</p> </div> </div> <div class="vnspo-card-toggle"> <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"> <polyline points="6 9 12 15 18 9"/> </svg> </div> </div> <div class="vnspo-card-body"> <div class="vnspo-card-section"> <div class="vnspo-toggle-wrapper"> <div class="vnspo-toggle-info"> <div class="vnspo-toggle-label">Smart Eyes</div> <p class="vnspo-toggle-desc">Visual AI — analyzes page structure for optimal critical CSS.</p> </div> <label class="vnspo-switch"> <input type="checkbox" name="vnspo_smart_eyes_enabled" value="1" <?php checked(1, $smart_eyes, true);
 ?>> <span class="vnspo-slider"></span> </label> </div> <div class="vnspo-toggle-wrapper"> <div class="vnspo-toggle-info"> <div class="vnspo-toggle-label">Neural Core</div> <p class="vnspo-toggle-desc">Adaptive traffic analysis — auto-tunes cache and preload rules.</p> </div> <label class="vnspo-switch"> <input type="checkbox" name="vnspo_neural_core_enabled" value="1" <?php checked(1, $neural_core, true);
 ?>> <span class="vnspo-slider"></span> </label> </div> </div> <?php if ($neural_core || $smart_eyes) : ?> <div class="vnspo-card-section"> <div class="vnspo-card-section-title">AI Activity</div> <div style="display: grid; grid-template-columns: 1fr 1fr 1fr; gap: 12px;"> <div class="vnspo-stats-mini"> <span class="vnspo-stats-mini-value"><?php echo count($ai_rules) + count($prefetch_rules);
 ?></span> <span class="vnspo-stats-mini-label">Active Rules</span> </div> <div class="vnspo-stats-mini"> <span class="vnspo-stats-mini-value"><?php echo \esc_html($opt_time);
 ?></span> <span class="vnspo-stats-mini-label">Last Optimization</span> </div> <div class="vnspo-stats-mini"> <span class="vnspo-stats-mini-value" style="color: var(--v-success);"> <?php echo ($smart_eyes && $neural_core) ? 'Full' : 'Basic';
 ?> </span> <span class="vnspo-stats-mini-label">AI Mode</span> </div> </div> </div> <?php endif;
 ?> </div> </div> <?php return \ob_get_clean();
 }
 }
 