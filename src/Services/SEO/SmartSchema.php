<?php

namespace VNSPO\Services\SEO;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SmartSchema {

	public function __construct() {
		$options = \get_option( 'vnspo_options' );
		if ( empty( $options['smart_schema'] ) ) {
			return;
		}

		\add_action( 'wp_head', array( $this, 'outputSchema' ), 5 ); // Early hook
	}

	public function outputSchema() {
		$schemas = array();

		// 1. Organization & WebSite (Global)
		$schemas[] = $this->getOrganizationSchema();
		$schemas[] = $this->getWebSiteSchema();

		// 2. Singular Content (Article/Product/Page)
		if ( \is_singular() ) {
			if ( \is_singular( 'post' ) ) {
				$schemas[] = $this->getArticleSchema();
			} elseif ( \class_exists( 'WooCommerce' ) && \is_product() ) {
				$schemas[] = $this->getProductSchema();
			}
			$schemas[] = $this->getBreadcrumbSchema();
		}

		// Output JSON-LD
		foreach ( $schemas as $schema ) {
			if ( ! empty( $schema ) ) {
				echo '<script type="application/json+ld">' . \wp_json_encode( $schema, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) . '</script>' . "\n";
			}
		}
	}

	private function getOrganizationSchema() {
		$logo_id   = \get_theme_mod( 'custom_logo' );
		$logo_url  = $logo_id ? \wp_get_attachment_image_url( $logo_id, 'full' ) : '';
		$site_name = \get_bloginfo( 'name' );
		$site_desc = \get_bloginfo( 'description' );
		$site_url  = \home_url( '/' );

		// 1. Defaul Type
		$type = 'Organization';

		// 2. Smart Detection for Construction/Business (Based on Description/Name)
		$keywords = array( 'xây dựng', 'construction', 'kiến trúc', 'architect', 'nhà thầu', 'contractor', 'thiết kế', 'design' );
		$haystack = \mb_strtolower( $site_name . ' ' . $site_desc );

		foreach ( $keywords as $kw ) {
			if ( \strpos( $haystack, $kw ) !== false ) {
				$type = 'GeneralContractor'; // Improved for user's niche
				break;
			}
		}

		// Allow developer override
		$type = \apply_filters( 'vnspo_schema_organization_type', $type );

		$schema = array(
			'@context'    => 'https://schema.org',
			'@type'       => $type,
			'name'        => $site_name,
			'url'         => $site_url,
			'description' => $site_desc,
		);

		if ( $logo_url ) {
			$schema['logo'] = array(
				'@type' => 'ImageObject',
				'url'   => $logo_url,
			);
		}

		// Add LocalBusiness Properties if applicable
		if ( $type !== 'Organization' ) {
			$schema['address'] = array(
				'@type'          => 'PostalAddress',
				'addressCountry' => 'VN',
			);
			// Price Range is recommended for LocalBusiness
			$schema['priceRange'] = '$$';
		}

		return $schema;
	}

	private function getWebSiteSchema() {
		$site_url = \home_url( '/' );

		return array(
			'@context'        => 'https://schema.org',
			'@type'           => 'WebSite',
			'name'            => \get_bloginfo( 'name' ),
			'url'             => $site_url,
			'potentialAction' => array(
				'@type'       => 'SearchAction',
				'target'      => $site_url . '?s={search_term_string}',
				'query-input' => 'required name=search_term_string',
			),
		);
	}

	private function getArticleSchema() {
		global $post;
		if ( ! isset( $post ) ) {
			return array();
		}

		$featured_img_url = \get_the_post_thumbnail_url( $post->ID, 'full' );
		$author_id        = $post->post_author;
		$author_name      = \get_the_author_meta( 'display_name', $author_id );

		$schema = array(
			'@context'      => 'https://schema.org',
			'@type'         => 'Article',
			'headline'      => \get_the_title(),
			'datePublished' => \get_the_date( 'c' ),
			'dateModified'  => \get_the_modified_date( 'c' ),
			'author'        => array(
				'@type' => 'Person',
				'name'  => $author_name,
			),
			'publisher'     => array(
				'@type' => 'Organization',
				'name'  => \get_bloginfo( 'name' ),
				'logo'  => array(
					'@type' => 'ImageObject',
					'url'   => \get_theme_mod( 'custom_logo' ) ? \wp_get_attachment_image_url( \get_theme_mod( 'custom_logo' ), 'full' ) : '',
				),
			),
			'description'   => \get_the_excerpt(),
		);

		if ( $featured_img_url ) {
			$schema['image'] = array(
				'@type' => 'ImageObject',
				'url'   => $featured_img_url,
			);
		}

		return $schema;
	}

	private function getProductSchema() {
		// Basic WooCommerce Product Schema
		global $product;
		if ( ! is_object( $product ) ) {
			return array();
		}

		$schema = array(
			'@context'    => 'https://schema.org',
			'@type'       => 'Product',
			'name'        => $product->get_name(),
			'description' => \wp_strip_all_tags( $product->get_short_description() ? $product->get_short_description() : $product->get_description() ),
			'sku'         => $product->get_sku(),
			'offers'      => array(
				'@type'         => 'Offer',
				'price'         => $product->get_price(),
				'priceCurrency' => \get_woocommerce_currency(),
				'availability'  => $product->is_in_stock() ? 'https://schema.org/InStock' : 'https://schema.org/OutOfStock',
				'url'           => \get_permalink( $product->get_id() ),
			),
		);

		$image_id = $product->get_image_id();
		if ( $image_id ) {
			$schema['image'] = \wp_get_attachment_image_url( $image_id, 'full' );
		}

		if ( $product->get_average_rating() > 0 ) {
			$schema['aggregateRating'] = array(
				'@type'       => 'AggregateRating',
				'ratingValue' => $product->get_average_rating(),
				'reviewCount' => $product->get_review_count(),
			);
		}

		return $schema;
	}

	private function getBreadcrumbSchema() {
		// Simple Breadcrumb Logic
		$items    = array();
		$position = 1;

		// Home
		$items[] = array(
			'@type'    => 'ListItem',
			'position' => $position++,
			'name'     => 'Home',
			'item'     => \home_url( '/' ),
		);

		if ( \is_singular( 'post' ) ) {
			$cats = \get_the_category();
			if ( $cats ) {
				$cat     = $cats[0];
				$items[] = array(
					'@type'    => 'ListItem',
					'position' => $position++,
					'name'     => $cat->name,
					'item'     => \get_category_link( $cat->term_id ),
				);
			}
		} elseif ( \class_exists( 'WooCommerce' ) && \is_product() ) {
			// Add Shop Page or Category? Simplified for now to just current page
		}

		// Current Page
		$items[] = array(
			'@type'    => 'ListItem',
			'position' => $position,
			'name'     => \get_the_title(),
			'item'     => \get_permalink(),
		);

		return array(
			'@context'        => 'https://schema.org',
			'@type'           => 'BreadcrumbList',
			'itemListElement' => $items,
		);
	}
}
