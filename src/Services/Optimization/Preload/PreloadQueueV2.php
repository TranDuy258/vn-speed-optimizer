<?php

namespace VNSPO\Services\Optimization\Preload;

defined('ABSPATH') || exit;

/**
 * PreloadQueueV2 - Manages preload queue for assets
 *
 * Implements intelligent preload queue that:
 * 1. Prioritizes LCP images and critical fonts
 * 2. Uses requestIdleCallback for non-critical preloads
 * 3. Batches preloads to avoid network congestion
 * 4. Respects user preference-reduced-motion
 *
 * @since 1.2.1
 */
class PreloadQueueV2 {

    private $options;

    private static $queue = [];
    private static $priority_queue = [];

    public function __construct() {
        $this->options = get_option('vnspo_options', []);
    }

    /**
     * Boot the preload queue
     */
    public function boot() {
        if (!$this->is_enabled()) {
            return;
        }

        add_action('wp_head', [$this, 'print_preload_script'], 2);
        add_filter('vnspo_preload_add', [$this, 'add_to_queue'], 10, 2);
    }

    /**
     * Check if preload queue is enabled
     */
    public function is_enabled() {
        return !empty($this->options['preload_queue_enabled']);
    }

    /**
     * Output preload vanilla script in wp_head
     */
    public function print_preload_script() {
        if (\is_admin()) {
            return;
        }

        $inline = $this->build_preload_script();
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Preload queue script contains safe static JS and dynamic numeric options.
        echo "<script id=\"vnspo-preload-queue-js\">\n" . $inline . "\n</script>\n";
    }

    /**
     * Add URL to preload queue
     */
    public function add_to_queue($url, $priority = 'normal') {
        if (empty($url)) {
            return;
        }

        if ($priority === 'high') {
            self::$priority_queue[] = $url;
        } else {
            self::$queue[] = $url;
        }
    }

    /**
     * Build the preload script
     */
    private function build_preload_script() {
        $max_concurrent = (int) $this->option('preload_max_concurrent', 3);
        $idle_timeout = (int) $this->option('preload_idle_timeout', 50);
        $respect_reduced_motion = $this->option('preload_reduced_motion', true);

        return "(function() {\n    'use strict';\n\n    var _maxConcurrent = {$max_concurrent};\n    var _idleTimeout = {$idle_timeout};\n    var _respectReducedMotion = {$respect_reduced_motion};\n    var _priorityQueue = [];\n    var _normalQueue = [];\n    var _active = 0;\n\n    // Check reduced motion preference\n    if (_respectReducedMotion && window.matchMedia('(prefers-reduced-motion: reduce)').matches) {\n        return;\n    }\n\n    // Preload function\n    function preload(url, callback) {\n        var link = document.createElement('link');\n        link.rel = 'preload';\n        link.as = getResourceType(url);\n        link.href = url;\n        link.onload = function() {\n            _active--;\n            if (callback) callback();\n            processQueue();\n        };\n        link.onerror = function() {\n            _active--;\n            if (callback) callback();\n            processQueue();\n        };\n        document.head.appendChild(link);\n        _active++;\n    }\n\n    // Detect resource type\n    function getResourceType(url) {\n        if (/\.(woff2?|ttf|otf|eot)$/i.test(url)) return 'font';\n        if (/\.(jpe?g|png|webp|avif|gif|svg)$/i.test(url)) return 'image';\n        if (/\.js$/i.test(url)) return 'script';\n        if (/\.css$/i.test(url)) return 'style';\n        return 'fetch';\n    }\n\n    // Process queue\n    function processQueue() {\n        if (_active >= _maxConcurrent) return;\n\n        var url = null;\n\n        // Priority queue first\n        if (_priorityQueue.length > 0) {\n            url = _priorityQueue.shift();\n        } else if (_normalQueue.length > 0) {\n            url = _normalQueue.shift();\n        }\n\n        if (url) {\n            preload(url, function() {\n                scheduleNext();\n            });\n        }\n    }\n\n    // Schedule next preload using requestIdleCallback\n    function scheduleNext() {\n        if ('requestIdleCallback' in window) {\n            requestIdleCallback(function() {\n                processQueue();\n            }, { timeout: _idleTimeout });\n        } else {\n            setTimeout(processQueue, _idleTimeout);\n        }\n    }\n\n    // Initialize with queued items\n    window.vnspoPreload = {\n        add: function(url, priority) {\n            if (priority === 'high') {\n                _priorityQueue.push(url);\n            } else {\n                _normalQueue.push(url);\n            }\n            if (_active < _maxConcurrent) {\n                processQueue();\n            }\n        },\n        addPriority: function(url) {\n            this.add(url, 'high');\n        },\n        start: function() {\n            processQueue();\n        }\n    };\n\n    // Start preloading\n    if (document.readyState === 'loading') {\n        document.addEventListener('DOMContentLoaded', function() {\n            window.vnspoPreload.start();\n        });\n    } else {\n        window.vnspoPreload.start();\n    }\n\n})();\n";
    }

    /**
     * Get option value
     */
    private function option($key, $default = null) {
        return isset($this->options[$key]) ? $this->options[$key] : $default;
    }
}
