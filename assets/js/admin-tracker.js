/**
 * VNSPO - Real-Time Image Usage Tracker
 * Monitors displayed images and reports actual usage dimensions to server.
 */
(function ($) {
    'use strict';

    if (!window.vnspo_tracker || !vnspo_tracker.ajaxurl) return;

    // Adjusted for "Exact Fit" optimization (1.0x target) per user request
    // We start tracking if image is > 1.1x the render size (very sensitive).
    // This prioritizes PageSpeed score over Retina sharpness.
    const REPORT_THRESHOLD = 1.1;
    const OBSERVED_CACHE = new Set();
    let QUEUE = {};
    let debounceTimer;

    // function to process images
    const checkImage = (img) => {
        if (!img.naturalWidth || OBSERVED_CACHE.has(img.src)) return;

        const renderedWidth = img.clientWidth;
        // Skip hidden or tiny images
        if (renderedWidth < 50) return;

        // Check if oversized
        // Logic: specific image ID is tricky to get from src alone reliably without dataset.
        // We will try to parse ID if class contains 'wp-image-{id}' which is standard WP.
        const classes = img.className;
        const match = classes.match(/wp-image-(\d+)/);

        if (match && match[1]) {
            const id = match[1];
            // If natural width is larger than rendered * THRESHOLD
            // Use user-defined threshold (1.1x) to catch more "Exact Fit" opportunities.
            if (img.naturalWidth > (renderedWidth * REPORT_THRESHOLD)) {

                // We only care about the LARGEST rendered size we've seen.
                // If we already queued this ID, only update if this instance is larger 
                // (e.g. same image used in thumbnail and hero).
                if (!QUEUE[id] || QUEUE[id] < renderedWidth) {
                    QUEUE[id] = renderedWidth;
                    scheduleSend();
                }
            }
            OBSERVED_CACHE.add(img.src);
        }
    };

    const scheduleSend = () => {
        clearTimeout(debounceTimer);
        debounceTimer = setTimeout(sendReport, 2000); // 2s debounce
    };

    const sendReport = () => {
        if (Object.keys(QUEUE).length === 0) return;

        const payload = { ...QUEUE };
        QUEUE = {}; // Clear queue immediately

        $.post(vnspo_tracker.ajaxurl, {
            action: 'vnspo_record_usage',
            nonce: vnspo_tracker.nonce,
            data: payload
        }, function (res) {
            if (res.success) {
                console.log('Orion: Usage data recorded', Object.keys(payload).length);
            }
        });
    };

    // Observer for lazy loaded images or entering viewport
    const observer = new IntersectionObserver((entries) => {
        entries.forEach(entry => {
            if (entry.isIntersecting && entry.target.tagName === 'IMG') {
                checkImage(entry.target);
            }
        });
    }, { rootMargin: "50px" });

    // Init
    $(document).ready(function () {
        $('img').each(function () {
            observer.observe(this);
            if (this.complete) checkImage(this);
            else $(this).on('load', function () { checkImage(this); });
        });
    });

})(jQuery);
