<?php

namespace VNSPO\Services\System;

defined('ABSPATH') || exit;

/**
 * SecurityHeadersService - Implements security headers options
 *
 * Implements 5 security headers options:
 * - security_hsts
 * - security_hsts_subdomains
 * - security_csp
 * - security_permissions_policy
 * - security_x_content_type
 */
class SecurityHeadersService {

    private $options;

    public function __construct() {
        $this->options = get_option('vnspo_options', []);
    }

    /**
     * Boot the service.
     */
    public function boot() {
        $enabled = array_key_exists('smart_security_headers', $this->options)
            ? !empty($this->options['smart_security_headers'])
            : !empty($this->options['security_headers_enabled']);

        if ($enabled) {
            add_action('send_headers', [$this, 'addSecurityHeaders']);
        }
    }

    /**
     * Add security headers.
     */
    public function addSecurityHeaders() {
        // X-Content-Type-Options
        if (!empty($this->options['security_x_content_type'])) {
            header('X-Content-Type-Options: nosniff');
        }

        // X-Frame-Options
        if (!empty($this->options['security_x_frame_options'])) {
            $xfo = 'SAMEORIGIN';
            if (!empty($this->options['security_x_frame_deny'])) {
                $xfo = 'DENY';
            }
            header('X-Frame-Options: ' . $xfo);
        }

        // HSTS (HTTP Strict Transport Security)
        if (!empty($this->options['security_hsts']) && is_ssl()) {
            $max_age = isset($this->options['security_hsts_max_age'])
                ? intval($this->options['security_hsts_max_age'])
                : 31536000;

            $hsts_header = 'Strict-Transport-Security: max-age=' . $max_age;

            if (!empty($this->options['security_hsts_subdomains'])) {
                $hsts_header .= '; includeSubDomains';
            }

            if (!empty($this->options['security_hsts_preload'])) {
                $hsts_header .= '; preload';
            }

            header($hsts_header);
        }

        // Referrer-Policy
        if (!empty($this->options['security_referrer_policy'])) {
            $policy = $this->options['security_referrer_policy'];
            header('Referrer-Policy: ' . $policy);
        }

        // Content-Security-Policy
        if (!empty($this->options['security_csp'])) {
            $csp = $this->buildCSP();
            if (!empty($csp)) {
                header('Content-Security-Policy: ' . $csp);
            }
        }

        // Permissions-Policy
        if (!empty($this->options['security_permissions_policy'])) {
            $permissions = $this->buildPermissionsPolicy();
            if (!empty($permissions)) {
                header('Permissions-Policy: ' . $permissions);
            }
        }
    }

    /**
     * Build Content-Security-Policy header.
     *
     * Includes all domains required for a typical WordPress + Elementor site:
     * Google Maps, YouTube, Facebook, Google Analytics, GTM, Cloudflare, etc.
     */
    private function buildCSP() {
        $site_url = \get_site_url();
        $site_host = \wp_parse_url( $site_url, PHP_URL_HOST );

        $directives = [
            // Default: only self
            "default-src 'self'",

            // Scripts: self + major analytics/tag managers + Cloudflare
            "script-src 'self' 'unsafe-inline' 'unsafe-eval'"
                . " https://www.googletagmanager.com https://googletagmanager.com"
                . " https://www.google-analytics.com https://analytics.google.com"
                . " https://www.googleadservices.com https://googleadservices.com"
                . " https://connect.facebook.net https://apis.google.com"
                . " https://static.cloudflareinsights.com"
                . " https://js.stripe.com https://accounts.google.com",

            // Styles: self + Google Fonts + unsafe-inline (required for WP themes)
            "style-src 'self' 'unsafe-inline'"
                . " https://fonts.googleapis.com https://fonts.gstatic.com",

            // Images: self + data URIs + all HTTPS (generous for CDN/uploads)
            "img-src 'self' data: blob: https:",

            // Fonts: self + Google Fonts
            "font-src 'self' data: https://fonts.gstatic.com https://fonts.googleapis.com",

            // XHR/fetch: self + analytics endpoints
            "connect-src 'self' https: wss:",

            // Frames/iframes: Google Maps, YouTube, Facebook, Stripe, Google Recaptcha
            "frame-src 'self'"
                . " https://maps.google.com https://www.google.com"
                . " https://www.youtube.com https://youtube.com https://www.youtube-nocookie.com"
                . " https://www.facebook.com https://facebook.com"
                . " https://js.stripe.com https://hooks.stripe.com"
                . " https://www.recaptcha.net https://recaptcha.google.com"
                . " https://accounts.google.com",

            // Media: self + blob for video players
            "media-src 'self' blob: https:",

            // Workers: self only
            "worker-src 'self' blob:",

            // No frame-ancestors except self (clickjacking protection)
            "frame-ancestors 'self'",

            // Form actions: self only
            "form-action 'self'",

            // Base tag: self only
            "base-uri 'self'",
        ];

        // Allow site admins to extend via filter
        $directives = \apply_filters( 'vnspo_csp_directives', $directives );

        return implode( '; ', $directives );
    }

    /**
     * Build Permissions-Policy header.
     */
    private function buildPermissionsPolicy() {
        $policies = [
            'camera=()',
            'microphone=()',
            'geolocation=()',
            'payment=()',
            'usb=()',
            'magnetometer=()',
            'gyroscope=()',
            'accelerometer=()'
        ];

        return implode(', ', $policies);
    }
}
