<?php

namespace VNSPO\Services\SEO;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class SchemaRulesEngine
 *
 * Generates JSON-LD Structured Data based on context rules.
 * Inspired by Schema Pro.
 *
 * @package VNSPO\Services\SEO
 * @since 1.3.0
 */
class SchemaRulesEngine {


	public function __construct() {
		$options = \get_option( 'vnspo_options', array() );

		// Disabled by default to avoid conflicts
		if ( empty( $options['schema_engine'] ) ) {
			return;
		}

		\add_action( 'wp_head', array( $this, 'output_schema' ), 20 );
	}

	/**
	 * Output JSON-LD Schema.
	 */
	public function output_schema() {
		$schemas = array();

		// 1. Organization / Person (Global)
		$schemas[] = $this->get_organization_schema();

		// 2. WebSite (Home)
		if ( \is_front_page() ) {
			$schemas[] = $this->get_website_schema();
		}

		// 3. Article (Posts)
		if ( \is_singular( 'post' ) ) {
			$schemas[] = $this->get_article_schema();
		}

		// 4. BreadcrumbList (Global except Home)
		if ( ! \is_front_page() ) {
			$schemas[] = $this->get_breadcrumb_schema();
		}

		$schemas = array_filter( $schemas );

		if ( empty( $schemas ) ) {
			return;
		}

		echo "\n<!-- VNSPO Schema Engine -->\n";
		foreach ( $schemas as $schema ) {
			echo '<script type="application/ld+json">' . \wp_json_encode( $schema, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) . '</script>' . "\n";
		}
	}

	/**
	 * Get Organization Schema.
	 *
	 * @return array
	 */
	private function get_organization_schema() {
		$site_url  = \home_url( '/' );
		$site_name = \get_bloginfo( 'name' );
		$logo_url  = \get_theme_mod( 'custom_logo' ) ? \wp_get_attachment_url( \get_theme_mod( 'custom_logo' ) ) : '';

		return array(
			'@context' => 'https://schema.org',
			'@type'    => 'Organization',
			'@id'      => $site_url . '#organization',
			'name'     => $site_name,
			'url'      => $site_url,
			'logo'     => array(
				'@type' => 'ImageObject',
				'url'   => $logo_url,
			),
		);
	}

	/**
	 * Get WebSite Schema.
	 *
	 * @return array
	 */
	private function get_website_schema() {
		$site_url = \home_url( '/' );

		return array(
			'@context'        => 'https://schema.org',
			'@type'           => 'WebSite',
			'@id'             => $site_url . '#website',
			'url'             => $site_url,
			'name'            => \get_bloginfo( 'name' ),
			'potentialAction' => array(
				'@type'       => 'SearchAction',
				'target'      => $site_url . '?s={search_term_string}',
				'query-input' => 'required name=search_term_string',
			),
		);
	}

	/**
	 * Get Article Schema.
	 *
	 * @return array
	 */
	private function get_article_schema() {
		global $post;

		$author_id = $post->post_author;
		$image_url = \get_the_post_thumbnail_url( $post->ID, 'full' );

		return array(
			'@context'      => 'https://schema.org',
			'@type'         => 'Article',
			'headline'      => \get_the_title(),
			'datePublished' => \get_the_date( 'c' ),
			'dateModified'  => \get_the_modified_date( 'c' ),
			'author'        => array(
				'@type' => 'Person',
				'name'  => \get_the_author_meta( 'display_name', $author_id ),
			),
			'image'         => $image_url ? $image_url : '', // Fallback needed?
			'publisher'     => array(
				'@id' => \home_url( '/' ) . '#organization',
			),
		);
	}

	/**
	 * Get BreadcrumbList Schema.
	 *
	 * @return array
	 */
	private function get_breadcrumb_schema() {
		// Simplified Breadcrumb Logic (Assuming simple hierarchy)
		// For robust breadcrumbs, we need to walk the hierarchy (Category -> Post)
		// This is a placeholder for basic implementation.
		return array();
	}
}
