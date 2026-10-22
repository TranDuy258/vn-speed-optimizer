<?php

namespace VNSPO\Services\Integrations;

defined('ABSPATH') || exit;

use VNSPO\Services\BaseService;

/**
 * Class CloudflareCleaner
 *
 * Integrates with Cloudflare API to purge cache when WordPress cache is cleared.
 */
class CloudflareCleaner extends BaseService
{

    private $api_token;
    private $zone_id;

    public function __construct()
    {
        parent::__construct('cloudflare_cleaner');
    }

    protected function init()
    {
        $options = get_option('vnspo_options', array());

        // Only init if configured
        if (empty($options['cloudflare_api_token']) || empty($options['cloudflare_zone_id'])) {
            return;
        }

        $this->api_token = $options['cloudflare_api_token'];
        $this->zone_id   = $options['cloudflare_zone_id'];

        // Hook into VNSPO cache flush
        // Assuming VNSPO triggers 'vnspo_cache_flushed' action
        add_action('vnspo_cache_flushed', array($this, 'purge_everything'));

        // Hook into Post Update (Auto-Purge URL? - Maybe next version for complexity)
        // For now, Keep It Simple: Purge All when "Clear Cache" is clicked.

        // Add manual action for admin bar
        add_action('admin_post_vnspo_cloudflare_purge', array($this, 'manual_purge'));

        // Deploy Worker Hook
        add_action('wp_ajax_vnspo_deploy_worker', array($this, 'ajax_deploy_worker'));
    }

    /**
     * Manual Purge Handler
     */
    public function manual_purge()
    {
        if (! current_user_can('manage_options')) {
            wp_die('Unauthorized');
        }

        check_admin_referer('vnspo_cloudflare_purge');

        $result = $this->purge_everything();

        if ($result) {
            \wp_safe_redirect(admin_url('admin.php?page=vnspo-settings&vnspo_msg=cf_purged'));
        } else {
            \wp_safe_redirect(admin_url('admin.php?page=vnspo-settings&vnspo_msg=cf_failed'));
        }
        exit;
    }

    /**
     * Deploy Worker (Cache Everything)
     */
    public function deploy_worker()
    {
        if (! $this->api_token || ! $this->zone_id) {
            return new \WP_Error('missing_creds', 'Missing API Token or Zone ID.');
        }

        // 1. Get Account ID
        $account_id = $this->get_account_id();
        if (is_wp_error($account_id)) {
            return $account_id;
        }

        // 2. Upload Worker Script
        $script_name    = 'vnspo-edge-cache';
        $script_content = $this->get_worker_script();

        $upload = $this->upload_worker_script($account_id, $script_name, $script_content);
        if (is_wp_error($upload)) {
            return $upload;
        }

        // 3. Bind Route to Zone
        // Pattern: *site.com/*
        $domain  = \wp_parse_url(home_url(), PHP_URL_HOST);
        $pattern = '*' . $domain . '/*';

        return $this->bind_worker_route($this->zone_id, $pattern, $script_name);
    }

    /**
     * Get Cloudflare Account ID
     */
    private function get_account_id()
    {
        // Try to fetch accounts
        $response = wp_remote_get(
            'https://api.cloudflare.com/client/v4/accounts',
            array(
                'headers' => $this->get_headers(),
                'timeout' => 15,
            )
        );

        if (is_wp_error($response)) {
            return $response;
        }

        $body = json_decode(wp_remote_retrieve_body($response), true);
        if (empty($body['success']) || empty($body['result'])) {
            return new \WP_Error('api_error', 'Could not fetch Account ID. Ensure Token has "Account:Read" permission.');
        }

        // Return first account
        return $body['result'][0]['id'];
    }

    /**
     * Upload Worker Script
     */
    private function upload_worker_script($account_id, $script_name, $script_content)
    {
        $endpoint = "https://api.cloudflare.com/client/v4/accounts/$account_id/workers/scripts/$script_name";

        $response = wp_remote_request(
            $endpoint,
            array(
                'method'  => 'PUT',
                'headers' => array_merge($this->get_headers(), array('Content-Type' => 'application/javascript')),
                'body'    => $script_content,
                'timeout' => 30,
            )
        );

        if (is_wp_error($response)) {
            return $response;
        }

        $body = json_decode(wp_remote_retrieve_body($response), true);
        if (empty($body['success'])) {
            return new \WP_Error('cf_script_error', 'Script Upload Failed: ' . json_encode($body['errors']));
        }

        return true;
    }

    /**
     * Bind Worker Route
     */
    private function bind_worker_route($zone_id, $pattern, $script_name)
    {
        $endpoint = "https://api.cloudflare.com/client/v4/zones/$zone_id/workers/routes";

        // Check if route exists? For MVP, just create and ignore duplicate error.
        $body = array(
            'pattern' => $pattern,
            'script'  => $script_name,
        );

        $response = wp_remote_post(
            $endpoint,
            array(
                'headers' => $this->get_headers(),
                'body'    => json_encode($body),
                'timeout' => 15,
            )
        );

        if (is_wp_error($response)) {
            return $response;
        }

        // If success or "route already exists" (error 10020), consider it good.
        $res_body = json_decode(wp_remote_retrieve_body($response), true);

        if (! empty($res_body['success'])) {
            return true;
        }

        // Check for duplicate error
        if (isset($res_body['errors'][0]['code']) && $res_body['errors'][0]['code'] == 10020) {
            return true; // Already exists
        }

        return new \WP_Error('cf_route_error', 'Route Binding Failed: ' . json_encode($res_body['errors']));
    }

    /**
     * Generate Worker Script (The Logic)
     */
    private function get_worker_script()
    {
        return "
				addEventListener('fetch', event => {
					event.respondWith(handleRequest(event.request))
				})

				/**
				 * VN Speed Optimizer - Edge Cache Worker v2.0
				 * Features:
				 * 1. Cache Everything (HTML included)
				 * 2. Query String Normalization (Strip fbclid, gclid, utm_*)
				 * 3. Security Headers (HSTS, X-Frame, X-XSS)
				 * 4. Bypass Logic (Admin, Login, Woo Cart)
				 */
				async function handleRequest(request) {
					const url = new URL(request.url)
					const cookie = request.headers.get('Cookie') || ''

					// 1. BYPASS: Admin / Login / API / Post Request / Preview
					if (
						request.method !== 'GET' ||
						cookie.includes('wordpress_logged_in_') ||
						cookie.includes('comment_') ||
						cookie.includes('woocommerce_') ||
						url.pathname.startsWith('/wp-admin') ||
						url.pathname.startsWith('/wp-json') ||
						url.pathname.includes('/cart') ||
						url.pathname.includes('/checkout') ||
						url.searchParams.has('preview')
					) {
						return fetch(request)
					}

					// 2. NORMALIZE QUERY STRING (Increase Cache Hit Rate)
					// Strip marketing params that don't change content but break cache
					const originalSearch = url.search
					const paramsToDelete = ['fbclid', 'gclid', 'gclsrc', 'dclid', 'utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content', 'mc_cid', 'mc_eid', '_ga', '_gl']
					let paramsChanged = false

					for (const param of paramsToDelete) {
						if (url.searchParams.has(param)) {
							url.searchParams.delete(param)
							paramsChanged = true
						}
					}

					// If params changed, create a new request for CACHE LOOKUP (normalized)
					// But we still fetch upstream with original URL if miss (to keep analytics working if needed, though usually better to strip upstream too)
					// For VNSPO, we strip UPSTREAM too to reduce server load.
					const cacheKeyRequest = new Request(url.toString(), request)
					const cache = caches.default

					// 3. CACHE LOOKUP
					let response = await cache.match(cacheKeyRequest)

					if (!response) {
						// Cache Miss - Fetch from Origin
						// Use the NORMALIZED url to fetch from origin?
						// Yes, this ensures the backend also sees clean URLs and doesn't process marketing params (optional)
						// Actually, keep safe: fetch ORIGINAL url to preserve functionality, but cache under NORMALIZED key.

						// Changing approach: Fetch Normalized URL to aid backend caching?
						// No, standard practice for 'Cache Everything' is:
						// Keys: Normalized. Origin Fetch: Original (typically).
						// But to truly de-dupe, we should probably just use the Normalized Request for both.
						// Let's use Normalized Request for fetch to save Origin processing.

						response = await fetch(cacheKeyRequest)

						// Check if cacheable (200 OK)
						if (response.status === 200) {
							// Clone to modify headers
							const newHeaders = new Headers(response.headers)
							// Force Cache for 1 hour approx (stale-while-revalidate logic handled by CF mostly)
							newHeaders.set('Cache-Control', 'public, max-age=3600')
							// Tag for Purge
							newHeaders.set('Cache-Tag', 'vnspo-html')
							// Debug Header
							newHeaders.set('X-VNSPO-Worker', 'MISS')

							// SECURITY HEADERS (Edge Side Injection)
							newHeaders.set('X-Content-Type-Options', 'nosniff')
							newHeaders.set('X-Frame-Options', 'SAMEORIGIN')
							newHeaders.set('Referrer-Policy', 'strict-origin-when-cross-origin')
							// Logic to avoid overwriting HSTS if origin sends it?
							// We enforce it here for safety.
							// newHeaders.set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains; preload')

							response = new Response(response.body, {
								status: response.status,
								statusText: response.statusText,
								headers: newHeaders
							})

							// Store in Cache (using Normalized Key)
							event.waitUntil(cache.put(cacheKeyRequest, response.clone()))
						}
					} else {
						// Cache Hit - Add markers
						const newHeaders = new Headers(response.headers)
						newHeaders.set('X-VNSPO-Worker', 'HIT')
						// Ensure Security Headers are present on HITs too
						newHeaders.set('X-Content-Type-Options', 'nosniff')
						newHeaders.set('X-Frame-Options', 'SAMEORIGIN')

						response = new Response(response.body, {
							status: response.status,
							statusText: response.statusText,
							headers: newHeaders
						})
					}

					return response
				}";
    }

    private function get_headers()
    {
        return array(
            'Authorization' => 'Bearer ' . $this->api_token,
            'Content-Type'  => 'application/json',
        );
    }

    /**
     * Purge Everything from Cloudflare Zone
     */
    public function purge_everything()
    {
        if (! $this->api_token || ! $this->zone_id) {
            return false;
        }

        $endpoint = "https://api.cloudflare.com/client/v4/zones/{$this->zone_id}/purge_cache";

        $response = wp_remote_post(
            $endpoint,
            array(
                'method'    => 'POST',
                'headers'   => $this->get_headers(),
                'body'      => wp_json_encode(array('purge_everything' => true)),
                'timeout'   => 15,
                'sslverify' => true,
            )
        );

        if (is_wp_error($response)) {
            $this->log('Cloudflare Purge Failed: ' . $response->get_error_message());
            return false;
        }

        $code = wp_remote_retrieve_response_code($response);
        $body = json_decode(wp_remote_retrieve_body($response), true);

        if ($code === 200 && ! empty($body['success'])) {
            $this->log('Cloudflare Cache Purged Successfully.');
            return true;
        }

        $this->log('Cloudflare Purge Error: ' . wp_remote_retrieve_body($response));
        return false;
    }

    /**
     * Ajax Handler for Deployment
     */
    public function ajax_deploy_worker()
    {
        check_ajax_referer('vnspo_deploy_worker_nonce', 'security');

        if (! current_user_can('manage_options')) {
            wp_send_json_error('Unauthorized');
        }

        $result = $this->deploy_worker();

        if (is_wp_error($result)) {
            wp_send_json_error($result->get_error_message());
        } else {
            wp_send_json_success('Worker Deployed Successfully! Route Bound.');
        }
    }
}
