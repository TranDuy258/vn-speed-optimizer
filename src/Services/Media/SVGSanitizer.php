<?php

namespace VNSPO\Services\Media;

defined('ABSPATH') || exit;

/**
 * SVGSanitizer — Strict XML/SVG security sanitizer to prevent XSS and malicious scripts.
 *
 * Removes dangerous tags, event handlers, and malicious URIs before SVG files are
 * optimized, embedded, or uploaded.
 *
 * @package VNSPO\Services\Media
 * @since 1.2.1
 */
class SVGSanitizer
{
    /**
     * Dangerous XML/HTML tags in SVG.
     *
     * @var string[]
     */
    private static array $disallowed_tags = [
        'script', 'iframe', 'object', 'embed', 'applet',
        'meta', 'link', 'base', 'frame', 'frameset',
        'foreignobject', 'handler', 'listener'
    ];

    /**
     * Dangerous attributes that trigger JavaScript execution.
     *
     * @var string[]
     */
    private static array $disallowed_attributes = [
        'onabort', 'onactivate', 'onafterprint', 'onbeforeprint',
        'onbeforeunload', 'onbegin', 'onblur', 'oncanplay', 'oncanplaythrough',
        'onchange', 'onclick', 'oncontextmenu', 'oncopy', 'oncuechange',
        'oncut', 'ondblclick', 'ondrag', 'ondragend', 'ondragenter',
        'ondragleave', 'ondragover', 'ondragstart', 'ondrop', 'ondurationchange',
        'onemptied', 'onended', 'onerror', 'onfocus', 'onfocusin', 'onfocusout',
        'onhashchange', 'oninput', 'oninvalid', 'onkeydown', 'onkeypress',
        'onkeyup', 'onload', 'onloadeddata', 'onloadedmetadata', 'onloadstart',
        'onmessage', 'onmousedown', 'onmouseenter', 'onmouseleave', 'onmousemove',
        'onmouseout', 'onmouseover', 'onmouseup', 'onmousewheel', 'onoffline',
        'ononline', 'onpagehide', 'onpageshow', 'onpaste', 'onpause', 'onplay',
        'onplaying', 'onpopstate', 'onprogress', 'onratechange', 'onrepeat',
        'onreset', 'onresize', 'onscroll', 'onseeked', 'onseeking', 'onselect',
        'onshow', 'onstalled', 'onstorage', 'onsubmit', 'onsuspend', 'ontimeupdate',
        'ontoggle', 'onunload', 'onvolumechange', 'onwaiting', 'onwheel', 'onzoom'
    ];

    /**
     * Check if raw SVG content is safe.
     *
     * @param string $svg_content Raw SVG content.
     * @return bool True if safe, false if contains malicious elements.
     */
    public static function is_safe(string $svg_content): bool
    {
        if (empty($svg_content)) {
            return false;
        }

        // Fast rejection: check dangerous tags
        foreach (self::$disallowed_tags as $tag) {
            if (preg_match('/<\s*' . preg_quote($tag, '/') . '(\s|>)/i', $svg_content)) {
                return false;
            }
        }

        // Fast rejection: check inline event handlers
        foreach (self::$disallowed_attributes as $attr) {
            if (preg_match('/\b' . preg_quote($attr, '/') . '\s*=/i', $svg_content)) {
                return false;
            }
        }

        // Fast rejection: javascript: or data: URIs in href / xlink:href
        if (preg_match('/(?:href|xlink:href)\s*=\s*["\']\s*(?:javascript:|data:text\/html)/i', $svg_content)) {
            return false;
        }

        return true;
    }

    /**
     * Sanitize SVG content, removing all dangerous elements and attributes.
     *
     * @param string $svg_content Raw SVG content.
     * @return string Sanitized SVG content, or empty string on parse failure.
     */
    public static function sanitize(string $svg_content): string
    {
        if (empty($svg_content)) {
            return '';
        }

        // Check if DOMDocument is available
        if (!class_exists('\DOMDocument')) {
            return self::sanitize_regex($svg_content);
        }

        $prev_libxml = libxml_use_internal_errors(true);
        $prev_entity_loader = false;
        if (PHP_VERSION_ID < 80000 && function_exists('libxml_disable_entity_loader')) {
            $prev_entity_loader = libxml_disable_entity_loader(true);
        }

        $dom = new \DOMDocument();
        $options = LIBXML_NONET | LIBXML_NOWARNING | LIBXML_NOERROR;
        if (defined('LIBXML_NOENT')) {
            $options |= LIBXML_NOENT;
        }

        $loaded = $dom->loadXML($svg_content, $options);
        if (!$loaded || !$dom->documentElement || strtolower($dom->documentElement->tagName) !== 'svg') {
            libxml_clear_errors();
            libxml_use_internal_errors($prev_libxml);
            if (PHP_VERSION_ID < 80000 && function_exists('libxml_disable_entity_loader')) {
                libxml_disable_entity_loader($prev_entity_loader);
            }
            return self::sanitize_regex($svg_content);
        }

        // Remove disallowed tags
        foreach (self::$disallowed_tags as $tag) {
            $elements = $dom->getElementsByTagName($tag);
            while ($elements->length > 0) {
                $node = $elements->item(0);
                if ($node && $node->parentNode) {
                    $node->parentNode->removeChild($node);
                }
            }
        }

        // Clean attributes across all elements
        $xpath = new \DOMXPath($dom);
        $all_elements = $xpath->query('//*');
        if ($all_elements) {
            foreach ($all_elements as $elem) {
                if (!($elem instanceof \DOMElement)) {
                    continue;
                }
                $attributes_to_remove = [];
                foreach ($elem->attributes as $attr) {
                    $attr_name = strtolower($attr->name);
                    $attr_value = trim($attr->value);

                    // Check disallowed attributes
                    if (in_array($attr_name, self::$disallowed_attributes, true) || 0 === strpos($attr_name, 'on')) {
                        $attributes_to_remove[] = $attr->name;
                        continue;
                    }

                    // Check javascript: or data: inside href / xlink:href
                    if (in_array($attr_name, ['href', 'xlink:href', 'src'], true)) {
                        if (preg_match('/^(?:javascript:|data:text\/html)/i', $attr_value)) {
                            $attributes_to_remove[] = $attr->name;
                        }
                    }
                }

                foreach ($attributes_to_remove as $attr_name) {
                    $elem->removeAttribute($attr_name);
                }
            }
        }

        $clean_svg = $dom->saveXML($dom->documentElement);
        libxml_clear_errors();
        libxml_use_internal_errors($prev_libxml);
        if (PHP_VERSION_ID < 80000 && function_exists('libxml_disable_entity_loader')) {
            libxml_disable_entity_loader($prev_entity_loader);
        }

        return $clean_svg ?: '';
    }

    /**
     * Fallback regex-based sanitizer.
     *
     * @param string $svg
     * @return string
     */
    private static function sanitize_regex(string $svg): string
    {
        // Strip comments
        $svg = preg_replace('/<!--.*?-->/s', '', $svg);

        // Strip disallowed tags
        foreach (self::$disallowed_tags as $tag) {
            $svg = preg_replace('/<\s*' . preg_quote($tag, '/') . '\b[^>]*>(.*?)<\s*\/\s*' . preg_quote($tag, '/') . '\s*>/is', '', $svg);
            $svg = preg_replace('/<\s*' . preg_quote($tag, '/') . '\b[^>]*\/>/is', '', $svg);
        }

        // Strip disallowed attributes
        foreach (self::$disallowed_attributes as $attr) {
            $svg = preg_replace('/\s+' . preg_quote($attr, '/') . '\s*=\s*(["\']).*?\1/is', '', $svg);
            $svg = preg_replace('/\s+' . preg_quote($attr, '/') . '\s*=\s*[^>\s]+/is', '', $svg);
        }

        // Strip javascript: URLs
        $svg = preg_replace('/(?:href|xlink:href)\s*=\s*(["\'])\s*javascript:[^"\']*\1/is', '', $svg);

        return $svg;
    }
}
