/**
 * VN-Nexus Predictive Preloader
 * Simple pattern-based predictive preloading
 * 
 * NO external dependencies
 * NO tracking without consent
 * NO data sent to external servers
 * 
 * @package VN-Nexus Edge
 * @license GPL-2.0-or-later
 */

(function ($) {
    'use strict';

    // Check if predictive loading is enabled
    if (typeof vnPredict === 'undefined') {
        return;
    }

    class PredictivePreloader {
        constructor() {
            this.currentPage = vnPredict.currentPage;
            this.ajaxUrl = vnPredict.ajaxUrl;
            this.nonce = vnPredict.nonce;
            this.preloadedUrls = new Set();
            this.init();
        }

        init() {
            console.log('[VN-Nexus AI] Predictive Preloader initialized');
            this.trackNavigation();
            this.predictAndPreload();
        }

        trackNavigation() {
            // Track clicks on internal links
            $(document).on('click', 'a[href^="' + window.location.origin + '"]', (e) => {
                const link = e.currentTarget;
                if (link.href && !link.href.includes('#')) {
                    this.logNavigation(link.href);
                }
            });
        }

        logNavigation(toUrl) {
            // Log navigation pattern (opt-in only)
            $.ajax({
                url: this.ajaxUrl,
                type: 'POST',
                data: {
                    action: 'vnmesh_log_nav',
                    nonce: this.nonce,
                    from: this.currentPage,
                    to: this.extractPageId(toUrl)
                },
                success: () => {
                    console.log('[VN-Nexus AI] Navigation logged');
                }
            });
        }

        predictAndPreload() {
            // Simple heuristic: preload links in main content area
            const mainLinks = $('main a, article a, .content a').slice(0, 5);

            mainLinks.each((i, link) => {
                if (link.href && !link.href.includes('#') && !this.preloadedUrls.has(link.href)) {
                    this.preloadPage(link.href);
                }
            });
        }

        preloadPage(url) {
            if (this.preloadedUrls.has(url)) return;

            const link = document.createElement('link');
            link.rel = 'prefetch';
            link.href = url;
            link.as = 'document';

            document.head.appendChild(link);
            this.preloadedUrls.add(url);

            console.log('[VN-Nexus AI] Prefetched:', url);
        }

        extractPageId(url) {
            // Simple extraction - can be enhanced
            const match = url.match(/\?p=(\d+)/);
            return match ? parseInt(match[1]) : 0;
        }
    }

    // Initialize when DOM is ready
    $(document).ready(function () {
        new PredictivePreloader();
    });

})(jQuery);
