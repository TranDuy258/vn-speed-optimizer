<?php

/**
 * Settings Sanitizer
 *
 * Handles sanitization and validation of all plugin settings.
 *
 * @package VNSPO\Services\Admin
 * @since 1.1.0
 */

namespace VNSPO\Services\Admin;

defined( 'ABSPATH' ) || exit;

class SettingsSanitizer {


	/**
	 * Sanitize all plugin settings
	 *
	 * @param array $input Raw $_POST input data.
	 * @return array Sanitized data.
	 */
	public function sanitize( $input ) {
		$new_input = array();

		// Core features
		$this->sanitizeCore( $input, $new_input );

		// Performance features
		$this->sanitizePerformance( $input, $new_input );

		// SEO & Content features
		$this->sanitizeSEO( $input, $new_input );

		// Quick Wins features (v1.1)
		$this->sanitizeQuickWins( $input, $new_input );

		// Moat features (v1.1)
		$this->sanitizeMoatFeatures( $input, $new_input );

		// Internal flags
		$this->sanitizeInternal( $input, $new_input );

		// PRO Protection: Force disable features if not licensed
		if ( ! \VNSPO\Services\LicenseManager::is_pro() ) {
			$new_input['db_optimizer']      = 0;
			$new_input['font_display_swap'] = 0;
			$new_input['preconnect_hints']  = 0;
		}

		return $new_input;
	}

	/**
	 * Sanitize core features
	 *
	 * @param array $input    Raw input.
	 * @param array &$output  Sanitized output (passed by reference).
	 */
	private function sanitizeCore( $input, &$output ) {
		$checkboxes = array(
			'smart_cleanup_head',
			'auto_meta_desc',
			'auto_image_alt',
			'auto_fix_404',
			'instant_indexing',
			'smart_fonts',
			'smart_fonts_local',
			'delay_js',
			'smart_js_delay', // Added to match LCPAssetsCard
			'enable_pagespeed_monitoring',
			'fix_img_dimensions',
			'fix_touch_targets',
			'fix_empty_links',
			'db_optimizer',
			'community_cdn',
			'social_boost', // PowerBloat
			'social_boost_agreement', // Opt-in agreement for Social Boost
			'instant_touch', // PowerBloat
			'smart_images', // SmartMedia
			'webp_converter', // WebP Tier 2
			'critical_css_agreement', // Opt-in agreement for Critical CSS
		);

		foreach ( $checkboxes as $key ) {
			// CRITICAL: Unchecked checkboxes NOT in $_POST, must set 0 explicitly
			$output[ $key ] = isset( $input[ $key ] ) ? \absint( $input[ $key ] ) : 0;
		}

		// Text fields
		$text_fields = array(
			'smart_fonts_name',
			'pagespeed_api_key',
			'heartbeat_control',
			'smart_images_url', // SmartMedia
			'google_verify', // SmartSEO
			'bing_verify', // SmartSEO
			'preload_lcp_url', // LCPAssets
		);

		foreach ( $text_fields as $key ) {
			if ( isset( $input[ $key ] ) ) {
				$output[ $key ] = \sanitize_text_field( $input[ $key ] );
			}
		}

		// Textarea fields (Arrays or specialized text)
		if ( isset( $input['smart_js_delay_excludes'] ) ) {
			$output['smart_js_delay_excludes'] = \sanitize_textarea_field( $input['smart_js_delay_excludes'] );
		}

		if ( isset( $input['delay_js_keywords'] ) ) {
			$output['delay_js_keywords'] = \sanitize_textarea_field( $input['delay_js_keywords'] );
		}

		if ( isset( $input['critical_css_data'] ) ) {
			// Allow CSS content - careful sanitization needed or just wp_strip_all_tags?
			// Ideally wp_kses or similar, but for CSS we often use broad sanitization or verify user capabilities (which admin page does)
			// Using sanitize_textarea_field strips HTML tags which is good for CSS.
			$output['critical_css_data'] = \sanitize_textarea_field( $input['critical_css_data'] );
		}
	}

	/**
	 * Sanitize performance features
	 *
	 * @param array $input    Raw input.
	 * @param array &$output  Sanitized output.
	 */
	private function sanitizePerformance( $input, &$output ) {
		$checkboxes = array(
			'page_cache',
			'browser_cache',
			'critical_css',
			'enable_critical_css',
			'gzip_compression',
			'enable_html_minify',
			'minify_css',
			'minify_js',
			'combine_css',
			'combine_js',
			'lazy_load',
			'preload_fonts',
			'defer_css',
			'defer_js',
			'disable_emojis',
			'disable_embeds',
			'disable_dashicons',
			'woo_optimize',
			'monitor_404',
			'scheduled_actions',
			'font_display_swap',
			'smart_security_headers',
			'youtube_lazy',
			'google_maps_lazy',
			'object_cache_enabled',
			'generic_cdn_enabled',
			'preloader_enabled',
			'disable_xmlrpc',
			'disable_jquery_migrate',
			'disable_rss_feeds',
			'disable_block_css',
			// Tier 3 (Turbo)
			'enable_lazy_render',
			'enable_interaction_delay',
			'enable_local_analytics',
			// Agreements
			'smart_images_agreement',
			'critical_css_agreement',
		);

		foreach ( $checkboxes as $key ) {
			$output[ $key ] = isset( $input[ $key ] ) ? \absint( $input[ $key ] ) : 0;
		}

		// Tier 3 Textareas
		if ( isset( $input['lazy_render_selectors'] ) ) {
			$output['lazy_render_selectors'] = \sanitize_textarea_field( $input['lazy_render_selectors'] );
		}
		if ( isset( $input['delay_js_handles'] ) ) {
			$output['delay_js_handles'] = \sanitize_textarea_field( $input['delay_js_handles'] );
		}

		// Additional Text Fields for Integrations
		$integration_texts = array(
			'cloudflare_api_token',
			'cloudflare_zone_id',
			'generic_cdn_hostname',
			'vnspo_sitemap_url',
		);

		foreach ( $integration_texts as $key ) {
			if ( isset( $input[ $key ] ) ) {
				$output[ $key ] = \sanitize_text_field( $input[ $key ] );
			}
		}
	}

	/**
	 * Sanitize SEO features
	 *
	 * @param array $input    Raw input.
	 * @param array &$output  Sanitized output.
	 */
	private function sanitizeSEO( $input, &$output ) {
		$checkboxes = array(
			'enable_structured_data',
			'auto_internal_linking',
		);

		foreach ( $checkboxes as $key ) {
			$output[ $key ] = isset( $input[ $key ] ) ? \absint( $input[ $key ] ) : 0;
		}
	}

	/**
	 * Sanitize Quick Wins features (v1.1)
	 *
	 * @param array $input    Raw input.
	 * @param array &$output  Sanitized output.
	 */
	private function sanitizeQuickWins( $input, &$output ) {
		$checkboxes = array(
			'lazyload_smilies',
			'avatar_alt_text',
			'nojs_fallback',
			'image_caption_autofill',
			'disable_core_lazyload',
			'lazyload_css_backgrounds',
			// Phase 9
			'lazy_render',
			'local_gravatar',
		);

		foreach ( $checkboxes as $key ) {
			$output[ $key ] = isset( $input[ $key ] ) ? \absint( $input[ $key ] ) : 0;
		}

		// Caption format (text field)
		if ( isset( $input['caption_format'] ) ) {
			$output['caption_format'] = \sanitize_text_field( $input['caption_format'] );
		}
	}

	/**
	 * Sanitize Moat features (v1.1)
	 *
	 * @param array $input    Raw input.
	 * @param array &$output  Sanitized output.
	 */
	private function sanitizeMoatFeatures( $input, &$output ) {
		// Checkboxes
		$checkboxes = array(
			'disable_emoji_dns',
			'remove_query_strings',
			'dns_prefetch',
			'preconnect_hints',
			'font_display_swap',
			'log_redirects',
			'auto_meta_title',
			'separate_mobile_cache',
		);

		foreach ( $checkboxes as $key ) {
			$output[ $key ] = isset( $input[ $key ] ) ? \absint( $input[ $key ] ) : 0;
		}

		// Text fields
		if ( isset( $input['title_format'] ) ) {
			$output['title_format'] = \sanitize_text_field( $input['title_format'] );
		}

		// Textarea fields
		$textareas = array(
			'dns_prefetch_urls',
			'preconnect_urls',
			'regex_cache_exclusions',
		);

		foreach ( $textareas as $key ) {
			if ( isset( $input[ $key ] ) ) {
				$output[ $key ] = \sanitize_textarea_field( $input[ $key ] );
			}
		}
	}

	/**
	 * Sanitize internal flags
	 *
	 * @param array $input    Raw input.
	 * @param array &$output  Sanitized output.
	 */
	private function sanitizeInternal( $input, &$output ) {
		if ( isset( $input['wizard_completed'] ) ) {
			$output['wizard_completed'] = \absint( $input['wizard_completed'] );
		}

		if ( isset( $input['db_schedule_type'] ) ) {
			$output['db_schedule_type'] = \sanitize_text_field( $input['db_schedule_type'] );
		}
	}
}
