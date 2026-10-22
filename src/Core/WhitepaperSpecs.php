<?php

namespace VNSPO\Core;

/**
 * Class WhitepaperSpecs
 *
 * Defines the immutable architectural standards of VN-Nexus as declared in
 * the Technical Whitepaper v1.0 (Defensive Publication).
 *
 * @see https://github.com/TranDuy258/vn-nexus-whitepaper
 */
class WhitepaperSpecs {


	const VERSION        = '1.0';
	const PUBLISHED_DATE = '2026-01-23';
	const DOCUMENT_HASH  = '91A4338A2711EA6E68246EB8BF3C1EBD568BFC0D966E38F2B41D550C345C61E3';

	// Core Architecture Enums
	const ARCHITECTURE_TYPE = 'Edge-Native Hybrid';
	const PARSER_ENGINE     = 'Streaming SAX (Cloudflare HTMLRewriter)';
	const STORAGE_STRATEGY  = 'Content-Addressable Storage (CAS)';

	/**
	 * Get specifications for display in Admin UI
	 */
	public static function get_specs() {
		return array(
			'Architecture'      => self::ARCHITECTURE_TYPE,
			'Parsing Engine'    => self::PARSER_ENGINE,
			'Storage'           => self::STORAGE_STRATEGY,
			'HTML Optimization' => 'Streaming Edge Purification',
			'Image Delivery'    => 'Multi-Tenant Gateway (v7.2)',
			'Compliance'        => 'GPL v2+ / SaaS Model',
			'Security'          => 'HMAC-SHA256 API Signatures',
			'Whitepaper Hash'   => self::DOCUMENT_HASH, // Immutable Proof
		);
	}
}
