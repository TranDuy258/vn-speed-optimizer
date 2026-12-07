<?php

namespace VNSPO\Services\Optimization\Assets;

defined('ABSPATH') || exit;

/**
 * EnhancedLazyLoadScript Trait
 *
 * Handles JavaScript asset building and inline script generation.
 *
 * @since 1.2.0
 */
trait EnhancedLazyLoadScript
{
	/**
	 * Build the inline lazy load initialization script.
	 *
	 * @param array $options Plugin options.
	 * @return string
	 */
	private function buildInlineScript($options)
	{
		$threshold      = isset($options['lazy_threshold']) ? (int) $options['lazy_threshold'] : 200;
		$root_margin    = isset($options['lazy_root_margin']) ? sanitize_text_field($options['lazy_root_margin']) : '200px 0px';
		$bg_selector    = isset($options['lazy_bg_selector']) ? sanitize_text_field($options['lazy_bg_selector']) : '.lazy-bg';
		$img_placeholder = $this->getPlaceholder($options);
		$enabled_events  = $this->getEnabledEvents($options);

		$script = '
(function() {
  "use strict";

  var config = {
    threshold: ' . (int) $threshold . ',
    rootMargin: "' . esc_js($root_margin) . '",
    bgSelector: "' . esc_js($bg_selector) . '",
    placeholder: "' . esc_js($img_placeholder) . '",
    events: ' . wp_json_encode($enabled_events) . '
  };

  var vnspoLazyObserver = null;

  function getObserverThreshold(value) {
    value = parseFloat(value);
    if (!isFinite(value) || value < 0) return 0;
    if (value > 1) return 0;
    return value;
  }

  function normalizePlaceholderUrl(url) {
    if (!url) return "";
    return url.indexOf("image/svg+xml;base64,") === 0 ? "data:" + url : url;
  }

  function isPlaceholderUrl(url) {
    url = normalizePlaceholderUrl(url || "");
    return !url || url.indexOf("data:image/svg+xml") === 0 || url.indexOf("/assets/img/placeholder.svg") !== -1;
  }

  function firstUrlFromSrcset(srcset) {
    if (!srcset) return "";
    var first = srcset.split(",")[0];
    return first ? first.trim().split(/\s+/)[0] : "";
  }

  function revealLazyElement(el) {
    if (el.tagName === "IMG") {
      if (el.dataset.srcset) {
        el.srcset = el.dataset.srcset;
        if (isPlaceholderUrl(el.dataset.src)) {
          var srcsetFallback = firstUrlFromSrcset(el.dataset.srcset);
          if (srcsetFallback) el.src = srcsetFallback;
        }
        delete el.dataset.srcset;
      }
      if (el.dataset.src && !isPlaceholderUrl(el.dataset.src)) {
        el.src = normalizePlaceholderUrl(el.dataset.src);
        delete el.dataset.src;
      } else if (el.dataset.src) {
        el.src = normalizePlaceholderUrl(el.src);
        delete el.dataset.src;
      }
    }
    if (el.tagName === "IFRAME" && el.dataset.src) {
      el.src = el.dataset.src;
      delete el.dataset.src;
    }
    if (el.tagName === "SOURCE" && el.dataset.srcset) {
      el.srcset = el.dataset.srcset;
      delete el.dataset.srcset;
    }
    if (el.dataset.bg) {
      var bgVal = el.dataset.bg;
      try {
        var bgObj = JSON.parse(bgVal);
        if (bgObj.url) el.style.backgroundImage = "url(" + bgObj.url + ")";
      } catch(e) {
        el.style.backgroundImage = "url(" + bgVal + ")";
      }
      delete el.dataset.bg;
    }
    el.className = el.className.replace(/\svnspo-lazy-placeholder\b/g, " ");
    if (el.dataset.vnspoNoLazy) {
      el.removeAttribute("data-vnspo-no-lazy");
      el.removeAttribute("loading");
      el.removeAttribute("fetchpriority");
    }
  }

  function revealAllLazyElements() {
    document.querySelectorAll("img[data-src], img[data-srcset], iframe[data-src], source[data-srcset], " + config.bgSelector).forEach(revealLazyElement);
  }

  // ── IntersectionObserver ──────────────────────────────────
  if ("IntersectionObserver" in window) {
    try {
      vnspoLazyObserver = new IntersectionObserver(function(entries) {
      entries.forEach(function(entry) {
        if (!entry.isIntersecting) return;
        var el = entry.target;
        revealLazyElement(el);

        // Image: swap data-src → src
        if (el.tagName === "IMG" && el.dataset.src) {
          el.src = el.dataset.src;
          delete el.dataset.src;
        }

        // Iframe: swap data-src → src
        if (el.tagName === "IFRAME" && el.dataset.src) {
          el.src = el.dataset.src;
          delete el.dataset.src;
        }

        // Picture/source: swap data-srcset → srcset
        if (el.tagName === "SOURCE" && el.dataset.srcset) {
          el.srcset = el.dataset.srcset;
          delete el.dataset.srcset;
        }

        // Background image
        if (el.dataset.bg) {
          var bgVal = el.dataset.bg;
          try {
            var bgObj = JSON.parse(bgVal);
            if (bgObj.url) el.style.backgroundImage = "url(" + bgObj.url + ")";
          } catch(e) {
            el.style.backgroundImage = "url(" + bgVal + ")";
          }
          delete el.dataset.bg;
        }

        // Remove placeholder classes
        el.className = el.className.replace(/\svnspo-lazy-placeholder\b/g, " ");

        // Remove LCP exclusion if present
        if (el.dataset.vnspoNoLazy) {
          el.removeAttribute("data-vnspo-no-lazy");
          el.removeAttribute("loading");
          el.removeAttribute("fetchpriority");
        }

        vnspoLazyObserver.unobserve(el);
      });
    }, {
      rootMargin: config.rootMargin,
      threshold: getObserverThreshold(config.threshold)
    });
    } catch(e) {
      revealAllLazyElements();
      return;
    }

    // Observe images
    var lazyImgs = document.querySelectorAll("img[data-src], img[data-srcset], source[data-srcset]");
    lazyImgs.forEach(function(img) { vnspoLazyObserver.observe(img); });

    // Observe iframes
    var lazyFrames = document.querySelectorAll("iframe[data-src]");
    lazyFrames.forEach(function(frame) { vnspoLazyObserver.observe(frame); });

    // Observe background elements
    if (config.bgSelector) {
      try {
        var bgEls = document.querySelectorAll(config.bgSelector);
        bgEls.forEach(function(el) { vnspoLazyObserver.observe(el); });
      } catch(e) {}
    }
  } else {
    // ── Legacy fallback: load all immediately ──────────────
    document.querySelectorAll("img[data-src], img[data-srcset], source[data-srcset]").forEach(revealLazyElement);
    document.querySelectorAll("iframe[data-src]").forEach(function(frame) {
      frame.src = frame.dataset.src;
    });
  }

  // ── MutationObserver for dynamic content ──────────────────
  if ("MutationObserver" in window) {
    var mo = new MutationObserver(function(mutations) {
      mutations.forEach(function(mutation) {
        mutation.addedNodes.forEach(function(node) {
          if (node.nodeType !== 1) return; // Element nodes only

          // Lazy images
          if (node.tagName === "IMG" && (node.dataset.src || node.dataset.srcset)) {
            vnspoLazyObserver && vnspoLazyObserver.observe(node);
          }

          // Lazy iframes
          if (node.tagName === "IFRAME" && node.dataset.src) {
            vnspoLazyObserver && vnspoLazyObserver.observe(node);
          }

          // Find nested lazy elements
          try {
            var nestedImgs = node.querySelectorAll && node.querySelectorAll("img[data-src], img[data-srcset], iframe[data-src], source[data-srcset]");
            if (nestedImgs) {
              nestedImgs.forEach(function(el) { vnspoLazyObserver && vnspoLazyObserver.observe(el); });
            }
          } catch(e) {}
        });
      });
    });

    mo.observe(document.body || document.documentElement, {
      childList: true,
      subtree: true
    });
  }
})();
';

		return trim($script);
	}

	/**
	 * Get enabled lazy load events.
	 *
	 * @param array $options Plugin options.
	 * @return array
	 */
	private function getEnabledEvents($options)
	{
		return array(
			'images'       => ! empty($options['lazy_images']),
			'iframes'      => ! empty($options['lazy_iframes']),
			'backgrounds'  => ! empty($options['lazy_backgrounds']),
			'vpi'          => ! empty($options['lazy_vpi']),
		);
	}

	/**
	 * Get placeholder data URI.
	 *
	 * @param array $options Plugin options.
	 * @return string
	 */
	private function getPlaceholder($options)
	{
		// SVG-based LQIP placeholder (1x1 transparent pixel, scalable)
		$svg_placeholder = 'data:image/svg+xml;base64,'
			. base64_encode('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 1 1"></svg>');

		return $svg_placeholder;
	}

	/**
	 * Placeholder URL safe for wp_get_attachment_image() attribute escaping.
	 *
	 * @return string
	 */
	private function getAttributePlaceholder()
	{
		$plugin_url = defined('VNSPO_PLUGIN_URL') ? VNSPO_PLUGIN_URL : (defined('VNSPEED_PLUGIN_URL') ? VNSPEED_PLUGIN_URL : '');
		return '' !== $plugin_url
			? $plugin_url . 'assets/img/placeholder.svg'
			: $this->getPlaceholder(array());
	}
}
