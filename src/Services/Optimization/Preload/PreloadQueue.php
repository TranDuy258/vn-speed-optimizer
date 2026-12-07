<?php

namespace VNSPO\Services\Optimization\Preload;

if (! defined('ABSPATH')) {
	exit;
}

/**
 * PreloadQueue
 *
 * Full-featured cache preload/warming system mirroring WP Rocket's Preload subsystem.
 *
 * Features:
 * - Sitemap-based URL extraction
 * - Persistent queue stored in database (custom table or options)
 * - URL locking (prevent duplicate preload)
 * - HTTP response validation with bounded retries for failed URLs
 * - Private post detection → exclude from cache
 * - Preload after cache purge
 * - Partial vs full cache warming
 * - Mobile/desktop separate preload
 * - Priority queue (homepage, important pages first)
 * - Background async processing (using WP Cron or ActionScheduler)
 * - Progress tracking and status reporting
 * - Excluded URIs filter
 *
 * @since 1.3.0
 */
class PreloadQueue {

	/**
	 * Queue states
	 */
	const STATE_PENDING   = 'pending';
	const STATE_RUNNING  = 'running';
	const STATE_COMPLETE = 'completed';
	const STATE_FAILED   = 'failed';

	/**
	 * Singleton instance
	 */
	private static $instance;

	/**
	 * Cache cleaner reference
	 */
	private $cache_cleaner;

	/**
	 * Constructor
	 */
	public function __construct() {
		$this->registerHooks();
		$this->ensureQueueTable();
	}

	/**
	 * Get singleton
	 */
	public static function getInstance() {
		if (null === self::$instance) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Ensure the preload queue table exists
	 */
	private function ensureQueueTable() {
		if (function_exists('get_option') && get_option('vnspo_preload_queue_table_created')) {
			return;
		}

		global $wpdb;

		$table = $wpdb->prefix . 'vnspo_preload_queue';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($table))) !== $table) {
			$charset_collate = $wpdb->get_charset_collate();

			$sql = "CREATE TABLE {$table} (
				id bigint(20) NOT NULL AUTO_INCREMENT,
				url varchar(2048) NOT NULL,
				status varchar(20) DEFAULT 'pending',
				priority int(11) DEFAULT 5,
				device varchar(20) DEFAULT 'all',
				attempts int(11) DEFAULT 0,
				last_attempt int(11) DEFAULT 0,
				locked_by varchar(100) DEFAULT NULL,
				locked_at int(11) DEFAULT NULL,
				created_at int(11) DEFAULT 0,
				PRIMARY KEY  (id),
				KEY status (status),
				KEY locked_by (locked_by),
				KEY url (url(255))
			) {$charset_collate};";

			require_once ABSPATH . 'wp-admin/includes/upgrade.php';
			dbDelta($sql);

			// Mark as done
			update_option('vnspo_preload_queue_table_created', 1, false);
		}
	}

	/**
	 * Register WordPress hooks
	 */
	private function registerHooks() {
		// Cron hook for processing queue
		add_action('vnspo_preload_process', [$this, 'processQueue']);

		// Auto-preload triggers
		add_action('vnspo_after_clean_domain', [$this, 'triggerFullPreload']);
		add_action('vnspo_after_clean_post', [$this, 'triggerPostPreload']);

		// 404 detection
		add_action('template_redirect', [$this, 'check404'], 0);

		// Schedule hook
		add_action('vnspo_preload_schedule', [$this, 'scheduleProcessing']);

		// Permalink change → reset queue
		add_action('permalink_structure_changed', [$this, 'resetQueue']);

		// Option changes that affect sitemap
		add_action('update_option_vnspo_options', [$this, 'onOptionsChange'], 10, 2);

		// Auto-prioritize hot/slow RUM paths into PreloadQueue
		add_action('vnspo_rum_path_recorded', [$this, 'onRumPathRecorded'], 10, 2);
	}

	/**
	 * Compute adaptive batch size based on 1-minute server load average.
	 */
	public static function computeAdaptiveBatchSize($requested_batch, $load_1m = null) {
		$batch = max(1, (int) $requested_batch);
		if (null === $load_1m && function_exists('sys_getloadavg')) {
			$loads = @sys_getloadavg();
			$load_1m = (is_array($loads) && isset($loads[0])) ? (float) $loads[0] : 0.0;
		}
		$load = (float) ($load_1m ?? 0.0);
		if ($load > 4.0) {
			return 1;
		}
		if ($load > 2.5) {
			return min(2, $batch);
		}
		return $batch;
	}

	/**
	 * Decide whether the queue should back off after a slow or failed preload request.
	 */
	public static function shouldBackoffAfterRequest($elapsed_sec, $succeeded) {
		return ! $succeeded || ((float) $elapsed_sec > 2.5);
	}

	/**
	 * Enqueue top recorded RUM hot paths at highest preload priority (1).
	 */
	public function enqueueRumHotPaths($limit = 10) {
		$hot = get_option('vnspo_rum_hot_paths', []);
		if (!is_array($hot) || empty($hot)) {
			return 0;
		}
		$paths = array_slice(array_keys($hot), 0, max(1, (int) $limit));
		$urls  = [];
		foreach ($paths as $path) {
			if (is_string($path) && '' !== $path && '/' === $path[0]) {
				$urls[] = home_url($path);
			}
		}
		if (empty($urls)) {
			return 0;
		}
		return $this->addUrls($urls, 1);
	}

	/**
	 * Auto-queue hot or slow RUM paths when preloader is enabled.
	 */
	public function onRumPathRecorded($path, $sample = []) {
		$options = get_option('vnspo_options', []);
		if (empty($options['preloader_enabled'])) {
			return 0;
		}
		$ttfb = (float) ($sample['ttfb'] ?? 0);
		if ($ttfb < 600) {
			return 0;
		}
		if (!is_string($path) || '' === $path || '/' !== $path[0]) {
			return 0;
		}
		return $this->addUrls([home_url($path)], 1);
	}

	/**
	 * Add URLs to preload queue
	 *
	 * @param array $urls URLs to preload
	 * @param int   $priority Priority (1=highest, 10=lowest)
	 * @param string $device Device target (all, desktop, mobile)
	 * @return int Number of URLs added
	 */
	public function addUrls($urls, $priority = 5, $device = 'all') {
		global $wpdb;
		$table = $wpdb->prefix . 'vnspo_preload_queue';
		$added = 0;

		foreach ($urls as $url) {
			$url = esc_url_raw($url);
			if (empty($url)) {
				continue;
			}

			// Check exclusions
			if ($this->isExcluded($url)) {
				continue;
			}

			// Check if already in queue
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$exists = $wpdb->get_var(
				$wpdb->prepare(
					"SELECT id FROM `{$table}` WHERE url = %s AND status IN ('pending', 'running')",
					$url
				)
			);

			if ($exists) {
				continue;
			}

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
			$result = $wpdb->insert(
				$table,
				[
					'url'         => $url,
					'status'     => self::STATE_PENDING,
					'priority'   => $priority,
					'device'     => $device,
					'attempts'   => 0,
					'created_at' => time(),
				],
				['%s', '%s', '%d', '%s', '%d', '%d']
			);

			if ($result !== false) {
				$added++;
			}
		}

		// Schedule processing if we added items
		if ($added > 0) {
			$this->scheduleProcessing();
		}

		return $added;
	}

	/**
	 * Load URLs from sitemap into queue
	 *
	 * @param string|null $sitemap_url Sitemap URL (null = auto-detect)
	 * @param int $max_urls Maximum URLs to queue (0 = unlimited)
	 * @return int Number of URLs added
	 */
	public function loadFromSitemap($sitemap_url = null, $max_urls = 0) {
		if (empty($sitemap_url)) {
			$sitemap_url = get_option('vnspo_sitemap_url', '');
		}
		if (empty($sitemap_url)) {
			$sitemap_url = home_url('/sitemap_index.xml');
		}

		$urls = $this->extractUrlsFromSitemap($sitemap_url);

		if (empty($urls)) {
			return 0;
		}

		if ($max_urls > 0 && count($urls) > $max_urls) {
			// Sort by priority (homepage first, then by URL length)
			usort($urls, function ($a, $b) {
				if ($a === home_url('/')) {
					return -1;
				}
				if ($b === home_url('/')) {
					return 1;
				}
				return strlen($a) - strlen($b);
			});
			$urls = array_slice($urls, 0, $max_urls);
		}

		// Prioritize homepage
		$priority_map = [];
		$priority_map[home_url('/')] = 1;

		$added = 0;
		foreach ($urls as $url) {
			$priority = $priority_map[$url] ?? 5;
			$added += $this->addUrls([$url], $priority);
		}

		return $added;
	}

	/**
	 * Extract URLs from sitemap XML
	 *
	 * @param string $url Sitemap URL
	 * @return array
	 */
	private function extractUrlsFromSitemap($url, $depth = 0, &$visited = []) {
		$url = html_entity_decode(trim((string) $url), ENT_QUOTES | ENT_XML1, 'UTF-8');
		if (!$this->isLocalUrl($url) || $depth > 2 || count($visited) >= 20 || isset($visited[$url])) {
			return [];
		}
		$visited[$url] = true;
		$response = wp_safe_remote_get($url, [
			'timeout'   => 30,
			'sslverify' => true,
			'redirection' => 0,
			'limit_response_size' => 2097152,
			'headers'   => [
				'User-Agent' => 'VNSPO-PreloadBot/1.0',
			],
		]);

		if (is_wp_error($response)) {
			$this->log('Sitemap fetch failed: ' . $response->get_error_message());
			return [];
		}

		if (200 !== (int) wp_remote_retrieve_response_code($response)) return [];
		$body = wp_remote_retrieve_body($response);
		$urls = [];

		// Check if it's an index sitemap
		if (preg_match_all('/<sitemap>.*?<loc>(.*?)<\/loc>.*?<\/sitemap>/si', $body, $matches)) {
			// It's an index - recursively fetch sub-sitemaps
			foreach ($matches[1] as $sub_url) {
				$sub_urls = $this->extractUrlsFromSitemap($sub_url, $depth + 1, $visited);
				$urls = array_merge($urls, $sub_urls);
			}
		} elseif (preg_match_all('/<url>.*?<loc>(.*?)<\/loc>.*?<\/url>/si', $body, $matches)) {
			// Regular sitemap with URLs
			$urls = array_map(static function ($item) {
				return html_entity_decode(trim($item), ENT_QUOTES | ENT_XML1, 'UTF-8');
			}, $matches[1]);
		}

		// Filter out excluded patterns
		$urls = array_filter($urls, function ($url) {
			return ! $this->isExcluded($url);
		});

		return array_unique($urls);
	}

	/**
	 * Check if URL should be excluded
	 *
	 * @param string $url URL to check
	 * @return bool
	 */
	public function isExcluded($url) {
		if (!$this->isLocalUrl($url)) return true;
		$options = get_option('vnspo_options', []);
		$excluded = isset($options['preload_excluded_uri']) ? (array) $options['preload_excluded_uri'] : [];

		// Default exclusions
		$defaults = [
			'wp-login',
			'wp-register',
			'wp-admin',
			'cart',
			'checkout',
			'my-account',
			'password-reset',
		];

		$excluded = array_merge($defaults, $excluded);

		foreach ($excluded as $pattern) {
			if (fnmatch('*' . $pattern . '*', $url)) {
				return true;
			}
		}

		// Exclude private posts
		$post_id = url_to_postid($url);
		if ($post_id) {
			$post = get_post($post_id);
			if ($post && $post->post_status === 'private') {
				return true;
			}
		}

		return false;
	}

	/** Restrict the crawler to the configured site's exact HTTP origin. */
	private function isLocalUrl($url) {
		if (!is_string($url) || '' === $url) return false;
		$parts = wp_parse_url($url);
		$home = wp_parse_url(home_url('/'));
		if (!is_array($parts) || !is_array($home) || empty($parts['host']) || empty($home['host'])
			|| isset($parts['user']) || isset($parts['pass'])) return false;
		$scheme = strtolower($parts['scheme'] ?? '');
		$home_scheme = strtolower($home['scheme'] ?? '');
		return in_array($scheme, ['http', 'https'], true) && $scheme === $home_scheme
			&& strtolower($parts['host']) === strtolower($home['host'])
			&& ($parts['port'] ?? ('https' === $scheme ? 443 : 80)) === ($home['port'] ?? ('https' === $home_scheme ? 443 : 80));
	}

	/**
	 * Process the preload queue (called by cron)
	 *
	 * @param int $batch_size Number of URLs to process
	 * @return array {processed: int, succeeded: int, failed: int}
	 */
	public function processQueue($batch_size = 5) {
		global $wpdb;
		$table = $wpdb->prefix . 'vnspo_preload_queue';

		// Get pending URLs (oldest first, respect priority) throttled by host load
		$limit = self::computeAdaptiveBatchSize($batch_size);
		$throttled = false;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM `{$table}`
				 WHERE status = 'pending'
				 ORDER BY priority ASC, created_at ASC
				 LIMIT %d",
				$limit
			),
			ARRAY_A
		);

		if (empty($rows)) {
			return ['processed' => 0, 'succeeded' => 0, 'failed' => 0];
		}

		$stats = ['processed' => 0, 'succeeded' => 0, 'failed' => 0];

		foreach ($rows as $row) {
			$stats['processed']++;

			// Lock the URL
			$lock_id = uniqid('preload_', true);

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
			$wpdb->update(
				$table,
				[
					'status'    => self::STATE_RUNNING,
					'locked_by' => $lock_id,
					'locked_at' => time(),
					'attempts'  => $row['attempts'] + 1,
					'last_attempt' => time(),
				],
				['id' => $row['id']],
				['%s', '%s', '%d', '%d', '%d'],
				['%d']
			);

			// Perform the preload request
			$t0 = microtime(true);
			$result = $this->preloadUrl($row['url'], $row['device']);
			$elapsed = microtime(true) - $t0;

			if ($result === true) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
				$wpdb->update(
					$table,
					['status' => self::STATE_COMPLETE],
					['id' => $row['id']],
					['%s'],
					['%d']
				);
				$stats['succeeded']++;
			} else {
				if ($row['attempts'] >= 3) {
					// Too many failures - mark as failed
					// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
					$wpdb->update(
						$table,
						['status' => self::STATE_FAILED],
						['id' => $row['id']],
						['%s'],
						['%d']
					);
				} else {
					// Reset to pending for retry
					// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
					$wpdb->update(
						$table,
						[
							'status'    => self::STATE_PENDING,
							'locked_by' => null,
							'locked_at' => null,
						],
						['id' => $row['id']],
						['%s', '%s', '%s'],
						['%d']
					);
				}
				$stats['failed']++;
			}

			if (self::shouldBackoffAfterRequest($elapsed, true === $result)) {
				$throttled = true;
				break;
			}
		}

		// Schedule next batch if there are more items (with adaptive backoff when host is slow)
		$remaining = $this->countPending();
		if ($remaining > 0) {
			$this->scheduleProcessing($throttled ? 180 : 60);
		}

		return $stats;
	}

	/**
	 * Preload a single URL
	 *
	 * @param string $url URL to preload
	 * @param string $device Device target
	 * @return bool
	 */
	private function preloadUrl($url, $device = 'all') {
		// Skip if excluded or private
		if ($this->isExcluded($url)) {
			return true; // Count as success (intentionally skipped)
		}

		$headers = [
			'User-Agent' => 'VNSPO-PreloadBot/1.0',
			'Accept-Encoding' => 'gzip, deflate',
		];

		// Set device header for targeted preload
		if ($device !== 'all') {
			$headers['X-VNSPO-Preload-Device'] = $device;
		}

		// A completed queue item requires a successful origin response.
		$response = wp_safe_remote_get($url, [
			'timeout'   => 10,
			'blocking' => true,
			'redirection' => 0,
			'sslverify' => true,
			'headers'  => $headers,
		]);

		// Reject transport failures before interpreting the HTTP status.
		if ($response === false) {
			return false;
		}

		// Could still be a WP_Error for network issues
		if (is_wp_error($response)) {
			$this->log('Preload failed for ' . $url . ': ' . $response->get_error_message());
			return false;
		}

		$status = (int) wp_remote_retrieve_response_code($response);
		return $status >= 200 && $status < 300;
	}

	/**
	 * Schedule queue processing
	 *
	 * @param int $delay Seconds until next processing
	 */
	public function scheduleProcessing($delay = 0) {
		if ($delay === 0) {
			// Immediate but non-blocking
			$delay = 5;
		}

		if (! wp_next_scheduled('vnspo_preload_process')) {
			wp_schedule_single_event(time() + $delay, 'vnspo_preload_process');
		}
	}

	/**
	 * Trigger full site preload after cache purge
	 */
	public function triggerFullPreload() {
		$options = get_option('vnspo_options', []);
		if (empty($options['preloader_enabled'])) {
			return;
		}

		// Clear existing queue
		$this->clearQueue();

		// Load from sitemap
		$sitemap = get_option('vnspo_sitemap_url', '');
		$this->loadFromSitemap($sitemap, 100);

		$this->scheduleProcessing();
	}

	/**
	 * Trigger preload for a specific post
	 */
	public function triggerPostPreload($post_id) {
		$options = get_option('vnspo_options', []);
		if (empty($options['preloader_enabled'])) {
			return;
		}

		$url = get_permalink($post_id);
		if ($url && ! is_wp_error($url)) {
			$this->addUrls([$url], 3); // High priority for single posts
			$this->scheduleProcessing();
		}
	}

	/**
	 * Check for 404 during preload
	 */
	public function check404() {
		// Queue mutations belong to processQueue(), which checks the HTTP response.
		// Public request headers are not authentication for deleting queue entries.
		return;
	}

	/**
	 * Count pending items
	 */
	public function countPending() {
		global $wpdb;
		$table = $wpdb->prefix . 'vnspo_preload_queue';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return (int) $wpdb->get_var(
			"SELECT COUNT(*) FROM `{$table}` WHERE status IN ('pending', 'running')"
		);
	}

	/**
	 * Get queue status
	 */
	public function getStatus() {
		global $wpdb;
		$table = $wpdb->prefix . 'vnspo_preload_queue';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$stats = $wpdb->get_row(
			"SELECT
			 COUNT(*) as total,
			 SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) as pending,
			 SUM(CASE WHEN status = 'running' THEN 1 ELSE 0 END) as running,
			 SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END) as completed,
			 SUM(CASE WHEN status = 'failed' THEN 1 ELSE 0 END) as failed
			 FROM `{$table}`"
		);

		return [
			'total'    => (int) $stats->total,
			'pending'  => (int) $stats->pending,
			'running'  => (int) $stats->running,
			'completed' => (int) $stats->completed,
			'failed'   => (int) $stats->failed,
			'is_running' => (int) $stats->running > 0,
		];
	}

	/**
	 * Clear the preload queue
	 */
	public function clearQueue() {
		global $wpdb;
		$table = $wpdb->prefix . 'vnspo_preload_queue';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query("TRUNCATE TABLE `{$table}`");
	}

	/**
	 * Reset queue on permalink change
	 */
	public function resetQueue() {
		$this->clearQueue();
	}

	/**
	 * Handle options change
	 */
	public function onOptionsChange($old, $new) {
		// Check if sitemap URL changed
		if (isset($new['sitemap_url']) && isset($old['sitemap_url']) &&
			$new['sitemap_url'] !== $old['sitemap_url']) {
			$this->loadFromSitemap($new['sitemap_url']);
		}
	}

	/**
	 * Log message
	 */
	private function log($message) {
		if (defined('WP_DEBUG') && WP_DEBUG && defined('WP_DEBUG_LOG') && WP_DEBUG_LOG) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
			error_log('[VNSPO][PreloadQueue] ' . $message);
		}
	}

	/**
	 * Run manual preload (admin trigger)
	 */
	public function runManualPreload() {
		$options = get_option('vnspo_options', []);
		if (empty($options['preloader_enabled'])) {
			return new \WP_Error('preload_disabled', 'Preloader is disabled');
		}

		$this->clearQueue();
		$sitemap = $options['sitemap_url'] ?? home_url('/sitemap_index.xml');
		$count = $this->loadFromSitemap($sitemap, 100);

		$this->scheduleProcessing(5);

		return [
			'queued' => $count,
			'message' => sprintf('Queued %d URLs for preload.', $count),
		];
	}

	/**
	 * Cancel all pending preloads
	 */
	public function cancelAll() {
		global $wpdb;
		$table = $wpdb->prefix . 'vnspo_preload_queue';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		$wpdb->update(
			$table,
			['status' => self::STATE_FAILED],
			['status' => self::STATE_PENDING],
			['%s'],
			['%s']
		);

		wp_clear_scheduled_hook('vnspo_preload_process');
	}
}
