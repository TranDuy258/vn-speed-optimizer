<?php

namespace VNSPO\Services;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class InstantTouch
 *
 * Implements "Just-in-Time" preloading using a lightweight script.
 * Preloads URLs on hover (desktop) or touchstart (mobile) to make navigation feel instant.
 *
 * @package VNSPO\Services
 * @since 1.3.0
 */
class InstantTouch {

	public function __construct() {
		$options = \get_option( 'vnspo_options', array() );

		// Default: Disabled (User must opt-in)
		if ( empty( $options['instant_touch'] ) ) {
			return;
		}

		\add_action( 'wp_footer', array( $this, 'inject_script' ), 9999 );
	}

	/**
	 * Inject inline JS (avoid HTTP request for 1KB script)
	 */
	public function inject_script() {
		// Logic adapted from instant.page (MIT)
		// Checks for 'whitelisted' links or all internal links
		// We use a simplified version for stability
		?>
		<script>
			/*! instant.page v5.2.0 - (c) 2019-2023 Alexandre Dieulot - https://instant.page/license */
			let t, e;
			const n = new Set,
				o = document.createElement("link"),
				s = o.relList && o.relList.supports && o.relList.supports("prefetch") && window.IntersectionObserver && "isInputPending" in navigator;
			const d = "instantallowquerystring" in document.body.dataset,
				a = "instantallowexternal" in document.body.dataset,
				l = "instantwhitelist" in document.body.dataset,
				c = "instantmousedown" in document.body.dataset,
				i = "instantviewport" in document.body.dataset;
			let r = 65,
				u = !1,
				f = !1,
				m = !1;
			if (s) {
				const e = {
						capture: !0,
						passive: !0
					},
					o = {
						passive: !0
					};
				if (i) {
					let t;
					document.body.addEventListener("touchstart", (() => {
						t = performance.now()
					}), e), document.body.addEventListener("touchend", (e => {
						if (performance.now() - t > 500) return;
						e.preventDefault(), h(e.target)
					}), e)
				} else document.body.addEventListener("touchstart", p, e);
				document.body.addEventListener("mouseover", v, e), c ? document.body.addEventListener("mousedown", b, e) : document.body.addEventListener("mousedown", w, e), l && document.body.addEventListener("touchstart", q, e), d && document.body.addEventListener("touchstart", y, e), a && document.body.addEventListener("touchstart", k, e)
			}

			function v(n) {
				if (Date.now() - m < 1111) return;
				const o = n.target.closest("a");
				o && h(o) && (o.addEventListener("mouseout", g, {
					passive: !0
				}), e = setTimeout((() => {
					h(o) && (t = o, L())
				}), r))
			}

			function p(n) {
				const o = n.target.closest("a");
				o && h(o) && (o.addEventListener("mouseout", g, {
					passive: !0
				}), e = setTimeout((() => {
					h(o) && (t = o, L())
				}), r))
			}

			function w(n) {
				const o = n.target.closest("a");
				o && h(o) && (o.addEventListener("mouseout", g, {
					passive: !0
				}), t = o, L())
			}

			function b(n) {
				const o = n.target.closest("a");
				o && h(o) && (t = o, L())
			}

			function g(n) {
				n.relatedTarget && n.target.closest("a") == n.relatedTarget.closest("a") || t && (clearTimeout(e), t = void 0)
			}

			function h(t) {
				if (t.origin != location.origin && !a || !["http:", "https:"].includes(t.protocol) || "http:" == t.protocol && "https:" == location.protocol || !d && t.search && !t.search.startsWith("?") && !t.search.includes("?")) return !1;
				if (t.hash && t.pathname + t.search == location.pathname + location.search || n.has(t.href)) return !1;
				if (l && !t.dataset.instant) return !1;
				return !0
			}

			function L() {
				if (t.href) {
					const e = document.createElement("link");
					e.rel = "prefetch", e.href = t.href, document.head.appendChild(e), n.add(t.href)
				}
			}

			function q(n) {
				const o = n.target.closest("a");
				o && o.dataset.instant && (t = o, L())
			}

			function y(n) {
				const o = n.target.closest("a");
				o && o.search && (t = o, L())
			}

			function k(n) {
				const o = n.target.closest("a");
				o && o.origin != location.origin && (t = o, L())
			}
		</script>
		<?php
	}
}
