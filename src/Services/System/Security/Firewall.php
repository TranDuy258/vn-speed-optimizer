<?php namespace VNSPO\Services\System\Security;
 if ( ! defined( 'ABSPATH' ) ) {
 exit;
 }
 /** * Lightweight request firewall. * * CHANGES (P1 #8, #9): * - Hook moved from `init` → `send_headers` so cached pages bypass this path. * - Trust-proxy: forwarded headers honoured ONLY when REMOTE_ADDR is in the * list of trusted proxies (Cloudflare ranges by default). Prevents header * spoofing bypass. * - Uses persistent object cache when available, falls back to transients. */
 class Firewall {
 /** @var int Requests per window. */
 private $limit = 300;
 /** @var int Window in seconds. */
 private $window = 60;
 public function __construct() {
 \add_action( 'send_headers', array( $this, 'checkGlobalRateLimit' ), 1 );
 }
 public function checkGlobalRateLimit() {
 if ( \is_admin() || \is_user_logged_in() ) {
 return;
 }
 $ip = $this->getIP();
 $hash = md5( $ip . \wp_salt( 'auth' ) );
 $key = 'vnspo_rl_' . $hash;
 if ( function_exists( 'wp_using_ext_object_cache' ) && \wp_using_ext_object_cache() ) {
 $requests = (int) \wp_cache_get( $key, 'vnspo_rl' );
 if ( $requests > $this->limit ) {
 $this->blockRequest();
 }
 \wp_cache_set( $key, $requests + 1, 'vnspo_rl', $this->window );
 return;
 }
 $requests = (int) \get_transient( $key );
 if ( $requests > $this->limit ) {
 $this->blockRequest();
 }
 \set_transient( $key, $requests + 1, $this->window );
 }
 private function blockRequest() {
 \status_header( 429 );
 \header( 'Retry-After: 60' );
 die( '<h1>429 Too Many Requests</h1><p>You have exceeded the rate limit. Please try again later.</p>' );
 }
 /** * Resolve client IP safely. * * SECURITY (P1 #9): forwarded headers are only accepted when the direct * peer (REMOTE_ADDR) is a trusted proxy. Otherwise an attacker could * bypass the rate limit by rotating fake HTTP_CLIENT_IP values. */
 private function getIP() {
 $remote = isset( $_SERVER['REMOTE_ADDR'] ) ? \sanitize_text_field( \wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '127.0.0.1';
 if ( ! $this->isTrustedProxy( $remote ) ) {
 return $remote;
 }
 if ( ! empty( $_SERVER['HTTP_CF_CONNECTING_IP'] ) ) {
 return \sanitize_text_field( \wp_unslash( $_SERVER['HTTP_CF_CONNECTING_IP'] ) );
 }
 if ( ! empty( $_SERVER['HTTP_X_FORWARDED_FOR'] ) ) {
 $forwarded = explode( ',', \sanitize_text_field( \wp_unslash( $_SERVER['HTTP_X_FORWARDED_FOR'] ) ) );
 return trim( $forwarded[0] );
 }
 return $remote;
 }
 /** * Trusted reverse-proxy check. Admins can override via filter. * Defaults to Cloudflare IPv4 ranges. */
 private function isTrustedProxy( $ip ) {
 $cidrs = \apply_filters( 'vnspo_trusted_proxies', array( '173.245.48.0/20', '103.21.244.0/22', '103.22.200.0/22', '103.31.4.0/22', '141.101.64.0/18', '108.162.192.0/18', '190.93.240.0/20', '188.114.96.0/20', '197.234.240.0/22', '198.41.128.0/17', '162.158.0.0/15', '104.16.0.0/13', '104.24.0.0/14', '172.64.0.0/13', '131.0.72.0/22', ) );
 foreach ( $cidrs as $cidr ) {
 if ( $this->ipInCidr( $ip, $cidr ) ) {
 return true;
 }
 }
 return false;
 }
 private function ipInCidr( $ip, $cidr ) {
 if ( false === strpos( $cidr, '/' ) ) {
 return $ip === $cidr;
 }
 list( $subnet, $bits ) = explode( '/', $cidr );
 $ip_long = ip2long( $ip );
 $subnet_long = ip2long( $subnet );
 if ( false === $ip_long || false === $subnet_long ) {
 return false;
 }
 $mask = -1 << ( 32 - (int) $bits );
 return ( $ip_long & $mask ) === ( $subnet_long & $mask );
 }
 }
 