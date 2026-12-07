<?php

namespace VNSPO\Services\Integration;

defined('ABSPATH') || exit;

/**
 * AloNet service link for administrators.
 *
 * The WordPress.org build opens AloNet as a separate service instead of
 * embedding a remote administration interface in an iframe.
 */
class AloNetClient
{
	public function render()
	{
		$url = 'https://alonet.vn-nexus.com/';

		return '<section class="vnspeed-alonet-workspace" aria-labelledby="vnspeed-alonet-title">'
			. '<div class="vnspo-card"><div class="vnspo-card-header"><h2 id="vnspeed-alonet-title">'
			. \esc_html(__('AloNet administrator workspace', 'vn-speed-optimizer'))
			. '</h2></div><div class="vnspo-card-body"><p>'
			. \esc_html(__('Open AloNet in a separate tab to sign in and access your authorized administrator Matrix rooms. WordPress does not embed the AloNet interface or receive Matrix messages or session keys.', 'vn-speed-optimizer'))
			. '</p><p><a class="button button-primary" target="_blank" rel="noopener noreferrer nofollow" href="'
			. \esc_url($url)
			. '">' . \esc_html(__('Open AloNet', 'vn-speed-optimizer')) . '</a></p></div></div></section>';
	}
}
