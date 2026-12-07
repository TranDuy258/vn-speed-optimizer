<?php

namespace VNSPO\Services\Admin;

use VNSPO\Services\Admin\Views\Cards\AdvancedCacheCard;
use VNSPO\Services\Admin\Views\Cards\AdvancedDatabaseCard;
use VNSPO\Services\Admin\Views\Cards\AdvancedSecurityCard;
use VNSPO\Services\Admin\Views\Cards\SmartCleanupCard;

defined('ABSPATH') || exit;

trait AdminPageTabsTrait
{
    private function tabDashboard($options)
    {
        // Use new Dashboard V2
        return $this->renderDashboardV2($options);
    }

    private function tabCleanup($options)
    {
        $icon = '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="1 4 1 10 7 10"/><path d="M3.51 15a9 9 0 1 0 2.13-9.36L1 10"/></svg>';

        $content  = '<div class="vnspo-section-title">Head Cleanup</div>';
        $content .= $this->toggleHtml('disable_emojis', 'Disable Emojis', 'Remove wp-emoji.js from frontend to save bandwidth', $options);
        $content .= $this->toggleHtml('disable_embeds', 'Disable Embeds', 'Prevent others from embedding your site (oEmbed)', $options);
        $content .= $this->toggleHtml('smart_cleanup_head', 'Smart Head Cleanup', 'Remove Shortlink, RSD, WLW manifest, and Windows Live Writer tags', $options);
        $content .= $this->toggleHtml('disable_dashicons', 'Disable Dashicons', 'Remove dashicons.min.css from frontend', $options);

        $content .= '<div class="vnspo-section-title">Advanced Bloat</div>';
        $content .= $this->toggleHtml('disable_xmlrpc', 'Disable XML-RPC', 'Block XML-RPC pingbacks and trackbacks for security', $options);
        $content .= $this->toggleHtml('disable_jquery_migrate', 'Disable jQuery Migrate', 'Remove legacy jQuery migration script', $options);
        $content .= $this->toggleHtml('disable_block_css', 'Disable Block CSS', 'Remove Gutenberg block library CSS if using Page Builder', $options);
        $content .= $this->toggleHtml('disable_rss_feeds', 'Disable RSS Feeds', 'Disable site feeds to save CPU cycles', $options);
        if (class_exists('WooCommerce')) {
            $content .= $this->toggleHtml('woo_optimize', 'Smart WooCommerce', 'Unload WooCommerce scripts and styles on non-shop pages', $options);
        }

        $content .= '<div class="vnspo-section-title">Database Cleanup</div>';
        $content .= $this->toggleHtml('db_auto_revisions', 'Auto-Revisions', 'Automatically clean post revisions on schedule', $options);
        $content .= $this->toggleHtml('db_auto_drafts', 'Auto-Drafts', 'Remove auto-drafts periodically', $options);
        $content .= $this->toggleHtml('db_auto_trash', 'Auto-Trash', 'Auto-purge items in trash', $options);
        $content .= $this->toggleHtml('db_auto_spam', 'Auto-Spam', 'Automatically delete comments already marked as spam', $options);
        $content .= $this->toggleHtml('db_auto_transients', 'Auto-Transients', 'Clean expired transients automatically', $options);
        $content .= '<div class="vnspo-row"><div class="vnspo-row-info"><label class="vnspo-row-label">' . esc_html__('Immediate Database & Log Cleanup', 'vn-speed-optimizer') . '</label><span class="vnspo-row-desc">' . esc_html__('Delete revisions, auto-drafts, expired transients, completed ActionScheduler logs, optimize tables, and truncate oversized error_log files (>5MB).', 'vn-speed-optimizer') . '</span></div><button type="button" class="button button-secondary" onclick="vnspo_db_bulk(\'clean_all\')">' . esc_html__('Clean Database, ActionScheduler & Error Logs Now', 'vn-speed-optimizer') . '</button></div>';

        $content .= '<div class="vnspo-section-title">Heartbeat Control</div>';
        $hb = $options['heartbeat_control'] ?? '';
        $content .= '<div class="vnspo-row"><div class="vnspo-row-info"><label class="vnspo-row-label">Heartbeat Frequency</label><span class="vnspo-row-desc">Control WordPress heartbeat (admin-ajax.php usage)</span></div>' .
            '<select name="vnspo_options[heartbeat_control]" class="vnspo-select">' .
            '<option value=""' . ($hb === '' ? ' selected' : '') . '>Default (WP)</option>' .
            '<option value="limit"' . ($hb === 'limit' ? ' selected' : '') . '>Limit (60s)</option>' .
            '<option value="aggressive"' . ($hb === 'aggressive' ? ' selected' : '') . '>Aggressive (120s)</option>' .
            '<option value="disable_dashboard"' . ($hb === 'disable_dashboard' ? ' selected' : '') . '>Disable Dashboard</option>' .
            '<option value="desktop_only"' . ($hb === 'desktop_only' ? ' selected' : '') . '>Desktop Only</option>' .
            '</select></div>';

        return $this->card('Cleanup & Optimization', $icon, $content);
    }

    private function tabPerformance($options)
    {
        $icon = '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="13 2 3 14 12 14 11 22 21 10 12 10 13 2"/></svg>';

        $t1  = '<div class="vnspo-section-title">Render Blocking Elimination</div>';
        $t1 .= $this->toggleHtml('async_css', 'Async CSS Loading', 'Load stylesheets asynchronously to eliminate render-blocking (preload+onload pattern)', $options);
        $t1 .= $this->urlInputHtml('lcp_preload_url', 'LCP Preload URL', 'Full image URL of the hero/LCP image to preload in head (leave empty when unused)', $options, 'https://example.com/wp-content/uploads/hero.webp');
        $t1 .= $this->toggleHtml('interaction_delay_v2', 'Delay Non-Critical JS', 'Delay non-critical JS until user interaction with automatic fallback', $options);
        $t1 .= $this->numberInputHtml('delay_js_timeout', 'Auto-Trigger Delay (seconds)', 'Automatically trigger delayed JS after this many seconds (default: 10)', $options, 5, 120);
        $t1 .= $this->toggleHtml('speculation_rules', 'Speculation Rules API', 'Instant page navigation on hover using Chrome\'s native Speculation Rules API', $options);
        $t1 .= $this->toggleHtml('instant_touch', 'Instant Touch', 'Prefetch next page when user hovers a link for zero-latency navigation', $options);

        $t1 .= '<div class="vnspo-section-title">DNS & Connection Hints</div>';
        $t1 .= $this->toggleHtml('dns_prefetch', 'DNS Prefetch', 'Pre-resolve DNS for external domains to speed up connections', $options);
        $t1 .= $this->toggleHtml('dns_prefetch_enhancer', 'DNS Prefetch Enhancer', 'Auto-detect external domains in HTML and add preconnect hints for 50+ services', $options);
        $t1 .= $this->toggleHtml('preconnect', 'Preconnect Hints', 'Pre-establish TCP/TLS connections to third-party origins', $options);

        $t1 .= '<div class="vnspo-section-title">Browser Caching</div>';
        $t1 .= $this->toggleHtml('browser_cache', 'Browser Cache', 'Set Cache-Control and Expires headers via .htaccess for static assets', $options);
        $t1 .= $this->toggleHtml('browser_cache_aggressive', 'Aggressive Browser Cache', 'Extend cache duration for images, fonts, and media files', $options);
        $t1 .= $this->toggleHtml('browser_cache_immutable', 'Immutable Cache Headers', 'Mark versioned assets as immutable to prevent unnecessary revalidation', $options);
        $t1 .= $this->toggleHtml('browser_cache_stale_while_revalidate', 'Stale-While-Revalidate', 'Serve cached content immediately while fetching updates in background', $options);

        $t1 .= '<div class="vnspo-section-title">Core</div>';
        $t1 .= $this->toggleHtml('lazy_render', 'Native Lazy Render', 'Use CSS content-visibility:auto to skip rendering off-screen elements', $options);
        $t1 .= $this->toggleHtml('minify_html', 'Minify HTML', 'Remove whitespace and HTML comments from page output', $options);
        $t1 .= $this->toggleHtml('fast_llms_txt', 'Fast /llms.txt (Agentic Ready)', 'Serve a lightweight cached /llms.txt compliant with llmstxt.org without SEO-plugin timeouts', $options);

        return $this->card('Performance', $icon, $t1);
    }

    private function tabFonts($options)
    {
        $icon = '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="4 7 4 4 20 4 20 7"/><line x1="9" y1="20" x2="15" y2="20"/><line x1="12" y1="4" x2="12" y2="20"/></svg>';

        $content  = '<div class="vnspo-section-title">Font Optimization</div>';
        $content .= $this->toggleHtml('font_display_swap', 'Font Display Swap', 'Add font-display:swap to prevent Flash of Invisible Text (FOIT)', $options);
        $content .= $this->toggleHtml('smart_fonts', 'Smart Fonts (Local Google Fonts)', 'Download and self-host Google Fonts to eliminate external requests', $options);
        $content .= $this->toggleHtml('smart_fonts_local', 'Font CLS Fix', 'Fix Cumulative Layout Shift from font loading', $options);

        $content .= '<div class="vnspo-section-title">Self-Host CDN</div>';
        $content .= $this->toggleHtml('local_cdn_enabled', 'Enable Self-Host CDN', 'Self-host remote icon/JS libraries (Font Awesome, jsDelivr, cdnjs) locally to eliminate external requests', $options);
        $content .= $this->toggleHtml('local_cdn_fontawesome', 'Local CDN: Font Awesome', 'Mirror Font Awesome locally', $options);
        $content .= $this->toggleHtml('local_cdn_jsdelivr', 'Local CDN: jsDelivr', 'Mirror jsDelivr assets locally', $options);
        $content .= $this->toggleHtml('local_cdn_cdnjs', 'Local CDN: cdnjs', 'Mirror cdnjs assets locally', $options);

        return $this->card('Fonts & CDN Assets', $icon, $content);
    }

    private function tabMedia($options)
    {
        $icon = '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="8.5" cy="8.5" r="1.5"/><polyline points="21 15 16 10 5 21"/></svg>';

        $content  = '<div class="vnspo-section-title">Lazy Loading</div>';
        $content .= $this->toggleHtml('lazy_load', 'Lazy Load Images', 'Load images only when scrolled into viewport using IntersectionObserver', $options);
        $content .= $this->toggleHtml('lazy_load_v2', 'Enhanced Lazy Load v2', 'Use native lazy loading with IntersectionObserver fallback for older browsers', $options);
        $content .= $this->toggleHtml('lazy_images', 'Lazy Images', 'Lazy load all images including background images and picture sources', $options);
        $content .= $this->toggleHtml('lazy_iframes', 'Lazy Load Iframes', 'Lazy load all iframes (video embeds, widgets)', $options);
        $content .= $this->toggleHtml('lazy_backgrounds', 'Lazy Load Backgrounds', 'Lazy load CSS background-image with IntersectionObserver', $options);
        $content .= $this->toggleHtml('lazy_vpi', 'Viewport Images Priority (VPI)', 'Eager load first 3 above-the-fold images for faster LCP', $options);
        $content .= $this->toggleHtml('lqip_placeholder', 'LQIP Placeholders', 'Generate Low Quality Image Placeholders to prevent CLS during lazy load', $options);

        $content .= '<div class="vnspo-section-title">Video Optimization</div>';
        $content .= $this->toggleHtml('youtube_lazy', 'YouTube Lazy Load', 'Replace iframes with clickable preview thumbnail (privacy-enhanced)', $options);
        $yt_quality = $options['youtube_thumb_quality'] ?? 'hq';
        $content .= '<div class="vnspo-row"><div class="vnspo-row-info"><label class="vnspo-row-label">YouTube Thumbnail Quality</label><span class="vnspo-row-desc">Image quality for YouTube thumbnails</span></div>' .
            '<select name="vnspo_options[youtube_thumb_quality]" class="vnspo-select">' .
            '<option value="default"' . ($yt_quality === 'default' ? ' selected' : '') . '>Default</option>' .
            '<option value="mqdefault"' . ($yt_quality === 'mqdefault' ? ' selected' : '') . '>Medium</option>' .
            '<option value="hqdefault"' . ($yt_quality === 'hqdefault' ? ' selected' : '') . '>High</option>' .
            '<option value="sddefault"' . ($yt_quality === 'sddefault' ? ' selected' : '') . '>Standard</option>' .
            '<option value="maxresdefault"' . ($yt_quality === 'maxresdefault' ? ' selected' : '') . '>Max Resolution</option>' .
            '</select></div>';

        $content .= '<div class="vnspo-section-title">Other Media</div>';
        $content .= $this->toggleHtml('smart_images', 'Smart Image Priority & Local WebP', 'Prioritize hero image (fetchpriority=high) and serve local .webp files when available on disk', $options);
        $content .= $this->toggleHtml('google_maps_lazy', 'Smart Maps (Click-to-Load)', 'Replace Google Maps with clickable preview', $options);
        $content .= $this->toggleHtml('local_gravatar', 'Local Gravatar Cache', 'Cache avatars locally to reduce DNS lookups', $options);
        $content .= $this->toggleHtml('smart_embeds', 'Smart Embeds', 'Optimize embedded content (videos, maps, social posts)', $options);
        $content .= $this->toggleHtml('fix_img_dimensions', 'Fix Image Dimensions', 'Add width/height attributes to prevent CLS', $options);

        return $this->card('Media & Images', $icon, $content);
    }

    private function tabImageOptimizer($options)
    {
        $icon = '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="8.5" cy="8.5" r="1.5"/><polyline points="21 15 16 10 5 21"/></svg>';

        $imagick_formats = array();
        if (\class_exists('\\Imagick')) {
            try {
                $imagick_formats = array_map('strtoupper', \Imagick::queryFormats());
            } catch (\Throwable $e) {
                $imagick_formats = array();
            }
        }
        $imagick_jpeg = in_array('JPEG', $imagick_formats, true) || in_array('JPG', $imagick_formats, true);
        $imagick_png  = in_array('PNG', $imagick_formats, true);
        $imagick_webp = in_array('WEBP', $imagick_formats, true);
        $imagick_avif = in_array('AVIF', $imagick_formats, true);
        $gd_jpeg = \function_exists('imagecreatefromjpeg') && \function_exists('imagejpeg');
        $gd_png  = \function_exists('imagecreatefrompng') && \function_exists('imagepng');
        $gd_webp = \function_exists('imagecreatefromwebp') && \function_exists('imagewebp');
        $gd_avif = \function_exists('imageavif');
        $status_text = static function ($available) {
            return $available ? __('Available', 'vn-speed-optimizer') : __('Not detected', 'vn-speed-optimizer');
        };

        $is_pro_licensed   = (bool) \apply_filters('vnspo_is_pro_active', false);
        $is_pro_installed  = \defined('VNSPO_PRO_VERSION');
        $hide_vendor_links = (bool) \apply_filters('vnspo_hide_vendor_links', false);

        if ($is_pro_licensed) {
            $pro_action_btn = '<button type="button" id="vnspo-pro-bulk-images-btn" class="button button-primary">' . esc_html__('Bulk Compress + AVIF (Pro)', 'vn-speed-optimizer') . '</button>';
        } elseif ($is_pro_installed) {
            $pro_action_btn = '<a href="' . esc_url(admin_url('admin.php?page=vn-speed-optimizer&tab=pro')) . '" class="button button-secondary">' . esc_html__('Activate Pro for Bulk + AVIF', 'vn-speed-optimizer') . '</a>';
        } elseif (! $hide_vendor_links) {
            $pro_action_btn = '<a href="' . esc_url('https://vn-nexus.com/vnspo-pro?src=wp-free-images') . '" target="_blank" rel="noopener noreferrer" class="button button-secondary">' . esc_html__('Bulk + AVIF + Auto-Resize (Pro)', 'vn-speed-optimizer') . '</a>';
        } else {
            $pro_action_btn = '';
        }

        $scanner  = '<div class="vnspo-row" style="flex-direction:column;align-items:stretch;gap:12px;">';
        $scanner .= '<div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px;">' .
            '<div class="vnspo-row-info">' .
                '<span class="vnspo-row-label">' . esc_html($is_pro_licensed ? __('Pro Bulk Image & AVIF Optimizer (> 80 KB)', 'vn-speed-optimizer') : __('Local WebP / Image Compressor (> 80 KB)', 'vn-speed-optimizer')) . '</span>' .
                '<span class="vnspo-row-desc">' . esc_html($is_pro_licensed
                    ? __('Scan wp-content/uploads, run 1-click Bulk Compress + AVIF (25 images/batch), or auto-compress on upload using hosting Imagick/GD.', 'vn-speed-optimizer')
                    : __('Scan wp-content/uploads for oversized images and manually re-compress individual files locally using hosting Imagick/GD (only overwrites when smaller).', 'vn-speed-optimizer')) . '</span>' .
            '</div>' .
            '<div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;">' .
                '<input type="search" id="vnspo-scan-image-search" placeholder="' . esc_attr__('Filter filename (e.g. hero-mobile)...', 'vn-speed-optimizer') . '" class="vnspo-input" style="min-width:210px;padding:4px 10px;border:1px solid var(--v-border);border-radius:6px;">' .
                '<button type="button" id="vnspo-scan-images-btn" class="button button-primary">' . esc_html__('Scan Oversized Images', 'vn-speed-optimizer') . '</button>' .
                $pro_action_btn .
            '</div>' .
        '</div>';
        $scanner .= '<div id="vnspo-oversized-results" style="font-size:13px;color:var(--v-muted);">' . esc_html__('Click "Scan Oversized Images" to inspect real file sizes in wp-content/uploads.', 'vn-speed-optimizer') . '</div>';
        $scanner .= '<div class="notice notice-info inline" style="margin:12px 0;padding:8px 12px;">';
        $scanner .= '<p><strong>' . esc_html__('PHP image support detected on this site', 'vn-speed-optimizer') . '</strong></p><ul style="list-style:disc;margin-left:20px;">';
        /* translators: Dynamic value placeholder. */
        $scanner .= '<li><strong>JPEG:</strong> ' . esc_html(sprintf(__('Imagick: %1$s; GD: %2$s', 'vn-speed-optimizer'), $status_text($imagick_jpeg), $status_text($gd_jpeg))) . '</li>';
        /* translators: Dynamic value placeholder. */
        $scanner .= '<li><strong>PNG:</strong> ' . esc_html(sprintf(__('Imagick: %1$s; GD: %2$s', 'vn-speed-optimizer'), $status_text($imagick_png), $status_text($gd_png))) . '</li>';
        /* translators: Dynamic value placeholder. */
        $scanner .= '<li><strong>WebP:</strong> ' . esc_html(sprintf(__('Imagick: %1$s; GD: %2$s', 'vn-speed-optimizer'), $status_text($imagick_webp), $status_text($gd_webp))) . '</li>';
        /* translators: Dynamic value placeholder. */
        $scanner .= '<li><strong>AVIF generation:</strong> ' . esc_html(sprintf(__('Imagick: %1$s; GD: %2$s', 'vn-speed-optimizer'), $status_text($imagick_avif), $status_text($gd_avif))) . '</li>';
        $scanner .= '</ul>';
        if ($is_pro_licensed) {
            $scanner .= '<p><strong>' . esc_html__('Pro Bulk + AVIF Engine Active:', 'vn-speed-optimizer') . '</strong> ' . esc_html__('Batch compression (up to 25 images/click), automatic upload optimization, and .avif sibling generation are enabled. Configure quality in the Pro Engine tab.', 'vn-speed-optimizer') . '</p></div>';
        } else {
            $scanner .= '<p>' . esc_html__('The Free compressor handles one image at a time and needs Imagick or GD support for that format. In cPanel, enable imagick or gd for the PHP version used by this site; GD must include WebP support to process WebP. If an extension is unavailable, ask your hosting provider to enable it. VN Speed Optimizer cannot enable PHP extensions itself.', 'vn-speed-optimizer') . '</p></div>';
        }
        $scanner .= '</div>';

        if ($is_pro_licensed) {
            $settings  = '<p style="margin:0;">' . esc_html__('Automatic WebP/AVIF conversion on upload, bulk compression, and frontend AVIF delivery are active via VNSPO Pro.', 'vn-speed-optimizer') . ' ';
            $settings .= '<a href="' . esc_url(admin_url('admin.php?page=vn-speed-optimizer&tab=pro')) . '">' . esc_html__('Configure in Pro Engine →', 'vn-speed-optimizer') . '</a></p>';
        } elseif (! $hide_vendor_links) {
            $settings  = '<p style="margin:0;">' . esc_html__('The Free edition provides manual per-image scanning and compression above. Automatic compression on upload, bulk library optimization, and AVIF generation require VNSPO Pro.', 'vn-speed-optimizer') . ' ';
            $settings .= '<a href="' . esc_url('https://vn-nexus.com/vnspo-pro?src=wp-free-images') . '" target="_blank" rel="noopener noreferrer">' . esc_html__('Learn more about VNSPO Pro →', 'vn-speed-optimizer') . '</a></p>';
        } else {
            $settings  = '<p style="margin:0;">' . esc_html__('The Free edition provides manual per-image scanning and compression above.', 'vn-speed-optimizer') . '</p>';
        }

        return $this->card('Image Optimizer (Scanner & Compressor)', $icon, $scanner) .
            $this->card('Automatic WebP & AVIF (Pro)', $icon, $settings);
    }

    private function tabCache($options)
    {
        $icon = '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="22 12 18 12 15 21 9 3 6 12 2 12"/></svg>';

        $content  = '<div class="vnspo-section-title">Cache Preload</div>';
        $content .= $this->toggleHtml('preload_queue_enabled', 'Preload Queue', 'Database-backed persistent queue for preloading pages via sitemap', $options);
        $content .= $this->toggleHtml('preloader_enabled', 'Cache Preloader', 'Warm up page cache by crawling your XML sitemap automatically', $options);
        $content .= $this->numberInputHtml('preload_queue_concurrent', 'Concurrent Requests', 'Simultaneous preload requests (default: 3)', $options, 1, 20);
        $content .= $this->numberInputHtml('preload_queue_batch_size', 'Batch Size', 'URLs to preload per batch (default: 10)', $options, 1, 100);

        $content .= '<div class="vnspo-section-title">Critical CSS</div>';
        $content .= $this->toggleHtml('critical_css', 'Inline Critical CSS', 'Eliminate render-blocking CSS by inlining critical styles', $options);
        $content .= '<div class="vnspo-section-title">Object Cache (Redis)</div>';
        $content .= $this->toggleHtml('object_cache_enabled', 'Object Cache (Redis/Memcached)', 'Install object-cache.php drop-in for persistent object caching', $options);
        $redis_host = isset($options['object_cache_redis_host']) ? esc_attr($options['object_cache_redis_host']) : '127.0.0.1';
        $redis_port = isset($options['object_cache_redis_port']) ? esc_attr($options['object_cache_redis_port']) : '6379';
        $redis_db = isset($options['object_cache_redis_database']) ? esc_attr($options['object_cache_redis_database']) : '0';
        $redis_pass = isset($options['object_cache_redis_password']) ? esc_attr($options['object_cache_redis_password']) : '';
        $redis_prefix = isset($options['object_cache_redis_prefix']) ? esc_attr($options['object_cache_redis_prefix']) : '';
        $content .= '<div class="vnspo-field"><label>Redis Host</label><input type="text" name="vnspo_options[object_cache_redis_host]" value="' . $redis_host . '" placeholder="127.0.0.1" class="vnspo-input"></div>';
        $content .= '<div class="vnspo-field"><label>Redis Port</label><input type="number" name="vnspo_options[object_cache_redis_port]" value="' . $redis_port . '" placeholder="6379" class="vnspo-input" style="width:100px;"></div>';
        $content .= '<div class="vnspo-field"><label>Redis Password</label><input type="password" name="vnspo_options[object_cache_redis_password]" value="' . $redis_pass . '" placeholder="Leave empty for no auth" class="vnspo-input"></div>';
        $content .= '<div class="vnspo-field"><label>Redis Database</label><input type="number" name="vnspo_options[object_cache_redis_database]" value="' . $redis_db . '" placeholder="0" class="vnspo-input" style="width:80px;"></div>';
        $content .= '<div class="vnspo-field"><label>Redis Key Prefix</label><input type="text" name="vnspo_options[object_cache_redis_prefix]" value="' . $redis_prefix . '" placeholder="vnspo_" class="vnspo-input"></div>';

        $content .= '<div class="vnspo-section-title">Varnish Integration</div>';
        $content .= $this->toggleHtml('varnish_auto_purge', 'Varnish Auto-Purge', 'Automatically purge Varnish cache when content changes', $options);

        $content .= '<div class="vnspo-section-title">Static Caching</div>';
        $content .= $this->toggleHtml('page_cache', 'Static Page Cache', 'Cache HTML pages to disk for instant delivery', $options);
        $content .= $this->toggleHtml('defer_js', 'Defer JavaScript', 'Move non-critical JS to footer', $options);

        return $this->card('Cache & Preload', $icon, $content);
    }

    private function tabDatabase($options)
    {
        $card = new AdvancedDatabaseCard($options);
        $html = $card->render();
        // Strip the outer <div class="vnspo-card"> wrapper added by the card class
        $html = preg_replace('/^<div class="vnspo-card">/', '', $html);
        $html = preg_replace('/<\/div>\s*$/s', '', $html);
        return $html;
    }

    private function tabSecurity($options)
    {
        $icon = '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg>';

        $content  = '<div class="vnspo-section-title">Core Security</div>';
        $content .= $this->toggleHtml('security_headers_enabled', 'Enable Security Headers', 'Master toggle for all HTTP security headers', $options);
        $content .= $this->toggleHtml('security_x_content_type', 'X-Content-Type-Options', 'Prevent MIME-type sniffing (nosniff)', $options);
        $content .= $this->toggleHtml('security_hide_powered_by', 'Hide X-Powered-By', 'Remove server signature from HTTP headers', $options);

        $xframe = $options['security_xframe'] ?? 'sameorigin';
        $content .= '<div class="vnspo-row"><div class="vnspo-row-info"><label class="vnspo-row-label">X-Frame-Options</label><span class="vnspo-row-desc">Prevent clickjacking via iframe embedding</span></div>' .
            '<select name="vnspo_options[security_xframe]" class="vnspo-select">' .
            '<option value="sameorigin"' . ($xframe === 'sameorigin' ? ' selected' : '') . '>SameOrigin (Recommended)</option>' .
            '<option value="deny"' . ($xframe === 'deny' ? ' selected' : '') . '>Deny (Most restrictive)</option>' .
            '</select></div>';

        $content .= '<div class="vnspo-section-title">HSTS (Strict Transport Security)</div>';
        $content .= $this->toggleHtml('security_hsts', 'Enable HSTS', 'Force browsers to connect via HTTPS only. Only enable if your site is fully HTTPS.', $options);
        $hsts_age = $options['security_hsts_max_age'] ?? '31536000';
        $content .= '<div class="vnspo-row"><div class="vnspo-row-info"><label class="vnspo-row-label">HSTS Max-Age</label><span class="vnspo-row-desc">How long to remember HSTS setting</span></div>' .
            '<select name="vnspo_options[security_hsts_max_age]" class="vnspo-select">' .
            '<option value="15768000"' . ($hsts_age === '15768000' ? ' selected' : '') . '>6 months</option>' .
            '<option value="31536000"' . ($hsts_age === '31536000' ? ' selected' : '') . '>1 year (Recommended)</option>' .
            '<option value="63072000"' . ($hsts_age === '63072000' ? ' selected' : '') . '>2 years</option>' .
            '</select></div>';
        $content .= $this->toggleHtml('security_hsts_subdomains', 'Include Subdomains', 'Apply HSTS policy to all subdomains', $options);

        $content .= '<div class="vnspo-section-title">Advanced Headers</div>';
        $ref_policy = $options['security_referrer_policy'] ?? 'no-referrer-when-downgrade';
        $content .= '<div class="vnspo-row"><div class="vnspo-row-info"><label class="vnspo-row-label">Referrer-Policy</label><span class="vnspo-row-desc">Controls information sent in the Referer header</span></div>' .
            '<select name="vnspo_options[security_referrer_policy]" class="vnspo-select">' .
            '<option value="no-referrer-when-downgrade"' . ($ref_policy === 'no-referrer-when-downgrade' ? ' selected' : '') . '>no-referrer-when-downgrade</option>' .
            '<option value="strict-origin-when-cross-origin"' . ($ref_policy === 'strict-origin-when-cross-origin' ? ' selected' : '') . '>strict-origin-when-cross-origin</option>' .
            '<option value="same-origin"' . ($ref_policy === 'same-origin' ? ' selected' : '') . '>same-origin</option>' .
            '<option value="no-referrer"' . ($ref_policy === 'no-referrer' ? ' selected' : '') . '>no-referrer</option>' .
            '<option value="strict-origin"' . ($ref_policy === 'strict-origin' ? ' selected' : '') . '>strict-origin</option>' .
            '<option value="origin"' . ($ref_policy === 'origin' ? ' selected' : '') . '>origin</option>' .
            '<option value="origin-when-cross-origin"' . ($ref_policy === 'origin-when-cross-origin' ? ' selected' : '') . '>origin-when-cross-origin</option>' .
            '</select></div>';
        $content .= $this->toggleHtml('security_permissions_policy', 'Permissions-Policy', 'Control browser features (camera, mic, geolocation, payments)', $options);
        $content .= $this->toggleHtml('security_csp', 'Content-Security-Policy (CSP)', 'Advanced control over resource loading. May break site if misconfigured.', $options);

        return $this->card('Security & Headers', $icon, $content);
    }

    private function tabAdvanced($options)
    {
        $icon = '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="3"/><path d="M19.07 4.93a10 10 0 0 1 0 14.14M4.93 4.93a10 10 0 0 0 0 14.14"/></svg>';

        $html  = '<div class="vnspo-section-title">Asset Optimization</div>';
        $html .= $this->toggleHtml('asset_combination', 'Combine CSS/JS Files', 'Merge multiple CSS/JS files into single requests for HTTP/1.x optimization', $options);
        $html .= $this->numberInputHtml('inline_threshold', 'Inline Threshold (bytes)', 'Inline small CSS/JS files below this size (default: 500)', $options, 0, 10000, 100);
        $html .= $this->toggleHtml('asset_organizer', 'Asset Organizer', 'Re-order and group CSS/JS by dependency for optimal loading sequence', $options);
        $html .= $this->toggleHtml('asset_organizer_group', 'Group by Category', 'Group assets by source (core, theme, plugins) and type', $options);
        $html .= $this->toggleHtml('asset_organizer_woo', 'WooCommerce Optimization', 'Special handling for WooCommerce asset loading order', $options);

        $html .= '<div class="vnspo-section-title">Prefetch & Navigation</div>';
        $html .= $this->toggleHtml('smart_prefetch', 'Smart Prefetch', 'Prefetch pages based on hover intent, viewport visibility, and data-saver mode', $options);
        $html .= $this->toggleHtml('prefetch_viewport', 'Viewport Prefetch', 'Prefetch links currently in or near the viewport', $options);
        $html .= $this->toggleHtml('prefetch_prerender', 'Prerender Next Page', 'Full prerender of next likely page (uses more bandwidth)', $options);
        $html .= $this->toggleHtml('prefetch_data_saver', 'Data Saver Aware', 'Only prefetch when user has not enabled data saver mode', $options);

        $prefetch_method = $options['prefetch_method'] ?? 'hover';
        $html .= '<div class="vnspo-row"><div class="vnspo-row-info"><label class="vnspo-row-label">Prefetch Method</label><span class="vnspo-row-desc">When to trigger prefetch</span></div>' .
            '<select name="vnspo_options[prefetch_method]" class="vnspo-select">' .
            '<option value="hover"' . ($prefetch_method === 'hover' ? ' selected' : '') . '>On Link Hover</option>' .
            '<option value="viewport"' . ($prefetch_method === 'viewport' ? ' selected' : '') . '>On Viewport Entry</option>' .
            '<option value="both"' . ($prefetch_method === 'both' ? ' selected' : '') . '>Both Hover + Viewport</option>' .
            '</select></div>';

        $prefetch_eag = $options['prefetch_eagerness'] ?? 'moderate';
        $html .= '<div class="vnspo-row"><div class="vnspo-row-info"><label class="vnspo-row-label">Prefetch Eagerness</label><span class="vnspo-row-desc">How aggressively to prefetch</span></div>' .
            '<select name="vnspo_options[prefetch_eagerness]" class="vnspo-select">' .
            '<option value="conservative"' . ($prefetch_eag === 'conservative' ? ' selected' : '') . '>Conservative</option>' .
            '<option value="moderate"' . ($prefetch_eag === 'moderate' ? ' selected' : '') . '>Moderate</option>' .
            '<option value="aggressive"' . ($prefetch_eag === 'aggressive' ? ' selected' : '') . '>Aggressive</option>' .
            '</select></div>';

        $html .= $this->numberInputHtml('prefetch_hover_delay', 'Hover Delay (ms)', 'Wait this many ms after hover before prefetching (default: 200)', $options, 0, 2000, 50);

        $html .= '<div class="vnspo-section-title">Webmaster Verification</div>';
        $google_val = isset($options['google_verify']) ? esc_attr($options['google_verify']) : '';
        $bing_val = isset($options['bing_verify']) ? esc_attr($options['bing_verify']) : '';
        $html .= '<div class="vnspo-field"><label>Google Verification ID</label><input type="text" name="vnspo_options[google_verify]" value="' . $google_val . '" placeholder="Google Search Console" class="vnspo-input"></div>';
        $html .= '<div class="vnspo-field"><label>Bing Verification ID</label><input type="text" name="vnspo_options[bing_verify]" value="' . $bing_val . '" placeholder="Bing Webmaster" class="vnspo-input"></div>';

        return $this->card('Advanced', $icon, $html);
    }

    private function tabCloudflare($options)
    {
        $icon = '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M17.5 19H9a7 7 0 1 1 6.71-9h1.79a4.5 4.5 0 1 1 0 9Z"/></svg>';
        $local_edge_active = !empty($options['html_cache_headers'])
            || !empty($options['smart_prefetch'])
            || !empty($options['preload_queue_enabled'])
            || !empty($options['browser_cache_immutable']);
        $local_status = $local_edge_active
            ? __('Enabled by settings', 'vn-speed-optimizer')
            : __('Disabled by settings', 'vn-speed-optimizer');

        $ota_policy = \get_option('vnspo_ota_policy_v1', array());
        $ota_ver = is_array($ota_policy) && !empty($ota_policy['version']) ? $ota_policy['version'] : __('Default local rules', 'vn-speed-optimizer');
        $ota_js_count = (is_array($ota_policy) && !empty($ota_policy['delay_js_exclusions'])) ? count($ota_policy['delay_js_exclusions']) : 0;

        $content = '<div class="vnspo-cf-status icon-yellow">' .
            '<svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M17.5 19H9a7 7 0 1 1 6.71-9h1.79a4.5 4.5 0 1 1 0 9Z"/></svg>' .
            '<div><strong>' . esc_html__('VN-Nexus Edge services', 'vn-speed-optimizer') . '</strong><span>' . esc_html__('This Free edition does not proxy page HTML through Edge. You can request compatibility exclusions for delayed scripts here; metrics and asset sharing have separate controls in Community settings.', 'vn-speed-optimizer') . '</span></div>' .
        '</div>' .
        '<div class="vnspo-edge-note" style="display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;">' .
            '<div><strong>' . esc_html__('Delayed-script compatibility rules:', 'vn-speed-optimizer') . '</strong> <span id="vnspo-ota-status">' . esc_html($ota_ver) . ' (' . intval($ota_js_count) . ' script exclusions)</span></div>' .
            '<button type="button" class="button button-secondary" id="btn-vnspo-sync-ota" data-nonce="' . esc_attr(\wp_create_nonce('vnspo_ota_sync_nonce')) . '">' . esc_html__('Fetch rules from Edge', 'vn-speed-optimizer') . '</button>' .
        '</div>' .
        '<p class="description">' . esc_html__('This administrator-initiated request sends no page URL or content. The returned script exclusion patterns are stored locally and used by Delay Non-Critical JS.', 'vn-speed-optimizer') . '</p>' .
        '<script>(function(){var b=document.getElementById("btn-vnspo-sync-ota");if(!b)return;b.addEventListener("click",function(){b.disabled=true;var s=document.getElementById("vnspo-ota-status");if(s)s.textContent="Fetching...";var fd=new FormData();fd.append("action","vnspo_sync_ota_policy");fd.append("nonce",b.getAttribute("data-nonce")||"");fetch(ajaxurl,{method:"POST",body:fd}).then(function(r){return r.json();}).then(function(d){b.disabled=false;if(d&&d.success&&d.data&&s){s.textContent=d.data.version+" ("+d.data.js_count+" script exclusions)";}else if(s){s.textContent="Fetch failed";}}).catch(function(){b.disabled=false;if(s)s.textContent="Fetch failed";});});})();</script>' .
        '<div class="vnspo-edge-note">' .
            '<h4>' . esc_html__('Local optimization settings:', 'vn-speed-optimizer') . ' ' . esc_html($local_status) . '</h4>' .
            '<p>' . esc_html__('These WordPress settings control local cache, preload, and navigation features. This screen does not verify runtime execution and does not disable local settings when remote health is unknown. Remote edge health will be shown separately after secure pairing and live health checks are available.', 'vn-speed-optimizer') . '</p>' .
        '</div>' .
        '<div class="vnspo-cf-toggles">' .
            $this->toggleHtml('html_cache_headers', 'Edge Cache Headers', 'Send cache-friendly headers for static HTML and edge accelerators', $options) .
        '</div>';

        return $this->card('VN-Nexus Edge', $icon, $content, false);
    }

    /**
     * Fetch aggregated community mesh status from Edge (cached 5 minutes).
     *
     * @return array{online_nodes:int,mesh_available:bool,mesh_version:string}
     */
    private function getCommunityMeshStatus()
    {
        $default = array(
            'opted_in'       => false,
            'online_nodes'   => 0,
            'edge_requests'  => null,
            'mesh_available' => false,
            'mesh_version'   => '',
            'regions'        => array(),
            'edge_pops'      => array(),
        );

        $options = \get_option('vnspo_options', array());
        $opted_in = !empty($options['vnspeed_edge_metrics_consent'])
            || (bool) \get_option('vnspeed_edge_metrics_consent', false);
        if (!$opted_in) {
            return $default;
        }
        $default['opted_in'] = true;

        $cached = \get_transient('vnspo_community_mesh_status_v3');
        if (is_array($cached) && !empty($cached['online_nodes']) && !empty($cached['edge_pops'])) {
            return $cached;
        }

        $data = null;
        $endpoint = (string) \apply_filters(
            'vnspo_edge_endpoint',
            \get_option('vnspo_edge_endpoint', 'https://edge.vn-nexus.com')
        );
        $endpoint = rtrim($endpoint, '/');
        if (!empty($endpoint)) {
            $host = (string) \wp_parse_url($endpoint, PHP_URL_HOST);
            if (!$host || !function_exists('gethostbyname') || @gethostbyname($host) !== $host) {
                $response = \wp_remote_get(
                    $endpoint . '/api/v1/mesh/status',
                    array(
                        'timeout'    => 4,
                        'sslverify'  => true,
                        'user-agent' => 'VN-Speed-Optimizer/' . (\defined('VNSPO_VERSION') ? (string) VNSPO_VERSION : (\defined('VNSPEED_VERSION') ? (string) VNSPEED_VERSION : '1.2.2')),
                    )
                );
                if (!\is_wp_error($response) && 200 === (int) \wp_remote_retrieve_response_code($response)) {
                    $decoded = json_decode((string) \wp_remote_retrieve_body($response), true);
                    if (is_array($decoded)) {
                        $data = $decoded;
                    }
                }
            }
        }

        if (!is_array($data)) {
            \set_transient('vnspo_community_mesh_status_v3', $default, 5 * MINUTE_IN_SECONDS);
            return $default;
        }

        $regions = isset($data['regions']) && is_array($data['regions']) ? $data['regions'] : array();
        $edge_pops = isset($data['edge_pops']) && is_array($data['edge_pops']) ? $data['edge_pops'] : array();
        $unified_total = 0;
        foreach ($edge_pops as $pop) {
            if (!empty($pop['count'])) {
                $unified_total += (int) $pop['count'];
            }
        }
        $edge_requests = isset($data['edge_pop_requests'])
            ? (int) $data['edge_pop_requests']
            : (!empty($edge_pops) ? $unified_total : null);

        $online_count = isset($data['online_peers'])
            ? (int) $data['online_peers']
            : (isset($data['online_nodes']) ? (int) $data['online_nodes'] : 0);

        $result = array(
            'online_nodes'   => max(0, $online_count),
            'edge_requests'  => null === $edge_requests ? null : max(0, $edge_requests),
            'mesh_available' => (!empty($data['available']) || !empty($data['mesh_available'])) && $online_count > 0,
            'mesh_version'   => isset($data['version'])
                ? \sanitize_text_field((string) $data['version'])
                : (isset($data['mesh_version']) ? \sanitize_text_field((string) $data['mesh_version']) : ''),
            'regions'        => $regions,
            'edge_pops'      => $edge_pops,
        );
        \set_transient('vnspo_community_mesh_status_v3', $result, 5 * MINUTE_IN_SECONDS);

        return $result;
    }

    /**
     * Fetch read-only public Speed Radar stats (/api/v1/radar/stats) strictly when opted in.
     *
     * @param array<string,mixed> $options
     * @return array{opted_in:bool,available:bool,timestamp:?string,source:?string,isp_count:int,best_ttfb_ms:?int,regions_count:int}
     */
    private function getSpeedRadarSummary($options = array())
    {
        $default = array(
            'opted_in'      => false,
            'available'     => false,
            'timestamp'     => null,
            'source'        => null,
            'isp_count'     => 0,
            'best_ttfb_ms'  => null,
            'regions_count' => 0,
        );

        $opted_in = ! empty($options['vnspeed_edge_metrics_consent'])
            || (bool) \get_option('vnspeed_edge_metrics_consent', false);
        if (! $opted_in) {
            return $default;
        }
        $default['opted_in'] = true;

        $cached = \get_transient('vnspo_speed_radar_stats_v1');
        if (is_array($cached) && array_key_exists('available', $cached)) {
            $cached['opted_in'] = true;
            return $cached;
        }

        $endpoint = (string) \apply_filters(
            'vnspo_edge_endpoint',
            \get_option('vnspo_edge_endpoint', 'https://edge.vn-nexus.com')
        );
        $endpoint = rtrim($endpoint, '/');
        if ('' === $endpoint) {
            \set_transient('vnspo_speed_radar_stats_v1', $default, 5 * MINUTE_IN_SECONDS);
            return $default;
        }

        $host = (string) \wp_parse_url($endpoint, PHP_URL_HOST);
        if ($host && ! filter_var($host, FILTER_VALIDATE_IP) && function_exists('gethostbyname') && @gethostbyname($host) === $host) {
            \set_transient('vnspo_speed_radar_stats_v1', $default, 5 * MINUTE_IN_SECONDS);
            return $default;
        }

        $version  = \defined('VNSPO_VERSION') ? (string) VNSPO_VERSION : (\defined('VNSPEED_VERSION') ? (string) VNSPEED_VERSION : '1.2.2');
        $response = \wp_remote_get(
            $endpoint . '/api/v1/radar/stats',
            array(
                'timeout'    => 4,
                'sslverify'  => true,
                'user-agent' => 'VN-Speed-Optimizer/' . $version,
            )
        );
        if (\is_wp_error($response) || 200 !== (int) \wp_remote_retrieve_response_code($response)) {
            \set_transient('vnspo_speed_radar_stats_v1', $default, 5 * MINUTE_IN_SECONDS);
            return $default;
        }

        $decoded = json_decode((string) \wp_remote_retrieve_body($response), true);
        if (! is_array($decoded) || empty($decoded['data']) || ! is_array($decoded['data'])) {
            \set_transient('vnspo_speed_radar_stats_v1', $default, 5 * MINUTE_IN_SECONDS);
            return $default;
        }

        $payload  = $decoded['data'];
        $isps     = isset($payload['isp_rankings']) && is_array($payload['isp_rankings']) ? $payload['isp_rankings'] : array();
        $regions  = isset($payload['regional_metrics']) && is_array($payload['regional_metrics']) ? $payload['regional_metrics'] : array();
        $bestTtfb = null;
        foreach ($isps as $isp) {
            if (is_array($isp) && isset($isp['avg_ttfb_ms']) && is_numeric($isp['avg_ttfb_ms'])) {
                $ms = (int) $isp['avg_ttfb_ms'];
                if ($ms > 0 && (null === $bestTtfb || $ms < $bestTtfb)) {
                    $bestTtfb = $ms;
                }
            }
        }

        $summary = array(
            'opted_in'      => true,
            'available'     => true,
            'timestamp'     => ! empty($payload['timestamp']) ? \sanitize_text_field((string) $payload['timestamp']) : null,
            'source'        => ! empty($payload['telemetry_source']) ? \sanitize_key((string) $payload['telemetry_source']) : null,
            'isp_count'     => count($isps),
            'best_ttfb_ms'  => $bestTtfb,
            'regions_count' => count($regions),
        );
        \set_transient('vnspo_speed_radar_stats_v1', $summary, 15 * MINUTE_IN_SECONDS);

        return $summary;
    }

    /**
     * Show the opt-in sharing state and privacy-safe Speed Radar map summary.
     */
    private function tabCommunity($options)
    {
        $metrics_on = (bool) \get_option('vnspeed_edge_metrics_consent', false) || !empty($options['vnspeed_edge_metrics_consent']);
        $asset_on   = (bool) \get_option('vnspeed_edge_asset_consent', false) || !empty($options['vnspeed_edge_asset_consent']);
        $options['vnspeed_edge_metrics_consent'] = $metrics_on ? 1 : 0;
        $options['vnspeed_edge_asset_consent']   = $asset_on ? 1 : 0;
        $enabled = $metrics_on || $asset_on || !empty($options['community_acceleration']) || !empty($options['community_cdn']);
        $mesh_status = $this->getCommunityMeshStatus();
        $online_nodes = (int) $mesh_status['online_nodes'];
        $regions = !empty($mesh_status['regions']) && is_array($mesh_status['regions']) ? $mesh_status['regions'] : array();
        $edge_pops = !empty($mesh_status['edge_pops']) && is_array($mesh_status['edge_pops']) ? $mesh_status['edge_pops'] : array();

        // Projection helper matching assets/world-map.svg (Equirectangular 1000x500, lat -60..85)
        $proj = static function ($lon, $lat) {
            $lat_c = max(-60.0, min(85.0, (float) $lat));
            $x = round((((float) $lon + 180.0) / 360.0) * 1000.0, 1);
            $y = round(((90.0 - $lat_c) / 150.0) * 500.0, 1);
            return array('x' => $x, 'y' => $y);
        };

        $region_latlon = array(
            'vn'     => array('lat' => 16.0, 'lon' => 107.0, 'label' => 'Vietnam (VN)'),
            'sg'     => array('lat' => 1.35, 'lon' => 103.8, 'label' => 'Singapore (SG)'),
            'ap'     => array('lat' => 22.3, 'lon' => 114.2, 'label' => 'Asia Pacific (AP)'),
            'asia'   => array('lat' => 26.0, 'lon' => 108.0, 'label' => 'Asia (ASIA)'),
            'jp'     => array('lat' => 35.7, 'lon' => 139.7, 'label' => 'Japan (JP)'),
            'kr'     => array('lat' => 37.5, 'lon' => 127.0, 'label' => 'South Korea (KR)'),
            'in'     => array('lat' => 20.6, 'lon' => 78.9, 'label' => 'India (IN)'),
            'eu'     => array('lat' => 50.1, 'lon' => 8.7, 'label' => 'Europe (EU)'),
            'uk'     => array('lat' => 51.5, 'lon' => -0.1, 'label' => 'London, GB (UK)'),
            'us'     => array('lat' => 39.0, 'lon' => -77.5, 'label' => 'United States (US)'),
            'na'     => array('lat' => 39.0, 'lon' => -98.0, 'label' => 'North America (NA)'),
            'sa'     => array('lat' => -23.5, 'lon' => -46.6, 'label' => 'South America (SA)'),
            'au'     => array('lat' => -33.9, 'lon' => 151.2, 'label' => 'Australia (AU)'),
            'global' => array('lat' => 20.0, 'lon' => 0.0, 'label' => 'Global Edge'),
        );

        // Public Cloudflare Data Center (IATA) coordinates for map pins (contains zero visitor/origin PII).
        $colo_latlon = array(
            'SIN' => array(1.35, 103.82), 'SGN' => array(10.82, 106.63), 'HAN' => array(21.03, 105.85),
            'HKG' => array(22.31, 114.17), 'NRT' => array(35.76, 140.39), 'KIX' => array(34.43, 135.24),
            'ICN' => array(37.46, 126.44), 'TPE' => array(25.08, 121.23), 'BKK' => array(13.69, 100.75),
            'IAD' => array(38.95, -77.45), 'EWR' => array(40.69, -74.17), 'CMH' => array(40.00, -82.89),
            'ATL' => array(33.64, -84.43), 'DFW' => array(32.90, -97.04), 'SJC' => array(37.36, -121.93),
            'LAX' => array(33.94, -118.41), 'ORD' => array(41.97, -87.90), 'SEA' => array(47.45, -122.31),
            'LHR' => array(51.47, -0.45),  'FRA' => array(50.03, 8.56),   'AMS' => array(52.31, 4.76),
            'CDG' => array(49.01, 2.55),   'SYD' => array(-33.94, 151.18), 'BOM' => array(19.09, 72.87),
        );

        // Merge Edge PoPs and Opt-in WordPress regions into unified global node list
        $unified_nodes = array();
        $total_hits_or_nodes = 0;
        foreach ($edge_pops as $pop) {
            $colo = isset($pop['colo']) ? strtoupper((string) $pop['colo']) : '';
            $cnt = isset($pop['count']) ? (int) $pop['count'] : 0;
            if (!$colo || $cnt <= 0) continue;
            $lat = isset($pop['lat']) && is_numeric($pop['lat']) ? (float) $pop['lat'] : null;
            $lon = isset($pop['lon']) && is_numeric($pop['lon']) ? (float) $pop['lon'] : null;
            if (($lat === null || $lon === null) && isset($colo_latlon[$colo])) {
                $lat = $colo_latlon[$colo][0];
                $lon = $colo_latlon[$colo][1];
            }
            $country = isset($pop['country']) ? strtoupper((string) $pop['country']) : '';
            $city = isset($pop['city']) ? (string) $pop['city'] : '';
            $has_coordinates = $lat !== null && $lon !== null
                && is_finite($lat) && is_finite($lon)
                && $lat >= -90 && $lat <= 90 && $lon >= -180 && $lon <= 180;
            $pt = $has_coordinates ? $proj($lon, $lat) : array('x' => null, 'y' => null);
            $label = trim(($city ? $city . ', ' : '') . ($country ? $country . ' ' : '') . '(' . $colo . ')');
            $unified_nodes[] = array(
                'label' => $label,
                'count' => $cnt,
                'x'     => $pt['x'],
                'y'     => $pt['y'],
                'kind'  => 'edge',
            );
            $total_hits_or_nodes += $cnt;
        }
        foreach ($regions as $reg) {
            $code = isset($reg['region']) ? strtolower((string) $reg['region']) : 'global';
            $cnt = isset($reg['count']) ? (int) $reg['count'] : 0;
            if ($cnt <= 0) continue;
            $ll = isset($region_latlon[$code]) ? $region_latlon[$code] : $region_latlon['global'];
            $pt = isset($region_latlon[$code]) && 'global' !== $code
                ? $proj($ll['lon'], $ll['lat']) : array('x' => null, 'y' => null);
            $unified_nodes[] = array(
                'label' => $ll['label'] . ' — WP',
                'count' => $cnt,
                'x'     => $pt['x'],
                'y'     => $pt['y'],
                'kind'  => 'wp',
            );
            $total_hits_or_nodes += $cnt;
        }

        usort($unified_nodes, static function ($a, $b) {
            return $b['count'] <=> $a['count'];
        });
        $max_node_count = !empty($unified_nodes) ? max(1, (int) $unified_nodes[0]['count']) : 1;
        $edge_requests = isset($mesh_status['edge_requests']) ? (int) $mesh_status['edge_requests'] : 0;
        $has_live_nodes = !empty($unified_nodes) || $online_nodes > 0;
        $display_peers = max(0, $online_nodes);
        $display_requests = max(0, $edge_requests);
        $radar_summary = $this->getSpeedRadarSummary($options);
        $plugin_url = \defined('VNSPO_PLUGIN_URL') ? VNSPO_PLUGIN_URL : (\defined('VNSPEED_PLUGIN_URL') ? VNSPEED_PLUGIN_URL : '');
        $map_svg_url = '' !== $plugin_url ? $plugin_url . 'assets/world-map.svg' : '';
        ob_start();
        ?>
        <section class="vnspo-community-page">
            <header class="vnspo-community-heading">
                <div>
                    <h2><?php echo esc_html__('Community network', 'vn-speed-optimizer'); ?></h2>
                    <p><?php echo esc_html__('Optional, privacy-conscious sharing of public static assets.', 'vn-speed-optimizer'); ?></p>
                </div>
                <span class="vnspo-state-pill <?php echo $enabled ? 'is-on' : 'is-off'; ?>">
                    <?php echo $enabled ? esc_html__('Participation on', 'vn-speed-optimizer') : esc_html__('Not participating', 'vn-speed-optimizer'); ?>
                </span>
            </header>

            <!-- GLOBAL SPEED RADAR MAP + DISTRIBUTION LIST (2 COLUMNS) -->
            <section class="vnspo-community-panel vnspo-community-map-panel" aria-labelledby="vnspo-radar-map-title" style="margin-bottom: 20px;">
                <div class="vnspo-community-panel-heading">
                    <h3 id="vnspo-radar-map-title"><?php echo esc_html__('Global Speed Radar Distribution', 'vn-speed-optimizer'); ?></h3>
                    <span>
                        <?php
                        $is_vi = function_exists('get_user_locale') && 0 === strpos((string) \get_user_locale(), 'vi');
                        if (empty($mesh_status['opted_in']) && !$enabled) {
                            echo esc_html($is_vi
                                ? 'Chưa bật Speed Radar'
                                : __('Speed Radar is off', 'vn-speed-optimizer'));
                        } elseif (!isset($mesh_status['edge_requests']) || null === $mesh_status['edge_requests']) {
                            echo esc_html($is_vi
                                ? sprintf('%s site cộng đồng đã đăng ký • Không lấy được số liệu Edge', \number_format_i18n($display_peers))
                                : sprintf(__('%s registered peers • Could not fetch Edge metrics', 'vn-speed-optimizer'), \number_format_i18n($display_peers)));
                        } elseif ($has_live_nodes || 0 === $display_requests) {
                            /* translators: Dynamic value placeholder. */
                            echo esc_html(sprintf(__('%1$s registered peers • %2$s Edge PoP requests', 'vn-speed-optimizer'), \number_format_i18n($display_peers), \number_format_i18n($display_requests)));
                        } else {
                            echo esc_html__('Speed Radar map', 'vn-speed-optimizer');
                        }
                        ?>
                    </span>
                </div>

                <div style="display: grid; grid-template-columns: minmax(0, 1.7fr) minmax(260px, 1fr); gap: 20px; align-items: stretch;">
                    <div class="vnspo-community-map" role="img" aria-label="<?php /* translators: Dynamic value placeholder. */ echo esc_attr($has_live_nodes ? sprintf(__('World map with %1$d peers and %2$d Edge requests', 'vn-speed-optimizer'), $display_peers, $display_requests) : __('World map with no live region telemetry reported yet', 'vn-speed-optimizer')); ?>">
                        <div style="position:relative;width:100%;max-width:620px;aspect-ratio:2/1;margin:0 auto;">
                        <?php if ($map_svg_url) : ?>
                            <img src="<?php echo esc_url($map_svg_url); ?>" alt="" aria-hidden="true" style="position:absolute;inset:0;width:100%;height:100%;object-fit:contain;pointer-events:none;"/>
                        <?php endif; ?>
                        <svg viewBox="0 0 1000 500" preserveAspectRatio="xMidYMid meet" aria-hidden="true" focusable="false" style="position:absolute;inset:0;width:100%;height:100%;">
                            <?php if (!empty($unified_nodes)) : ?>
                                <?php foreach (array_slice($unified_nodes, 0, 30) as $node) :
                                    if ($node['x'] === null || $node['y'] === null) continue;
                                    $cnt = (int) $node['count'];
                                    $ratio = $cnt / $max_node_count;
                                    $r = round(5 + $ratio * 16, 1);
                                    $fill = 'wp' === $node['kind'] ? '#dc2626' : '#2563eb';
                                ?>
                                    <g>
                                        <title><?php echo esc_html($node['label'] . ': ' . \number_format_i18n($cnt)); ?></title>
                                        <circle class="vnspo-map-pulse" cx="<?php echo esc_attr($node['x']); ?>" cy="<?php echo esc_attr($node['y']); ?>" r="<?php echo esc_attr($r + 6); ?>" fill="<?php echo esc_attr('wp' === $node['kind'] ? 'rgba(220, 38, 38, 0.22)' : 'rgba(37, 99, 235, 0.20)'); ?>"/>
                                        <circle cx="<?php echo esc_attr($node['x']); ?>" cy="<?php echo esc_attr($node['y']); ?>" r="<?php echo esc_attr($r); ?>" fill="<?php echo esc_attr($fill); ?>" fill-opacity="0.82" stroke="#ffffff" stroke-width="1.5"/>
                                    </g>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </svg>
                        </div>
                        <?php if (!$has_live_nodes) : ?>
                        <div class="vnspo-community-empty">
                            <span class="dashicons dashicons-location" aria-hidden="true"></span>
                            <strong><?php echo esc_html__('No live region telemetry reported yet', 'vn-speed-optimizer'); ?></strong>
                            <p><?php echo esc_html__('Only opted-in participants can appear here. Locations are grouped by broad region after privacy checks.', 'vn-speed-optimizer'); ?></p>
                        </div>
                        <?php endif; ?>
                    </div>

                    <!-- RIGHT COLUMN: RANKED REGION DISTRIBUTION LIST (CLOUDFLARE STYLE) -->
                    <div style="background: #ffffff; border: 1px solid var(--vnspo-border); border-radius: 12px; padding: 14px 16px; max-height: 310px; overflow-y: auto;">
                        <div style="font-size: 0.8125rem; font-weight: 700; color: var(--vnspo-text-main); margin-bottom: 10px;">
                            <?php echo esc_html__('Registered peers and observed Edge requests', 'vn-speed-optimizer'); ?>
                        </div>
                        <?php if (empty($unified_nodes)) : ?>
                            <p style="font-size: 0.8125rem; color: var(--vnspo-text-muted); margin: 0;">
                                <?php echo esc_html__('Waiting for Speed Radar region data.', 'vn-speed-optimizer'); ?>
                            </p>
                        <?php else : ?>
                            <div style="display: grid; gap: 10px;">
                                <?php foreach (array_slice($unified_nodes, 0, 15) as $node) :
                                    $pct = max(4, (int) round(($node['count'] / $max_node_count) * 100));
                                ?>
                                    <div style="display: grid; grid-template-columns: minmax(0, 1fr) 72px auto; gap: 10px; align-items: center; font-size: 0.8125rem;">
                                        <span style="white-space: nowrap; overflow: hidden; text-overflow: ellipsis; color: var(--vnspo-text-main);" title="<?php echo esc_attr($node['label']); ?>">
                                            <?php echo esc_html($node['label']); ?>
                                        </span>
                                        <div style="height: 6px; background: #e2e8f0; border-radius: 999px; overflow: hidden;">
                                            <div style="height: 100%; width: <?php echo esc_attr($pct); ?>%; background: <?php echo 'wp' === $node['kind'] ? '#dc2626' : '#2563eb'; ?>; border-radius: 999px;"></div>
                                        </div>
                                        <strong style="font-variant-numeric: tabular-nums; color: var(--vnspo-text-main);">
                                            <?php echo esc_html(\number_format_i18n($node['count'])); ?>
                                        </strong>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
                <div style="margin-top: 12px; padding: 10px 14px; border: 1px solid var(--vnspo-border); border-radius: 10px; background: #f8fafc; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px; font-size: 0.8125rem;">
                    <div>
                        <strong><?php echo esc_html__('VN-Nexus Speed Radar:', 'vn-speed-optimizer'); ?></strong>
                        <?php if (empty($radar_summary['opted_in'])) : ?>
                            <span><?php echo esc_html($is_vi ? 'Đang tắt mặc định (chỉ kết nối khi bật Opt-in Speed Radar bên dưới).' : __('Off by default (remote Radar stats load only after opting in below).', 'vn-speed-optimizer')); ?></span>
                        <?php elseif (empty($radar_summary['available'])) : ?>
                            <span><?php echo esc_html($is_vi ? 'Không lấy được số liệu Speed Radar trực tiếp — tối ưu cục bộ vẫn hoạt động bình thường.' : __('Speed Radar endpoint unreachable — local optimization continues unaffected.', 'vn-speed-optimizer')); ?></span>
                        <?php else : ?>
                            <span>
                                <?php
                                $radar_parts = array();
                                $radar_parts[] = sprintf($is_vi ? '%d cụm ISP/Region' : '%d ISP/Region feeds', (int) $radar_summary['isp_count']);
                                if (null !== $radar_summary['best_ttfb_ms']) {
                                    $radar_parts[] = sprintf($is_vi ? 'TTFB tốt nhất: %d ms' : 'Fastest observed TTFB: %d ms', (int) $radar_summary['best_ttfb_ms']);
                                }
                                if (! empty($radar_summary['timestamp'])) {
                                    $radar_parts[] = (string) $radar_summary['timestamp'];
                                }
                                echo esc_html(implode(' · ', $radar_parts));
                                ?>
                            </span>
                        <?php endif; ?>
                    </div>
                    <a class="button button-secondary" href="<?php echo esc_url('https://vn-nexus.com/radar'); ?>" target="_blank" rel="noopener noreferrer">
                        <?php echo esc_html($is_vi ? 'Xem bảng Speed Radar (/radar) ↗' : __('Open Speed Radar (/radar) ↗', 'vn-speed-optimizer')); ?>
                    </a>
                </div>
                <p class="vnspo-community-map-caption">
                    <?php
                    echo $has_live_nodes
                        ? esc_html__('Aggregate Edge region counts are shown here. The public map does not show visitor IPs, site domains, or exact site locations; Cloudflare still receives ordinary connection metadata such as the origin server IP.', 'vn-speed-optimizer')
                        : esc_html__('No participant counts or locations are shown until verified aggregate data is available.', 'vn-speed-optimizer');
                    ?>
                </p>
            </section>

            <div class="vnspo-community-layout">

                <?php
                $is_vi = $this->isVietnameseLocale();
                ?>
                <aside class="vnspo-community-panel vnspo-community-privacy">
                    <h3><?php echo esc_html($is_vi ? 'Tùy chọn chia sẻ cộng đồng' : __('Community sharing choices', 'vn-speed-optimizer')); ?></h3>

                    <div class="vnspo-community-toggle-box" style="margin-bottom: 14px;">
                        <?php
                        $rum_title     = $is_vi ? 'Thu thập số liệu hiệu năng cục bộ' : 'Collect local performance samples';
                        $rum_desc      = $is_vi ? 'Tắt mặc định. Khi bật, trình duyệt gửi các mẫu hiệu năng đã cấu hình về website này để hiển thị trong quản trị; plugin không lưu URL. Chia sẻ số liệu cấp website với Edge cần bật quyền riêng bên dưới.' : 'Off by default. When enabled, configured performance samples are sent to this site for the admin dashboard; URLs are not stored. Sharing site-level metrics with Edge requires the separate consent below.';
                        $metrics_title = $is_vi ? 'Speed Radar (Số liệu Edge công khai & Telemetry)' : 'Speed Radar (Public Edge Metrics & Telemetry)';
                        $metrics_desc  = $is_vi ? 'Mặc định tắt. Khi bật, dashboard đọc số liệu Edge PoP công khai từ Edge; việc gửi telemetry cấp website (tối đa 1 mẫu LCP/ngày, không có URL/PII) yêu cầu ghép nối Edge riêng và chỉ tính là đã gửi khi Edge xác nhận. Có thể tắt bất cứ lúc nào.' : 'Off by default. When enabled, the dashboard reads public Edge PoP totals; sending site-level telemetry (at most one LCP summary per day, zero URLs/PII) requires separate Edge pairing and is only counted after Edge confirmation.';
                        $shield_title  = $is_vi ? 'Community Threat Shield (Lá chắn WAF Cộng đồng)' : 'Community Threat Shield (Crowdsourced WAF)';
                        $shield_bl     = \get_transient('vnspo_community_threat_blacklist');
                        $shield_active = !empty($options['community_threat_shield_enabled']) && is_array($shield_bl) && !empty($shield_bl);
                        $shield_state  = $shield_active
                            ? ($is_vi ? ' [Đang tự chặn ' . count($shield_bl) . ' IP]' : ' [Active: ' . count($shield_bl) . ' IPs]')
                            : '';
                        $shield_desc   = $is_vi ? 'Mặc định tắt. Khi bật, website tải danh sách IP tấn công đã được xác thực từ Edge và chỉ gửi báo cáo IP khi phát hiện >= 5 lần đăng nhập sai trong 5 phút. Có thể tắt bất cứ lúc nào.' : 'Off by default. When enabled, the site fetches verified attacker IPs from Edge and reports an IP only after >= 5 failed logins within 5 minutes.';
                        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped inside toggleHtml().
                        echo $this->toggleHtml('rum_enabled', $rum_title, $rum_desc, $options);
                        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped inside toggleHtml().
                        echo $this->toggleHtml('vnspeed_edge_metrics_consent', $metrics_title, $metrics_desc, $options);
                        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped inside toggleHtml().
                        echo $this->toggleHtml('community_threat_shield_enabled', $shield_title . $shield_state, $shield_desc, $options);
                        ?>
                    </div>
                    <h3><?php echo esc_html($is_vi ? 'Quyền riêng tư mặc định' : __('Privacy by design', 'vn-speed-optimizer')); ?></h3>

                    <ul>
                        <li><?php echo esc_html($is_vi ? 'Thu thập RUM cục bộ, chia sẻ metrics lên Edge và chia sẻ tài nguyên là ba quyền riêng biệt, đều tắt mặc định.' : __('Local RUM collection, Edge metrics sharing, and public-asset sharing are separate permissions, all off by default.', 'vn-speed-optimizer')); ?></li>

                        <li><?php echo esc_html($is_vi ? 'Trình duyệt chỉ gửi mẫu hiệu năng về website khi bật RUM; Edge chỉ nhận số liệu tổng hợp khi bật quyền chia sẻ riêng. Trình duyệt khách không chuyển tiếp tài nguyên cho nhau.' : __('Browsers send performance samples to your site only when RUM is enabled; Edge receives aggregates only with separate consent. Visitor browsers do not relay assets.', 'vn-speed-optimizer')); ?></li>

                        <li><?php echo esc_html($is_vi ? 'Bản đồ công khai không hiển thị IP, domain hoặc vị trí chính xác; Cloudflare vẫn nhận metadata kết nối thông thường.' : __('The public map does not show IPs, domains, or exact locations; Cloudflare still receives ordinary connection metadata.', 'vn-speed-optimizer')); ?></li>

                    </ul>
                </aside>
            </div>
        </section>
        <?php
        return \ob_get_clean();
    }

    private function tabTools($options)
    {
        $icon = '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="3"/><path d="M19.07 4.93a10 10 0 0 1 0 14.14M4.93 4.93a10 10 0 0 0 0 14.14"/></svg>';

        $content  = '<div class="vnspo-section-title">' . esc_html__('Error & Accessibility', 'vn-speed-optimizer') . '</div>';
        $content .= $this->toggleHtml('enable_404_monitor', '404 Monitor', 'Track and log 404 errors for analysis', $options);
        $content .= $this->toggleHtml('fix_touch_targets', 'Mobile Touch Targets', 'Expand small clickable areas for mobile accessibility', $options);
        $content .= $this->toggleHtml('fix_empty_links', 'Fix Empty Links', 'Add aria-label to icon-only links', $options);

        $content .= '<div class="vnspo-section-title">' . esc_html__('SEO', 'vn-speed-optimizer') . '</div>';
        $content .= $this->toggleHtml('auto_meta_desc', 'Auto Meta Description', 'Automatically generate meta descriptions from content', $options);
        $content .= $this->toggleHtml('aeo_engine', 'AEO Answer Engine', 'AI-powered Quick Answers markup for search engines', $options);
        $content .= $this->toggleHtml('aeo_speakable', 'Speakable Schema', 'Voice search optimization markup', $options);

        return $this->card('Tools & SEO', $icon, $content);
    }

    /**
     * Render 1-Click Settings Importer card (shared between Overview Dashboard and Tools tab).
     */
    private function renderSettingsImporterCard()
    {
        $is_vi  = $this->isVietnameseLocale();
        $icon   = '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="17 1 21 5 17 9"/><path d="M3 11V9a4 4 0 0 1 4-4h14"/><polyline points="7 23 3 19 7 15"/><path d="M21 13v2a4 4 0 0 1-4 4H3"/></svg>';

        $title      = $is_vi ? 'Chuyển đổi cấu hình 1-Click từ Plugin Tăng tốc khác' : __('1-Click Switch from Other Speed Plugins', 'vn-speed-optimizer');
        $label      = $is_vi ? 'Nhập cấu hình 1-Click từ WP Rocket, LiteSpeed Cache, Autoptimize, WP-Optimize' : __('1-Click Switch from WP Rocket, LiteSpeed, Autoptimize, WP-Optimize', 'vn-speed-optimizer');
        $desc       = $is_vi ? 'Tự động quét cấu hình plugin tăng tốc cũ trong cơ sở dữ liệu WordPress và chuyển đổi các tùy chọn tương thích mà không làm mất thiết lập.' : __('Detect existing speed plugin settings in your WordPress database and migrate compatible options cleanly without losing your setup.', 'vn-speed-optimizer');
        $btnText    = $is_vi ? 'Quét Plugin Khác' : __('Scan Other Plugins', 'vn-speed-optimizer');
        $deactText  = $is_vi ? 'Tự động tắt plugin cũ sau khi nhập thành công (tránh xung đột)' : __('Deactivate competitor plugin automatically after successful import (prevents conflicts)', 'vn-speed-optimizer');
        $hintText   = $is_vi ? 'Bấm "Quét Plugin Khác" để kiểm tra các cấu hình đã lưu.' : __('Click "Scan Other Plugins" to detect saved settings.', 'vn-speed-optimizer');

        $importer_html  = '<div style="display:flex;flex-direction:column;gap:12px;">';
        $importer_html .= '<div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px;">';
        $importer_html .= '<div class="vnspo-row-info"><span class="vnspo-row-label">' . esc_html($label) . '</span><span class="vnspo-row-desc">' . esc_html($desc) . '</span></div>';
        $importer_html .= '<button type="button" id="vnspo-detect-import-btn" class="button button-primary">' . esc_html($btnText) . '</button>';
        $importer_html .= '</div>';
        $importer_html .= '<label style="display:inline-flex;align-items:center;gap:6px;font-size:13px;"><input type="checkbox" id="vnspo-import-deactivate" checked> ' . esc_html($deactText) . '</label>';
        $importer_html .= '<div id="vnspo-import-results" style="font-size:13px;color:var(--v-muted);">' . esc_html($hintText) . '</div>';
        $importer_html .= '</div>';

        return $this->card($title, $icon, $importer_html);
    }

    /**
     * Get cached database size in MB (5-minute transient to avoid repeated information_schema scans).
     */
    private function getDatabaseSizeMb()
    {
        $cached = \get_transient('vnspo_db_size_mb_v1');
        if (false !== $cached && is_numeric($cached)) {
            return (float) $cached;
        }
        global $wpdb;
        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Read-only aggregate cached via transient.
        $db_size = $wpdb->get_var("SELECT ROUND(SUM(data_length) / 1024 / 1024, 2) FROM information_schema.tables WHERE table_schema = DATABASE()");
        $val = $db_size ? (float) $db_size : 0.0;
        \set_transient('vnspo_db_size_mb_v1', $val, 5 * MINUTE_IN_SECONDS);
        return $val;
    }

    /**
     * Format byte count for human display (real values only).
     */
    private function formatBytesShort($bytes)
    {
        $bytes = max(0, (int) $bytes);
        if ($bytes >= 1073741824) {
            return number_format_i18n($bytes / 1073741824, 2) . ' GB';
        }
        if ($bytes >= 1048576) {
            return number_format_i18n($bytes / 1048576, 2) . ' MB';
        }
        if ($bytes >= 1024) {
            return number_format_i18n($bytes / 1024, 1) . ' KB';
        }
        return number_format_i18n($bytes) . ' B';
    }

    /**
     * Scan all supported local page-cache directories recursively.
     *
     * @return array{count:int,bytes:int}
     */
    private function getLocalCacheStats()
    {
        $upload_dir = \wp_upload_dir();
        $cache_dirs = array(
            $upload_dir['basedir'] . '/vnspo-cache/',
            WP_CONTENT_DIR . '/cache/vnspo/',
            WP_CONTENT_DIR . '/cache/vn-speed-optimizer/',
        );
        $cache_count = 0;
        $cached_html_bytes = 0;
        foreach ($cache_dirs as $c_dir) {
            if (!is_dir($c_dir)) {
                continue;
            }
            try {
                $it = new \RecursiveIteratorIterator(
                    new \RecursiveDirectoryIterator($c_dir, \FilesystemIterator::SKIP_DOTS)
                );
                foreach ($it as $file) {
                    if ($file->isFile() && preg_match('/\.(html|html\.gz)$/i', $file->getFilename())) {
                        $cache_count++;
                        $cached_html_bytes += (int) $file->getSize();
                    }
                }
            } catch (\Throwable $e) {
                // Ignore unreadable cache directory.
            }
        }
        return array('count' => $cache_count, 'bytes' => $cached_html_bytes);
    }

    /**
     * Top-of-page Hero Snapshot (Score Ring + 4 high-impact real metrics) placed right below primary tabs.
     */
    private function renderHeroSnapshot($options)
    {
        $score = $this->calculateScore($options);
        $grade = $this->getScoreGrade($score);
        $gradeClass = $this->getScoreGradeClass($grade);

        $local_cache = $this->getLocalCacheStats();
        $cache_count = $local_cache['count'];
        $cached_html_bytes = $local_cache['bytes'];

        $ttfb_history = \get_option('vnspo_ttfb_history', array());
        $latest_ttfb = (is_array($ttfb_history) && !empty($ttfb_history[0]) && is_array($ttfb_history[0])) ? $ttfb_history[0] : null;
        $ttfb_text = $latest_ttfb
            ? ((int) $latest_ttfb['cached_ms'] . ' ms (-' . (int) $latest_ttfb['improvement_pct'] . '%)')
            : __('Not measured', 'vn-speed-optimizer');

        $security_headers_active = !empty($options['security_headers_enabled']);
        $security_headers_text = $security_headers_active
            ? __('Enabled by settings', 'vn-speed-optimizer')
            : __('Off', 'vn-speed-optimizer');

        $active_count = 0;
        $dashboard_options = $this->getAllDashboardBoolOptionKeys();
        foreach ($dashboard_options as $opt) {
            if (!empty($options[$opt])) $active_count++;
        }
        $total_options = count($dashboard_options);

        $core_active = 0;
        $core_keys = $this->getScoreOptionKeys();
        foreach ($core_keys as $opt) {
            if (!empty($options[$opt])) {
                $core_active++;
            }
        }
        $core_total = count($core_keys);

        $circumference = 283;
        $offset = $circumference - ($circumference * $score) / 100;
        $ring_color = $this->getScoreRingColor($score);

        ob_start();
        ?>
        <div class="vnspo-dashboard-hero">
            <div class="vnspo-hero-score">
                <div class="vnspo-score-ring" id="score-ring">
                    <svg class="vnspo-score-ring-svg" viewBox="0 0 100 100">
                        <circle class="vnspo-score-ring-bg" cx="50" cy="50" r="45"/>
                        <circle class="vnspo-score-ring-circle vnspo-score-animate"
                            cx="50" cy="50" r="45"
                            style="stroke-dashoffset: <?php echo esc_attr($offset); ?>; stroke: <?php echo esc_attr($ring_color); ?>;"/>
                    </svg>
                    <div class="vnspo-score-ring-content">
                        <div class="vnspo-score-ring-grade <?php echo esc_attr($gradeClass); ?>"><?php echo esc_html($grade); ?></div>
                        <div class="vnspo-score-ring-percent" id="opt-score"><?php echo esc_html($score); ?>%</div>
                    </div>
                </div>
                <p style="color: var(--vnspo-text-muted); font-size: 0.875rem; margin: 8px 0 0;">
                    <?php
                    /* translators: 1: active core options count, 2: total core options count, 3: total active options count, 4: total boolean options count */
                    echo esc_html(sprintf(__('Core Optimization: %1$d/%2$d active (Total: %3$d/%4$d options)', 'vn-speed-optimizer'), $core_active, $core_total, $active_count, $total_options));
                    ?>
                </p>
            </div>

            <div class="vnspo-hero-metrics">
                <?php
                // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped inside getMetricCardHtml().
                echo $this->getMetricCardHtml(
                    __('Avg TTFB', 'vn-speed-optimizer'),
                    $ttfb_text,
                    'database',
                    $latest_ttfb ? 'primary' : 'warning'
                );
                // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped inside getMetricCardHtml().
                echo $this->getMetricCardHtml(
                    __('Cached Pages', 'vn-speed-optimizer'),
                    number_format_i18n($cache_count),
                    'server',
                    $cache_count > 0 ? 'primary' : 'warning'
                );
                // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped inside getMetricCardHtml().
                echo $this->getMetricCardHtml(
                    __('Cached Disk Size', 'vn-speed-optimizer'),
                    $this->formatBytesShort($cached_html_bytes),
                    'eye',
                    $cached_html_bytes > 0 ? 'primary' : 'warning'
                );
                // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped inside getMetricCardHtml().
                echo $this->getMetricCardHtml(
                    __('Security headers', 'vn-speed-optimizer'),
                    $security_headers_text,
                    'shield',
                    $security_headers_active ? 'primary' : 'warning'
                ); ?>
            </div>
        </div>
        <?php
        return ob_get_clean();
    }

    /**
     * Dashboard V2 - Premium SaaS-grade layout
     */
    private function renderDashboardV2($options)
    {
        $cache_layer = $this->getCacheLayerStatus($options);
        $ttfb_history = \get_option('vnspo_ttfb_history', array());
        if (!is_array($ttfb_history)) {
            $ttfb_history = array();
        }
        $latest_ttfb = !empty($ttfb_history[0]) && is_array($ttfb_history[0]) ? $ttfb_history[0] : null;
        $baseline = \get_option('vnspo_activation_baseline', null);
        if (!is_array($baseline)) {
            $baseline = null;
        }
        $activity_log = \get_option('vnspo_activity_log', array());
        if (!is_array($activity_log)) {
            $activity_log = array();
        }
        $activity_labels = array(
            'setting_toggled'   => __('Setting updated', 'vn-speed-optimizer'),
            'recommended_setup' => __('Recommended setup applied', 'vn-speed-optimizer'),
            'ttfb_measured'     => __('TTFB benchmark measured', 'vn-speed-optimizer'),
            'cache_cleared'     => __('Cache cleared', 'vn-speed-optimizer'),
            'db_optimized'      => __('Database optimized', 'vn-speed-optimizer'),
        );

        ob_start();
?>
<div class="vnspo-dashboard-v2">

    <!-- REAL SPEED PROOF (MULTI-PAGE ORIGIN VS CACHE HIT) -->
    <div class="vnspo-card-glass">
        <div class="vnspo-card-glass-header">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="var(--vnspo-primary)" stroke-width="2">
                <polyline points="22 12 18 12 15 21 9 3 6 12 2 12"/>
            </svg>
            <h3 style="margin: 0; font-size: 1rem; font-weight: 700;"><?php echo esc_html__('Real Site Speed (Multi-Page TTFB)', 'vn-speed-optimizer'); ?></h3>
            <span class="vnspo-state-pill <?php echo $cache_layer['active'] ? 'is-on' : 'is-off'; ?>" style="margin-left: auto; margin-right: 10px;">
                <?php echo esc_html($cache_layer['label']); ?>
            </span>
            <button type="button" class="vnspo-btn-primary" id="btn-measure-ttfb" style="padding: 6px 14px; font-size: 0.8125rem;">
                <?php echo esc_html__('Measure Speed Now', 'vn-speed-optimizer'); ?>
            </button>
        </div>
        <div class="vnspo-card-glass-body">
            <div id="vnspo-ttfb-results" style="display: <?php echo $latest_ttfb ? 'grid' : 'none'; ?>; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 16px;">
                <div class="vnspo-metric-card">
                    <div class="vnspo-metric-info">
                        <div class="vnspo-metric-label"><?php echo esc_html__('Origin (Uncached)', 'vn-speed-optimizer'); ?></div>
                        <div class="vnspo-metric-value" id="vnspo-ttfb-origin" style="color: var(--vnspo-danger);"><?php echo $latest_ttfb ? esc_html((int) $latest_ttfb['origin_ms'] . ' ms') : '—'; ?></div>
                    </div>
                </div>
                <div class="vnspo-metric-card">
                    <div class="vnspo-metric-info">
                        <div class="vnspo-metric-label"><?php echo esc_html__('Cached (Warm Hit)', 'vn-speed-optimizer'); ?></div>
                        <div class="vnspo-metric-value" id="vnspo-ttfb-cached" style="color: var(--vnspo-primary);"><?php echo $latest_ttfb ? esc_html((int) $latest_ttfb['cached_ms'] . ' ms') : '—'; ?></div>
                    </div>
                </div>
                <div class="vnspo-metric-card">
                    <div class="vnspo-metric-info">
                        <div class="vnspo-metric-label"><?php echo esc_html__('Speed Improvement', 'vn-speed-optimizer'); ?></div>
                        <div class="vnspo-metric-value" id="vnspo-ttfb-gain" style="color: var(--vnspo-primary);"><?php echo $latest_ttfb ? esc_html((int) $latest_ttfb['improvement_pct'] . '%') : '—'; ?></div>
                        <div style="font-size: 0.72rem; color: var(--vnspo-text-muted); margin-top: 2px;">
                            <?php echo esc_html__('Direct test: uncached Origin vs Page Cache', 'vn-speed-optimizer'); ?>
                        </div>
                    </div>
                </div>
            </div>
            <div id="vnspo-ttfb-details" style="margin-top: 12px; font-size: 0.8125rem; color: var(--vnspo-text-muted); <?php echo $latest_ttfb ? '' : 'display:none;'; ?>">
                <?php if ($baseline) : ?>
                    <div id="vnspo-ttfb-baseline" style="margin-bottom: 6px;">
                        <strong><?php echo esc_html__('Initial Baseline:', 'vn-speed-optimizer'); ?></strong>
                        <?php
                        /* translators: 1: origin TTFB in ms, 2: cached TTFB in ms */
                        echo esc_html(sprintf(__('Origin %1$d ms / Cached %2$d ms', 'vn-speed-optimizer'), (int) $baseline['origin_ms'], (int) $baseline['cached_ms']));
                        ?>
                    </div>
                <?php endif; ?>
                <div id="vnspo-ttfb-pages">
                    <?php if ($latest_ttfb && !empty($latest_ttfb['pages']) && is_array($latest_ttfb['pages'])) : ?>
                        <?php foreach ($latest_ttfb['pages'] as $pg) :
                            $pg_label = $this->getBenchmarkPageLabel($pg);
                            if (empty($pg['key'])) {
                                $legacy_map = array(
                                    'Trang chủ'         => __('Homepage', 'vn-speed-optimizer'),
                                    'Bài viết mới nhất' => __('Latest Post', 'vn-speed-optimizer'),
                                    'Cửa hàng'          => __('Shop', 'vn-speed-optimizer'),
                                    'Chuyên mục'        => __('Category', 'vn-speed-optimizer'),
                                );
                                if (isset($legacy_map[$pg_label])) {
                                    $pg_label = $legacy_map[$pg_label];
                                }
                            }
                        ?>
                            <span style="display: inline-block; margin-right: 12px;">
                                <strong><?php echo esc_html($pg_label); ?>:</strong>
                                <?php echo esc_html((int) $pg['origin_ms'] . 'ms → ' . (int) $pg['cached_ms'] . 'ms (' . (int) $pg['improvement_pct'] . '%)'); ?>
                            </span>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
                <div id="vnspo-ttfb-tips" style="margin-top: 6px; color: var(--vnspo-primary);">
                    <?php if ($latest_ttfb && !empty($latest_ttfb['tip_keys']) && is_array($latest_ttfb['tip_keys'])) : ?>
                        <?php echo esc_html($this->getSpeedTipText($latest_ttfb['tip_keys'][0])); ?>
                    <?php elseif ($latest_ttfb && !empty($latest_ttfb['recommendations']) && is_array($latest_ttfb['recommendations'])) : ?>
                        <?php
                        $tip_raw = (string) $latest_ttfb['recommendations'][0];
                        if (false !== strpos($tip_raw, 'Cấu hình hiện tại')) {
                            $tip_raw = $this->getSpeedTipText('healthy');
                        }
                        echo esc_html($tip_raw);
                        ?>
                    <?php endif; ?>
                </div>
            </div>
            <?php if (!$latest_ttfb) : ?>
                <p id="vnspo-ttfb-empty" style="text-align: center; color: var(--vnspo-text-muted); font-size: 0.875rem; margin: 6px 0;">
                    <?php echo esc_html__('No real measurement recorded yet. Click "Measure Speed Now" to compare uncached Origin vs cached response time across your pages.', 'vn-speed-optimizer'); ?>
                </p>
            <?php endif; ?>
        </div>
    </div>

    <?php
    $local_cache = $this->getLocalCacheStats();
    $cached_html_bytes = $local_cache['bytes'];
    $cache_pages_count = $local_cache['count'];
    if ($cache_pages_count > 0) {
        /* translators: Dynamic value placeholder. */
        $cache_file_status = sprintf(__('%d static HTML files on disk', 'vn-speed-optimizer'), $cache_pages_count);
    } elseif (!empty($options['page_cache'])) {
        $cache_file_status = __('Enabled — no cached HTML files yet', 'vn-speed-optimizer');
    } else {
        $cache_file_status = __('Off', 'vn-speed-optimizer');
    }

    $db_size = $this->getDatabaseSizeMb();
    $db_cleaned_mb = (float) \get_option('vnspo_db_cleaned_mb', 0);

    $rum_lcp_ms = (int) \get_option('vnspo_rum_lcp_ms', 0);
    $security_headers_active = !empty($options['security_headers_enabled']);
    $woo_active = \class_exists('WooCommerce');

    $community_on = (bool) \get_option('vnspeed_edge_metrics_consent', false)
        || (bool) \get_option('vnspeed_edge_asset_consent', false);
    $mesh_status   = $community_on ? $this->getCommunityMeshStatus() : array('online_nodes' => 0, 'edge_requests' => null, 'mesh_available' => false);
    $radar_summary = $community_on ? $this->getSpeedRadarSummary($options) : array('opted_in' => false, 'available' => false, 'best_ttfb_ms' => null);
    $active_plugins = (array) \get_option('active_plugins', array());
    $pro_active = in_array('vn-speed-optimizer-pro/vn-speed-optimizer-pro.php', $active_plugins, true);
    $pro_licensed = (bool) \apply_filters('vnspo_is_pro_active', false);
    $hide_vendor_links = (bool) \apply_filters('vnspo_hide_vendor_links', false);
    ?>

    <!-- 4 CORE VALUE PILLARS (REAL DATA ONLY) -->
    <div style="display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 20px; margin-bottom: 24px;">
        <!-- 1. Speed Before & After -->
        <div class="vnspo-card-glass">
            <div class="vnspo-card-glass-header">
                <h3 style="margin: 0; font-size: 0.95rem; font-weight: 700;"><?php echo esc_html__('1. Before vs After Speed', 'vn-speed-optimizer'); ?></h3>
            </div>
            <div class="vnspo-card-glass-body" style="font-size: 0.875rem; line-height: 1.7;">
                <div><strong><?php echo esc_html__('TTFB:', 'vn-speed-optimizer'); ?></strong>
                    <?php echo $latest_ttfb
                        ? esc_html((int) $latest_ttfb['origin_ms'] . ' ms → ' . (int) $latest_ttfb['cached_ms'] . ' ms (-' . (int) $latest_ttfb['improvement_pct'] . '%)')
                        : esc_html__('Click "Measure Speed Now" above', 'vn-speed-optimizer'); ?>
                </div>
                <div><strong><?php echo esc_html__('LCP (Real User / CWV):', 'vn-speed-optimizer'); ?></strong>
                    <?php echo $rum_lcp_ms > 0 ? esc_html($rum_lcp_ms . ' ms') : esc_html__('Waiting for local RUM sample', 'vn-speed-optimizer'); ?>
                </div>
                <div><strong><?php echo esc_html__('HTML Cache Files:', 'vn-speed-optimizer'); ?></strong> <?php echo esc_html($cache_file_status); ?></div>
            </div>
        </div>

        <!-- 2. Hosting Resources Saved -->
        <div class="vnspo-card-glass">
            <div class="vnspo-card-glass-header">
                <h3 style="margin: 0; font-size: 0.95rem; font-weight: 700;"><?php echo esc_html__('2. Hosting Resources Saved', 'vn-speed-optimizer'); ?></h3>
            </div>
            <div class="vnspo-card-glass-body" style="font-size: 0.875rem; line-height: 1.7;">
                <div><strong><?php echo esc_html__('Cached Pages on Disk:', 'vn-speed-optimizer'); ?></strong> <?php echo esc_html(\number_format_i18n($cache_pages_count)); ?></div>
                <div><strong><?php echo esc_html__('Cached Disk Size:', 'vn-speed-optimizer'); ?></strong> <?php echo esc_html($this->formatBytesShort($cached_html_bytes)); ?></div>
                <div><strong><?php /* translators: Dynamic value placeholder. */ echo esc_html__('Database Size:', 'vn-speed-optimizer'); ?></strong> <?php echo esc_html($db_size . ' MB' . ($db_cleaned_mb > 0 ? ' (' . sprintf(__('Cleaned %s MB', 'vn-speed-optimizer'), $db_cleaned_mb) . ')' : '')); ?></div>
            </div>
        </div>

        <!-- 3. Safety & Automation Shield -->
        <div class="vnspo-card-glass">
            <div class="vnspo-card-glass-header">
                <h3 style="margin: 0; font-size: 0.95rem; font-weight: 700;"><?php echo esc_html__('3. Security & Compatibility', 'vn-speed-optimizer'); ?></h3>
            </div>
            <div class="vnspo-card-glass-body" style="font-size: 0.875rem; line-height: 1.7;">
                <div><strong><?php echo esc_html__('Security headers:', 'vn-speed-optimizer'); ?></strong>
                    <?php echo $security_headers_active
                        ? esc_html__('Enabled by settings', 'vn-speed-optimizer')
                        : esc_html__('Off', 'vn-speed-optimizer'); ?>
                </div>
                <div><strong><?php echo esc_html__('WooCommerce Safe Bypass:', 'vn-speed-optimizer'); ?></strong>
                    <?php echo $woo_active
                        ? esc_html__('Protected (Cart, Checkout, Account)', 'vn-speed-optimizer')
                        : esc_html__('Ready (No-cache rules active)', 'vn-speed-optimizer'); ?>
                </div>
            </div>
        </div>

        <!-- 4. Edge Services / Pro -->
        <div class="vnspo-card-glass">
            <div class="vnspo-card-glass-header">
                <h3 style="margin: 0; font-size: 0.95rem; font-weight: 700;"><?php echo esc_html__('4. Edge Services & Pro', 'vn-speed-optimizer'); ?></h3>
            </div>
            <div class="vnspo-card-glass-body" style="font-size: 0.875rem; line-height: 1.7;">
                <div><strong><?php echo esc_html__('Edge service status:', 'vn-speed-optimizer'); ?></strong>
                    <?php if (!$community_on) : ?>
                        <?php echo esc_html__('Off (Opt-in required)', 'vn-speed-optimizer'); ?>
                    <?php elseif (empty($mesh_status['mesh_available']) || !isset($mesh_status['edge_requests']) || null === $mesh_status['edge_requests']) : ?>
                        <?php echo esc_html__('Edge metrics unavailable', 'vn-speed-optimizer'); ?>
                    <?php else : ?>
                        <?php /* translators: 1: registered peers count, 2: edge PoP requests count */
                        echo esc_html(sprintf(__('%1$s registered peers • %2$s Edge PoP requests', 'vn-speed-optimizer'), \number_format_i18n((int) $mesh_status['online_nodes']), \number_format_i18n((int) $mesh_status['edge_requests']))); ?>
                    <?php endif; ?>
                </div>
                <div><strong><?php echo esc_html__('Speed Radar:', 'vn-speed-optimizer'); ?></strong>
                    <?php if (empty($radar_summary['opted_in'])) : ?>
                        <?php echo esc_html__('Off (Opt-in)', 'vn-speed-optimizer'); ?>
                    <?php elseif (empty($radar_summary['available'])) : ?>
                        <?php echo esc_html__('Unavailable', 'vn-speed-optimizer'); ?>
                    <?php else : ?>
                        <?php
                        echo esc_html(null !== $radar_summary['best_ttfb_ms']
                            ? sprintf(__('Connected (Best ISP TTFB: %d ms)', 'vn-speed-optimizer'), (int) $radar_summary['best_ttfb_ms'])
                            : __('Connected', 'vn-speed-optimizer'));
                        ?>
                    <?php endif; ?>
                    <?php if (! $hide_vendor_links) : ?>
                        &middot; <a href="<?php echo esc_url('https://vn-nexus.com/radar'); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html__('/radar ↗', 'vn-speed-optimizer'); ?></a>
                    <?php endif; ?>
                </div>
                <?php if (! $pro_licensed) : ?>
                    <div style="margin-top:6px;padding-top:6px;border-top:1px solid var(--v-border, #e2e8f0);">
                        <strong><?php echo esc_html__('Pro Add-on:', 'vn-speed-optimizer'); ?></strong>
                        <?php if ($pro_active) : ?>
                            <a href="<?php echo esc_url(admin_url('admin.php?page=vn-speed-optimizer&tab=pro')); ?>"><?php echo esc_html__('Installed — Activate License', 'vn-speed-optimizer'); ?></a>
                        <?php elseif (! $hide_vendor_links) : ?>
                            <a href="<?php echo esc_url('https://vn-nexus.com/vnspo-pro?src=wp-free-overview'); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html__('Available (Bulk AVIF, Edge RUCSS, Agency White-Label) →', 'vn-speed-optimizer'); ?></a>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- 1-CLICK MIGRATION / SETTINGS IMPORTER (VISIBLE ON OVERVIEW) -->
    <div style="margin-bottom: 24px;">
        <?php // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Rendered with internal escaping.
        echo $this->renderSettingsImporterCard(); ?>
    </div>

    <!-- QUICK ACTIONS + ACTIVITY FEED -->
    <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 24px;">
        <?php // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only tab display switch inside admin dashboard.
        if (!empty($_GET['tab']) && 'dashboard' === \sanitize_key(\wp_unslash($_GET['tab']))): ?>
        <!-- Quick Actions -->
        <div class="vnspo-card-glass">
            <div class="vnspo-card-glass-header">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="var(--vnspo-primary)" stroke-width="2">
                    <polygon points="13 2 3 14 12 14 11 22 21 10 12 10 13 2"/>
                </svg>
                <h3 style="margin: 0; font-size: 1rem; font-weight: 700;"><?php echo esc_html__('Quick Actions', 'vn-speed-optimizer'); ?></h3>
            </div>
            <div class="vnspo-card-glass-body">
                <div class="vnspo-quick-grid">
                    <?php // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Rendered with internal escaping.
        echo $this->getQuickActionBtn(__('Performance', 'vn-speed-optimizer'), 'settings', 'tab=performance'); ?>
                    <?php // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Rendered with internal escaping.
        echo $this->getQuickActionBtn(__('Cache', 'vn-speed-optimizer'), 'database', 'tab=cache'); ?>
                    <?php // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Rendered with internal escaping.
        echo $this->getQuickActionBtn(__('Media', 'vn-speed-optimizer'), 'image', 'tab=media'); ?>
                    <?php // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Rendered with internal escaping.
        echo $this->getQuickActionBtn(__('Security', 'vn-speed-optimizer'), 'shield', 'tab=security'); ?>
                </div>
            </div>
        </div>

        <!-- Activity Feed (Real Events) -->
        <div class="vnspo-card-glass">
            <div class="vnspo-card-glass-header">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="var(--vnspo-primary)" stroke-width="2">
                    <polyline points="22 12 18 12 15 21 9 3 6 12 2 12"/>
                </svg>
                <h3 style="margin: 0; font-size: 1rem; font-weight: 700;"><?php echo esc_html__('Recent Activity', 'vn-speed-optimizer'); ?></h3>
            </div>
            <div class="vnspo-card-glass-body">
                <div class="vnspo-activity-feed">
                    <?php if (empty($activity_log)) : ?>
                        <p style="color: var(--vnspo-text-muted); font-size: 0.875rem; margin: 0;">
                            <?php echo esc_html__('No real optimization activity recorded yet.', 'vn-speed-optimizer'); ?>
                        </p>
                    <?php else : ?>
                        <?php foreach (array_slice($activity_log, 0, 4) as $item) :
                            $ev_type = isset($item['type']) ? (string) $item['type'] : '';
                            $ev_title = isset($activity_labels[$ev_type]) ? $activity_labels[$ev_type] : $ev_type;
                            if (!empty($item['detail'])) {
                                $ev_title .= ' (' . $item['detail'] . ')';
                            }
                            $ev_time = !empty($item['time'])
                                /* translators: Dynamic value placeholder. */
                                ? sprintf(__('%s ago', 'vn-speed-optimizer'), \human_time_diff((int) $item['time'], time()))
                                : __('Just now', 'vn-speed-optimizer');
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Rendered with internal escaping.
                            echo $this->getActivityItem($ev_title, $ev_time, 'info');
                        endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>
        </div>
        <?php endif; ?>
    </div>

</div>
<?php
        return ob_get_clean();
    }

    /**
     * Get score grade letter
     */
    private function getScoreGrade($score)
    {
        if ($score >= 90) return 'A';
        if ($score >= 70) return 'B';
        if ($score >= 50) return 'C';
        if ($score >= 30) return 'D';
        return 'F';
    }

    /**
     * Get score grade CSS class
     */
    private function getScoreGradeClass($grade)
    {
        return 'vnspo-grade-' . strtolower($grade);
    }

    /**
     * Get score ring SVG color
     */
    private function getScoreRingColor($score)
    {
        if ($score >= 70) return '#2563eb'; // Blue
        return '#dc2626'; // Red
    }

    /**
     * Generate metric card HTML
     */
    private function getMetricCardHtml($label, $value, $icon, $type = 'primary')
    {
        $icons = array(
            'database' => '<svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><ellipse cx="12" cy="5" rx="9" ry="3"/><path d="M21 12c0 1.66-4 3-9 3s-9-1.34-9-3"/><path d="M3 5v14c0 1.66 4 3 9 3s9-1.34 9-3V5"/></svg>',
            'server' => '<svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="2" y="2" width="20" height="8" rx="2" ry="2"/><rect x="2" y="14" width="20" height="8" rx="2" ry="2"/><line x1="6" y1="6" x2="6.01" y2="6"/><line x1="6" y1="18" x2="6.01" y2="18"/></svg>',
            'shield' => '<svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg>',
            'eye' => '<svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>',
        );

        $iconSvg = isset($icons[$icon]) ? $icons[$icon] : $icons['database'];

        return sprintf(
            '<div class="vnspo-metric-card">
                <div class="vnspo-metric-icon icon-%s">%s</div>
                <div class="vnspo-metric-info">
                    <div class="vnspo-metric-value">%s</div>
                    <div class="vnspo-metric-label">%s</div>
                </div>
            </div>',
            esc_attr($type),
            $iconSvg,
            esc_html($value),
            esc_html($label)
        );
    }

    /**
     * Generate quick action button HTML
     */
    private function getQuickActionBtn($label, $icon, $tab)
    {
        $icons = array(
            'settings' => '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 0 1 0 2.83 2 2 0 0 1-2.83 0l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-2 2 2 2 0 0 1-2-2v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 0 1-2.83 0 2 2 0 0 1 0-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1-2-2 2 2 0 0 1 2-2h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 0 1 0-2.83 2 2 0 0 1 2.83 0l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 2-2 2 2 0 0 1 2 2v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 0 1 2.83 0 2 2 0 0 1 0 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 2 2 2 2 0 0 1-2 2h-.09a1.65 1.65 0 0 0-1.51 1z"/></svg>',
            'database' => '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><ellipse cx="12" cy="5" rx="9" ry="3"/><path d="M21 12c0 1.66-4 3-9 3s-9-1.34-9-3"/><path d="M3 5v14c0 1.66 4 3 9 3s9-1.34 9-3V5"/></svg>',
            'image' => '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="8.5" cy="8.5" r="1.5"/><polyline points="21 15 16 10 5 21"/></svg>',
            'shield' => '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg>',
        );

        $iconSvg = isset($icons[$icon]) ? $icons[$icon] : $icons['settings'];

        return sprintf(
            '<a href="%s" class="vnspo-quick-btn">%s<span>%s</span></a>',
            esc_url(admin_url('admin.php?page=vn-speed-optimizer&' . $tab)),
            $iconSvg,
            esc_html($label)
        );
    }

    /**
     * Generate activity item HTML
     */
    private function getActivityItem($title, $time, $type = 'info')
    {
        $icons = array(
            'success' => '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="20 6 9 17 4 12"/></svg>',
            'warning' => '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>',
            'info' => '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><line x1="12" y1="16" x2="12" y2="12"/><line x1="12" y1="8" x2="12.01" y2="8"/></svg>',
        );

        $iconSvg = isset($icons[$type]) ? $icons[$type] : $icons['info'];

        return sprintf(
            '<div class="vnspo-activity-item">
                <div class="vnspo-activity-icon %s">%s</div>
                <div class="vnspo-activity-content">
                    <div class="vnspo-activity-title">%s</div>
                    <div class="vnspo-activity-time">%s</div>
                </div>
            </div>',
            esc_attr($type),
            $iconSvg,
            esc_html($title),
            esc_html($time)
        );
    }


}
