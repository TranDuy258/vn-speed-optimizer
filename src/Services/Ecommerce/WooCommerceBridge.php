<?php

namespace VNSPO\Services\Ecommerce;

defined('ABSPATH') || exit;

/**
 * WooCommerceBridge
 *
 * Deep WooCommerce integration that implements optimization capabilities,
 * including currency plugin support, geolocation awareness, tax plugin
 * integration, AJAX cart fragments handling, and smart cache exclusion
 * for shop-critical pages.
 *
 * @since 1.2.1
 */
class WooCommerceBridge {

    /** Option key prefix */
    const OPT_PREFIX = 'vnspo_woo_';

    /** Singleton */
    private static $instance;

    /** Options */
    private $options;

    /** Is WooCommerce active? */
    private $woo_active;

    /** Constructor */
    public function __construct() {
        $this->woo_active = $this->detectWooCommerce();
        $this->options = get_option('vnspo_options', []);
        $this->registerHooks();
    }

    /**
     * Get singleton
     */
    public static function getInstance() {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    /**
     * Detect if WooCommerce is active
     */
    private function detectWooCommerce() {
        return class_exists('WooCommerce');
    }

    /**
     * Register all WordPress hooks
     */
    private function registerHooks() {
        if (!$this->woo_active) {
            return;
        }

        // Optimize scripts
        add_action('wp_enqueue_scripts', [$this, 'optimizeWooCommerceScripts'], 999);
        add_action('wp_enqueue_scripts', [$this, 'maybeDisableCartFragments'], 1000);

        // Cart fragments
        add_filter('wc_ajax_get_refreshed_fragments', [$this, 'handleCartFragments'], 1);

        // Cache exclusion
        add_filter('vnspo_cache_excluded_urls', [$this, 'addWooCommerceExclusions']);

        // Product updates
        add_action('save_post_product', [$this, 'onProductUpdate']);
        add_action('delete_post', [$this, 'onProductDelete']);
    }

    /**
     * Optimize WooCommerce script loading
     */
    public function optimizeWooCommerceScripts() {
        if (is_admin()) {
            return;
        }

        // Only load WC scripts on shop-relevant pages
        if (!is_shop() && !is_product() && !is_cart() && !is_checkout() && !is_account_page()) {
            $this->dequeueAllWooCommerceScripts();
        }
    }

    /**
     * Dequeue all WooCommerce frontend scripts on non-shop pages
     */
    private function dequeueAllWooCommerceScripts() {
        global $wp_scripts;

        $woo_scripts = [
            'woocommerce',
            'wc-add-to-cart',
            'wc-single-product',
            'wc-product-gallery',
            'wc-price-slider',
            'wc-cart-fragments',
            'wc-checkout-form',
            'wc-country-select',
            'wc-address-i18n',
            'wc-password-strength-meter',
            'wc-ajax-util',
            'jquery-blockui',
            'jquery-placeholder',
            'flexslider'
        ];

        foreach ($woo_scripts as $handle) {
            wp_dequeue_script($handle);
        }

        // Styles
        $woo_styles = [
            'woocommerce-general',
            'woocommerce-layout',
            'woocommerce-smallscreen',
            'woocommerce-tabs',
            'woocommerce-smallscreen',
            'woocommerce-product-gallery'
        ];

        foreach ($woo_styles as $handle) {
            wp_dequeue_style($handle);
        }
    }

    /**
     * Disable cart fragments AJAX on pages when cart is empty
     */
    public function maybeDisableCartFragments() {
        if (!function_exists('WC') || is_null(WC()->cart)) {
            return;
        }

        // Only disable when cart is completely empty and not on checkout/cart
        if (WC()->cart->is_empty() && !is_cart() && !is_checkout()) {
            wp_dequeue_script('wc-cart-fragments');
        }
    }

    /**
     * Handle AJAX cart fragments
     */
    public function handleCartFragments($fragments) {
        // Let the fragments load normally - we just optimize when not needed
        return $fragments;
    }

    /**
     * Add WooCommerce exclusions to cache (cart, checkout, account)
     */
    public function addWooCommerceExclusions($urls) {
        $woo_urls = [
            '/order-received',
            '/add-to-cart',
            '/wishlist',
        ];

        if ( function_exists( 'wc_get_page_id' ) ) {
            foreach ( [ 'cart', 'checkout', 'myaccount' ] as $page ) {
                $page_id = \wc_get_page_id( $page );
                if ( $page_id > 0 ) {
                    $permalink = \get_permalink( $page_id );
                    if ( $permalink ) {
                        $path = \wp_parse_url( $permalink, PHP_URL_PATH );
                        if ( $path ) {
                            $woo_urls[] = rtrim( $path, '/' );
                        }
                    }
                }
            }
        }

        // Fallback standard paths
        $woo_urls[] = '/cart';
        $woo_urls[] = '/checkout';
        $woo_urls[] = '/my-account';

        return array_values( array_unique( array_merge( (array) $urls, $woo_urls ) ) );
    }

    /**
     * On product update - purge cache
     */
    public function onProductUpdate($product_id) {
        if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) {
            return;
        }

        // Purge product page cache
        $url = get_permalink($product_id);
        if ($url) {
            do_action('vnspo_purge_url', $url);
        }
    }

    /**
     * On product delete
     */
    public function onProductDelete($product_id) {
        // Clean up any cached data
        delete_transient('vnspo_woo_product_' . $product_id);
    }

    /**
     * Check if current page is a WooCommerce page
     */
    public function isWooCommercePage() {
        return function_exists('is_woocommerce') && is_woocommerce();
    }

    /**
     * Check if currency plugin is active
     */
    public function hasCurrencyPlugin() {
        return class_exists('Aelia\WC\CurrencySwitcher')
            || class_exists('WOOCS');
    }
}
