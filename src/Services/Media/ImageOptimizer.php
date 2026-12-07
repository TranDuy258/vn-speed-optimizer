<?php

namespace VNSPO\Services\Media;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class ImageOptimizer {


	private $config;
	private $max_width;

	public function __construct( $config ) {
		$this->config    = $config;
		$this->max_width = (int) $this->config->get( 'upload_max_width' );

		// Hook into upload process if enabled
		if ( $this->config->isEnabled( 'enable_auto_resize' ) ) {
			add_filter( 'wp_handle_upload', array( $this, 'handle_upload' ) );
		}
	}

	/**
	 * Handle file upload and resize if necessary
	 */
	public function handle_upload( $file ) {
		// Validations
		if ( ! isset( $file['type'] ) || strpos( $file['type'], 'image' ) === false ) {
			return $file;
		}

		$file_path = $file['file'];

		// Attempt Resize
		$this->resize_image( $file_path );

		return $file;
	}

	/**
	 * Core Resize Logic
	 */
	/**
	 * Core Resize Logic
	 */
	private function resize_image( $path, $override_width = null ) {
		if ( ! file_exists( $path ) ) {
			return false;
		}

		// Determine effective max width
		$limit = $override_width ? $override_width : $this->max_width;

		// Check dimensions
		$editor = wp_get_image_editor( $path );
		if ( is_wp_error( $editor ) ) {
			return false;
		}

		$size = $editor->get_size();
		if ( ! $size ) {
			return false;
		}

		// Only resize if width exceeds limit
		if ( $size['width'] > $limit ) {
			$editor->resize( $limit, null ); // null for proportional height
			$editor->save( $path ); // Overwrite original
			return true;
		}

		return false;
	}

	/**
	 * Scan library for oversized images
	 *
	 * @return array { count: int, ids: array }
	 */
	public function scan_library() {
		global $wpdb;

		// Query for attachments that are images and likely oversized
		// Note: We can't query dimensions easily from meta without heavy deserialization.
		// So we query ALL images and check meta (SLOW) or trust metadata (better).
		// Faster approach: Get IDs, check metadata in PHP loop (batching).

		// Implementation for "Count" only is tricky without checking metadata.
		// We will stick to a simpler approach: Return ALL Image IDs, then let AJAX worker check dimensions.

		$ids = $wpdb->get_col( "SELECT ID FROM {$wpdb->posts} WHERE post_type = 'attachment' AND post_mime_type LIKE 'image/%'" );

		return array(
			'total_images' => count( $ids ),
			'candidates'   => $ids, // Return all, let the processor filter
		);
	}

	/**
	 * Process a specific attachment ID
	 *
	 * @param int $attachment_id
	 * @return string status
	 */
	public function process_attachment( $attachment_id ) {
		$path = get_attached_file( $attachment_id );
		if ( ! $path ) {
			return 'skipped_missing';
		}

		// Check for Smart Scale (Real-Time Usage)
		$observed     = get_post_meta( $attachment_id, '_vnspo_max_observed_width', true );
		$target_width = null;

		if ( $observed && is_numeric( $observed ) ) {
			// Smart Scale Logic: "Exact Fit" (User Preference)
			// Prioritizes Google PageSpeed score over Retina sharpness.
			// Resize to exactly the observed width (with small safety minimum).
			$target_width = intval( intval( $observed ) * 1.0 );

			// Safety: Don't go below 600px to prevent layout breakages on responsive resize
			if ( $target_width < 600 ) {
				$target_width = 600;
			}
		}

		if ( $this->resize_image( $path, $target_width ) ) {
			// Update Metadata
			$meta = wp_generate_attachment_metadata( $attachment_id, $path );
			if ( ! is_wp_error( $meta ) ) {
				wp_update_attachment_metadata( $attachment_id, $meta );
			}

			return $target_width ? "smart_scaled_to_{$target_width}px" : 'optimized_global';
		}

		return 'skipped_size_ok';
	}

	/**
	 * Scan wp-content/uploads for real oversized images (>= $minBytes) on disk.
	 *
	 * @param int $minBytes Minimum file size threshold in bytes (default 80 KB).
	 * @param int $limit    Maximum items returned sorted largest-first.
	 * @return array<string, mixed>
	 */
	public static function scanOversizedImages( int $minBytes = 81920, int $limit = 30, string $search = '' ): array {
		$uploadDir = \wp_upload_dir();
		$baseDir   = isset( $uploadDir['basedir'] ) ? (string) $uploadDir['basedir'] : '';
		$baseUrl   = isset( $uploadDir['baseurl'] ) ? \rtrim( (string) $uploadDir['baseurl'], '/' ) : '';
		$realBase  = $baseDir ? \realpath( $baseDir ) : false;

		if ( ! $realBase || ! \is_dir( $realBase ) ) {
			return array(
				'total_count' => 0,
				'total_bytes' => 0,
				'items'       => array(),
			);
		}

		$allowedExt  = array( 'webp' => true, 'jpg' => true, 'jpeg' => true, 'png' => true );
		$items       = array();
		$totalCount  = 0;
		$totalBytes  = 0;
		$scanned     = 0;
		$maxScan     = 5000;

		try {
			$iterator = new \RecursiveIteratorIterator(
				new \RecursiveDirectoryIterator( $realBase, \FilesystemIterator::SKIP_DOTS )
			);
			foreach ( $iterator as $file ) {
				if ( $scanned >= $maxScan ) {
					break;
				}
				if ( ! $file->isFile() ) {
					continue;
				}
				$scanned++;
				$path = $file->getPathname();
				if ( false !== \strpos( $path, 'vnspo-cache' ) ) {
					continue;
				}
				$ext = \strtolower( (string) $file->getExtension() );
				if ( ! isset( $allowedExt[ $ext ] ) ) {
					continue;
				}
				$size = (int) $file->getSize();
				if ( $size < $minBytes ) {
					continue;
				}

				$totalCount++;
				$totalBytes += $size;

				$relPath = \ltrim( \str_replace( array( $realBase, '\\' ), array( '', '/' ), $path ), '/' );
				if ( '' !== $search && false === \stripos( $relPath, $search ) ) {
					continue;
				}
				$dims    = @\getimagesize( $path );

				$items[] = array(
					'rel_path'   => $relPath,
					'filename'   => $file->getBasename(),
					'url'        => $baseUrl . '/' . $relPath,
					'size_bytes' => $size,
					'width'      => is_array( $dims ) ? (int) $dims[0] : 0,
					'height'     => is_array( $dims ) ? (int) $dims[1] : 0,
					'ext'        => $ext,
				);
			}
		} catch ( \Throwable $e ) {
			return array(
				'total_count' => 0,
				'total_bytes' => 0,
				'items'       => array(),
				'error'       => $e->getMessage(),
			);
		}

		\usort(
			$items,
			static function ( $a, $b ) {
				return $b['size_bytes'] <=> $a['size_bytes'];
			}
		);

		return array(
			'total_count' => $totalCount,
			'total_bytes' => $totalBytes,
			'items'       => \array_slice( $items, 0, \max( 1, $limit ) ),
		);
	}

	/**
	 * Locally re-compress a single image inside wp-content/uploads using Imagick or GD.
	 * Only overwrites the file if the compressed output is strictly smaller.
	 *
	 * @param string $relPath Relative path inside uploads basedir.
	 * @param int    $quality Target compression quality (50-90).
	 * @return array<string, mixed>|\WP_Error
	 */
	public static function compressSingleUploadFile( string $relPath, int $quality = 75 ) {
		$relPath = \ltrim( \str_replace( array( '\\', "\0" ), array( '/', '' ), $relPath ), '/' );
		if ( '' === $relPath || false !== \strpos( $relPath, '..' ) ) {
			return new \WP_Error( 'invalid_path', 'Invalid file path.' );
		}

		$uploadDir = \wp_upload_dir();
		$realBase  = ! empty( $uploadDir['basedir'] ) ? \realpath( (string) $uploadDir['basedir'] ) : false;
		if ( ! $realBase ) {
			return new \WP_Error( 'missing_uploads', 'Uploads directory not found.' );
		}

		$fullPath = \realpath( $realBase . DIRECTORY_SEPARATOR . \str_replace( '/', DIRECTORY_SEPARATOR, $relPath ) );
		if ( ! $fullPath || 0 !== \strpos( $fullPath, $realBase . DIRECTORY_SEPARATOR ) || ! \is_file( $fullPath ) || ! \wp_is_writable( $fullPath ) ) {
			return new \WP_Error( 'unwritable_file', 'File not found or not writable.' );
		}

		$ext = \strtolower( (string) \pathinfo( $fullPath, PATHINFO_EXTENSION ) );
		if ( ! \in_array( $ext, array( 'webp', 'jpg', 'jpeg', 'png' ), true ) ) {
			return new \WP_Error( 'unsupported_type', 'Unsupported image format.' );
		}

		$quality     = \max( 50, \min( 90, $quality ) );
		$beforeBytes = (int) \filesize( $fullPath );
		$baseTmp     = \wp_tempnam( \basename( $fullPath ) );
		if ( ! $baseTmp ) {
			return new \WP_Error( 'tmp_failed', 'Could not create temporary file.' );
		}
		@\wp_delete_file( $baseTmp );
		$tmpPath = $baseTmp . '.' . $ext;

		// Detect dimensions and downscale oversized web images (default max: 1920px Full HD, or 1600px if > 2MB).
		if ( \function_exists( 'wp_raise_memory_limit' ) ) {
			\wp_raise_memory_limit( 'image' );
		}
		$origW    = 0;
		$origH    = 0;
		$targetW  = 0;
		$targetH  = 0;
		$resized  = false;
		$dims     = @\getimagesize( $fullPath );
		if ( is_array( $dims ) && ! empty( $dims[0] ) && ! empty( $dims[1] ) ) {
			$origW    = (int) $dims[0];
			$origH    = (int) $dims[1];
			// Web standard: max 1920px for hero banners; if file is massive (> 2MB), cap at 1920px.
			$maxWidth = ( $beforeBytes > 2097152 ) ? 1920 : 2048;
			if ( $origW > $maxWidth || $origH > $maxWidth ) {
				$ratio   = \min( $maxWidth / $origW, $maxWidth / $origH );
				$targetW = \max( 1, (int) \round( $origW * $ratio ) );
				$targetH = \max( 1, (int) \round( $origH * $ratio ) );
			}
		}

		$ok = false;

		// 1. Primary engine: WordPress Core Image Editor (handles auto-rotation, color profiles & downscaling)
		if ( function_exists( '\wp_get_image_editor' ) ) {
			$editor = \wp_get_image_editor( $fullPath );
			if ( ! \is_wp_error( $editor ) ) {
				if ( $targetW > 0 && $targetH > 0 ) {
					$editor->resize( $targetW, $targetH, false );
					$resized = true;
				}
				$editor->set_quality( $quality );
				$saveResult = $editor->save( $tmpPath );
				if ( ! \is_wp_error( $saveResult ) && ! empty( $saveResult['path'] ) && \is_file( $saveResult['path'] ) && \filesize( $saveResult['path'] ) > 0 ) {
					$tmpPath = (string) $saveResult['path'];
					$ok      = true;
				} elseif ( ! \is_wp_error( $saveResult ) && \is_file( $tmpPath ) && \filesize( $tmpPath ) > 0 ) {
					$ok = true;
				}
			}
		}

		// 2. Direct Imagick Fallback
		if ( ! $ok && \class_exists( '\Imagick' ) ) {
			try {
				$im = new \Imagick( $fullPath );
				$im->stripImage();
				if ( $targetW > 0 && $targetH > 0 ) {
					$im->resizeImage( $targetW, $targetH, \Imagick::FILTER_LANCZOS, 1 );
					$resized = true;
				}
				if ( 'webp' === $ext ) {
					$im->setImageFormat( 'webp' );
					$im->setImageCompressionQuality( $quality );
				} elseif ( 'jpg' === $ext || 'jpeg' === $ext ) {
					$im->setImageFormat( 'jpeg' );
					$im->setImageCompressionQuality( $quality );
				} elseif ( 'png' === $ext ) {
					$im->setImageFormat( 'png' );
					$im->setOption( 'png:compression-level', '9' );
				}
				$ok = (bool) $im->writeImage( $tmpPath );
				$im->clear();
				$im->destroy();
			} catch ( \Throwable $e ) {
				$ok = false;
			}
		}

		// 3. Direct GD Fallback
		$gd_encoder_available = (
			( 'webp' === $ext && \function_exists( 'imagewebp' ) )
			|| ( ( 'jpg' === $ext || 'jpeg' === $ext ) && \function_exists( 'imagejpeg' ) )
			|| ( 'png' === $ext && \function_exists( 'imagepng' ) )
		);
		if ( ! $ok && $gd_encoder_available ) {
			$img = null;
			if ( 'webp' === $ext && \function_exists( 'imagecreatefromwebp' ) ) {
				$img = @\imagecreatefromwebp( $fullPath );
			} elseif ( ( 'jpg' === $ext || 'jpeg' === $ext ) && \function_exists( 'imagecreatefromjpeg' ) ) {
				$img = @\imagecreatefromjpeg( $fullPath );
			} elseif ( 'png' === $ext && \function_exists( 'imagecreatefrompng' ) ) {
				$img = @\imagecreatefrompng( $fullPath );
			}
			if ( $img ) {
				$workingImg = $img;
				if ( $targetW > 0 && $targetH > 0 && $origW > 0 && $origH > 0 ) {
					$canvas = @\imagecreatetruecolor( $targetW, $targetH );
					if ( $canvas ) {
						if ( 'png' === $ext || 'webp' === $ext ) {
							@\imagealphablending( $canvas, false );
							@\imagesavealpha( $canvas, true );
							$transparent = @\imagecolorallocatealpha( $canvas, 255, 255, 255, 127 );
							if ( false !== $transparent ) {
								@\imagefilledrectangle( $canvas, 0, 0, $targetW, $targetH, $transparent );
							}
						}
						if ( @\imagecopyresampled( $canvas, $img, 0, 0, 0, 0, $targetW, $targetH, $origW, $origH ) ) {
							$workingImg = $canvas;
							$resized    = true;
						}
					}
				}

				if ( 'webp' === $ext ) {
					$ok = @\imagewebp( $workingImg, $tmpPath, $quality );
				} elseif ( ( 'jpg' === $ext || 'jpeg' === $ext ) && \function_exists( 'imagejpeg' ) ) {
					$ok = @\imagejpeg( $workingImg, $tmpPath, $quality );
				} elseif ( 'png' === $ext && \function_exists( 'imagepng' ) ) {
					@\imagesavealpha( $workingImg, true );
					$ok = @\imagepng( $workingImg, $tmpPath, 9 );
				}

				if ( $workingImg !== $img ) {
					@\imagedestroy( $workingImg );
				}
				\imagedestroy( $img );
			}
		}

		if ( ! $ok || ! \is_file( $tmpPath ) ) {
			@\wp_delete_file( $tmpPath );
			return new \WP_Error( 'compress_failed', 'Local Imagick/GD compression failed.' );
		}

		$afterBytes = (int) \filesize( $tmpPath );
		if ( $afterBytes <= 0 || $afterBytes >= $beforeBytes ) {
			@\wp_delete_file( $tmpPath );
			return array(
				'rel_path'     => $relPath,
				'before_bytes' => $beforeBytes,
				'after_bytes'  => $beforeBytes,
				'saved_bytes'  => 0,
				'saved_pct'    => 0,
				'optimized'    => false,
				'message'      => 'Already optimal (no smaller output)',
			);
		}

		if ( ! function_exists( 'WP_Filesystem' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}
		\WP_Filesystem();
		global $wp_filesystem;
		$replaced = ( $wp_filesystem instanceof \WP_Filesystem_Base ) ? $wp_filesystem->move( $tmpPath, $fullPath, true ) : false;
		if ( ! $replaced ) {
			$replaced = @\copy( $tmpPath, $fullPath );
			@\wp_delete_file( $tmpPath );
		}

		if ( ! $replaced ) {
			return new \WP_Error( 'write_failed', 'Could not overwrite original file.' );
		}

		\clearstatcache( true, $fullPath );
		$finalBytes = (int) \filesize( $fullPath );
		$savedBytes = \max( 0, $beforeBytes - $finalBytes );
		$savedPct   = $beforeBytes > 0 ? \round( ( $savedBytes / $beforeBytes ) * 100, 1 ) : 0;

		$newDims = @\getimagesize( $fullPath );
		$finalW  = is_array( $newDims ) ? (int) $newDims[0] : 0;
		$finalH  = is_array( $newDims ) ? (int) $newDims[1] : 0;
		$dimStr  = ( $origW && $origH && $finalW && $finalH && ( $origW !== $finalW || $origH !== $finalH ) )
			? "{$origW}×{$origH} → {$finalW}×{$finalH}"
			: ( $finalW && $finalH ? "{$finalW}×{$finalH}" : '' );

		return array(
			'rel_path'     => $relPath,
			'before_bytes' => $beforeBytes,
			'after_bytes'  => $finalBytes,
			'saved_bytes'  => $savedBytes,
			'saved_pct'    => $savedPct,
			'dimensions'   => $dimStr,
			'resized'      => $resized,
			'optimized'    => true,
			'message'      => $resized ? "Resized ({$dimStr}) & compressed" : 'Compressed locally',
		);
	}
}
