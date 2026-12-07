<?php

namespace VNSPO\Services\Optimization\System;

use VNSPO\Services\Optimization\Cache\CacheQueryPolicy;
use VNSPO\Services\Optimization\Cache\PageCacheCompatibility;

if (! defined('ABSPATH')) {
	exit;
}

/**
 * HtaccessManager
 *
 * Generates and manages .htaccess rules for server-level optimizations:
 * - Gzip/Deflate compression
 * - Browser cache (Expires headers)
 * - ETag removal
 * - WebP browser detection
 * - Mobile rewrite conditions
 * - SSL rewrite conditions
 * - CORS headers for web fonts
 * - Cache-Control headers for static assets
 *
 * VNSPO server-level .htaccess rule generator and block manager.
 *
 * @since 1.3.0
 */
class HtaccessManager {

	/**
	 * Marker comment for VNSPO-managed .htaccess block preservation
	 */
	const MARKER_START = '# BEGIN VNSPO';
	const MARKER_END   = '# END VNSPO';

	/**
	 * Singleton instance
	 */
	private static $instance;

	/**
	 * Cached rules
	 */
	private $rules = '';

	/**
	 * Register the narrow lifecycle hooks needed to keep server rules in sync.
	 */
	public function __construct() {
		if (function_exists('add_action')) {
			add_action('admin_init', array($this, 'syncVersionedRules'), 20);
			add_action('update_option_vnspo_options', array($this, 'syncRules'), 20, 0);
		}
	}

	/**
	 * Install rules once for existing sites when this lifecycle contract changes.
	 *
	 * @return bool
	 */
	public function syncVersionedRules() {
		$rules_version = 'server-cache-v4';
		if (function_exists('get_option') && $rules_version === get_option('vnspo_htaccess_rules_version', '')) {
			return true;
		}

		return $this->syncRules();
	}

	/**
	 * Regenerate managed rules and remember the version only after a successful write.
	 *
	 * @return bool
	 */
	public function syncRules() {
		if (! $this->flush()) {
			return false;
		}

		if (function_exists('update_option')) {
			update_option('vnspo_htaccess_rules_version', 'server-cache-v4', false);
		}

		return true;
	}

	/**
	 * Get singleton instance
	 */
	public static function getInstance() {
		if (null === self::$instance) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Generate all htaccess rules
	 *
	 * @return string
	 */
	public function generateAllRules() {
		if (! empty($this->rules)) {
			return $this->rules;
		}

		$options = $this->getOptions();
		$lines   = [];

		$lines[] = self::MARKER_START;

		// 1. Charset
		$charset = $this->generateCharset();
		if ($charset) {
			$lines[] = $charset;
		}

		// 2. ETag removal
		$etag = $this->generateEtag();
		if ($etag) {
			$lines[] = $etag;
		}

		// 3. Web fonts CORS
		$fonts = $this->generateWebFontsCORS();
		if ($fonts) {
			$lines[] = $fonts;
		}

		// 4. Cache-Control + Powered-By headers
		$filesMatch = $this->generateFilesMatch();
		if ($filesMatch) {
			$lines[] = $filesMatch;
		}

		// 5. Expires headers
		$expires = $this->generateExpires();
		if ($expires) {
			$lines[] = $expires;
		}

		// 6. Gzip compression
		$deflate = $this->generateDeflate();
		if ($deflate) {
			$lines[] = $deflate;
		}

		// 7. ModRewrite cache serving (Apache and LiteSpeed)
		if ($options['page_cache'] && ! is_multisite()) {
			$rewrite = $this->generateModRewrite();
			if ($rewrite) {
				$lines[] = $rewrite;
			}
		}

		$lines[] = self::MARKER_END;

		$this->rules = implode("\n", $lines);
		return $this->rules;
	}

	/**
	 * Get options from config
	 */
	private function getOptions() {
		$defaults = [
			'page_cache'           => 1,
			'browser_cache'        => 1,
			'gzip_compression'     => 1,
			'cache_mobile'         => 0,
			'cache_webp'           => 0,
			'cdn_enabled'          => 0,
			'htaccess_etags'       => 1,
			'htaccess_expires'     => 1,
			'htaccess_deflate'     => 1,
			'htaccess_cors'       => 1,
			'cache_ssl'            => is_ssl() ? 1 : 0,
		];
		$options = get_option('vnspo_options', []);
		return wp_parse_args($options, $defaults);
	}

	/**
	 * Generate charset rules
	 */
	private function generateCharset() {
		$charset = preg_replace('/[^a-zA-Z0-9_\-\.:]+/', '', get_bloginfo('charset', 'display'));

		if (empty($charset)) {
			return '';
		}

		$rules  = "# Use $charset encoding for anything served text/plain or text/html\n";
		$rules .= "AddDefaultCharset $charset\n";
		$rules .= "# Force $charset for a number of file formats\n";
		$rules .= "<IfModule mod_mime.c>\n";
		$rules .= "\tAddCharset $charset .atom .css .js .json .rss .vtt .xml\n";
		$rules .= "</IfModule>\n";

		return $rules;
	}

	/**
	 * Generate ETag removal rules
	 */
	private function generateEtag() {
		if (! $this->supportsModRewrite()) {
			return '';
		}

		$rules  = "# FileETag None is not enough for every server.\n";
		$rules .= "<IfModule mod_headers.c>\n";
		$rules .= "Header unset ETag\n";
		$rules .= "</IfModule>\n";
		$rules .= "# Since we're sending far-future expires, we don't need ETags for static content.\n";
		$rules .= "FileETag None\n";

		return $rules;
	}

	/**
	 * Generate CORS headers for web fonts (when CDN enabled)
	 */
	private function generateWebFontsCORS() {
		$options = $this->getOptions();
		if (! $options['cdn_enabled']) {
			return '';
		}

		$rules  = "# Send CORS headers if browsers request them; enabled by default for images.\n";
		$rules .= "<IfModule mod_setenvif.c>\n";
		$rules .= "<IfModule mod_headers.c>\n";
		$rules .= "<FilesMatch \"\\.(avifs?|cur|gif|png|jpe?g|svgz?|ico|webp)$\">\n";
		$rules .= "SetEnvIf Origin \":\" IS_CORS\n";
		$rules .= "Header set Access-Control-Allow-Origin \"*\" env=IS_CORS\n";
		$rules .= "</FilesMatch>\n";
		$rules .= "</IfModule>\n";
		$rules .= "</IfModule>\n";
		$rules .= "\n";
		$rules .= "# Allow access to web fonts from all domains.\n";
		$rules .= "<FilesMatch \"\\.(eot|otf|tt[cf]|woff2?)$\">\n";
		$rules .= "<IfModule mod_headers.c>\n";
		$rules .= "Header set Access-Control-Allow-Origin \"*\"\n";
		$rules .= "</IfModule>\n";
		$rules .= "</FilesMatch>\n";

		return $rules;
	}

	/**
	 * Generate Cache-Control headers via FilesMatch
	 */
	private function generateFilesMatch() {
		if (! $this->isApache()) {
			return '';
		}

		$version = defined('VNSPO_VERSION') ? VNSPO_VERSION : (defined('VNSPEED_VERSION') ? VNSPEED_VERSION : '1.2.2');

		$rules  = "<IfModule mod_alias.c>\n";
		$rules .= "\t<FilesMatch \"\\.(html|htm|rtf|rtx|txt|xsd|xsl|xml)$\">\n";
		$rules .= "\t\t<IfModule mod_headers.c>\n";
		$rules .= "\t\t\tHeader set X-Powered-By \"VNSPO/{$version}\"\n";
		$rules .= "\t\t\tHeader unset Pragma\n";
		$rules .= "\t\t\tHeader unset Last-Modified\n";
		$rules .= "\t\t</IfModule>\n";
		$rules .= "\t</FilesMatch>\n";
		$rules .= "\n";
		$rules .= "\t<FilesMatch \"\\.(css|htc|js|asf|asx|wax|wmv|wmx|avi|bmp|class|divx|doc|docx|eot|exe|gz|gzip|ico|jpg|jpeg|jpe|json|mdb|mid|midi|mov|qt|mp3|m4a|mp4|m4v|mpeg|mpg|mpe|mpp|otf|odb|odc|odf|odg|odp|ods|odt|ogg|pdf|png|pot|pps|ppt|pptx|ra|ram|svg|svgz|swf|tar|tif|tiff|ttf|ttc|wav|wma|wri|xla|xls|xlsx|xlt|xlw|zip|avif|avifs)$\">\n";
		$rules .= "\t\t<IfModule mod_headers.c>\n";
		$rules .= "\t\t\tHeader unset Pragma\n";
		$rules .= "\t\t</IfModule>\n";
		$rules .= "\t</FilesMatch>\n";
		$rules .= "</IfModule>\n";

		return $rules;
	}

	/**
	 * Generate Expires headers (browser cache)
	 */
	private function generateExpires() {
		$options = $this->getOptions();
		if (! $options['htaccess_expires'] || ! $this->isApache()) {
			return '';
		}

		$rules  = "<IfModule mod_mime.c>\n";
		$rules .= "\tAddType image/avif                                  avif\n";
		$rules .= "    AddType image/avif-sequence                         avifs\n";
		$rules .= "</IfModule>\n";
		$rules .= "# Expires headers (for better cache control)\n";
		$rules .= "<IfModule mod_expires.c>\n";
		$rules .= "\tExpiresActive on\n";
		$rules .= "\tExpiresDefault                              \"access plus 1 month\"\n";
		$rules .= "\t# cache.appcache needs re-requests in FF 3.6\n";
		$rules .= "\tExpiresByType text/cache-manifest           \"access plus 0 seconds\"\n";
		$rules .= "\t# Your document html\n";
		$rules .= "\tExpiresByType text/html                     \"access plus 0 seconds\"\n";
		$rules .= "\t# Data\n";
		$rules .= "\tExpiresByType text/xml                      \"access plus 0 seconds\"\n";
		$rules .= "\tExpiresByType application/xml               \"access plus 0 seconds\"\n";
		$rules .= "\tExpiresByType application/json              \"access plus 0 seconds\"\n";
		$rules .= "\t# Feed\n";
		$rules .= "\tExpiresByType application/rss+xml           \"access plus 1 hour\"\n";
		$rules .= "\tExpiresByType application/atom+xml          \"access plus 1 hour\"\n";
		$rules .= "\t# Favicon (cannot be renamed)\n";
		$rules .= "\tExpiresByType image/x-icon                  \"access plus 1 week\"\n";
		$rules .= "\t# Media: images, video, audio\n";
		$rules .= "\tExpiresByType image/gif                     \"access plus 4 months\"\n";
		$rules .= "\tExpiresByType image/png                     \"access plus 4 months\"\n";
		$rules .= "\tExpiresByType image/jpeg                    \"access plus 4 months\"\n";
		$rules .= "\tExpiresByType image/webp                    \"access plus 4 months\"\n";
		$rules .= "\tExpiresByType image/avif                    \"access plus 4 months\"\n";
		$rules .= "\tExpiresByType image/avif-sequence            \"access plus 4 months\"\n";
		$rules .= "\tExpiresByType video/ogg                     \"access plus 4 months\"\n";
		$rules .= "\tExpiresByType audio/ogg                     \"access plus 4 months\"\n";
		$rules .= "\tExpiresByType video/mp4                     \"access plus 4 months\"\n";
		$rules .= "\tExpiresByType video/webm                    \"access plus 4 months\"\n";
		$rules .= "\t# HTC files (css3pie)\n";
		$rules .= "\tExpiresByType text/x-component              \"access plus 1 month\"\n";
		$rules .= "\t# Webfonts\n";
		$rules .= "\tExpiresByType font/ttf                      \"access plus 4 months\"\n";
		$rules .= "\tExpiresByType font/otf                      \"access plus 4 months\"\n";
		$rules .= "\tExpiresByType font/woff                     \"access plus 4 months\"\n";
		$rules .= "\tExpiresByType font/woff2                    \"access plus 4 months\"\n";
		$rules .= "\tExpiresByType image/svg+xml                 \"access plus 4 months\"\n";
		$rules .= "\tExpiresByType application/vnd.ms-fontobject \"access plus 1 month\"\n";
		$rules .= "\t# CSS and JavaScript\n";
		$rules .= "\tExpiresByType text/css                      \"access plus 1 year\"\n";
		$rules .= "\tExpiresByType application/javascript        \"access plus 1 year\"\n";
		$rules .= "\tExpiresByType text/javascript               \"access plus 1 year\"\n";
		$rules .= "</IfModule>\n";

		return $rules;
	}

	/**
	 * Generate Gzip/Deflate compression rules
	 */
	private function generateDeflate() {
		$options = $this->getOptions();
		if (! $options['htaccess_deflate'] || ! $this->isApache()) {
			return '';
		}

		$rules  = "# Gzip compression\n";
		$rules .= "<IfModule mod_deflate.c>\n";
		$rules .= "\t# Active compression\n";
		$rules .= "\tSetOutputFilter DEFLATE\n";
		$rules .= "\t# Force deflate for mangled headers\n";
		$rules .= "\t<IfModule mod_setenvif.c>\n";
		$rules .= "\t\t<IfModule mod_headers.c>\n";
		$rules .= "\t\t\tSetEnvIfNoCase ^(Accept-EncodXng|X-cept-Encoding|X{15}|~{15}|-{15})$ ^((gzip|deflate)\s*,?\s*)+|[X~-]{4,13}$ HAVE_Accept-Encoding\n";
		$rules .= "\t\t\tRequestHeader append Accept-Encoding \"gzip,deflate\" env=HAVE_Accept-Encoding\n";
		$rules .= "\t\t\t# Don't compress images and other uncompressible content\n";
		$rules .= "\t\t\tSetEnvIfNoCase Request_URI \\'\n";
		$rules .= "\t\t\t\\.(?:gif|jpe?g|png|rar|zip|exe|flv|mov|wma|mp3|avi|swf|mp?g|mp4|webm|webp|pdf|avif|avifs|ico)$ no-gzip dont-vary\n";
		$rules .= "\t\t</IfModule>\n";
		$rules .= "\t</IfModule>\n";
		$rules .= "\n";
		$rules .= "\t# Compress all output labeled with one of the following MIME-types\n";
		$rules .= "\t<IfModule mod_filter.c>\n";
		$rules .= "\t\tAddOutputFilterByType DEFLATE application/atom+xml \\\n";
		$rules .= "\t\t                          application/javascript \\\n";
		$rules .= "\t\t                          application/json \\\n";
		$rules .= "\t\t                          application/rss+xml \\\n";
		$rules .= "\t\t                          application/vnd.ms-fontobject \\\n";
		$rules .= "\t\t                          application/x-font-ttf \\\n";
		$rules .= "\t\t                          application/xhtml+xml \\\n";
		$rules .= "\t\t                          application/xml \\\n";
		$rules .= "\t\t                          font/opentype \\\n";
		$rules .= "\t\t                          image/svg+xml \\\n";
		$rules .= "\t\t                          image/x-icon \\\n";
		$rules .= "\t\t                          text/css \\\n";
		$rules .= "\t\t                          text/html \\\n";
		$rules .= "\t\t                          text/plain \\\n";
		$rules .= "\t\t                          text/x-component \\\n";
		$rules .= "\t\t                          text/xml\n";
		$rules .= "\t</IfModule>\n";
		$rules .= "\t<IfModule mod_headers.c>\n";
		$rules .= "\t\tHeader merge Vary Accept-Encoding\n";
		$rules .= "\t</IfModule>\n";
		$rules .= "</IfModule>\n";

		return $rules;
	}

	/**
	 * Generate ModRewrite rules for cache serving
	 */
	private function generateModRewrite() {
		if (! $this->supportsModRewrite()) {
			return '';
		}

		$options   = $this->getOptions();
		$home_root = $this->getHomeRoot();
		$cache_root = $this->getCacheRoot();
		if ('' === $cache_root) {
			return '';
		}

		$http_host = apply_filters('vnspo_url_no_dots', false)
			? $this->removeUrlProtocol(home_url())
			: '%{HTTP_HOST}';

		$rules      = '';
		$gzip_rules = '';
		$enc        = '';

		// LiteSpeed can compress regular HTML itself; do not select a pre-compressed
		// suffix unless matching .htaccess encoding rules are emitted.
		if (! $this->isLiteSpeed() && function_exists('gzencode') && apply_filters('vnspo_force_gzip_htaccess_rules', true)) {
			$rules .= '<IfModule mod_mime.c>' . "\n";
			$rules .= "\tAddType text/html .html_gzip\n";
			$rules .= "\tAddEncoding gzip .html_gzip\n";
			$rules .= "</IfModule>\n";
			$rules .= '<IfModule mod_setenvif.c>' . "\n";
			$rules .= "\tSetEnvIfNoCase Request_URI \.html_gzip$ no-gzip\n";
			$rules .= "</IfModule>\n\n";

			$gzip_rules .= "RewriteCond %{HTTP:Accept-Encoding} gzip\n";
			$gzip_rules .= "RewriteRule .* - [E=VNSPO_ENC:_gzip]\n";
			$enc = '%{ENV:VNSPO_ENC}';
		}

		$cache_base_path = '%{DOCUMENT_ROOT}/' . trim($cache_root, '/') . '/' . $http_host;
		$cache_dir_path = $cache_base_path . '%{REQUEST_URI}';
		$host_pattern = '^[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?(?:\\.[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?)*$';

		// Mark only successful file-cache rewrites so staging benchmarks can
		// distinguish a LiteSpeed/Apache hit from a PHP-served cache response.
		$rules .= "<IfModule mod_headers.c>\n";
		$rules .= "Header always set X-VNSPO-Cache \"HIT-SERVER\" env=VNSPO_CACHE_HIT\n";
		$rules .= "Header always set X-VNSPO-Cache \"HIT-SERVER\" env=REDIRECT_VNSPO_CACHE_HIT\n";
		$rules .= "Header always set Cache-Control \"public, max-age=0, must-revalidate\" env=VNSPO_CACHE_HIT\n";
		$rules .= "Header always set Cache-Control \"public, max-age=0, must-revalidate\" env=REDIRECT_VNSPO_CACHE_HIT\n";
		$rules .= "</IfModule>\n\n";

		$rules .= "<IfModule mod_rewrite.c>\n";
		$rules .= "RewriteEngine On\n";
		$rules .= "RewriteBase " . $home_root . "\n";

		// Environment-flag rules run first so their RewriteRule directives never consume bypass RewriteConds.
		// SSL
		$rules .= $this->generateSSLRewriteCond();

		// WebP
		if ($options['cache_webp']) {
			$rules .= $this->generateWebpRewriteCond($cache_dir_path);
		}

		$rules .= $gzip_rules;

		// Mobile env variant (when mobile cache is separated)
		if ($options['cache_mobile']) {
			$rules .= "RewriteCond %{HTTP_USER_AGENT} (mobile|android|iphone|ipod|iemobile|windows\\ phone) [NC]\n";
			$rules .= "RewriteRule .* - [E=VNSPO_MOBILE:-mobile]\n";
		}

		// Shared bypass conditions repeated before every cache-serving RewriteRule
		// because mod_rewrite binds RewriteCond directives only to the next RewriteRule.
		$cache_conds  = "RewriteCond %{REQUEST_METHOD} ^(GET|HEAD)$\n";
		$cache_conds .= "RewriteCond %{QUERY_STRING} ^$ [OR]\n";
		$cache_conds .= "RewriteCond %{QUERY_STRING} " . CacheQueryPolicy::trackingQueryPattern() . " [NC]\n";
		$cache_conds .= "RewriteCond %{REQUEST_URI} !%\n";
		$cache_conds .= "RewriteCond %{REQUEST_URI} !\\.(?:xml|json)(?:/|$) [NC]\n";

		// Rejected cookies
		$cookies = $this->getRejectedCookies();
		if ($cookies) {
			$cache_conds .= "RewriteCond %{HTTP:Cookie} !(" . $cookies . ") [NC]\n";
		}

		// Always bypass WordPress administration, REST, login and commerce routes.
		$protected_paths = $this->getProtectedCachePaths();
		if ($protected_paths) {
			$cache_conds .= "RewriteCond %{REQUEST_URI} !^(?:" . $protected_paths . ") [NC]\n";
		}

		// Rejected URIs
		$uri = $this->getRejectedUri();
		if ($uri) {
			$cache_conds .= "RewriteCond %{REQUEST_URI} !^(" . $uri . ")$ [NC]\n";
		}

		// Desktop-only UA exclusion when mobile cache is disabled
		if (! $options['cache_mobile']) {
			$cache_conds .= $this->generateMobileRewriteCond();
		}

		// Rejected UA
		$ua = $this->getRejectedUa();
		if ($ua) {
			$cache_conds .= "RewriteCond %{HTTP_USER_AGENT} !^(" . $ua . ").* [NC]\n";
		}

		$cache_conds .= "RewriteCond %{HTTP_HOST} " . $host_pattern . "\n";

		$index_file = 'index%{ENV:VNSPO_SSL}%{ENV:VNSPO_WEBP}%{ENV:VNSPO_MOBILE}.html' . $enc;
		$rules .= $cache_conds;
		$rules .= "RewriteCond %{REQUEST_URI} =/\n";
		$rules .= 'RewriteCond "' . $cache_base_path . '/' . $index_file . '" -f' . "\n";
		$rules .= 'RewriteRule ^$ "' . $cache_root . $http_host . '/' . $index_file . '" [E=VNSPO_CACHE_HIT:1,L]' . "\n";
		$rules .= $cache_conds;
		$rules .= "RewriteCond %{REQUEST_URI} ^/.+/$\n";
		$rules .= 'RewriteCond "' . $cache_base_path . '%{REQUEST_URI}' . $index_file . '" -f' . "\n";
		$rules .= 'RewriteRule .* "' . $cache_root . $http_host . '%{REQUEST_URI}' . $index_file . '" [E=VNSPO_CACHE_HIT:1,L]' . "\n";
		$rules .= $cache_conds;
		$rules .= "RewriteCond %{REQUEST_URI} !/$\n";
		$rules .= 'RewriteCond "' . $cache_base_path . '%{REQUEST_URI}/' . $index_file . '" -f' . "\n";
		$rules .= 'RewriteRule .* "' . $cache_root . $http_host . '%{REQUEST_URI}/' . $index_file . '" [E=VNSPO_CACHE_HIT:1,L]' . "\n";
		$rules .= "</IfModule>\n";

		return $rules;
	}

	/**
	 * Generate SSL rewrite condition
	 */
	private function generateSSLRewriteCond() {
		$rules  = "RewriteCond %{HTTPS} on [OR]\n";
		$rules .= "RewriteCond %{SERVER_PORT} ^443$ [OR]\n";
		$rules .= "RewriteCond %{HTTP:X-Forwarded-Proto} https\n";
		$rules .= "RewriteRule .* - [E=VNSPO_SSL:-https]\n";

		return $rules;
	}

	/**
	 * Generate WebP rewrite condition
	 */
	private function generateWebpRewriteCond($cache_dir_path) {
		$rules  = "RewriteCond %{HTTP_ACCEPT} image/webp\n";
		$rules .= 'RewriteCond "' . $cache_dir_path . '/.no-webp" !-f' . "\n";
		$rules .= "RewriteRule .* - [E=VNSPO_WEBP:-webp]\n";

		return $rules;
	}

	/**
	 * Generate mobile rewrite conditions
	 */
	private function generateMobileRewriteCond() {
		$rules  = "RewriteCond %{HTTP:X-Wap-Profile} !^[a-z0-9\"]+ [NC]\n";
		$rules .= "RewriteCond %{HTTP:Profile} !^[a-z0-9\"]+ [NC]\n";
		$rules .= "RewriteCond %{HTTP_USER_AGENT} !^.*(2.0\\ MMP|240x320|400X240|AvantGo|BlackBerry|Blazer|Cellphone|Danger|DoCoMo|Elaine/3.0|EudoraWeb|Googlebot-Mobile|hiptop|IEMobile|KYOCERA/WX310K|LG/U990|MIDP-2.|MMEF20|MOT-V|NetFront|Newt|Nintendo\\ Wii|Nitro|Nokia|Opera\\ Mini|Palm|PlayStation\\ Portable|portalmmm|Proxinet|ProxiNet|SHARP-TQ-GX10|SHG-i900|Small|SonyEricsson|Symbian\\ OS|SymbianOS|TS21i-10|UP.Browser|UP.Link|webOS|Windows\\ CE|WinWAP|YahooSeeker/M1A1-R2D2|iPhone|iPod|Android|BlackBerry9530|LG-TU915\\ Obigo|LGE\\ VX|webOS|Nokia5800).* [NC]\n";
		$rules .= "RewriteCond %{HTTP_USER_AGENT} !^(w3c\\ |w3c-|acs-|alav|alca|amoi|audi|avan|benq|bird|blac|blaz|brew|cell|cldc|cmd-|dang|doco|eric|hipt|htc_|inno|ipaq|ipod|jigs|kddi|keji|leno|lg-c|lg-d|lg-g|lge-|lg/u|maui|maxo|midp|mits|mmef|mobi|mot-|moto|mwbp|nec-|newt|noki|palm|pana|pant|phil|play|port|prox|qwap|sage|sams|sany|sch-|sec-|send|seri|sgh-|shar|sie-|siem|smal|smar|sony|sph-|symb|t-mo|teli|tim-|tosh|tsm-|upg1|upsi|vk-v|voda|wap-|wapa|wapi|wapp|wapr|webc|winw|winw|xda\\ |xda-).* [NC]\n";

		return $rules;
	}

	/**
	 * Get home URL root path
	 */
	private function getHomeRoot() {
		$home_root = wp_parse_url(home_url(), PHP_URL_PATH);
		return isset($home_root) ? trailingslashit($home_root) : '/';
	}

	/**
	 * Get site URL root path
	 */
	private function getSiteRoot() {
		$site_root = wp_parse_url(site_url(), PHP_URL_PATH);
		return isset($site_root) ? trailingslashit($site_root) : '';
	}

	/**
	 * Get cache root path
	 */
	private function getCacheRoot() {
		$upload_dir = wp_upload_dir();
		$document_root = realpath(ABSPATH);
		$upload_root = isset($upload_dir['basedir']) ? realpath($upload_dir['basedir']) : false;
		if (! $document_root || ! $upload_root) {
			return '';
		}
		$document_root = trailingslashit(wp_normalize_path($document_root));
		$upload_root = trailingslashit(wp_normalize_path($upload_root));
		if (0 !== strpos($upload_root, $document_root)) {
			return '';
		}
		$relative = substr($upload_root, strlen($document_root));
		return '/' . trim($relative, '/') . '/vnspo-cache/';
	}

	/**
	 * Get rejected cookies
	 */
	private function getRejectedCookies() {
		$options = get_option('vnspo_options', []);
		$defaults = array(
			'wordpress_logged_in',
			'wp-postpass',
			'comment_author',
			'woocommerce_items_in_cart',
			'woocommerce_cart_hash',
			'woocommerce_recently_viewed',
			'wp_woocommerce_session_',
			'yith_wcwl_session_',
			'edd_items_in_cart',
		);
		$configured = isset($options['cache_reject_cookies']) ? $options['cache_reject_cookies'] : array();
		if (! is_array($configured)) {
			$configured = '' !== trim((string) $configured) ? preg_split('/[\r\n,]+/', (string) $configured) : array();
		}
		$filtered = apply_filters('vnspo_cache_reject_cookies', $configured);
		$cookies  = array_merge($defaults, is_array($filtered) ? $filtered : array());
		$cookies  = array_filter(array_map(static function ($cookie) {
			$cookie = preg_replace('/[^a-zA-Z0-9_.-]/', '', trim((string) $cookie));
			return '' === $cookie ? '' : preg_quote($cookie, '#');
		}, $cookies));

		return implode('|', array_unique($cookies));
	}

	/**
	 * Get rejected URIs
	 */
	private function getRejectedUri() {
		$options = get_option('vnspo_options', []);
		$uris = isset($options['cache_reject_uri']) ? $options['cache_reject_uri'] : array();
		if (! is_array($uris)) {
			$uris = '' !== trim((string) $uris) ? preg_split('/[\r\n]+/', (string) $uris) : array();
		}
		$uris = apply_filters('vnspo_cache_reject_uri', $uris);
		return is_array($uris) ? implode('|', array_filter(array_map('trim', $uris))) : '';
	}

	/**
	 * Get rejected user agents
	 */
	private function getRejectedUa() {
		$options = get_option('vnspo_options', []);
		$ua = isset($options['cache_reject_ua']) ? $options['cache_reject_ua'] : '';
		return is_array($ua) ? implode('|', array_filter($ua)) : $ua;
	}

	/**
	 * Remove protocol from URL
	 */
	private function removeUrlProtocol($url) {
		return preg_replace('#^https?://#i', '', $url);
	}

	/**
	 * Check if running on Apache
	 */
	private function isApache() {
		global $is_apache;
		return ! empty($is_apache);
	}

	/**
	 * Detect LiteSpeed's Apache-compatible rewrite support without treating its
	 * server as Apache for unrelated directives.
	 */
	private function isLiteSpeed() {
		if (defined('LITESPEED_ON') && LITESPEED_ON) {
			return true;
		}
		if (! empty($_SERVER['LITESPEED_ON'])) {
			return true;
		}
		$raw_server_software = isset($_SERVER['SERVER_SOFTWARE']) ? (string) $_SERVER['SERVER_SOFTWARE'] : '';
		if (function_exists('wp_unslash')) {
			$raw_server_software = (string) \wp_unslash($raw_server_software);
		}
		$server_software = function_exists('sanitize_text_field')
			? \sanitize_text_field($raw_server_software)
			: $raw_server_software;
		return false !== stripos($server_software, 'litespeed');
	}

	/**
	 * Check whether page-cache rewrite rules can be written to .htaccess.
	 */
	private function supportsModRewrite() {
		return $this->isApache() || $this->isLiteSpeed();
	}

	/**
	 * Return normalized, protected WordPress and WooCommerce paths.
	 */
	private function getProtectedCachePaths() {
		$paths = array(
			'/wp-admin',
			'/wp-login.php',
			'/wp-register.php',
			'/xmlrpc.php',
			'/wp-json',
			'/wc-api',
			'/cart',
			'/checkout',
			'/my-account',
			'/gio-hang',
			'/thanh-toan',
			'/tai-khoan',
		);
		$protected_urls = array(
			home_url('/wp-admin'),
			site_url('/wp-admin'),
			home_url('/wp-login.php'),
			site_url('/wp-login.php'),
			home_url('/wp-register.php'),
			site_url('/wp-register.php'),
			home_url('/xmlrpc.php'),
			site_url('/xmlrpc.php'),
			home_url('/wp-json'),
		);
		foreach ($protected_urls as $url) {
			$path = wp_parse_url($url, PHP_URL_PATH);
			if (is_string($path) && '' !== $path && '/' !== $path && '/' === substr($path, 0, 1)) {
				$paths[] = untrailingslashit($path);
			}
		}

		if (function_exists('wc_get_page_permalink')) {
			foreach (array('cart', 'checkout', 'myaccount') as $page) {
				$url  = wc_get_page_permalink($page);
				$path = $url ? wp_parse_url($url, PHP_URL_PATH) : '';
				if (is_string($path) && '' !== $path && '/' !== $path && '/' === substr($path, 0, 1)) {
					$paths[] = untrailingslashit($path);
				}
			}
		}

		$patterns = array();
		foreach (array_unique($paths) as $path) {
			$path = untrailingslashit((string) $path);
			if ('' !== $path && '/' !== $path) {
				$patterns[] = preg_quote($path, '#') . '(?:/|$)';
			}
		}

		return implode('|', $patterns);
	}

	/**
	 * Flush (regenerate) the htaccess rules
	 *
	 * @return bool
	 */
	public function flush() {
		$this->rules = '';
		return $this->writeHtaccess();
	}

	/**
	 * Write rules to .htaccess file
	 *
	 * @return bool
	 */
	public function writeHtaccess() {
		if (! $this->supportsModRewrite()) {
			return false;
		}

		if ('' !== PageCacheCompatibility::activeExternalOwner()) {
			$this->removeRules();
			return false;
		}

		if (! function_exists('get_home_path')) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}

		$filename     = get_home_path() . '.htaccess';
		$raw_rules    = $this->generateAllRules();
		$start_marker = self::MARKER_START;
		$end_marker   = self::MARKER_END;

		// Strip outer markers if generateAllRules() already included them so we emit exactly one marker pair.
		$inner_lines = array();
		foreach (explode("\n", $raw_rules) as $rline) {
			$trimmed = trim($rline);
			if ($trimmed === $start_marker || $trimmed === $end_marker) {
				continue;
			}
			$inner_lines[] = $rline;
		}
		$managed_block = array_merge([$start_marker], $inner_lines, [$end_marker]);

		// Read existing file
		if (! file_exists($filename)) {
			if (! \wp_is_writable(dirname($filename))) {
				return false;
			}
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_touch -- Atomic .htaccess creation before LOCK_EX.
			if (! touch($filename)) {
				return false;
			}
			$perms = fileperms($filename);
			if ($perms) {
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_chmod -- Preserve .htaccess permissions.
				chmod($filename, $perms | 0644);
			}
		} elseif (! \wp_is_writable($filename)) {
			return false;
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Required for flock(LOCK_EX) atomic .htaccess update.
		$pointer = fopen($filename, 'r+');
		if (! $pointer) {
			return false;
		}

		flock($pointer, LOCK_EX);

		$raw_existing = stream_get_contents($pointer);
		$lines = $raw_existing !== false && $raw_existing !== ''
			? preg_split('/\r\n|\r|\n/', $raw_existing)
			: array();

		$preserved_lines  = array();
		$first_block_rows = array();
		$block_count      = 0;
		$in_vnspo_block   = false;

		$legacy_start = '# BEGIN VN Speed Optimizer';
		$legacy_end   = '# END VN Speed Optimizer';

		foreach ($lines as $line) {
			$trimmed = trim((string) $line);
			if (strpos($trimmed, $start_marker) !== false || strpos($trimmed, $legacy_start) !== false) {
				if (! $in_vnspo_block) {
					$block_count++;
					$in_vnspo_block = true;
				}
				continue;
			}
			if (strpos($trimmed, $end_marker) !== false || strpos($trimmed, $legacy_end) !== false) {
				$in_vnspo_block = false;
				continue;
			}
			if ($in_vnspo_block) {
				if (1 === $block_count) {
					$first_block_rows[] = $line;
				}
				continue;
			}
			$preserved_lines[] = $line;
		}

		$wordpress_index = false;
		foreach ($preserved_lines as $index => $line) {
			if ('# BEGIN WordPress' === trim((string) $line)) {
				$wordpress_index = $index;
				break;
			}
		}

		$wordpress_before_vnspo = false;
		if (false !== $wordpress_index && 1 === $block_count) {
			foreach ($lines as $line) {
				$t = trim((string) $line);
				if ('# BEGIN WordPress' === $t) {
					$wordpress_before_vnspo = true;
					break;
				}
				if (strpos($t, $start_marker) !== false) {
					break;
				}
			}
		}

		// Keep existing single block only when it matches current rules and precedes WordPress.
		if (1 === $block_count && $first_block_rows === $inner_lines && ! $wordpress_before_vnspo) {
			flock($pointer, LOCK_UN);
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Closing flock handle.
			fclose($pointer);
			return true;
		}

		// Trim leading empty lines left behind by removed duplicate blocks.
		while (! empty($preserved_lines) && '' === trim((string) $preserved_lines[0])) {
			array_shift($preserved_lines);
		}
		if (false !== $wordpress_index) {
			$wordpress_index = false;
			foreach ($preserved_lines as $index => $line) {
				if ('# BEGIN WordPress' === trim((string) $line)) {
					$wordpress_index = $index;
					break;
				}
			}
		}

		if (false === $wordpress_index) {
			$final_lines = array_merge($managed_block, array(''), $preserved_lines);
		} else {
			$final_lines = array_merge(
				array_slice($preserved_lines, 0, $wordpress_index),
				$managed_block,
				array(''),
				array_slice($preserved_lines, $wordpress_index)
			);
		}
		$new_data = rtrim(implode("\n", $final_lines), "\n") . "\n";

		fseek($pointer, 0);
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- Writing under flock(LOCK_EX).
		$bytes = fwrite($pointer, $new_data);
		if ($bytes !== false) {
			ftruncate($pointer, ftell($pointer));
		}
		fflush($pointer);
		flock($pointer, LOCK_UN);
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Closing flock handle.
		fclose($pointer);

		return (bool) $bytes;
	}

	/**
	 * Remove rules from htaccess (deactivation)
	 *
	 * @return bool
	 */
	public function removeRules() {
		if (! $this->supportsModRewrite()) {
			return false;
		}

		if (! function_exists('get_home_path')) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}

		$filename = get_home_path() . '.htaccess';

		if (! file_exists($filename) || ! \wp_is_writable($filename)) {
			return false;
		}

		$content = file_get_contents($filename);
		$pattern = '/\s*' . preg_quote(self::MARKER_START, '/') . '.*?' . preg_quote(self::MARKER_END, '/') . '\s*?/is';

		if (preg_match($pattern, $content)) {
			$new_content = preg_replace($pattern, '', $content);
			return file_put_contents($filename, $new_content) !== false;
		}

		return true;
	}

	/**
	 * Check if our rules exist in htaccess
	 *
	 * @return bool
	 */
	public function rulesExist() {
		if (! function_exists('get_home_path')) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}

		$filename = get_home_path() . '.htaccess';

		if (! file_exists($filename) || ! is_readable($filename)) {
			return false;
		}

		$content = file_get_contents($filename);
		$pattern = '/\s*' . preg_quote(self::MARKER_START, '/') . '.*?' . preg_quote(self::MARKER_END, '/') . '\s*?/is';

		return (bool) preg_match($pattern, $content);
	}

	/**
	 * Test htaccess rules by making a sandbox HTTP request
	 *
	 * @param string $test_url URL to test against
	 * @return bool|\WP_Error True if no 500 error, WP_Error on failure
	 */
	public function testRules($test_url = '') {
		if (empty($test_url)) {
			$test_url = site_url('/?vnspo_htaccess_test=1');
		}

		$response = wp_remote_get($test_url, [
			'redirection' => 0,
			'timeout'    => 10,
			'sslverify'  => apply_filters('https_local_ssl_verify', true),
			'user-agent'  => 'VNSPO-HtaccessTest/1.0',
		]);

		if (is_wp_error($response)) {
			return $response;
		}

		$code = wp_remote_retrieve_response_code($response);
		if ($code >= 500) {
			return new \WP_Error(
				'htaccess_test_failed',
				sprintf('Server returned HTTP %d. Rules may cause a 500 error.', $code)
			);
		}

		return true;
	}
}
