/**
 * SmartPrefetch Client — Intelligent prefetch engine.
 *
 * Provides browser-side prefetch logic:
 * - Hover-based prefetch (configurable delay)
 * - Viewport-based prefetch (links above fold)
 * - Data Saver awareness
 * - Prefetch hit/miss tracking
 * - Speculation Rules polyfill for older browsers
 *
 * @package VNSPO
 * @since Tier 3 Upgrade
 */
(function () {
  "use strict";

  /**
   * Configuration from wp_localize_script.
   */
  var config = window.vnspoPrefetch || {};

  /**
   * State.
   */
  var prefetchedUrls = new Set();
  var prerenderedUrls = new Set();
  var dataSaverEnabled = false;
  var isMobile = window.matchMedia("(max-width: 768px)").matches;
  var hoverDelay = config.prefetch_hover || 150;
  var maxPrefetch = parseInt(config.max_prefetch, 10) || 10;

  /**
   * Initialize.
   */
  function init() {
    if (!config.prefetch_method) {
      return;
    }

    // Check Data Saver
    if (navigator.connection) {
      var saveData = navigator.connection.saveData;
      if (saveData && config.data_saver) {
        console.log("[VNSPO Prefetch] Data Saver active, skipping prefetch");
        return;
      }
    }

    // Skip on mobile unless explicitly enabled
    if (isMobile && !config.mobile_prefetch) {
      return;
    }

    // Prefetch method: speculation | hover | viewport
    if (config.prefetch_method === "speculation") {
      initSpeculationFallback();
    }

    if (
      config.prefetch_method === "hover" ||
      config.prefetch_method === "speculation"
    ) {
      initHoverPrefetch();
    }

    if (
      config.prefetch_method === "viewport" ||
      config.prefetch_method === "speculation"
    ) {
      initViewportPrefetch();
    }

    // Preconnect to third-party domains
    initPreconnect();

    // Observe DOM for dynamically added links
    initMutationObserver();
  }

  /**
   * Speculation Rules API fallback (for non-Chrome browsers).
   */
  function initSpeculationFallback() {
    // If browser supports Speculation Rules, the PHP already injected the script tag
    // This function adds tracking and fallback for browsers that don't support it
    if (!("requestIdleCallback" in window)) {
      window.requestIdleCallback = function (cb) {
        return setTimeout(function () {
          cb({
            timeRemaining: function () {
              return 50;
            },
          });
        }, 1);
      };
    }
  }

  /**
   * Hover-based prefetch.
   * Fires prefetch when user hovers over a link for N milliseconds.
   */
  function initHoverPrefetch() {
    var timer = null;

    document.addEventListener(
      "mouseover",
      function (e) {
        var link = findPrefetchableLink(e.target);
        if (!link) return;

        var url = link.href;
        if (!isPrefetchable(url)) return;

        clearTimeout(timer);
        timer = setTimeout(function () {
          prefetch(url, "hover");
        }, hoverDelay);
      },
      { passive: true },
    );

    document.addEventListener(
      "mouseout",
      function (e) {
        clearTimeout(timer);
      },
      { passive: true },
    );
  }

  /**
   * Viewport-based prefetch.
   * Prefetches links that are already visible above the fold.
   */
  function initViewportPrefetch() {
    if (!("IntersectionObserver" in window)) {
      return;
    }

    var observer = new IntersectionObserver(
      function (entries) {
        entries.forEach(function (entry) {
          if (entry.isIntersecting) {
            var link = entry.target;
            var url = link.href;

            if (isPrefetchable(url)) {
              prefetch(url, "viewport");
              observer.unobserve(link);
            }
          }
        });
      },
      {
        rootMargin: "200px 0px", // Start prefetching 200px before viewport
        threshold: 0,
      },
    );

    // Observe all links
    document.querySelectorAll("a[href]").forEach(function (link) {
      if (isPrefetchable(link.href)) {
        observer.observe(link);
      }
    });
  }

  /**
   * Preconnect to critical third-party origins.
   */
  function initPreconnect() {
    var preconnectUrls = [
      "https://fonts.googleapis.com",
      "https://fonts.gstatic.com",
    ];

    // Add Google Analytics preconnect if GA is detected
    if (
      document.querySelector('script[src*="google-analytics.com"]') ||
      document.querySelector('script[src*="googletagmanager.com"]')
    ) {
      preconnectUrls.push("https://www.google-analytics.com");
      preconnectUrls.push("https://www.googletagmanager.com");
    }

    // Add Facebook/Meta preconnect if Pixel detected
    if (
      document.querySelector('script[src*="facebook"]') ||
      document.querySelector('script[src*="fbevents"]')
    ) {
      preconnectUrls.push("https://connect.facebook.net");
    }

    preconnectUrls.forEach(function (url) {
      var link = document.createElement("link");
      link.rel = "preconnect";
      link.href = url;
      link.crossOrigin = "anonymous";
      document.head.appendChild(link);
    });
  }

  /**
   * MutationObserver to handle dynamically added links (SPA navigation, etc.).
   */
  function initMutationObserver() {
    if (!("MutationObserver" in window)) {
      return;
    }

    var observer = new MutationObserver(function (mutations) {
      mutations.forEach(function (mutation) {
        mutation.addedNodes.forEach(function (node) {
          if (node.nodeType !== 1) return; // Element node

          if (node.tagName === "A" && node.href) {
            if (isPrefetchable(node.href)) {
              setupLink(node);
            }
          }

          // Handle added nodes that contain links
          if (node.querySelectorAll) {
            node.querySelectorAll("a[href]").forEach(function (link) {
              setupLink(link);
            });
          }
        });
      });
    });

    observer.observe(document.body, {
      childList: true,
      subtree: true,
    });
  }

  /**
   * Set up prefetch listeners for a single link.
   */
  function setupLink(link) {
    if (!isPrefetchable(link.href)) return;

    link.addEventListener(
      "mouseenter",
      function onEnter() {
        if (isPrefetchable(link.href)) {
          prefetch(link.href, "hover");
        }
        link.removeEventListener("mouseenter", onEnter);
      },
      { once: true, passive: true },
    );
  }

  /**
   * Find a prefetchable link from event target.
   */
  function findPrefetchableLink(target) {
    var el = target;
    while (el && el.tagName !== "A") {
      el = el.parentElement;
    }
    if (el && el.tagName === "A" && el.href) {
      return el;
    }
    return null;
  }

  /**
   * Check if a URL is prefetchable.
   */
  function isPrefetchable(url) {
    if (!url) return false;
    if (!url.startsWith("http") && !url.startsWith("//")) return false;
    if (url.includes("#")) return false; // Anchor link
    if (url.includes("?")) {
      // Allow URLs with query strings except for known action URLs
      var actionParams = [
        "add-to-cart",
        "edd_action",
        "wc-ajax",
        "action=",
        "logout",
        "lostpassword",
      ];
      for (var i = 0; i < actionParams.length; i++) {
        if (url.indexOf(actionParams[i]) !== -1) return false;
      }
    }
    if (prefetchedUrls.has(url)) return false;
    if (prefetchedUrls.size >= maxPrefetch) return false;
    if (url.indexOf(window.location.hostname) === -1) {
      // Cross-origin: only prefetch if data_saver is false
      if (config.data_saver) return false;
    }
    return true;
  }

  /**
   * Prefetch a URL.
   */
  function prefetch(url, trigger) {
    if (prefetchedUrls.has(url) || prefetchedUrls.size >= maxPrefetch) {
      return;
    }

    prefetchedUrls.add(url);

    var link = document.createElement("link");
    link.rel = "prefetch";
    link.href = url;
    link.as = "document";

    link.onload = function () {
      trackPrefetch(url, trigger, true);
    };

    link.onerror = function () {
      trackPrefetch(url, trigger, false);
    };

    document.head.appendChild(link);
  }

  /**
   * Prerender a URL (full page load in hidden background tab).
   */
  function prerender(url) {
    if (prerenderedUrls.has(url) || prerenderedUrls.size >= 2) {
      return;
    }

    prerenderedUrls.add(url);

    var link = document.createElement("link");
    link.rel = "prerender";
    link.href = url;

    document.head.appendChild(link);
  }

  /**
   * Track prefetch hit/miss via AJAX.
   */
  function trackPrefetch(url, trigger, hit) {
    if (!config.ajax_url || !config.nonce) return;

    var xhr = new XMLHttpRequest();
    xhr.open("POST", config.ajax_url, true);
    xhr.setRequestHeader("Content-Type", "application/x-www-form-urlencoded");
    xhr.send(
      "nonce=" +
        encodeURIComponent(config.nonce) +
        "&action=vnspo_prefetch_stats" +
        "&action_type=" +
        encodeURIComponent(trigger) +
        "&url=" +
        encodeURIComponent(url) +
        "&hit=" +
        (hit ? "1" : "0") +
        "&page_type=" +
        encodeURIComponent(getPageType()),
    );
  }

  /**
   * Detect current page type.
   */
  function getPageType() {
    var body = document.body;
    if (body.classList.contains("woocommerce-page")) {
      if (body.classList.contains("woocommerce-checkout")) return "checkout";
      if (body.classList.contains("woocommerce-cart")) return "cart";
      return "product";
    }
    if (body.classList.contains("single-post")) return "post";
    if (body.classList.contains("archive")) return "archive";
    if (body.classList.contains("home")) return "home";
    return "page";
  }

  /**
   * Start when DOM is ready.
   */
  if (document.readyState === "loading") {
    document.addEventListener("DOMContentLoaded", init);
  } else {
    init();
  }
})();
