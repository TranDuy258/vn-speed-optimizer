<?php

namespace VNSPO\Services\SEO;

defined('ABSPATH') || exit;

/**
 * SchemaEngine - Generates and manages structured data (JSON-LD) for SEO
 *
 * Implements Schema.org structured data for:
 * - Organization
 * - WebSite
 * - WebPage
 * - Article
 * - Product
 * - FAQ
 * - HowTo
 * - LocalBusiness
 *
 * @since 1.2.1
 */
class SchemaEngine {

    private $options;

    public function __construct() {
        $this->options = get_option('vnspo_options', []);
    }

    /**
     * Boot the schema engine
     */
    public function boot() {
        if (!$this->is_enabled()) {
            return;
        }

        add_action('wp_head', [$this, 'inject_schema'], 1);
    }

    /**
     * Check if schema is enabled
     */
    public function is_enabled() {
        return !empty($this->options['schema_enabled']);
    }

    /**
     * Inject schema JSON-LD into head
     */
    public function inject_schema() {
        if (\is_front_page()) {
            $this->inject_website_schema();
            $this->inject_organization_schema();
        }

        if (\is_singular()) {
            global $post;
            $type = $this->get_schema_type($post);
            if ($type === 'Article') {
                $this->inject_article_schema($post);
            } elseif ($type === 'Product') {
                $this->inject_product_schema($post);
            }
        }
    }

    /**
     * Inject WebSite schema
     */
    private function inject_website_schema() {
        $schema = [
            '@context' => 'https://schema.org',
            '@type' => 'WebSite',
            'name' => get_bloginfo('name'),
            'url' => home_url('/'),
            'potentialAction' => [
                '@type' => 'SearchAction',
                'target' => [
                    '@type' => 'EntryPoint',
                    'urlTemplate' => home_url('/?s={search_term_string}')
                ],
                'query-input' => 'required name=search_term_string'
            ]
        ];

        printf(
            '<script type="application/ld+json">%s</script>' . "\n",
            json_encode($schema, JSON_UNESCAPED_SLASHES)
        );
    }

    /**
     * Inject Organization schema
     */
    private function inject_organization_schema() {
        $schema = [
            '@context' => 'https://schema.org',
            '@type' => 'Organization',
            'name' => get_bloginfo('name'),
            'url' => home_url('/'),
            'logo' => $this->get_logo_url()
        ];

        printf(
            '<script type="application/ld+json">%s</script>' . "\n",
            json_encode($schema, JSON_UNESCAPED_SLASHES)
        );
    }

    /**
     * Inject Article schema
     */
    private function inject_article_schema($post) {
        $author = get_the_author_meta('display_name', $post->post_author);
        $date_published = get_the_date('c', $post);
        $date_modified = get_the_modified_date('c', $post);

        $schema = [
            '@context' => 'https://schema.org',
            '@type' => 'Article',
            'headline' => get_the_title($post),
            'url' => get_permalink($post),
            'datePublished' => $date_published,
            'dateModified' => $date_modified,
            'author' => [
                '@type' => 'Person',
                'name' => $author
            ],
            'publisher' => [
                '@type' => 'Organization',
                'name' => get_bloginfo('name'),
                'logo' => [
                    '@type' => 'ImageObject',
                    'url' => $this->get_logo_url()
                ]
            ]
        ];

        if (has_excerpt($post)) {
            $schema['description'] = get_the_excerpt($post);
        }

        printf(
            '<script type="application/ld+json">%s</script>' . "\n",
            json_encode($schema, JSON_UNESCAPED_SLASHES)
        );
    }

    /**
     * Inject Product schema (for WooCommerce)
     */
    private function inject_product_schema($post) {
        if (!class_exists('WooCommerce')) {
            return;
        }

        $product = wc_get_product($post->ID);
        if (!$product) {
            return;
        }

        $schema = [
            '@context' => 'https://schema.org',
            '@type' => 'Product',
            'name' => $product->get_name(),
            'url' => get_permalink($post),
            'description' => $product->get_description(),
            'sku' => $product->get_sku(),
            'image' => wp_get_attachment_url($product->get_image_id())
        ];

        // Price
        if ($product->get_price()) {
            $schema['offers'] = [
                '@type' => 'Offer',
                'price' => $product->get_price(),
                'priceCurrency' => get_woocommerce_currency(),
                'availability' => $product->is_in_stock()
                    ? 'https://schema.org/InStock'
                    : 'https://schema.org/OutOfStock'
            ];
        }

        // Rating
        if ($product->get_average_rating()) {
            $schema['aggregateRating'] = [
                '@type' => 'AggregateRating',
                'ratingValue' => $product->get_average_rating(),
                'reviewCount' => $product->get_review_count()
            ];
        }

        printf(
            '<script type="application/ld+json">%s</script>' . "\n",
            json_encode($schema, JSON_UNESCAPED_SLASHES)
        );
    }

    /**
     * Get schema type based on post
     */
    private function get_schema_type($post) {
        if (!$post) {
            return 'Article';
        }

        // Check if it's a WooCommerce product
        if (function_exists('wc_get_product') && get_post_type($post) === 'product') {
            return 'Product';
        }

        // Check post format or type
        $post_type = get_post_type($post);
        if ($post_type === 'post') {
            return 'Article';
        }

        return 'Article';
    }

    /**
     * Get site logo URL
     */
    private function get_logo_url() {
        if (has_custom_logo()) {
            $custom_logo_id = get_theme_mod('custom_logo');
            return wp_get_attachment_image_url($custom_logo_id, 'full');
        }
        return null;
    }
}
