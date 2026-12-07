<?php

namespace VNSPO\Services\Admin\Views\Cards;

/**
 * Admin UI for local bot intelligence controls.
 */
class BotIntelligenceCard
{
    private $options;

    public function __construct($options)
    {
        $this->options = is_array($options) ? $options : [];
    }

    private function checked($name, $default = 0)
    {
        $val = isset($this->options[$name]) ? (int) $this->options[$name] : $default;
        return $val ? 'checked' : '';
    }

    private function value($name, $default = '')
    {
        return isset($this->options[$name]) ? $this->options[$name] : $default;
    }

    private function selected($name, $option_value, $default = '')
    {
        return selected($this->value($name, $default), $option_value, false);
    }

    public function render()
    {
        $stats = $this->get_bot_stats();
        ob_start();
        ?>
        <div class="vnspo-card">
            <div class="vnspo-card-header" onclick="toggleCard(this)">
                <div class="vnspo-card-header-left">
                    <div class="vnspo-card-icon"><span class="dashicons dashicons-shield"></span></div>
                    <div class="vnspo-card-title-group">
                        <h3>Bot Intelligence</h3>
                        <p>Detect scrapers, rate-limit noisy clients, and protect cache locally.</p>
                    </div>
                </div>
                <div class="vnspo-card-toggle"><span class="dashicons dashicons-arrow-down-alt2"></span></div>
            </div>
            <div class="vnspo-card-body">
                <div class="vnspo-toggle-wrapper" style="margin-bottom:16px;">
                    <div class="vnspo-toggle-info">
                        <div class="vnspo-toggle-label">Enable Bot Intelligence</div>
                        <p class="vnspo-toggle-desc">Runs locally in WordPress and does not require external security credentials.</p>
                    </div>
                    <label class="vnspo-switch">
                        <input type="checkbox" name="vnspo_options[bot_intel_enabled]" value="1" <?php /* phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped */ echo $this->checked('bot_intel_enabled'); ?>>
                        <span class="vnspo-slider"></span>
                    </label>
                </div>

                <?php if (!empty($stats['blocked'])) : ?>
                    <div class="vnspo-notice vnspo-notice-info" style="margin-bottom:16px;font-size:0.82rem;">
                        <strong><?php echo (int) $stats['blocked']; ?></strong> requests blocked,
                        <strong><?php echo (int) $stats['good']; ?></strong> allowed bot requests in the last 24 hours.
                    </div>
                <?php endif; ?>

                <div class="vnspo-card-section">
                    <div class="vnspo-card-section-title">Blocking</div>
                    <div class="vnspo-toggle-wrapper">
                        <div class="vnspo-toggle-info">
                            <div class="vnspo-toggle-label">Block Bad Bots</div>
                            <p class="vnspo-toggle-desc">Block curl, wget, phantomjs, headless, and scraper user-agent patterns with HTTP 403.</p>
                        </div>
                        <label class="vnspo-switch"><input type="checkbox" name="vnspo_options[bot_block_bad]" value="1" <?php /* phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped */ echo $this->checked('bot_block_bad'); ?>><span class="vnspo-slider"></span></label>
                    </div>
                    <div class="vnspo-toggle-wrapper">
                        <div class="vnspo-toggle-info">
                            <div class="vnspo-toggle-label">Block Headless Browsers</div>
                            <p class="vnspo-toggle-desc">Detect headless Chrome, Puppeteer, and automated scraping tools.</p>
                        </div>
                        <label class="vnspo-switch"><input type="checkbox" name="vnspo_options[bot_block_headless]" value="1" <?php /* phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped */ echo $this->checked('bot_block_headless'); ?>><span class="vnspo-slider"></span></label>
                    </div>
                </div>

                <div class="vnspo-card-section">
                    <div class="vnspo-card-section-title">Challenge Level</div>
                    <select name="vnspo_options[bot_challenge_level]" class="vnspo-select" style="width:100%;padding:6px 10px;border:1px solid var(--v-border);border-radius:6px;">
                        <option value="none" <?php /* phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped */ echo $this->selected('bot_challenge_level', 'none', 'none'); ?>>None - log only</option>
                        <option value="light" <?php /* phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped */ echo $this->selected('bot_challenge_level', 'light', 'none'); ?>>Light - navigator checks</option>
                        <option value="moderate" <?php /* phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped */ echo $this->selected('bot_challenge_level', 'moderate', 'none'); ?>>Moderate - browser capability checks</option>
                        <option value="strict" <?php /* phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped */ echo $this->selected('bot_challenge_level', 'strict', 'none'); ?>>Strict - full local fingerprint checks</option>
                    </select>
                    <p style="margin:4px 0 0;font-size:0.72rem;color:var(--v-text-muted);">Good bots such as Googlebot, PageSpeed, GTmetrix, and WebPageTest are allowed by default.</p>
                </div>

                <div class="vnspo-card-section">
                    <div class="vnspo-card-section-title">Bot User-Agent Whitelist</div>
                    <textarea name="vnspo_options[bot_whitelist_ua]" rows="4" style="width:100%;padding:6px 10px;border:1px solid var(--v-border);border-radius:6px;background:var(--v-input);color:var(--v-text);font-family:monospace;font-size:0.8rem;resize:vertical;"><?php echo esc_textarea($this->value('bot_whitelist_ua', "pagespeed\nlighthouse\ngtmetrix\nwebpagetest\npingdom\ndotcom-monitor\nGooglePageSpeed")); ?></textarea>
                    <p style="margin:4px 0 0;font-size:0.72rem;color:var(--v-text-muted);">One pattern per line. Matching user agents are never blocked or challenged.</p>
                </div>
            </div>
        </div>
        <?php
        return ob_get_clean();
    }

    private function get_bot_stats()
    {
        $log = get_option('vnspo_bot_log', []);
        $day_ago = time() - DAY_IN_SECONDS;
        $blocked = 0;
        $good = 0;

        if (is_array($log)) {
            foreach ($log as $entry) {
                if (!isset($entry['time']) || $entry['time'] < $day_ago) {
                    continue;
                }
                if (!empty($entry['blocked'])) {
                    $blocked++;
                } else {
                    $good++;
                }
            }
        }

        return ['blocked' => $blocked, 'good' => $good];
    }
}