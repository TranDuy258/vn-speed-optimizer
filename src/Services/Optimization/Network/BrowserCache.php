<?php

namespace VNSPO\Services\Optimization\Network;

if (! defined('ABSPATH')) {
	exit;
}

class BrowserCache
{



	public function __construct()
	{
		// Hook when options are saved
		\add_action('update_option_vnspo_options', array($this, 'updateHtaccess'), 10, 2);

		// Ensure rules exist if enabled (e.g. after migration/activation)
		// Run on admin_init but only once per session or use a flag?
		// For now, let's rely on save. Optionally we can add a "Re-apply config" button.
	}

	/**
	 * Update .htaccess based on settings
	 *
	 * @param mixed $old_value
	 * @param mixed $value New value
	 */
	public function updateHtaccess($old_value, $value)
	{
		$enabled = isset($value['browser_cache']) && $value['browser_cache'] == 1;
		$rules   = array();

		if ($enabled) {
			$rules = $this->getApacheRules();
		}

		$htaccess_path = ABSPATH . '.htaccess';

		// Verify we can write
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_is_writable -- Checking .htaccess writability
		if (! file_exists($htaccess_path) && ! is_writable(dirname($htaccess_path))) {
			return;
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_is_writable -- Checking .htaccess writability
		if (file_exists($htaccess_path) && ! is_writable($htaccess_path)) {
			return;
		}

		// Use WordPress core function to safely inject rules (load misc.php in REST/CLI contexts).
		if (! \function_exists('insert_with_markers') && \defined('ABSPATH')) {
			$misc_file = ABSPATH . 'wp-admin/includes/misc.php';
			if (\file_exists($misc_file)) {
				require_once $misc_file;
			}
		}
		if (\function_exists('insert_with_markers')) {
			// If $rules is empty, it removes the block.
			\insert_with_markers($htaccess_path, 'VN Speed Optimizer - Browser Cache', $rules);
		}
	}

	private function getApacheRules()
	{
		return array(
			// 1. GZIP Compression (Aggressive)
			'<IfModule mod_deflate.c>',
			'  AddOutputFilterByType DEFLATE text/html text/plain text/xml text/css',
			'  AddOutputFilterByType DEFLATE application/javascript application/x-javascript application/json',
			'  AddOutputFilterByType DEFLATE application/xml application/xhtml+xml application/rss+xml',
			'  AddOutputFilterByType DEFLATE image/svg+xml image/x-icon font/otf font/ttf font/eot font/opentype',
			'  <IfModule mod_headers.c>',
			'    Header append Vary User-Agent env=!dont-vary',
			'  </IfModule>',
			'</IfModule>',

			// 2. Browser Caching (Expires)
			'<IfModule mod_expires.c>',
			'  ExpiresActive On',
			'  # Images & Media: 4 months (Safe for updates)',
			'  ExpiresByType image/jpg "access plus 4 months"',
			'  ExpiresByType image/jpeg "access plus 4 months"',
			'  ExpiresByType image/gif "access plus 4 months"',
			'  ExpiresByType image/png "access plus 4 months"',
			'  ExpiresByType image/webp "access plus 4 months"',
			'  ExpiresByType image/svg+xml "access plus 4 months"',
			'  ExpiresByType video/mp4 "access plus 4 months"',
			'  ExpiresByType video/webm "access plus 4 months"',
			'  ',
			'  # Fonts & Static Assets: 1 year (Standard)',
			'  ExpiresByType font/woff2 "access plus 1 year"',
			'  ExpiresByType font/woff "access plus 1 year"',
			'  ExpiresByType font/ttf "access plus 1 year"',
			'  ExpiresByType text/css "access plus 1 year"',
			'  ExpiresByType text/javascript "access plus 1 year"',
			'  ExpiresByType application/javascript "access plus 1 year"',
			'  ',
			'  # HTML/JSON: 0 seconds (Always fresh, prevents stale content issues)',
			'  ExpiresByType text/html "access plus 0 seconds"',
			'  ExpiresByType application/json "access plus 0 seconds"',
			'  ExpiresByType application/xml "access plus 0 seconds"',
			'  ExpiresDefault "access plus 2 days"',
			'  ExpiresDefault "access plus 2 days"',
			'</IfModule>',
			'  ',
			'# 3. WebP Rewrite (Serve WebP if exists & supported)',
			'<IfModule mod_rewrite.c>',
			'  RewriteEngine On',
			'  RewriteCond %{HTTP_ACCEPT} image/webp',
			'  RewriteCond %{REQUEST_FILENAME} -f',
			'  RewriteCond %{REQUEST_FILENAME}.webp -f',
			'  RewriteRule ^/?(.+)\.(jpe?g|png)$ $1.$2.webp [T=image/webp,E=accept:1,L]',
			'</IfModule>',

			// 4. Headers & Security
			'<IfModule mod_headers.c>',
			'  # CORS for Fonts (Fixes squares/missing icons on CDN)',
			'  <FilesMatch "\.(ttf|ttc|otf|eot|woff|woff2)$">',
			'    Header set Access-Control-Allow-Origin "*"',
			'  </FilesMatch>',
			'  ',
			'  # Cache-Control for Static Assets',
			'  <FilesMatch "\.(ico|pdf|flv|jpg|jpeg|png|gif|webp|js|css|svg|woff|woff2|ttf)$">',
			'    Header set Cache-Control "max-age=31536000, public"',
			'    Header unset ETag',
			'  </FilesMatch>',
			'  FileETag None',
			'</IfModule>',
		);
	}
}
