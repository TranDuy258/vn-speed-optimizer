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

defined('ABSPATH') || exit;

class SettingsSanitizer
{


	/**
	 * Sanitize all plugin settings
	 *
	 * @param array $input Raw $_POST input data.
	 * @return array Sanitized data.
	 */
	public function sanitize($input)
	{
		$new_input = array();

		// Core features
		$this->sanitizeCore($input, $new_input);

		// Performance features
		$this->sanitizePerformance($input, $new_input);

		// SEO & Content features
		$this->sanitizeSEO($input, $new_input);

		// Quick Wins features (v1.1)
		$this->sanitizeQuickWins($input, $new_input);

		// Moat features (v1.1)
		$this->sanitizeMoatFeatures($input, $new_input);

		// Internal flags
		$this->sanitizeInternal($input, $new_input);

		// All features are free — no PRO restrictions
		return $new_input;
	}

	/**
	 * Sanitize core features
	 *
	 * @param array $input    Raw input.
	 * @param array &$output  Sanitized output (passed by reference).
	 */
	private function sanitizeCore($input, &$output)
	{
		$checkboxes = array(
			'smart_cleanup_head',
			'auto_meta_desc',
			'auto_image_alt',
			'auto_fix_404',
			'instant_indexing',
			'smart_fonts',
			'smart_fonts_local',
			'delay_js',
			'smart_js_delay',
			'enable_pagespeed_monitoring',
			'fix_img_dimensions',
			'fix_touch_targets',
			'fix_empty_links',
			'db_optimizer',
			'community_cdn',
			'community_acceleration',
			'social_boost',
			'social_boost_agreement',
			'instant_touch',
			'smart_images',
			'webp_converter',
			'critical_css_agreement',
		);

		foreach ($checkboxes as $key) {
			// CRITICAL: Unchecked checkboxes NOT in $_POST, must set 0 explicitly
			$output[$key] = isset($input[$key]) ? \absint($input[$key]) : 0;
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

		foreach ($text_fields as $key) {
			if (isset($input[$key])) {
				$output[$key] = \sanitize_text_field($input[$key]);
			}
		}

		// Textarea fields (Arrays or specialized text)
		if (isset($input['smart_js_delay_excludes'])) {
			$output['smart_js_delay_excludes'] = \sanitize_textarea_field($input['smart_js_delay_excludes']);
		}

		if (isset($input['delay_js_keywords'])) {
			$output['delay_js_keywords'] = \sanitize_textarea_field($input['delay_js_keywords']);
		}

		if (isset($input['critical_css_data'])) {
			// Allow CSS content - careful sanitization needed or just wp_strip_all_tags?
			// Ideally wp_kses or similar, but for CSS we often use broad sanitization or verify user capabilities (which admin page does)
			// Using sanitize_textarea_field strips HTML tags which is good for CSS.
			$output['critical_css_data'] = \sanitize_textarea_field($input['critical_css_data']);
		}
	}

	/**
	 * Sanitize performance features
	 *
	 * @param array $input    Raw input.
	 * @param array &$output  Sanitized output.
	 */
	private function sanitizePerformance($input, &$output)
	{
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
			'cloudflare_images_enabled', // v1.3
			'enable_autopilot', // v1.4 AI
			'vnspo_smart_eyes_enabled', // v1.7 AI
			'vnspo_neural_core_enabled', // v1.7 AI
			// Tier 1: Async CSS & Lazy Load
			'async_css',
			'lazy_load_v2',
			'lazy_images',
			'lazy_iframes',
			'lazy_backgrounds',
			'lazy_vpi',
			'lqip_placeholder',
			'interaction_delay_v2',
			// Tier 2: Preload Queue & WebP
			'preload_queue_enabled',
			'webp_auto_convert',
			'webp_avif',
			'webp_backup',
			'cpcss_enabled',
			'rucss_enabled',
			// Tier 3: Asset & Prefetch
			'asset_combination',
			'asset_organizer',
			'asset_organizer_group',
			'asset_organizer_woo',
			'local_cdn_enabled',
			'local_cdn_google_fonts',
			'local_cdn_fontawesome',
			'local_cdn_jsdelivr',
			'local_cdn_cdnjs',
			'smart_prefetch',
			'prefetch_viewport',
			'prefetch_prerender',
			'prefetch_data_saver',
			'dns_prefetch_enhancer',
			'auto_prefetch_thirdparty',
			// Tier 4: Cloudflare & Cache
			'cloudflare_integration',
			'cloudflare_auto_purge',
			'cloudflare_always_online',
			'cloudflare_https_only',
			'cloudflare_auto_https',
			'cloudflare_mirage',
			'cloudflare_argo',
			'varnish_auto_purge',
			'browser_cache_aggressive',
			'browser_cache_immutable',
			'browser_cache_stale_while_revalidate',
			// Legacy / Quick Wins
			'lazy_render',
			'local_gravatar',
			'smart_embeds',
			'dns_prefetch',
			'preconnect',
			'preconnect_hints',
			'speculation_rules',
			'instant_touch',
			'enable_404_monitor',
			'auto_meta_desc',
			'fix_img_dimensions',
			'fix_touch_targets',
			'fix_empty_links',
			'aeo_engine',
			'aeo_speakable',
			'minify_html',
			'interaction_delay',
		);

		foreach ($checkboxes as $key) {
			$output[$key] = isset($input[$key]) ? \absint($input[$key]) : 0;
		}

		// Tier 3 Textareas
		if (isset($input['lazy_render_selectors'])) {
			$output['lazy_render_selectors'] = \sanitize_textarea_field($input['lazy_render_selectors']);
		}
		if (isset($input['delay_js_handles'])) {
			$output['delay_js_handles'] = \sanitize_textarea_field($input['delay_js_handles']);
		}
		if (isset($input['delay_js_excludes'])) {
			$output['delay_js_excludes'] = \sanitize_textarea_field($input['delay_js_excludes']);
		}
		if (isset($input['lazy_excludes'])) {
			$output['lazy_excludes'] = \sanitize_textarea_field($input['lazy_excludes']);
		}
		if (isset($input['prefetch_exclude'])) {
			$output['prefetch_exclude'] = \sanitize_textarea_field($input['prefetch_exclude']);
		}
		if (isset($input['prefetch_custom_domains'])) {
			$output['prefetch_custom_domains'] = \sanitize_textarea_field($input['prefetch_custom_domains']);
		}
		if (isset($input['rucss_whitelist'])) {
			$output['rucss_whitelist'] = \sanitize_textarea_field($input['rucss_whitelist']);
		}
		if (isset($input['rucss_excluded_handles'])) {
			$output['rucss_excluded_handles'] = \sanitize_textarea_field($input['rucss_excluded_handles']);
		}
		if (isset($input['combine_exclusions'])) {
			$output['combine_exclusions'] = \sanitize_textarea_field($input['combine_exclusions']);
		}

		// Tier 3 Select fields (cache as plain strings)
		$select_fields = array(
			'prefetch_method',
			'prefetch_eagerness',
			'cpcss_provider',
			'cloudflare_cache_level',
			'cloudflare_rocket_loader',
			'varnish_purge_method',
			'varnish_scheme',
			'webp_method',
			'webp_quality',
			'lazy_threshold',
			'preload_queue_concurrent',
			'preload_queue_batch_size',
			'object_cache_redis_database',
		);

		foreach ($select_fields as $key) {
			if (isset($input[$key])) {
				$output[$key] = \sanitize_text_field($input[$key]);
			}
		}

		// Tier 3 Integer fields
		$int_fields = array(
			'delay_js_timeout',
			'lazy_threshold',
			'lazy_root_margin',
			'prefetch_hover_delay',
			'inline_threshold',
			'object_cache_redis_port',
			'object_cache_redis_database',
		);

		foreach ($int_fields as $key) {
			if (isset($input[$key])) {
				$output[$key] = absint($input[$key]);
			}
		}

		// Integration Text Fields
		$integration_texts = array(
			'generic_cdn_hostname',
			'vnspo_sitemap_url',
			'lcp_preload_url',
			'cpcss_quic_uid',
			'cpcss_quic_key',
			'cpcss_selfhosted_url',
			'rucss_provider',
			'preload_lcp_url',
			'object_cache_redis_host',
			'object_cache_redis_password',
			'object_cache_redis_prefix',
		);

		foreach ($integration_texts as $key) {
			if (isset($input[$key])) {
				$output[$key] = \sanitize_text_field($input[$key]);
			}
		}
	}

	/**
	 * Sanitize SEO features
	 *
	 * @param array $input    Raw input.
	 * @param array &$output  Sanitized output.
	 */
	private function sanitizeSEO($input, &$output)
	{
		$checkboxes = array(
			'enable_structured_data',
			'auto_internal_linking',
			'aeo_display_qa',
			'fb_boost',
		);

		foreach ($checkboxes as $key) {
			$output[$key] = isset($input[$key]) ? \absint($input[$key]) : 0;
		}
	}

	/**
	 * Sanitize Quick Wins features (v1.1)
	 *
	 * @param array $input    Raw input.
	 * @param array &$output  Sanitized output.
	 */
	private function sanitizeQuickWins($input, &$output)
	{
		$checkboxes = array(
			'lazyload_smilies',
			'avatar_alt_text',
			'nojs_fallback',
			'image_caption_autofill',
			'disable_core_lazyload',
			'lazyload_css_backgrounds',
		);

		foreach ($checkboxes as $key) {
			$output[$key] = isset($input[$key]) ? \absint($input[$key]) : 0;
		}

		// Caption format (text field)
		if (isset($input['caption_format'])) {
			$output['caption_format'] = \sanitize_text_field($input['caption_format']);
		}
	}

	/**
	 * Sanitize Moat features (v1.1)
	 *
	 * @param array $input    Raw input.
	 * @param array &$output  Sanitized output.
	 */
	private function sanitizeMoatFeatures($input, &$output)
	{
		// Checkboxes
		$checkboxes = array(
			'disable_emoji_dns',
			'remove_query_strings',
			'font_display_swap',
			'log_redirects',
			'auto_meta_title',
			'separate_mobile_cache',
		);

		foreach ($checkboxes as $key) {
			$output[$key] = isset($input[$key]) ? \absint($input[$key]) : 0;
		}

		// Text fields
		if (isset($input['title_format'])) {
			$output['title_format'] = \sanitize_text_field($input['title_format']);
		}

		// Textarea fields
		$textareas = array(
			'dns_prefetch_urls',
			'preconnect_urls',
			'regex_cache_exclusions',
		);

		foreach ($textareas as $key) {
			if (isset($input[$key])) {
				$output[$key] = \sanitize_textarea_field($input[$key]);
			}
		}
	}

	/**
	 * Sanitize internal flags
	 *
	 * @param array $input    Raw input.
	 * @param array &$output  Sanitized output.
	 */
	private function sanitizeInternal($input, &$output)
	{
		if (isset($input['wizard_completed'])) {
			$output['wizard_completed'] = \absint($input['wizard_completed']);
		}

		if (isset($input['db_schedule_type'])) {
			$output['db_schedule_type'] = \sanitize_text_field($input['db_schedule_type']);
		}
	}
}
