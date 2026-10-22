/**
 * VN Speed Optimizer - Community Network Monitor (v1.1.0)
 * 
 * This script monitors network latency to the VN-Nexus Edge Network
 * to help optimize routing for Vietnamese visitors.
 * 
 * It runs passively and does NOT collect personal data.
 */

(function () {
    'use strict';

    const VNSPO_Monitor = {
        config: window.vnspo_monitor_config || {},

        init: function () {
            if (!this.config.enabled || !this.config.worker_url) {
                return;
            }

            // Run check when page is idle
            if ('requestIdleCallback' in window) {
                requestIdleCallback(this.checkNetwork.bind(this));
            } else {
                setTimeout(this.checkNetwork.bind(this), 3000);
            }
        },

        checkNetwork: function () {
            const start = performance.now();

            // Ping Edge Worker for basic latency stats
            fetch(this.config.worker_url + '/vnmesh/v1/ping', {
                method: 'HEAD',
                mode: 'no-cors',
                cache: 'no-cache'
            })
                .then(() => {
                    const latency = Math.round(performance.now() - start);
                    this.reportStats(latency);
                })
                .catch(err => {
                    console.warn('[VNSPO] Network check failed', err);
                });
        },

        reportStats: function (latency) {
            // Only report if latency is unusually high or low to save bandwidth
            // This is a placeholder for future analytics
            if (window.console && window.console.debug) {
                console.debug('[VNSPO] Edge Latency:', latency + 'ms');
            }
        }
    };

    // Initialize when DOM is ready
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', VNSPO_Monitor.init.bind(VNSPO_Monitor));
    } else {
        VNSPO_Monitor.init();
    }

})();
