<?php
/**
 * Class WhitepaperSpecs
 *
 * Defines the immutable architectural standards of VN-Nexus as declared in
 * the Technical Whitepaper v1.0 (Defensive Publication).
 *
 * @see https://github.com/TranDuy258/vn-nexus-whitepaper
 * @since 1.2.0
 */

namespace VNSPO\Core;

class WhitepaperSpecs
{
    const VERSION = '1.0';
    const PUBLISHED_DATE = '2026-01-23';
    const DOCUMENT_HASH = '91A4338A2711EA6E68246EB8BF3C1EBD568BFC0D966E38F2B41D550C345C61E3';

    const ARCHITECTURE_TYPE = 'Edge-Native Hybrid';
    const PARSER_ENGINE = 'Streaming SAX (Cloudflare HTMLRewriter)';
    const STORAGE_STRATEGY = 'Content-Addressable Storage (CAS)';
    const COMPLIANCE = 'GPL v2+ / SaaS Model';
    const SECURITY = 'HMAC-SHA256 API Signatures';

    /**
     * Get specifications for display in Admin UI
     *
     * @return array
     */
    public static function get_specs()
    {
        return [
            'Architecture'    => self::ARCHITECTURE_TYPE,
            'Parsing Engine' => self::PARSER_ENGINE,
            'Storage'        => self::STORAGE_STRATEGY,
            'HTML Optimization' => 'Streaming Edge Purification',
            'Image Delivery' => 'Multi-Tenant Gateway (v7.2)',
            'Compliance'     => self::COMPLIANCE,
            'Security'       => self::SECURITY,
            'Whitepaper Hash' => self::DOCUMENT_HASH,
        ];
    }
}
