<?php

namespace VNSPO\Services\Media;

use VNSPO\Services\Media\Drivers\WebPDriverInterface;
use VNSPO\Services\Media\Drivers\ImagickDriver;
use VNSPO\Services\Media\Drivers\GdDriver;
use VNSPO\Services\Media\Drivers\CwebpDriver;
use VNSPO\Services\Media\Drivers\NoOpDriver;

defined('ABSPATH') || exit;

/**
 * WebPOptimizer — Convert images to WebP/AVIF format using Strategy Pattern.
 *
 * Driver Hierarchy:
 * - ImagickDriver: Primary high-fidelity driver (EXIF, alpha, animated frames).
 * - GdDriver: Universal fallback on standard PHP/shared hosting.
 * - CwebpDriver: Optional CLI binary capability (opt-in only).
 * - NoOpDriver: Safe degradation without fatal errors.
 *
 * @package VNSPO\Services\Media
 * @since 1.2.1
 */
class WebPOptimizer
{
	/**
	 * Quality setting for lossy WebP.
	 */
	const DEFAULT_QUALITY = 82;

	/**
	 * Quality setting for lossy AVIF.
	 */
	const AVIF_QUALITY = 70;

	/**
	 * Storage subdirectory for WebP/AVIF.
	 */
	const SUBDIR = 'vnspo-webp';

	/**
	 * Transient key for bulk conversion progress.
	 */
	const PROGRESS_KEY = 'vnspo_webp_progress';

	/**
	 * Cron hook for batch processing.
	 */
	const CRON_HOOK = 'vnspo_webp_batch_process';

	/**
	 * Batch size per cron run.
	 */
	const BATCH_SIZE = 5;

	/**
	 * Active driver instance.
	 *
	 * @var WebPDriverInterface|null
	 */
	private $driver = null;

	/**
	 * List of supported image mime types.
	 *
	 * @var array
	 */
	private $supported_mime = array(
		'image/jpeg',
		'image/png',
		'image/gif',
		'image/webp',
	);

	/**
	 * Supported file extensions.
	 *
	 * @var array
	 */
	private $supported_ext = array('jpg', 'jpeg', 'png', 'gif', 'webp');

	/**
	 * Constructor.
	 */
	public function __construct()
	{
		$this->registerHooks();
	}

	/**
	 * Register WordPress hooks.
	 */
	private function registerHooks()
	{
		// Auto-convert on upload
		add_filter('wp_generate_attachment_metadata', array($this, 'onAttachmentUpload'), 20, 2);

		// Add settings link in Media > Library
		add_filter('attachment_fields_to_edit', array($this, 'addAttachmentFields'), 20, 2);
		add_filter('attachment_fields_to_save', array($this, 'saveAttachmentFields'), 20, 2);

		// Bulk actions
		add_filter('handle_bulk_actions-upload', array($this, 'handleBulkAction'), 20, 3);

		// Cron for batch conversion
		add_action(self::CRON_HOOK, array($this, 'processBatch'));

		// AJAX handlers
		add_action('wp_ajax_vnspo_webp_convert_single', array($this, 'ajaxConvertSingle'));
		add_action('wp_ajax_vnspo_webp_bulk_start', array($this, 'ajaxBulkStart'));
		add_action('wp_ajax_vnspo_webp_bulk_status', array($this, 'ajaxBulkStatus'));
		add_action('wp_ajax_vnspo_webp_restore', array($this, 'ajaxRestore'));
		add_action('wp_ajax_vnspo_webp_restore_all', array($this, 'ajaxRestoreAll'));

		// Frontend Next-Gen image delivery (<picture> with AVIF / WebP)
		add_filter('the_content', array($this, 'filterContentImages'), 99);
		add_filter('post_thumbnail_html', array($this, 'filterContentImages'), 99);
	}

	/**
	 * Get the active conversion driver using Strategy Pattern.
	 *
	 * @return WebPDriverInterface
	 */
	public function getDriver()
	{
		if ($this->driver !== null) {
			return $this->driver;
		}

		$drivers = array(
			new ImagickDriver(),
			new GdDriver(),
		);
		if (class_exists(CwebpDriver::class)) {
			$drivers[] = new CwebpDriver();
		}

		if (function_exists('apply_filters')) {
			$drivers = apply_filters('vnspo_webp_drivers', $drivers);
		}

		foreach ($drivers as $d) {
			if ($d instanceof WebPDriverInterface && $d->isAvailable()) {
				$this->driver = $d;
				return $this->driver;
			}
		}

		$this->driver = new NoOpDriver();
		return $this->driver;
	}

	/**
	 * Set a custom driver (primarily for testing and mock injection).
	 *
	 * @param WebPDriverInterface $driver
	 */
	public function setDriver(WebPDriverInterface $driver)
	{
		$this->driver = $driver;
	}

	/**
	 * Check if cwebp binary is available (Optional Capability).
	 *
	 * @return bool
	 */
	public function isBinaryAvailable()
	{
		if (!class_exists(CwebpDriver::class)) return false;
		$cwebp = new CwebpDriver();
		return $cwebp->isAvailable();
	}

	/**
	 * Get available conversion method.
	 *
	 * @return string 'imagick'|'gd'|'binary'|'none'
	 */
	public function getConversionMethod()
	{
		return $this->getDriver()->getName();
	}

	/**
	 * Convert an image attachment to WebP.
	 *
	 * @param int  $attachment_id Attachment ID.
	 * @param int  $quality       Quality (0-100).
	 * @param bool $is_avif      Convert to AVIF instead.
	 * @return array|\WP_Error Result with paths and sizes.
	 */
	public function convert($attachment_id, $quality = null, $is_avif = false)
	{
		$file_path = get_attached_file($attachment_id);
		if (!$file_path || !file_exists($file_path)) {
			return new \WP_Error('file_not_found', 'Attachment file not found');
		}

		$mime = get_post_mime_type($attachment_id);
		if (!in_array($mime, $this->supported_mime, true)) {
			return new \WP_Error('unsupported_mime', "MIME type {$mime} not supported");
		}

		if ($quality === null) {
			$quality = $is_avif ? self::AVIF_QUALITY : self::DEFAULT_QUALITY;
		}

		$driver = $this->getDriver();
		if ($driver->getName() === 'none') {
			return new \WP_Error('no_converter', 'No image conversion method available (Imagick, GD, or cwebp)');
		}

		// Generate output path
		$output_path = $this->getWebPPath($file_path, $is_avif);
		$output_dir  = dirname($output_path);

		if (!is_dir($output_dir)) {
			wp_mkdir_p($output_dir);
		}

		// Execute conversion via driver
		$result = $driver->convert($file_path, $output_path, $quality, $is_avif);

		if (is_wp_error($result)) {
			return $result;
		}

		$original_size = (int) filesize($file_path);
		$webp_size     = file_exists($output_path) ? (int) filesize($output_path) : 0;

		// Checkpoint 5: Preserve original file if WebP is not strictly smaller
		if ($webp_size >= $original_size || $webp_size === 0) {
			if (file_exists($output_path)) {
				@\wp_delete_file($output_path);
			}

			return array(
				'original'      => $file_path,
				'webp_path'     => null,
				'webp_url'      => null,
				'original_size' => $original_size,
				'webp_size'     => $webp_size,
				'method'        => $driver->getName(),
				'quality'       => $quality,
				'promoted'      => false,
				'reason'        => 'WebP file size was not smaller than original; original preserved',
			);
		}

		// Store metadata only when WebP is promoted
		$this->storeMetadata($attachment_id, $output_path, $is_avif);

		return array(
			'original'      => $file_path,
			'webp_path'     => $output_path,
			'webp_url'      => $this->pathToUrl($output_path),
			'original_size' => $original_size,
			'webp_size'     => $webp_size,
			'method'        => $driver->getName(),
			'quality'       => $quality,
			'promoted'      => true,
		);
	}

	/**
	 * Get WebP file path for an original image.
	 *
	 * @param string $original Original file path.
	 * @param bool   $is_avif  AVIF mode.
	 * @return string
	 */
	public function getWebPPath($original, $is_avif = false)
	{
		$upload_dir = wp_upload_dir();
		$basedir    = str_replace('\\', '/', $upload_dir['basedir']);
		$norm_orig  = str_replace('\\', '/', $original);

		if (strpos($norm_orig, $basedir) === 0) {
			$rel_path = substr($norm_orig, strlen($basedir));
		} else {
			// Resilient fallback if original is outside basedir
			$rel_path = '/' . basename($norm_orig);
		}

		$dir      = $basedir . '/' . self::SUBDIR . dirname($rel_path);
		$filename = pathinfo($original, PATHINFO_FILENAME);

		if (!is_dir($dir)) {
			wp_mkdir_p($dir);
		}

		$ext = $is_avif ? 'avif' : 'webp';
		return rtrim($dir, '/') . '/' . $filename . '.' . $ext;
	}

	/**
	 * Get WebP URL for an original image URL.
	 *
	 * @param string $original_url Original URL.
	 * @return string
	 */
	public function getWebPUrl($original_url)
	{
		$upload_dir  = wp_upload_dir();
		$baseurl     = rtrim($upload_dir['baseurl'], '/');
		$baseurl_len = strlen($baseurl);

		if (strpos($original_url, $baseurl) === 0) {
			$rel_path = substr($original_url, $baseurl_len + 1);
			$filename = pathinfo($rel_path, PATHINFO_FILENAME);
			$dirname  = dirname($rel_path);
			$subpath  = ($dirname && $dirname !== '.') ? '/' . $dirname : '';
			return $baseurl . '/' . self::SUBDIR . $subpath . '/' . $filename . '.webp';
		}

		return $original_url;
	}

	/**
	 * Check if WebP exists for an attachment.
	 *
	 * @param int $attachment_id Attachment ID.
	 * @return bool
	 */
	public function hasWebP($attachment_id)
	{
		$file_path = get_attached_file($attachment_id);
		if (!$file_path) {
			return false;
		}
		$webp_path = $this->getWebPPath($file_path);
		return file_exists($webp_path);
	}

	/**
	 * Store WebP metadata on attachment.
	 *
	 * @param int    $attachment_id Attachment ID.
	 * @param string $webp_path     WebP file path.
	 * @param bool   $is_avif       Is AVIF.
	 */
	private function storeMetadata($attachment_id, $webp_path, $is_avif = false)
	{
		$meta = get_post_meta($attachment_id, '_vnspo_webp', true);
		if (!is_array($meta)) {
			$meta = array();
		}

		$key = $is_avif ? 'avif' : 'webp';
		$meta[$key] = array(
			'path'      => $webp_path,
			'url'       => $this->pathToUrl($webp_path),
			'quality'   => $is_avif ? self::AVIF_QUALITY : self::DEFAULT_QUALITY,
			'generated' => time(),
			'size'      => file_exists($webp_path) ? filesize($webp_path) : 0,
		);

		update_post_meta($attachment_id, '_vnspo_webp', $meta);
	}

	/**
	 * Convert file path to URL.
	 *
	 * @param string $path
	 * @return string
	 */
	private function pathToUrl($path)
	{
		$upload_dir = wp_upload_dir();
		return str_replace($upload_dir['basedir'], $upload_dir['baseurl'], $path);
	}

	/**
	 * Check if server environment supports AVIF conversion (GD with imageavif or Imagick).
	 *
	 * @return bool
	 */
	public function isAvifSupported(): bool
	{
		if (function_exists('imageavif')) {
			return true;
		}

		if (extension_loaded('imagick') && class_exists('\Imagick')) {
			try {
				if (in_array('AVIF', \Imagick::queryFormats(), true)) {
					return true;
				}
			} catch (\Exception $e) {
				// Suppress
			}
		}

		return false;
	}

	/**
	 * On attachment upload: auto-convert to WebP and AVIF.
	 *
	 * @param array $metadata      Attachment metadata.
	 * @param int   $attachment_id Attachment ID.
	 * @return array
	 */
	public function onAttachmentUpload($metadata, $attachment_id)
	{
		$options = get_option('vnspo_options', array());

		if (empty($options['webp_auto_convert']) && empty($options['webp_converter'])) {
			return $metadata;
		}

		$attachment = get_post($attachment_id);
		if (!$attachment || !in_array($attachment->post_mime_type, $this->supported_mime, true)) {
			return $metadata;
		}

		// 1. Convert to WebP
		$result = $this->convert($attachment_id);
		if (!is_wp_error($result) && !empty($result['promoted'])) {
			$metadata['vnspo_webp'] = $result;
		}

		// 2. Convert to AVIF if server environment supports it
		if ($this->isAvifSupported()) {
			$avif_result = $this->convert($attachment_id, null, true);
			if (!is_wp_error($avif_result) && !empty($avif_result['promoted'])) {
				$metadata['vnspo_avif'] = $avif_result;
			}
		}

		return $metadata;
	}

	/**
	 * Deliver Next-Gen AVIF / WebP images on frontend using <picture> element.
	 *
	 * @param string $content
	 * @return string
	 */
	public function filterContentImages($content)
	{
		if (empty($content) || !is_string($content) || \is_admin() || \is_feed()) {
			return $content;
		}

		$options = \get_option('vnspo_options', array());
		if (empty($options['webp_delivery']) && empty($options['webp_auto_convert']) && empty($options['webp_converter']) && empty($options['nextgen_images'])) {
			return $content;
		}

		$pattern = '/<img\s+[^>]*src=([\'"])(https?:\/\/[^\'"]+\.(jpe?g|png))\1[^>]*>/i';

		return (string) preg_replace_callback($pattern, function ($matches) {
			$img_tag = $matches[0];
			$src     = $matches[2];

			$upload_dir = \wp_upload_dir();
			$baseurl    = $upload_dir['baseurl'];
			$basedir    = $upload_dir['basedir'];

			if (strpos($src, $baseurl) !== 0) {
				return $img_tag;
			}

			$rel_path  = substr($src, strlen($baseurl));
			$orig_path = $basedir . $rel_path;

			$avif_path = $this->getWebPPath($orig_path, true);
			$webp_path = $this->getWebPPath($orig_path, false);

			$has_avif = file_exists($avif_path);
			$has_webp = file_exists($webp_path);

			if (!$has_avif && !$has_webp) {
				return $img_tag;
			}

			$sources = '';
			if ($has_avif) {
				$sources .= '<source type="image/avif" srcset="' . esc_url($this->pathToUrl($avif_path)) . '">';
			}
			if ($has_webp) {
				$sources .= '<source type="image/webp" srcset="' . esc_url($this->pathToUrl($webp_path)) . '">';
			}

			return '<picture>' . $sources . $img_tag . '</picture>';
		}, $content);
	}

	/**
	 * Add conversion fields to attachment edit form.
	 *
	 * @param array  $form_fields Fields.
	 * @param object $post        Post object.
	 * @return array
	 */
	public function addAttachmentFields($form_fields, $post)
	{
		$method = $this->getConversionMethod();

		if ($method === 'none') {
			return $form_fields;
		}

		$has_webp = $this->hasWebP($post->ID);

		$form_fields['vnspo_webp'] = array(
			'label' => 'WebP',
			'input' => 'html',
			'html'  => sprintf(
				'<button type="button" class="button vnspo-webp-convert-btn" data-id="%d" data-action="vnspo_webp_convert_single">%s</button>',
				$post->ID,
				$has_webp ? 'Regenerate WebP' : 'Convert to WebP'
			),
		);

		return $form_fields;
	}

	/**
	 * Save attachment fields.
	 *
	 * @param array $post       Post data.
	 * @param array $attachment Attachment data.
	 * @return array
	 */
	public function saveAttachmentFields($post, $attachment)
	{
		return $post;
	}

	/**
	 * Handle bulk action.
	 *
	 * @param string $redirect_to Redirect URL.
	 * @param string $action      Action.
	 * @param array  $post_ids    Post IDs.
	 * @return string
	 */
	public function handleBulkAction($redirect_to, $action, $post_ids)
	{
		if ($action !== 'vnspo_webp_bulk') {
			return $redirect_to;
		}

		set_transient('vnspo_webp_bulk_ids', $post_ids, HOUR_IN_SECONDS);
		set_transient(self::PROGRESS_KEY, array(
			'total'   => count($post_ids),
			'done'    => 0,
			'failed'  => 0,
			'started' => time(),
		), HOUR_IN_SECONDS);

		if (!wp_next_scheduled(self::CRON_HOOK)) {
			wp_schedule_single_event(time() + 5, self::CRON_HOOK);
		}

		return add_query_arg('vnspo_webp_bulk', count($post_ids), $redirect_to);
	}

	/**
	 * Process a batch of images (called by cron).
	 */
	public function processBatch()
	{
		$ids = get_transient('vnspo_webp_bulk_ids');

		if (!is_array($ids) || empty($ids)) {
			return;
		}

		$progress = get_transient(self::PROGRESS_KEY);
		if (!$progress) {
			return;
		}

		$slice = array_splice($ids, 0, self::BATCH_SIZE);
		set_transient('vnspo_webp_bulk_ids', $ids, HOUR_IN_SECONDS);

		foreach ($slice as $attachment_id) {
			$result = $this->convert($attachment_id);

			if (is_wp_error($result)) {
				$progress['failed']++;
			} else {
				$progress['done']++;
			}

			set_transient(self::PROGRESS_KEY, $progress, HOUR_IN_SECONDS);
		}

		if (!empty($ids)) {
			wp_schedule_single_event(time() + 30, self::CRON_HOOK);
		} else {
			delete_transient(self::PROGRESS_KEY);
		}
	}

	/**
	 * AJAX: Convert single image.
	 */
	public function ajaxConvertSingle()
	{
		check_ajax_referer('vnspo_webp_nonce', 'security');

		if (!current_user_can('upload_files')) {
			wp_send_json_error(array('message' => 'Unauthorized'));
		}

		$id = isset($_POST['id']) ? (int) $_POST['id'] : 0;
		if (!$id) {
			wp_send_json_error(array('message' => 'Invalid attachment ID'));
		}

		$result = $this->convert($id);

		if (is_wp_error($result)) {
			wp_send_json_error(array('message' => $result->get_error_message()));
		}

		if (empty($result['promoted'])) {
			wp_send_json_success(array(
				'webp_url'      => null,
				'original_size' => size_format($result['original_size']),
				'webp_size'     => size_format($result['webp_size']),
				'savings'       => 'Original preserved (' . $result['reason'] . ')',
			));
		}

		$savings = round((1 - $result['webp_size'] / max($result['original_size'], 1)) * 100, 1);
		wp_send_json_success(array(
			'webp_url'      => $result['webp_url'],
			'original_size' => size_format($result['original_size']),
			'webp_size'     => size_format($result['webp_size']),
			'savings'       => $savings > 0 ? $savings . '% smaller' : 'Already optimized',
		));
	}

	/**
	 * AJAX: Start bulk conversion.
	 */
	public function ajaxBulkStart()
	{
		check_ajax_referer('vnspo_webp_nonce', 'security');

		if (!current_user_can('upload_files')) {
			wp_send_json_error(array('message' => 'Unauthorized'));
		}

		$query = new \WP_Query(array(
			'post_type'      => 'attachment',
			'post_status'    => 'inherit',
			'post_mime_type' => $this->supported_mime,
			'posts_per_page' => -1,
			'fields'         => 'ids',
		));

		$ids = $query->posts;
		if (empty($ids)) {
			wp_send_json_error(array('message' => 'No images found to convert'));
		}

		set_transient('vnspo_webp_bulk_ids', $ids, HOUR_IN_SECONDS);
		set_transient(self::PROGRESS_KEY, array(
			'total'   => count($ids),
			'done'    => 0,
			'failed'  => 0,
			'started' => time(),
		), HOUR_IN_SECONDS);

		$this->processBatch();

		wp_send_json_success(array(
			'total'   => count($ids),
			'message' => sprintf('Queued %d images for conversion', count($ids)),
		));
	}

	/**
	 * AJAX: Get bulk conversion status.
	 */
	public function ajaxBulkStatus()
	{
		$progress = get_transient(self::PROGRESS_KEY);
		if (!$progress) {
			$ids = get_transient('vnspo_webp_bulk_ids');
			if (is_array($ids) && !empty($ids)) {
				wp_send_json_success(array(
					'total'   => count($ids),
					'done'    => 0,
					'failed'  => 0,
					'running' => true,
				));
			}
			wp_send_json_success(array(
				'total'    => 0,
				'done'     => 0,
				'failed'   => 0,
				'running'  => false,
				'complete' => true,
			));
		}

		$progress['running']  = true;
		$progress['complete'] = $progress['done'] + $progress['failed'] >= $progress['total'];

		wp_send_json_success($progress);
	}

	/**
	 * AJAX: Restore original for a single image.
	 */
	public function ajaxRestore()
	{
		check_ajax_referer('vnspo_webp_nonce', 'security');

		if (!current_user_can('upload_files')) {
			wp_send_json_error(array('message' => 'Unauthorized'));
		}

		$id = isset($_POST['id']) ? (int) $_POST['id'] : 0;
		if (!$id) {
			wp_send_json_error(array('message' => 'Invalid ID'));
		}

		delete_post_meta($id, '_vnspo_webp');
		wp_send_json_success(array('message' => 'WebP metadata cleared'));
	}

	/**
	 * AJAX: Restore all originals.
	 */
	public function ajaxRestoreAll()
	{
		check_ajax_referer('vnspo_webp_nonce', 'security');

		if (!current_user_can('upload_files')) {
			wp_send_json_error(array('message' => 'Unauthorized'));
		}

		$ids = get_posts(array(
			'post_type'      => 'attachment',
			'post_status'    => 'inherit',
			'posts_per_page' => -1,
			'fields'         => 'ids',
			'meta_query'     => array(
				array(
					'key'     => '_vnspo_webp',
					'compare' => 'EXISTS',
				),
			),
		));

		$count = 0;
		foreach ($ids as $id) {
			delete_post_meta($id, '_vnspo_webp');
			$count++;
		}

		wp_send_json_success(array('message' => "Cleared WebP metadata from {$count} images"));
	}

	/**
	 * Get conversion stats.
	 *
	 * @return array
	 */
	public function getStats()
	{
		$query = new \WP_Query(array(
			'post_type'      => 'attachment',
			'post_status'    => 'inherit',
			'post_mime_type' => $this->supported_mime,
			'posts_per_page' => -1,
			'fields'         => 'ids',
		));

		$total          = count($query->posts);
		$with_webp      = 0;
		$total_original = 0;
		$total_webp     = 0;

		foreach ($query->posts as $id) {
			$meta = get_post_meta($id, '_vnspo_webp', true);
			if (!empty($meta['webp'])) {
				$with_webp++;
				$file = get_attached_file($id);
				if ($file && file_exists($file)) {
					$total_original += filesize($file);
				}
				if (!empty($meta['webp']['path']) && file_exists($meta['webp']['path'])) {
					$total_webp += filesize($meta['webp']['path']);
				}
			}
		}

		return array(
			'total_images'     => $total,
			'with_webp'        => $with_webp,
			'without_webp'     => $total - $with_webp,
			'original_size'    => $total_original,
			'webp_size'        => $total_webp,
			'savings'          => $total_original > 0
				? round((1 - $total_webp / $total_original) * 100, 1)
				: 0,
			'method'           => $this->getConversionMethod(),
			'binary_available' => $this->isBinaryAvailable(),
		);
	}

	/**
	 * Rewrite image URLs to WebP (for CDN / .htaccess integration).
	 *
	 * @return string
	 */
	public function getHtaccessRules()
	{
		$upload_dir = wp_upload_dir();
		$base       = str_replace(home_url('/'), '/', $upload_dir['baseurl']);

		$rules = array(
			'# === VNSPO WebP Rewriting ===',
			'<IfModule mod_rewrite.c>',
			'  RewriteEngine On',
			'  RewriteBase ' . \wp_parse_url(home_url('/'), PHP_URL_PATH),
			'',
			'  # Check if WebP file exists and browser supports WebP',
			'  RewriteCond %{HTTP_ACCEPT} image/webp',
			'  RewriteCond %{REQUEST_FILENAME} -f',
			'  RewriteRule ^' . preg_quote($base, '/') . '(.+)\.(jpe?g|png|gif)$ ' . self::SUBDIR . '/$1.$2.webp [L,T=image/webp,E=REQUEST_IMAGE:1]',
			'',
			'  # Set Vary header for cached images',
			'  <IfModule mod_headers.c>',
			'    Header set Vary "Accept" env=REQUEST_IMAGE',
			'  </IfModule>',
			'</IfModule>',
			'',
			'<IfModule mod_mime.c>',
			'  AddType image/webp .webp',
			'</IfModule>',
		);

		return implode("\n", $rules);
	}
}
