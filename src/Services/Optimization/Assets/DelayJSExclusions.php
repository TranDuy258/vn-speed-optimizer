<?php

namespace VNSPO\Services\Optimization\Assets;

if (! defined('ABSPATH')) {
	exit;
}

/**
 * DelayJSExclusions
 *
 * Comprehensive delay JS exclusion list for 3rd-party scripts.
 * Based on WP Rocket's dynamic-lists-delayjs.json with additional patterns.
 *
 * Covers:
 * - Google services (Analytics, Tag Manager, Ads, Fonts)
 * - Social media (Facebook, Twitter, LinkedIn, Pinterest, TikTok)
 * - Marketing (HubSpot, Mailchimp, Klaviyo, ConvertKit)
 * - Chat/Support (Intercom, Drift, Zendesk, Tidio, Crisp)
 * - CRM (Salesforce, Pipedrive, Zoho)
 * - Video (YouTube, Vimeo, Wistia, Cloudflare Stream)
 * - Comment systems (Disqus, Spot.IM, Livefyre)
 * - Cookie Consent (Cookiebot, OneTrust, TrustArc, CookieLaw)
 * - Payment gateways (Stripe, PayPal, Razorpay)
 * - Forms (Typeform, JotForm, Paperform, Formspree)
 * - Push notifications (OneSignal, PushCrew, PushEngage)
 * - A/B Testing (Optimizely, VWO, Google Optimize)
 * - Accessibility (AccessiBe, AudioEye, UserWay)
 * - Security (Sucuri, Wordfence, iThemes Security)
 * - Performance (Cloudflare Rocket Loader, imgix, Cloudinary)
 * - Ad networks (Google Ads, Facebook Pixel, Microsoft Ads)
 * - Tag managers (Tealium, Ensighten, Segment)
 * - Error tracking (Sentry, Bugsnag, TrackJS)
 * - Feedback (Hotjar, FullStory, Mouseflow)
 * - Live chat (LiveChat, Olark, Smartsupp)
 * - Social proof (Proof, ZenConvert, Sociable)
 *
 * @since 1.3.0
 */
class DelayJSExclusions {

	/**
	 * Categories of exclusion patterns
	 */
	const CATEGORY_GOOGLE     = 'google';
	const CATEGORY_SOCIAL     = 'social';
	const CATEGORY_MARKETING  = 'marketing';
	const CATEGORY_CHAT       = 'chat';
	const CATEGORY_CRM        = 'crm';
	const CATEGORY_VIDEO      = 'video';
	const CATEGORY_COMMENTS   = 'comments';
	const CATEGORY_COOKIES   = 'cookies';
	const CATEGORY_PAYMENT    = 'payment';
	const CATEGORY_FORMS      = 'forms';
	const CATEGORY_PUSH       = 'push';
	const CATEGORY_ABTEST     = 'abtest';
	const CATEGORY_ACCESS     = 'accessibility';
	const CATEGORY_SECURITY   = 'security';
	const CATEGORY_CDN        = 'cdn';
	const CATEGORY_ADS        = 'ads';
	const CATEGORY_TAGMGMT    = 'tagmgmt';
	const CATEGORY_ERROR      = 'error';
	const CATEGORY_FEEDBACK   = 'feedback';
	const CATEGORY_LIVECHAT   = 'livechat';
	const CATEGORY_SOCIALPROOF = 'socialproof';
	const CATEGORY_ALL        = 'all';

	/**
	 * Get all delay JS exclusion patterns
	 *
	 * @param string $category Filter by category (default: all)
	 * @return array
	 */
	public static function getPatterns($category = self::CATEGORY_ALL) {
		$patterns = self::buildPatterns();

		if ($category === self::CATEGORY_ALL) {
			return $patterns;
		}

		return array_filter($patterns, function ($pattern) use ($category) {
			return isset($pattern['category']) && $pattern['category'] === $category;
		});
	}

	/**
	 * Get all patterns as a flat array of handles/scripts
	 *
	 * @return array Handles and script patterns
	 */
	public static function getFlatList() {
		$flat = [];
		$patterns = self::buildPatterns();

		foreach ($patterns as $pattern) {
			if (! empty($pattern['handle'])) {
				$flat['handles'][] = $pattern['handle'];
			}
			if (! empty($pattern['pattern'])) {
				$flat['patterns'][] = $pattern['pattern'];
			}
			if (! empty($pattern['src_pattern'])) {
				$flat['src_patterns'][] = $pattern['src_pattern'];
			}
		}

		return $flat;
	}

	/**
	 * Check if a script should be excluded from delay
	 *
	 * @param string $handle Script handle
	 * @param string $src Script source URL
	 * @param string $category Optional category
	 * @return bool
	 */
	public static function shouldExclude($handle, $src = '', $category = self::CATEGORY_ALL) {
		$flat = self::getFlatList();

		// Check handle
		if (! empty($flat['handles']) && in_array($handle, $flat['handles'], true)) {
			return true;
		}

		// Check src pattern
		if (! empty($src)) {
			foreach ($flat['src_patterns'] as $pattern) {
				if (fnmatch($pattern, $src)) {
					return true;
				}
			}
		}

		return false;
	}

	/**
	 * Build all exclusion patterns
	 *
	 * @return array
	 */
	private static function buildPatterns() {
		return [

			// ========== GOOGLE SERVICES ==========
			[
				'name'     => 'Google Analytics (GA4)',
				'handle'   => 'google-analytics',
				'src_pattern' => '*google-analytics.com*',
				'category' => self::CATEGORY_GOOGLE,
			],
			[
				'name'     => 'Google Tag Manager',
				'handle'   => 'google-tag-manager',
				'src_pattern' => '*googletagmanager.com*',
				'category' => self::CATEGORY_GOOGLE,
			],
			[
				'name'     => 'Google Tag Manager (noscript)',
				'src_pattern' => '*googletagmanager.com/ns.html*',
				'category' => self::CATEGORY_GOOGLE,
			],
			[
				'name'     => 'Google Ads (conversion)',
				'src_pattern' => '*googleadservices.com*',
				'category' => self::CATEGORY_GOOGLE,
			],
			[
				'name'     => 'Google Ads (gtag)',
				'handle'   => 'google-ads',
				'src_pattern' => '*googletagmanager.com/*gtag*',
				'category' => self::CATEGORY_GOOGLE,
			],
			[
				'name'     => 'Google Fonts',
				'src_pattern' => '*fonts.googleapis.com*',
				'category' => self::CATEGORY_GOOGLE,
			],
			[
				'name'     => 'Google Maps',
				'src_pattern' => '*maps.googleapis.com*',
				'category' => self::CATEGORY_GOOGLE,
			],
			[
				'name'     => 'Google reCAPTCHA',
				'src_pattern' => '*recaptcha.net*',
				'category' => self::CATEGORY_GOOGLE,
			],
			[
				'name'     => 'Google Optimize',
				'src_pattern' => '*googleoptimize.com*',
				'category' => self::CATEGORY_GOOGLE,
			],
			[
				'name'     => 'Google Publisher Tag',
				'src_pattern' => '*googlesyndication.com*',
				'category' => self::CATEGORY_GOOGLE,
			],
			[
				'name'     => 'Google PageView',
				'handle'   => 'google-pageview',
				'category' => self::CATEGORY_GOOGLE,
			],
			[
				'name'     => 'Google Analytics Dashboard',
				'handle'   => 'gadwp-backend-script',
				'category' => self::CATEGORY_GOOGLE,
			],
			[
				'name'     => 'Google Analytics Frontend',
				'handle'   => 'gadwp-frontend-script',
				'category' => self::CATEGORY_GOOGLE,
			],
			[
				'name'     => 'MonsterInsights',
				'handle'   => 'monsterinsights-frontend-script',
				'category' => self::CATEGORY_GOOGLE,
			],
			[
				'name'     => 'MonsterInsights Backend',
				'handle'   => 'monsterinsights-backend-script',
				'category' => self::CATEGORY_GOOGLE,
			],
			[
				'name'     => 'GA Google Analytics',
				'handle'   => 'gag-plugin-script',
				'category' => self::CATEGORY_GOOGLE,
			],
			[
				'name'     => 'ExactMetrics',
				'handle'   => 'exactmetrics-frontend-script',
				'category' => self::CATEGORY_GOOGLE,
			],

			// ========== SOCIAL MEDIA ==========
			[
				'name'     => 'Facebook SDK',
				'src_pattern' => '*connect.facebook.net*',
				'category' => self::CATEGORY_SOCIAL,
			],
			[
				'name'     => 'Facebook Pixel',
				'src_pattern' => '*facebook.com/tr*',
				'category' => self::CATEGORY_SOCIAL,
			],
			[
				'name'     => 'Twitter Widgets',
				'src_pattern' => '*platform.twitter.com*',
				'category' => self::CATEGORY_SOCIAL,
			],
			[
				'name'     => 'LinkedIn Insight',
				'src_pattern' => '*snap.licdn.com*',
				'category' => self::CATEGORY_SOCIAL,
			],
			[
				'name'     => 'Pinterest Tag',
				'src_pattern' => '*pintrk.com*',
				'category' => self::CATEGORY_SOCIAL,
			],
			[
				'name'     => 'TikTok Pixel',
				'src_pattern' => '*tiktok.com*',
				'category' => self::CATEGORY_SOCIAL,
			],
			[
				'name'     => 'Instagram Embed',
				'src_pattern' => '*instagram.com/embed*',
				'category' => self::CATEGORY_SOCIAL,
			],
			[
				'name'     => 'ShareThis',
				'src_pattern' => '*sharethis.com*',
				'category' => self::CATEGORY_SOCIAL,
			],
			[
				'name'     => 'AddThis',
				'src_pattern' => '*addthis.com*',
				'category' => self::CATEGORY_SOCIAL,
			],
			[
				'name'     => 'WhatsApp Button',
				'src_pattern' => '*wa.me*',
				'category' => self::CATEGORY_SOCIAL,
			],
			[
				'name'     => 'Discord Widget',
				'src_pattern' => '*discord.com/widget*',
				'category' => self::CATEGORY_SOCIAL,
			],

			// ========== MARKETING ==========
			[
				'name'     => 'HubSpot Tracking',
				'src_pattern' => '*hs-scripts.com*',
				'category' => self::CATEGORY_MARKETING,
			],
			[
				'name'     => 'HubSpot Forms',
				'src_pattern' => '*hsforms.com*',
				'category' => self::CATEGORY_MARKETING,
			],
			[
				'name'     => 'Mailchimp',
				'handle'   => 'mailchimp-for-wordpress',
				'src_pattern' => '*mailchimp.com*',
				'category' => self::CATEGORY_MARKETING,
			],
			[
				'name'     => 'Mailchimp Embedded Form',
				'src_pattern' => '*downloads.mailchimp.com*',
				'category' => self::CATEGORY_MARKETING,
			],
			[
				'name'     => 'Klaviyo',
				'src_pattern' => '*klaviyo.com*',
				'category' => self::CATEGORY_MARKETING,
			],
			[
				'name'     => 'ConvertKit',
				'src_pattern' => '*convertkit.com*',
				'category' => self::CATEGORY_MARKETING,
			],
			[
				'name'     => 'ActiveCampaign',
				'src_pattern' => '*activecampaign.com*',
				'category' => self::CATEGORY_MARKETING,
			],
			[
				'name'     => 'GetResponse',
				'src_pattern' => '*getresponse.com*',
				'category' => self::CATEGORY_MARKETING,
			],
			[
				'name'     => 'AWeber',
				'src_pattern' => '*aweber.com*',
				'category' => self::CATEGORY_MARKETING,
			],
			[
				'name'     => 'SendGrid',
				'src_pattern' => '*sendgrid.net*',
				'category' => self::CATEGORY_MARKETING,
			],
			[
				'name'     => 'Omnisend',
				'src_pattern' => '*omnisend.com*',
				'category' => self::CATEGORY_MARKETING,
			],
			[
				'name'     => 'SmartrMail',
				'src_pattern' => '*smartrmail.com*',
				'category' => self::CATEGORY_MARKETING,
			],
			[
				'name'     => 'Dotdigital',
				'src_pattern' => '*dotdigital.com*',
				'category' => self::CATEGORY_MARKETING,
			],
			[
				'name'     => 'Sailthru',
				'src_pattern' => '*sailthru.com*',
				'category' => self::CATEGORY_MARKETING,
			],
			[
				'name'     => 'Koko Analytics',
				'handle'   => 'koko-analytics',
				'category' => self::CATEGORY_MARKETING,
			],
			[
				'name'     => 'Jetpack Stats',
				'handle'   => 'jquery-core',
				'category' => self::CATEGORY_MARKETING,
			],

			// ========== CHAT / SUPPORT ==========
			[
				'name'     => 'Intercom',
				'src_pattern' => '*intercom.io*',
				'category' => self::CATEGORY_CHAT,
			],
			[
				'name'     => 'Drift',
				'src_pattern' => '*driftt.com*',
				'category' => self::CATEGORY_CHAT,
			],
			[
				'name'     => 'Zendesk',
				'src_pattern' => '*zdassets.com*',
				'category' => self::CATEGORY_CHAT,
			],
			[
				'name'     => 'Tidio',
				'src_pattern' => '*tidio.co*',
				'category' => self::CATEGORY_CHAT,
			],
			[
				'name'     => 'Crisp',
				'src_pattern' => '*crisp.chat*',
				'category' => self::CATEGORY_CHAT,
			],
			[
				'name'     => 'Freshdesk',
				'src_pattern' => '*freshdesk.com*',
				'category' => self::CATEGORY_CHAT,
			],
			[
				'name'     => 'Help Scout',
				'src_pattern' => '*helpscout.net*',
				'category' => self::CATEGORY_CHAT,
			],
			[
				'name'     => 'Pure Chat',
				'src_pattern' => '*purechat.com*',
				'category' => self::CATEGORY_CHAT,
			],
			[
				'name'     => 'Chaport',
				'src_pattern' => '*chaport.com*',
				'category' => self::CATEGORY_CHAT,
			],
			[
				'name'     => 'JivoChat',
				'src_pattern' => '*jivochat.com*',
				'category' => self::CATEGORY_CHAT,
			],
			[
				'name'     => 'Tawk.to',
				'src_pattern' => '*tawk.to*',
				'category' => self::CATEGORY_CHAT,
			],
			[
				'name'     => 'Zoho SalesIQ',
				'src_pattern' => '*zoho.com/salesiq*',
				'category' => self::CATEGORY_CHAT,
			],
			[
				'name'     => 'Gorgias',
				'src_pattern' => '*gorgias.com*',
				'category' => self::CATEGORY_CHAT,
			],

			// ========== CRM ==========
			[
				'name'     => 'Salesforce',
				'src_pattern' => '*salesforce.com*',
				'category' => self::CATEGORY_CRM,
			],
			[
				'name'     => 'Pipedrive',
				'src_pattern' => '*pipedrive.com*',
				'category' => self::CATEGORY_CRM,
			],
			[
				'name'     => 'Zoho CRM',
				'src_pattern' => '*zoho.com*',
				'category' => self::CATEGORY_CRM,
			],
			[
				'name'     => 'HubSpot CRM',
				'src_pattern' => '*hsappstatic.net*',
				'category' => self::CATEGORY_CRM,
			],
			[
				'name'     => 'Freshsales',
				'src_pattern' => '*freshsales.io*',
				'category' => self::CATEGORY_CRM,
			],
			[
				'name'     => 'Insightly',
				'src_pattern' => '*insightly.com*',
				'category' => self::CATEGORY_CRM,
			],

			// ========== VIDEO ==========
			[
				'name'     => 'YouTube Embed',
				'pattern'  => '/<iframe[^>]*youtube.com[^\s>]*>/',
				'src_pattern' => '*youtube.com*',
				'category' => self::CATEGORY_VIDEO,
			],
			[
				'name'     => 'YouTube No-JS',
				'pattern'  => '/<noscript[^>]*>.*?youtube.com.*?<\/noscript>/s',
				'category' => self::CATEGORY_VIDEO,
			],
			[
				'name'     => 'Vimeo Embed',
				'src_pattern' => '*player.vimeo.com*',
				'category' => self::CATEGORY_VIDEO,
			],
			[
				'name'     => 'Vimeo Other',
				'src_pattern' => '*vimeo.com*',
				'category' => self::CATEGORY_VIDEO,
			],
			[
				'name'     => 'Wistia',
				'src_pattern' => '*wistia.com*',
				'category' => self::CATEGORY_VIDEO,
			],
			[
				'name'     => 'Cloudflare Stream',
				'src_pattern' => '*videodelivery.net*',
				'category' => self::CATEGORY_VIDEO,
			],
			[
				'name'     => 'Mux',
				'src_pattern' => '*mux.com*',
				'category' => self::CATEGORY_VIDEO,
			],
			[
				'name'     => 'Vidyard',
				'src_pattern' => '*vidyard.com*',
				'category' => self::CATEGORY_VIDEO,
			],
			[
				'name'     => 'Brightcove',
				'src_pattern' => '*brightcove.com*',
				'category' => self::CATEGORY_VIDEO,
			],
			[
				'name'     => 'Kaltura',
				'src_pattern' => '*kaltura.com*',
				'category' => self::CATEGORY_VIDEO,
			],
			[
				'name'     => 'Sprout Video',
				'src_pattern' => '*sproutvideo.com*',
				'category' => self::CATEGORY_VIDEO,
			],

			// ========== COMMENTS ==========
			[
				'name'     => 'Disqus',
				'src_pattern' => '*disqus.com*',
				'category' => self::CATEGORY_COMMENTS,
			],
			[
				'name'     => 'Spot.IM',
				'src_pattern' => '*spot.im*',
				'category' => self::CATEGORY_COMMENTS,
			],
			[
				'name'     => 'Livefyre',
				'src_pattern' => '*livefyre.com*',
				'category' => self::CATEGORY_COMMENTS,
			],
			[
				'name'     => 'GraphComment',
				'src_pattern' => '*graphcomment.com*',
				'category' => self::CATEGORY_COMMENTS,
			],
			[
				'name'     => 'Cactus Comments',
				'src_pattern' => '*cactus.chat*',
				'category' => self::CATEGORY_COMMENTS,
			],
			[
				'name'     => 'Remarkbox',
				'src_pattern' => '*remarkbox.com*',
				'category' => self::CATEGORY_COMMENTS,
			],
			[
				'name'     => 'Hashover',
				'src_pattern' => '*hashover.com*',
				'category' => self::CATEGORY_COMMENTS,
			],

			// ========== COOKIE CONSENT ==========
			[
				'name'     => 'Cookiebot',
				'src_pattern' => '*cookiebot.com*',
				'category' => self::CATEGORY_COOKIES,
			],
			[
				'name'     => 'OneTrust',
				'src_pattern' => '*onetrust.com*',
				'category' => self::CATEGORY_COOKIES,
			],
			[
				'name'     => 'TrustArc',
				'src_pattern' => '*truste.com*',
				'category' => self::CATEGORY_COOKIES,
			],
			[
				'name'     => 'CookieLaw Info',
				'src_pattern' => '*cookielaw.org*',
				'category' => self::CATEGORY_COOKIES,
			],
			[
				'name'     => 'GDPR Cookie Consent',
				'handle'   => 'gdpr-cookie-consent-js',
				'category' => self::CATEGORY_COOKIES,
			],
			[
				'name'     => 'Cookie Notice',
				'handle'   => 'cookie-notice-front',
				'category' => self::CATEGORY_COOKIES,
			],
			[
				'name'     => 'Complianz',
				'handle'   => 'cmplz-cookiebanner',
				'category' => self::CATEGORY_COOKIES,
			],
			[
				'name'     => 'Borlabs Cookie',
				'handle'   => 'borlabs-cookie',
				'category' => self::CATEGORY_COOKIES,
			],
			[
				'name'     => 'WP Cookie',
				'handle'   => 'cookie-law-info',
				'category' => self::CATEGORY_COOKIES,
			],
			[
				'name'     => 'CookiePro',
				'src_pattern' => '*cookiepro.com*',
				'category' => self::CATEGORY_COOKIES,
			],
			[
				'name'     => 'Usercentrics',
				'src_pattern' => '*usercentrics.eu*',
				'category' => self::CATEGORY_COOKIES,
			],

			// ========== PAYMENT ==========
			[
				'name'     => 'Stripe',
				'src_pattern' => '*stripe.com*',
				'category' => self::CATEGORY_PAYMENT,
			],
			[
				'name'     => 'PayPal',
				'src_pattern' => '*paypal.com*',
				'category' => self::CATEGORY_PAYMENT,
			],
			[
				'name'     => 'PayPal Checkout',
				'src_pattern' => '*paypalobjects.com*',
				'category' => self::CATEGORY_PAYMENT,
			],
			[
				'name'     => 'Razorpay',
				'src_pattern' => '*razorpay.com*',
				'category' => self::CATEGORY_PAYMENT,
			],
			[
				'name'     => 'Square',
				'src_pattern' => '*squareup.com*',
				'category' => self::CATEGORY_PAYMENT,
			],
			[
				'name'     => 'Braintree',
				'src_pattern' => '*braintreegateway.com*',
				'category' => self::CATEGORY_PAYMENT,
			],
			[
				'name'     => 'Mollie',
				'src_pattern' => '*mollie.com*',
				'category' => self::CATEGORY_PAYMENT,
			],
			[
				'name'     => 'Paddle',
				'src_pattern' => '*paddle.com*',
				'category' => self::CATEGORY_PAYMENT,
			],
			[
				'name'     => 'Gumroad',
				'src_pattern' => '*gumroad.com*',
				'category' => self::CATEGORY_PAYMENT,
			],
			[
				'name'     => 'LemonSqueezy',
				'src_pattern' => '*lemonsqueezy.com*',
				'category' => self::CATEGORY_PAYMENT,
			],
			[
				'name'     => 'WooCommerce PayPal',
				'handle'   => 'wc-paypal',
				'category' => self::CATEGORY_PAYMENT,
			],

			// ========== FORMS ==========
			[
				'name'     => 'Typeform',
				'src_pattern' => '*typeform.com*',
				'category' => self::CATEGORY_FORMS,
			],
			[
				'name'     => 'JotForm',
				'src_pattern' => '*jotform.com*',
				'category' => self::CATEGORY_FORMS,
			],
			[
				'name'     => 'Paperform',
				'src_pattern' => '*paperform.co*',
				'category' => self::CATEGORY_FORMS,
			],
			[
				'name'     => 'Formspree',
				'src_pattern' => '*formspree.io*',
				'category' => self::CATEGORY_FORMS,
			],
			[
				'name'     => 'Formstack',
				'src_pattern' => '*formstack.com*',
				'category' => self::CATEGORY_FORMS,
			],
			[
				'name'     => 'Wufoo',
				'src_pattern' => '*wufoo.com*',
				'category' => self::CATEGORY_FORMS,
			],
			[
				'name'     => 'Cognito Forms',
				'src_pattern' => '*cognitoforms.com*',
				'category' => self::CATEGORY_FORMS,
			],
			[
				'name'     => 'Tally',
				'src_pattern' => '*tally.so*',
				'category' => self::CATEGORY_FORMS,
			],
			[
				'name'     => 'Basin',
				'src_pattern' => '*usebasin.com*',
				'category' => self::CATEGORY_FORMS,
			],
			[
				'name'     => 'FormBackend',
				'src_pattern' => '*formbackend.com*',
				'category' => self::CATEGORY_FORMS,
			],
			[
				'name'     => 'GetWaitlist',
				'src_pattern' => '*getwaitlist.com*',
				'category' => self::CATEGORY_FORMS,
			],

			// ========== PUSH NOTIFICATIONS ==========
			[
				'name'     => 'OneSignal',
				'src_pattern' => '*onesignal.com*',
				'category' => self::CATEGORY_PUSH,
			],
			[
				'name'     => 'PushCrew',
				'src_pattern' => '*pushcrew.com*',
				'category' => self::CATEGORY_PUSH,
			],
			[
				'name'     => 'PushEngage',
				'src_pattern' => '*pushengage.com*',
				'category' => self::CATEGORY_PUSH,
			],
			[
				'name'     => 'Pushbullet',
				'src_pattern' => '*pushbullet.com*',
				'category' => self::CATEGORY_PUSH,
			],
			[
				'name'     => 'Airship',
				'src_pattern' => '*airship.com*',
				'category' => self::CATEGORY_PUSH,
			],
			[
				'name'     => 'WonderPush',
				'src_pattern' => '*wonderpush.com*',
				'category' => self::CATEGORY_PUSH,
			],

			// ========== A/B TESTING ==========
			[
				'name'     => 'Optimizely',
				'src_pattern' => '*optimizely.com*',
				'category' => self::CATEGORY_ABTEST,
			],
			[
				'name'     => 'VWO',
				'src_pattern' => '*visualwebsiteoptimizer.com*',
				'category' => self::CATEGORY_ABTEST,
			],
			[
				'name'     => 'Google Optimize',
				'src_pattern' => '*googleoptimize.com*',
				'category' => self::CATEGORY_ABTEST,
			],
			[
				'name'     => 'Convert',
				'src_pattern' => '*convert.com*',
				'category' => self::CATEGORY_ABTEST,
			],
			[
				'name'     => 'Omniconvert',
				'src_pattern' => '*omniconvert.com*',
				'category' => self::CATEGORY_ABTEST,
			],
			[
				'name'     => 'AB Tasty',
				'src_pattern' => '*abtasty.com*',
				'category' => self::CATEGORY_ABTEST,
			],
			[
				'name'     => 'Kameleoon',
				'src_pattern' => '*kameleoon.com*',
				'category' => self::CATEGORY_ABTEST,
			],

			// ========== ACCESSIBILITY ==========
			[
				'name'     => 'AccessiBe',
				'src_pattern' => '*accessibe.com*',
				'category' => self::CATEGORY_ACCESS,
			],
			[
				'name'     => 'AudioEye',
				'src_pattern' => '*audioeye.com*',
				'category' => self::CATEGORY_ACCESS,
			],
			[
				'name'     => 'UserWay',
				'src_pattern' => '*userway.org*',
				'category' => self::CATEGORY_ACCESS,
			],
			[
				'name'     => 'Tenon',
				'src_pattern' => '*tenon.io*',
				'category' => self::CATEGORY_ACCESS,
			],

			// ========== SECURITY ==========
			[
				'name'     => 'Sucuri',
				'src_pattern' => '*sucuri.net*',
				'category' => self::CATEGORY_SECURITY,
			],
			[
				'name'     => 'Wordfence',
				'handle'   => 'wordfence',
				'category' => self::CATEGORY_SECURITY,
			],
			[
				'name'     => 'iThemes Security',
				'handle'   => 'itsec',
				'category' => self::CATEGORY_SECURITY,
			],
			[
				'name'     => 'Defender',
				'handle'   => 'wpmudev-defender',
				'category' => self::CATEGORY_SECURITY,
			],
			[
				'name'     => 'All In One WP Security',
				'handle'   => 'aios-messages',
				'category' => self::CATEGORY_SECURITY,
			],
			[
				'name'     => 'Solid Security',
				'handle'   => 'solid-security',
				'category' => self::CATEGORY_SECURITY,
			],

			// ========== CDN / PERFORMANCE ==========
			[
				'name'     => 'Cloudflare Rocket Loader',
				'pattern'  => '/data-cfasync=["\']true["\']/',
				'category' => self::CATEGORY_CDN,
			],
			[
				'name'     => 'imgix',
				'src_pattern' => '*imgix.net*',
				'category' => self::CATEGORY_CDN,
			],
			[
				'name'     => 'Cloudinary',
				'src_pattern' => '*cloudinary.com*',
				'category' => self::CATEGORY_CDN,
			],
			[
				'name'     => 'Cloudflare Images',
				'src_pattern' => '*cloudflarestorage.com*',
				'category' => self::CATEGORY_CDN,
			],
			[
				'name'     => 'KeyCDN',
				'src_pattern' => '*keycdn.com*',
				'category' => self::CATEGORY_CDN,
			],
			[
				'name'     => 'Bunny Optimizer',
				'src_pattern' => '*bunny.net*',
				'category' => self::CATEGORY_CDN,
			],

			// ========== ADS ==========
			[
				'name'     => 'Google Publisher Tag',
				'pattern'  => '/googletag\.publisherside/',
				'category' => self::CATEGORY_ADS,
			],
			[
				'name'     => 'Microsoft Ads',
				'src_pattern' => '*bat.bing.com*',
				'category' => self::CATEGORY_ADS,
			],
			[
				'name'     => 'Taboola',
				'src_pattern' => '*taboola.com*',
				'category' => self::CATEGORY_ADS,
			],
			[
				'name'     => 'Outbrain',
				'src_pattern' => '*outbrain.com*',
				'category' => self::CATEGORY_ADS,
			],
			[
				'name'     => 'Criteo',
				'src_pattern' => '*criteo.com*',
				'category' => self::CATEGORY_ADS,
			],
			[
				'name'     => 'AdRoll',
				'src_pattern' => '*adroll.com*',
				'category' => self::CATEGORY_ADS,
			],
			[
				'name'     => 'Bing Ads UET',
				'src_pattern' => '*bing.com/bat.js*',
				'category' => self::CATEGORY_ADS,
			],
			[
				'name'     => 'Amazon Associates',
				'src_pattern' => '*amazon-adsystem.com*',
				'category' => self::CATEGORY_ADS,
			],
			[
				'name'     => 'Media.net',
				'src_pattern' => '*media.net*',
				'category' => self::CATEGORY_ADS,
			],
			[
				'name'     => 'AdSense',
				'handle'   => 'google-ads',
				'category' => self::CATEGORY_ADS,
			],
			[
				'name'     => 'Advanced Ads',
				'handle'   => 'advanced-ads',
				'category' => self::CATEGORY_ADS,
			],

			// ========== TAG MANAGEMENT ==========
			[
				'name'     => 'Tealium',
				'src_pattern' => '*tealium.com*',
				'category' => self::CATEGORY_TAGMGMT,
			],
			[
				'name'     => 'Ensighten',
				'src_pattern' => '*ensighten.com*',
				'category' => self::CATEGORY_TAGMGMT,
			],
			[
				'name'     => 'Segment',
				'src_pattern' => '*segment.com*',
				'category' => self::CATEGORY_TAGMGMT,
			],
			[
				'name'     => 'GTM (via noscript)',
				'pattern'  => '/<noscript[^>]*>.*?googletagmanager\.com.*?<\/noscript>/s',
				'category' => self::CATEGORY_TAGMGMT,
			],

			// ========== ERROR TRACKING ==========
			[
				'name'     => 'Sentry',
				'src_pattern' => '*sentry.io*',
				'category' => self::CATEGORY_ERROR,
			],
			[
				'name'     => 'Bugsnag',
				'src_pattern' => '*bugsnag.com*',
				'category' => self::CATEGORY_ERROR,
			],
			[
				'name'     => 'TrackJS',
				'src_pattern' => '*trackjs.com*',
				'category' => self::CATEGORY_ERROR,
			],
			[
				'name'     => 'LogRocket',
				'src_pattern' => '*logrocket.com*',
				'category' => self::CATEGORY_ERROR,
			],
			[
				'name'     => 'FullStory',
				'src_pattern' => '*fullstory.com*',
				'category' => self::CATEGORY_ERROR,
			],
			[
				'name'     => 'Hotjar',
				'src_pattern' => '*hotjar.com*',
				'category' => self::CATEGORY_ERROR,
			],
			[
				'name'     => 'Mouseflow',
				'src_pattern' => '*mouseflow.com*',
				'category' => self::CATEGORY_ERROR,
			],
			[
				'name'     => 'Smartlook',
				'src_pattern' => '*smartlook.com*',
				'category' => self::CATEGORY_ERROR,
			],

			// ========== FEEDBACK ==========
			[
				'name'     => 'Hotjar Analytics',
				'src_pattern' => '*hotjar.com*',
				'category' => self::CATEGORY_FEEDBACK,
			],
			[
				'name'     => 'FullStory Session Recording',
				'src_pattern' => '*fullstory.com*',
				'category' => self::CATEGORY_FEEDBACK,
			],
			[
				'name'     => 'Mouseflow Session Recording',
				'src_pattern' => '*mouseflow.com*',
				'category' => self::CATEGORY_FEEDBACK,
			],
			[
				'name'     => 'Canny',
				'src_pattern' => '*canny.io*',
				'category' => self::CATEGORY_FEEDBACK,
			],
			[
				'name'     => 'UserVoice',
				'src_pattern' => '*uservoice.com*',
				'category' => self::CATEGORY_FEEDBACK,
			],
			[
				'name'     => 'Trustpilot',
				'src_pattern' => '*trustpilot.com*',
				'category' => self::CATEGORY_FEEDBACK,
			],
			[
				'name'     => 'Reviews.io',
				'src_pattern' => '*reviews.io*',
				'category' => self::CATEGORY_FEEDBACK,
			],
			[
				'name'     => 'Resengo',
				'src_pattern' => '*resengo.com*',
				'category' => self::CATEGORY_FEEDBACK,
			],

			// ========== LIVE CHAT ==========
			[
				'name'     => 'LiveChat',
				'src_pattern' => '*livechat.com*',
				'category' => self::CATEGORY_LIVECHAT,
			],
			[
				'name'     => 'Olark',
				'src_pattern' => '*olark.com*',
				'category' => self::CATEGORY_LIVECHAT,
			],
			[
				'name'     => 'Smartsupp',
				'src_pattern' => '*smartsupp.com*',
				'category' => self::CATEGORY_LIVECHAT,
			],
			[
				'name'     => 'Comm100',
				'src_pattern' => '*comm100.com*',
				'category' => self::CATEGORY_LIVECHAT,
			],
			[
				'name'     => 'ClickDesk',
				'src_pattern' => '*clickdesk.com*',
				'category' => self::CATEGORY_LIVECHAT,
			],
			[
				'name'     => 'Provide Support',
				'src_pattern' => '*providesupport.com*',
				'category' => self::CATEGORY_LIVECHAT,
			],
			[
				'name'     => 'Chatra',
				'src_pattern' => '*chatra.com*',
				'category' => self::CATEGORY_LIVECHAT,
			],
			[
				'name'     => 'Crisp (alternative)',
				'src_pattern' => '*crisp.chat*',
				'category' => self::CATEGORY_LIVECHAT,
			],

			// ========== SOCIAL PROOF ==========
			[
				'name'     => 'Proof',
				'src_pattern' => '*useproof.com*',
				'category' => self::CATEGORY_SOCIALPROOF,
			],
			[
				'name'     => 'ZenConvert',
				'src_pattern' => '*zenconvert.com*',
				'category' => self::CATEGORY_SOCIALPROOF,
			],
			[
				'name'     => 'Sociable',
				'src_pattern' => '*sociable.io*',
				'category' => self::CATEGORY_SOCIALPROOF,
			],
			[
				'name'     => 'FOMO',
				'src_pattern' => '*fomo.com*',
				'category' => self::CATEGORY_SOCIALPROOF,
			],
			[
				'name'     => 'ProveSource',
				'src_pattern' => '*provesource.com*',
				'category' => self::CATEGORY_SOCIALPROOF,
			],
			[
				'name'     => 'Nudge',
				'src_pattern' => '*nudge.sh*',
				'category' => self::CATEGORY_SOCIALPROOF,
			],
			[
				'name'     => 'Trust psychology',
				'src_pattern' => '*trust.lpages.co*',
				'category' => self::CATEGORY_SOCIALPROOF,
			],
		];
	}

	/**
	 * Get category list with counts
	 *
	 * @return array
	 */
	public static function getCategoriesWithCounts() {
		$patterns = self::buildPatterns();
		$categories = [];

		foreach ($patterns as $pattern) {
			$cat = $pattern['category'] ?? 'other';
			if (! isset($categories[$cat])) {
				$categories[$cat] = 0;
			}
			$categories[$cat]++;
		}

		$total = count($patterns);

		return [
			'total'  => $total,
			'cats'   => $categories,
		];
	}

	/**
	 * Get JSON-serializable pattern list
	 *
	 * @return array
	 */
	public static function getPatternsJSON() {
		$patterns = self::buildPatterns();
		$result = [];

		foreach ($patterns as $p) {
			$result[] = [
				'name'   => $p['name'],
				'pattern' => $p['src_pattern'] ?? '',
				'handle' => $p['handle'] ?? '',
				'category' => $p['category'],
			];
		}

		return $result;
	}
}
