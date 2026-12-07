<?php
/**
 * HeroImageOptimizer v2 — Simplified LCP Optimization
 * 
 * Replaces the complex 709-line HeroImageOptimizer with a focused,
 * minimal implementation targeting LCP (Largest Contentful Paint).
 * 
 * Philosophy: Minimum code that solves the problem. No speculative features.
 * 
 * Key changes:
 * - fetchpriority="high" and loading="eager" only for the primary LCP candidate
 * - loading="lazy" and decoding="async" for all subsequent non-LCP images
 * - Strips loading="lazy" if WordPress erroneously added it to the hero image
 * - Preload hint injection in <head> for LCP candidate
 * 
 * @since 1.8.0
 */

namespace VNSPO\Services\Optimization;

defined('ABSPATH') || exit;

class HeroImageOptimizerV2
{
    private $options;
    private $hasLcpProcessed = false;

    /** Simple LCP selectors (only most common) */
    private const LCP_SELECTORS = [
        '.hero img',
        '.hero-section img',
        '.home-hero img',
        '.featured-image img',
        '[data-vnspo-lcp]',
    ];

    public function __construct()
    {
        $this->options = get_option('vnspo_options', []);
    }

    public function boot(): void
    {
        if (!$this->isEnabled()) {
            return;
        }

        add_filter('the_content', [$this, 'optimizeImages'], 5);
        add_filter('post_thumbnail_html', [$this, 'optimizeThumbnail'], 10, 5);
        add_action('wp_head', [$this, 'injectPreload'], 2);
    }

    private function isEnabled(): bool
    {
        return $this->option('hero_image_enabled', false);
    }

    /**
     * Optimize hero/LCP images in content
     */
    public function optimizeImages(string $content): string
    {
        if (empty($content) || !is_string($content)) {
            return $content;
        }

        $this->hasLcpProcessed = false;

        return preg_replace_callback(
            '/<img(\s+[^>]*?)(\/?)>/is',
            [$this, 'processImageTag'],
            $content
        ) ?: $content;
    }

    /**
     * Process individual image tag
     */
    private function processImageTag(array $matches): string
    {
        $attrs = $matches[1];
        $selfClose = $matches[2];

        // Extract src
        if (!preg_match('/\ssrc=["\']([^"\']+)["\']/', $attrs, $srcMatch)) {
            return $matches[0];
        }
        $src = $srcMatch[1];

        // Skip small images (icons, avatars)
        if ($this->isIconImage($attrs, $src)) {
            return $matches[0];
        }

        // Skip data URIs
        if (strpos($src, 'data:') === 0) {
            return $matches[0];
        }

        // Check if LCP candidate (only first qualifying candidate on page)
        $isLcp = (!$this->hasLcpProcessed && $this->isLcpCandidate($attrs));

        // Clean out existing priority/loading/decoding attributes to ensure valid state
        $cleanAttrs = preg_replace(
            '/\s+(fetchpriority|loading|decoding)\s*=\s*["\'][^"\']*["\']/i',
            '',
            $attrs
        );

        $parts = ['<img'];

        if ($isLcp) {
            $this->hasLcpProcessed = true;
            $parts[] = 'fetchpriority="high"';
            $parts[] = 'loading="eager"';
            $parts[] = 'decoding="async"';
            $parts[] = 'data-vnspo-lcp="1"';
        } else {
            // Non-LCP content images receive modern native lazy loading and async decoding
            $parts[] = 'loading="lazy"';
            $parts[] = 'decoding="async"';
        }

        $parts[] = trim($cleanAttrs);
        $parts[] = $selfClose . '>';

        return implode(' ', $parts);
    }

    /**
     * Optimize featured image thumbnail
     */
    public function optimizeThumbnail(string $html, $postId, $thumbId, $size, $icon): string
    {
        if (empty($html)) {
            return $html;
        }

        // Only optimize large featured images
        $meta = wp_get_attachment_metadata($thumbId);
        if (!$meta || empty($meta['width']) || $meta['width'] < 800) {
            return $html;
        }

        // Strip loading="lazy" if WP core applied it to the featured image
        $html = preg_replace('/\s+loading=["\']lazy["\']/i', '', $html);

        // Ensure loading="eager"
        if (stripos($html, 'loading=') === false) {
            $html = preg_replace(
                '/(\s?src=["\'][^"\']+["\'])/',
                '$1 loading="eager"',
                $html,
                1
            );
        }

        // Add fetchpriority="high" if not present
        if (stripos($html, 'fetchpriority') === false) {
            $html = preg_replace(
                '/(\s?src=["\'][^"\']+["\'])/',
                '$1 fetchpriority="high"',
                $html,
                1
            );
        }

        // Add decoding="async" if not present
        if (stripos($html, 'decoding=') === false) {
            $html = preg_replace(
                '/(\s?src=["\'][^"\']+["\'])/',
                '$1 decoding="async"',
                $html,
                1
            );
        }

        return $html;
    }

    /**
     * Inject preload hint for LCP image
     */
    public function injectPreload(): void
    {
        if (is_admin() || is_singular()) {
            return;
        }

        $lcpUrl = $this->detectLcpImage();
        if (!$lcpUrl) {
            return;
        }

        printf(
            '<link rel="preload" as="image" href="%s" fetchpriority="high">' . "\n",
            esc_url($lcpUrl)
        );
    }

    /**
     * Detect LCP image URL for current page
     */
    private function detectLcpImage(): string
    {
        // Featured image on homepage
        if (is_front_page() && has_post_thumbnail()) {
            $thumbId = get_post_thumbnail_id();
            $sizeData = wp_get_attachment_image_src($thumbId, 'large');
            if ($sizeData && !empty($sizeData[0])) {
                return $sizeData[0];
            }
        }

        // Custom logo
        $logoId = get_theme_mod('custom_logo');
        if ($logoId) {
            $logoData = wp_get_attachment_image_src($logoId, 'large');
            if ($logoData && !empty($logoData[0])) {
                return $logoData[0];
            }
        }

        // Manual override
        $manualLcp = $this->options['lcp_manual_url'] ?? '';
        if ($manualLcp) {
            return $manualLcp;
        }

        return '';
    }

    /**
     * Check if image is likely an LCP candidate
     */
    private function isLcpCandidate(string $attrs): bool
    {
        // Manual marking (highest priority)
        if (preg_match('/\sdata-vnspo-lcp=["\'](?:true|1)["\']/i', $attrs)) {
            return true;
        }

        // Check class/id against selectors
        $class = preg_match('/\sclass=["\']([^"\']*)["\']/', $attrs, $cm) ? $cm[1] : '';
        $id = preg_match('/\sid=["\']([^"\']*)["\']/', $attrs, $im) ? $im[1] : '';

        foreach (self::LCP_SELECTORS as $selector) {
            $className = str_replace(['.', 'img'], '', $selector);
            if (stripos($class, $className) !== false || stripos($id, $className) !== false) {
                return true;
            }
        }

        // Check for "hero" or "banner" in class
        if (preg_match('/\b(hero|banner|featured|header)\b/i', $class)) {
            return true;
        }

        return false;
    }

    /**
     * Check if image is likely an icon/avatar (should skip)
     */
    private function isIconImage(string $attrs, string $src): bool
    {
        // Pattern match
        if (preg_match('/\b(icon|emoji|avatar|bullet|arrow|check|logo|nav)\b/i', $attrs)) {
            return true;
        }

        // Small size hints in URL
        if (preg_match('/\b(16x16|24x24|32x32|48x48|64x64)\b/i', $src)) {
            return true;
        }

        return false;
    }

    private function option(string $key, $default = null)
    {
        return $this->options[$key] ?? $default;
    }
}
