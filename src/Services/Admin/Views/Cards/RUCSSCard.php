<?php

namespace VNSPO\Services\Admin\Views\Cards;

if (!defined('ABSPATH')) {
    exit;
}

class RUCSSCard
{
    private $options;

    public function __construct($options, $is_pro = false)
    {
        $this->options = is_array($options) ? $options : [];
    }

    private function checked($name, $default = 0)
    {
        $val = isset($this->options[$name]) ? (int) $this->options[$name] : $default;
        return $val ? 'checked' : '';
    }

    private function textarea($name, $default = '')
    {
        return esc_textarea($this->options[$name] ?? $default);
    }

    public function render()
    {
        $default_whitelist = implode("\n", ['.wp-caption', '.wp-block-image', '.woocommerce', '.wc-', '.product', '.cart', '.checkout', '.widget']);
        $default_excludes = implode("\n", ['woocommerce-smallscreen', 'woocommerce-layout', 'wc-block-style']);
        ob_start();
        ?>
        <div class="vnspo-card">
            <div class="vnspo-card-header" onclick="toggleCard(this)">
                <div class="vnspo-card-header-left">
                    <div class="vnspo-card-icon" style="background:rgba(139,92,246,0.12);color:#8b5cf6;"></div>
                    <div class="vnspo-card-title-group">
                        <h3>Remove Unused CSS (RUCSS)</h3>
                        <p>Local-first CSS cleanup with cached policy support.</p>
                    </div>
                </div>
            </div>
            <div class="vnspo-card-body">
                <div class="vnspo-card-section">
                    <div class="vnspo-card-section-title">Enable RUCSS</div>
                    <div class="vnspo-toggle-wrapper">
                        <div class="vnspo-toggle-info">
                            <div class="vnspo-toggle-label">Remove Unused CSS</div>
                            <p class="vnspo-toggle-desc">Analyze page CSS locally and cache the cleaned result. Managed Edge policy can improve compatibility when enabled, but no customer API key is required.</p>
                        </div>
                        <label class="vnspo-switch">
                            <input type="checkbox" name="vnspo_options[rucss_enabled]" value="1" <?php echo wp_kses_post($this->checked('rucss_enabled')); ?>>
                            <span class="vnspo-slider"></span>
                        </label>
                    </div>
                </div>

                <input type="hidden" name="vnspo_options[rucss_provider]" value="local">

                <div class="vnspo-card-section">
                    <div class="vnspo-card-section-title">CSS Selector Whitelist</div>
                    <textarea name="vnspo_options[rucss_whitelist]" rows="6" class="vnspo-textarea" style="width:100%;font-family:monospace;font-size:0.8rem;" placeholder="<?php echo esc_attr($default_whitelist); ?>"><?php echo esc_textarea($this->textarea('rucss_whitelist', $default_whitelist)); ?></textarea>
                    <p class="vnspo-field-hint">Selectors listed here are never removed. Add theme builder and WooCommerce state classes here.</p>
                </div>

                <div class="vnspo-card-section">
                    <div class="vnspo-card-section-title">Excluded Stylesheets</div>
                    <textarea name="vnspo_options[rucss_excluded_handles]" rows="4" class="vnspo-textarea" style="width:100%;font-family:monospace;font-size:0.8rem;" placeholder="<?php echo esc_attr($default_excludes); ?>"><?php echo esc_textarea($this->textarea('rucss_excluded_handles', $default_excludes)); ?></textarea>
                    <p class="vnspo-field-hint">One WordPress handle per line. Supports wildcards in the optimizer.</p>
                </div>
            </div>
        </div>
        <?php
        return ob_get_clean();
    }
}