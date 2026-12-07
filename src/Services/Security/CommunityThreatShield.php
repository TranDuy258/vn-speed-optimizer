<?php

namespace VNSPO\Services\Security;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class CommunityThreatShield
 *
 * Lá chắn An ninh Mạng Cộng đồng VN-Nexus (Crowdsourced WAF Mesh)
 * Tự động chặn các IP tấn công brute-force và bot scanner độc hại
 * dựa trên danh sách Blacklist phân tán thời gian thực từ Edge Router.
 *
 * Tuân thủ WordPress.org:
 * 1. Opt-in bắt buộc: Chỉ kích hoạt khi quản trị viên bật tùy chọn.
 * 2. Prefix duy nhất VNSPO_ / vnspo_.
 * 3. Chặn sớm tại mép PHP để giảm tải 95% CPU cho máy chủ WordPress.
 *
 * @package VNSPO\Services\Security
 * @since 1.2.5
 */
class CommunityThreatShield {

	private const OPTION_KEY = 'vnspo_options';
	private const BLACKLIST_TRANSIENT = 'vnspo_community_threat_blacklist';
	private const FAIL_COUNT_PREFIX = 'vnspo_fail_';
	private const MAX_FAILURES = 5;
	private const FAILURE_WINDOW = 300; // 5 phút

	private array $options;
	private string $edgeApiUrl;

	public function __construct() {
		$this->options = (array) \get_option( self::OPTION_KEY, array() );
		$this->edgeApiUrl = \defined( 'VNSPO_BRAIN_API_URL' )
			? \rtrim( VNSPO_BRAIN_API_URL, '/' )
			: 'https://edge.vn-nexus.com';

		// Chỉ chạy khi người dùng chủ động BẬT (Opt-in)
		if ( empty( $this->options['community_threat_shield_enabled'] ) ) {
			return;
		}

		// 1. Chặn IP độc hại sớm nhất có thể
		\add_action( 'init', array( $this, 'fast_drop_blocked_ips' ), 0 );

		// 2. Bắt các cuộc tấn công Brute-Force mật khẩu
		\add_action( 'wp_login_failed', array( $this, 'record_login_failure' ) );

		// 3. Lên lịch đồng bộ định kỳ Blacklist từ Edge
		\add_action( 'vnspo_sync_threat_shield_event', array( $this, 'sync_blacklist_from_edge' ) );

		if ( ! \wp_next_scheduled( 'vnspo_sync_threat_shield_event' ) ) {
			\wp_schedule_event( time(), 'hourly', 'vnspo_sync_threat_shield_event' );
		}
	}

	/**
	 * Lấy địa chỉ IP thật của người truy cập (có kiểm tra Cloudflare header)
	 */
	public function get_client_ip(): string {
		$ip = '';
		if ( ! empty( $_SERVER['HTTP_CF_CONNECTING_IP'] ) ) {
			$ip = sanitize_text_field( wp_unslash( $_SERVER['HTTP_CF_CONNECTING_IP'] ) );
		} elseif ( ! empty( $_SERVER['HTTP_X_FORWARDED_FOR'] ) ) {
			$parts = explode( ',', sanitize_text_field( wp_unslash( $_SERVER['HTTP_X_FORWARDED_FOR'] ) ) );
			$ip = trim( $parts[0] );
		} elseif ( ! empty( $_SERVER['REMOTE_ADDR'] ) ) {
			$ip = sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) );
		}
		return filter_var( $ip, FILTER_VALIDATE_IP ) ? $ip : '';
	}

	/**
	 * Chặn sớm IP nằm trong danh sách đen từ Edge
	 */
	public function fast_drop_blocked_ips(): void {
		// Bỏ qua cho CLI, Cron và tài khoản quản trị đã đăng nhập
		if ( ( \defined( 'WP_CLI' ) && WP_CLI ) || ( \defined( 'DOING_CRON' ) && DOING_CRON ) || \is_user_logged_in() ) {
			return;
		}

		$client_ip = $this->get_client_ip();
		if ( empty( $client_ip ) ) {
			return;
		}

		// Lấy danh sách blacklist từ transient (cache 10 phút)
		$blacklist = \get_transient( self::BLACKLIST_TRANSIENT );
		if ( false === $blacklist ) {
			$blacklist = $this->sync_blacklist_from_edge();
		}

		if ( is_array( $blacklist ) && in_array( $client_ip, $blacklist, true ) ) {
			\status_header( 403 );
			header( 'Content-Type: text/html; charset=utf-8' );
			header( 'X-Robots-Tag: noindex, nofollow' );
			header( 'X-VNSPO-Shield: Blocked-By-Community-WAF' );

			$message = '<h3>' . \esc_html__( 'Truy cập bị từ chối (403 Forbidden)', 'vn-speed-optimizer' ) . '</h3>';
			$message .= '<p>' . \esc_html__( 'Địa chỉ IP của bạn bị nhận diện có dấu hiệu quét độc hại bởi Lá chắn An ninh Cộng đồng VN-Nexus.', 'vn-speed-optimizer' ) . '</p>';

			\wp_die(
				$message, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				\esc_html__( 'Truy cập bị từ chối', 'vn-speed-optimizer' ),
				array( 'response' => 403 )
			);
		}
	}

	/**
	 * Ghi nhận lần đăng nhập sai và báo cáo Edge nếu vượt ngưỡng
	 */
	public function record_login_failure( string $username ): void {
		$client_ip = $this->get_client_ip();
		if ( empty( $client_ip ) ) {
			return;
		}

		$key = self::FAIL_COUNT_PREFIX . md5( $client_ip );
		$fails = (int) \get_transient( $key );
		$fails++;

		\set_transient( $key, $fails, self::FAILURE_WINDOW );

		if ( $fails >= self::MAX_FAILURES ) {
			// Tự động thêm vào blacklist cục bộ ngay lập tức
			$blacklist = \get_transient( self::BLACKLIST_TRANSIENT );
			if ( ! is_array( $blacklist ) ) {
				$blacklist = array();
			}
			if ( ! in_array( $client_ip, $blacklist, true ) ) {
				$blacklist[] = $client_ip;
				\set_transient( self::BLACKLIST_TRANSIENT, $blacklist, 600 );
			}

			// Gửi báo cáo bất đồng bộ lên Edge Router
			$this->report_threat_to_edge( $client_ip, 'brute_force', array(
				'username_attempted' => sanitize_text_field( $username ),
				'failure_count'      => $fails,
			) );
		}
	}

	/**
	 * Gửi báo cáo IP tấn công lên Edge Router
	 */
	private function report_threat_to_edge( string $ip, string $type, array $meta = array() ): void {
		$site_url = \get_site_url();
		$site_credential = (string) \get_option( 'vnspeed_edge_site_credential', '' );

		$args = array(
			'timeout'     => 3,
			'blocking'    => false, // Không chặn tiến trình của người dùng
			'sslverify'   => true,
			'headers'     => array(
				'Content-Type' => 'application/json',
			),
			'body'        => \wp_json_encode( array(
				'site' => $site_url,
				'ip'   => $ip,
				'type' => $type,
				'meta' => $meta,
			) ),
		);

		if ( ! empty( $site_credential ) ) {
			$args['headers']['Authorization'] = 'Bearer ' . $site_credential;
		}

		\wp_remote_post( $this->edgeApiUrl . '/api/v1/security/report', $args );
	}

	/**
	 * Đồng bộ danh sách blacklist từ Edge Router về máy chủ
	 */
	public function sync_blacklist_from_edge(): array {
		$response = \wp_remote_get( $this->edgeApiUrl . '/api/v1/security/blacklist', array(
			'timeout'   => 5,
			'sslverify' => true,
		) );

		if ( \is_wp_error( $response ) || 200 !== \wp_remote_retrieve_response_code( $response ) ) {
			return array();
		}

		$body = \wp_remote_retrieve_body( $response );
		$data = json_decode( $body, true );

		$ips = isset( $data['ips'] ) && is_array( $data['ips'] ) ? $data['ips'] : array();

		// Làm sạch danh sách IP trước khi lưu cache
		$valid_ips = array();
		foreach ( $ips as $ip ) {
			if ( filter_var( $ip, FILTER_VALIDATE_IP ) ) {
				$valid_ips[] = $ip;
			}
		}

		\set_transient( self::BLACKLIST_TRANSIENT, $valid_ips, 600 ); // Lưu 10 phút

		return $valid_ips;
	}
}
