<?php

namespace VNSPO\Services\SEO;

defined( 'ABSPATH' ) || exit;

use VNSPO\Services\LicenseManager;

class InstantIndexing {

	protected $is_pro;
	protected $api_endpoint = 'https://edge.vn-nexus.com/api/v1/seo/index';

	public function __construct() {
		$this->is_pro = LicenseManager::is_pro();

		// Hook into post status transitions
		add_action( 'transition_post_status', array( $this, 'handlePostStatusChange' ), 10, 3 );
	}

	/**
	 * Handle post status status transitions.
	 *
	 * @param string   $new_status New post status.
	 * @param string   $old_status Old post status.
	 * @param \WP_Post $post       Post object.
	 */
	public function handlePostStatusChange( $new_status, $old_status, $post ) {
		// Feature requires PRO license
		if ( ! $this->is_pro ) {
			return;
		}

		// Check if feature is enabled in options
		$options = get_option( 'vnspo_options' );
		if ( empty( $options['instant_indexing'] ) ) {
			return;
		}

		// We care about posts moving to 'publish' status
		// Ignoring updates to already published posts?
		// "Instant Indexing" usually implies notifying on new content or updates.
		// Let's allow updates: $new_status === 'publish'
		if ( 'publish' !== $new_status ) {
			return;
		}

		// Allow filtering of supported post types
		$supported_types = apply_filters( 'vnspo_instant_indexing_types', array( 'post', 'page', 'product' ) );
		if ( ! in_array( $post->post_type, $supported_types, true ) ) {
			return;
		}

		$permalink = get_permalink( $post->ID );
		if ( $permalink ) {
			$this->pingCloud( $permalink, $new_status === $old_status ? 'update' : 'publish' );
		}
	}

	/**
	 * Send the URL to the Cloud Indexing API.
	 *
	 * @param string $url    The URL to index.
	 * @param string $action 'publish' or 'update'.
	 */
	protected function pingCloud( $url, $action ) {
		$license_key = get_option( 'vnspo_license_key', '' ); // Assuming stored here

		// Prepare payload
		$body = array(
			'url'    => $url,
			'action' => $action,
			'site'   => home_url(),
		);

		// Non-blocking request to avoid slowing down the dashboard
		wp_remote_post(
			$this->api_endpoint,
			array(
				'method'    => 'POST',
				'blocking'  => false,
				'body'      => wp_json_encode( $body ),
				'headers'   => array(
					'Content-Type'  => 'application/json',
					'Authorization' => 'Bearer ' . $license_key,
					'User-Agent'    => 'VNSPO/' . VNSPO_VERSION . '; ' . home_url(),
				),
				'timeout'   => 5,
				'sslverify' => true, // Security First
			)
		);
	}
}
