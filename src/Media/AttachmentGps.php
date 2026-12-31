<?php
/**
 * Removes location data from the images and videos of micro posts.
 *
 * Scope: images and videos uploaded to a micro post (post_parent is a
 * hejmicroblog) and those used in a micro post when it is saved. Other uploads
 * are not touched. Videos: MP4, MOV, M4V, 3GP/3G2 (Gps\Formats\Movie); the
 * video of a motion photo is cleaned with the photo.
 *
 * Order (WordPress 7.2):
 * 1. add_attachment: the uploaded file is in the uploads folder and nothing
 *    was derived from it yet. Its location data is read and stored
 *    privately, then removed from the file. Sizes, "-scaled" and converted
 *    files (HEIC → JPEG) created afterwards inherit no location data, also
 *    with Imagick (which keeps the EXIF and XMP profiles when resizing).
 * 2. wp_generate_attachment_metadata (priority 1; on upload, after the
 *    post-processing of a failed upload and after client-side processing
 *    via sideload/finalize): every file of the attachment is checked
 *    (file, "-scaled", sizes, original_image) and cleaned where location
 *    data is found, then read again. Camera fields are added to image_meta.
 * 3. save_post_hejmicroblog (priority 5, before wp_after_insert_post): images
 *    and videos used in the content (PostImages::media_ids()) that were
 *    never checked, are pending or failed, are processed completely.
 *
 * Videos: WordPress reads their metadata with getID3 in
 * wp_generate_attachment_metadata(), after step 1. Core keeps no location
 * from MP4/MOV; step 2 still drops every key that names a location (another
 * plugin may add them through wp_read_video_metadata). A cover image in the
 * video (covr), which core turns into an attachment of its own, is cleaned
 * in place in step 1, before core extracts it. No camera fields are added
 * to the metadata of videos.
 *
 * A failure never blocks an upload; it is recorded as status "failed".
 *
 * @package hej-microblog
 * @since   0.3.0
 * @since   1.0.0-rc.1 Videos and motion photos.
 */

declare(strict_types=1);

namespace HejChris\HejMicroblog\Media;

use HejChris\HejMicroblog\Gps\FileProcessor;
use HejChris\HejMicroblog\Gps\Report;
use HejChris\HejMicroblog\PostType;
use WP_Post;

defined( 'ABSPATH' ) || exit;

/**
 * Location data removal for attachments.
 *
 * @since 0.3.0
 */
final class AttachmentGps {

	/**
	 * MIME types that are processed.
	 *
	 * @since 0.3.0
	 * @since 1.0.0-rc.1 Added the video types.
	 * @var string[]
	 */
	public const array MIME_TYPES = array( 'image/jpeg', 'image/png', 'image/webp', 'image/heic', 'image/heif', 'image/avif', 'video/mp4', 'video/quicktime', 'video/x-m4v', 'video/3gpp', 'video/3gpp2' );

	/**
	 * Video MIME types that are processed (ISOBMFF and QuickTime containers).
	 *
	 * @since 1.0.0-rc.1
	 * @var string[]
	 */
	public const array VIDEO_MIME_TYPES = array( 'video/mp4', 'video/quicktime', 'video/x-m4v', 'video/3gpp', 'video/3gpp2' );

	/**
	 * Keys of video metadata that name a location (dropped in step 2).
	 *
	 * @since 1.0.0-rc.1
	 * @var string
	 */
	private const string LOCATION_KEY_PATTERN = '/(?:^|[_\-.])(?:gps|location|latitude|longitude|geo|geotag|iso6709|xyz|loci|coordinates)(?:$|[_\-.])/i';

	/**
	 * Camera data read on upload, per attachment ID (for image_meta).
	 *
	 * @since 0.3.0
	 * @var array<int, array<string, string|int|float>>
	 */
	private static array $camera = array();

	/**
	 * Registers the hooks.
	 *
	 * @since 0.3.0
	 *
	 * @return void
	 */
	public static function register(): void {
		add_action( 'add_attachment', array( self::class, 'on_add_attachment' ), 1 );
		add_filter( 'wp_generate_attachment_metadata', array( self::class, 'on_generate_metadata' ), 1, 2 );
		add_action( 'save_post_' . PostType::NAME, array( self::class, 'on_save_micro' ), 5, 2 );
	}

	/**
	 * Step 1: reads, stores and removes the location data of a fresh upload.
	 *
	 * @since 0.3.0
	 *
	 * @param int $attachment_id Attachment ID.
	 * @return void
	 */
	public static function on_add_attachment( $attachment_id ): void {
		$attachment_id = (int) $attachment_id;

		if ( ! self::is_supported( $attachment_id ) || ! self::has_micro_parent( $attachment_id ) ) {
			return;
		}

		$file = get_attached_file( $attachment_id, true );

		if ( ! is_string( $file ) || ! is_file( $file ) ) {
			return;
		}

		$processor = new FileProcessor();
		$before    = $processor->inspect( $file );

		AttachmentMeta::store_location( $attachment_id, $before );
		self::$camera[ $attachment_id ] = $before->camera;

		$processor->strip( $file );

		// Final status follows when all files exist (step 2).
		AttachmentMeta::set_status( $attachment_id, AttachmentMeta::STATUS_PENDING );
	}

	/**
	 * Step 2: checks and cleans every file once the metadata is complete.
	 *
	 * @since 0.3.0
	 *
	 * @param mixed $metadata      Attachment metadata.
	 * @param mixed $attachment_id Attachment ID.
	 * @return mixed
	 */
	public static function on_generate_metadata( $metadata, $attachment_id ) {
		$attachment_id = (int) $attachment_id;

		if ( ! is_array( $metadata ) || ! self::in_scope( $attachment_id ) || ! self::is_supported( $attachment_id ) ) {
			return $metadata;
		}

		$metadata = self::process( $attachment_id, $metadata )['metadata'];

		return self::is_video( $attachment_id ) ? self::without_location_keys( $metadata ) : $metadata;
	}

	/**
	 * Drops every key of video metadata that names a location (recursive).
	 *
	 * @since 1.0.0-rc.1
	 *
	 * @param array<int|string, mixed> $metadata Metadata of wp_read_video_metadata().
	 * @return array<int|string, mixed>
	 */
	private static function without_location_keys( array $metadata ): array {
		foreach ( $metadata as $key => $value ) {
			if ( is_string( $key ) && 'image' !== $key && 1 === preg_match( self::LOCATION_KEY_PATTERN, $key ) ) {
				unset( $metadata[ $key ] );
			} elseif ( is_array( $value ) && 'image' !== $key ) {
				$metadata[ $key ] = self::without_location_keys( $value );
			}
		}

		return $metadata;
	}

	/**
	 * Step 3: processes images and videos of a micro post that are not clean yet.
	 *
	 * @since 0.3.0
	 * @since 1.0.0-rc.1 Also videos (PostImages::media_ids()).
	 *
	 * @param int     $post_id Post ID.
	 * @param WP_Post $post    Post.
	 * @return void
	 */
	public static function on_save_micro( $post_id, $post ): void {
		if ( ! $post instanceof WP_Post || wp_is_post_revision( (int) $post_id ) || wp_is_post_autosave( (int) $post_id ) ) {
			return;
		}

		foreach ( PostImages::media_ids( $post ) as $attachment_id ) {
			$status = AttachmentMeta::get_status( $attachment_id );

			if ( AttachmentMeta::STATUS_REMOVED === $status || AttachmentMeta::STATUS_NONE === $status ) {
				continue;
			}

			if ( self::is_supported( $attachment_id ) ) {
				self::process_attachment( $attachment_id );
			}
		}
	}

	/**
	 * Processes an attachment completely and saves its metadata.
	 *
	 * Used on save, by the REST endpoint "strip" and by WP-CLI.
	 *
	 * @since 0.3.0
	 *
	 * @param int $attachment_id Attachment ID.
	 * @return array{status: string, reason: string, files: array<string, array{format: string, location: bool, sources: string[], error: string}>}
	 */
	public static function process_attachment( int $attachment_id ): array {
		$metadata = wp_get_attachment_metadata( $attachment_id );
		$metadata = is_array( $metadata ) ? $metadata : array();
		$result   = self::process( $attachment_id, $metadata );

		if ( $result['metadata'] !== $metadata && array() !== $result['metadata'] ) {
			wp_update_attachment_metadata( $attachment_id, $result['metadata'] );
		}

		unset( $result['metadata'] );

		return $result;
	}

	/**
	 * Checks every file of an attachment without changing anything.
	 *
	 * @since 0.3.0
	 *
	 * @param int $attachment_id Attachment ID.
	 * @return array<string, Report> Reports per absolute path.
	 */
	public static function inspect_attachment( int $attachment_id ): array {
		$metadata  = wp_get_attachment_metadata( $attachment_id );
		$processor = new FileProcessor();
		$reports   = array();

		foreach ( array_keys( self::files( $attachment_id, is_array( $metadata ) ? $metadata : array() ) ) as $path ) {
			$reports[ $path ] = $processor->inspect( $path );
		}

		return $reports;
	}

	/**
	 * Reads, stores and removes the location data of all files.
	 *
	 * @since 0.3.0
	 *
	 * @param int                  $attachment_id Attachment ID.
	 * @param array<string, mixed> $metadata      Attachment metadata.
	 * @return array{status: string, reason: string, files: array<string, array<string, mixed>>, metadata: array<string, mixed>}
	 */
	private static function process( int $attachment_id, array $metadata ): array {
		$files     = self::files( $attachment_id, $metadata );
		$processor = new FileProcessor();
		$previous  = AttachmentMeta::get_status( $attachment_id );

		if ( array() === $files ) {
			AttachmentMeta::set_status( $attachment_id, AttachmentMeta::STATUS_FAILED, 'missing_files' );
			return array(
				'status'   => AttachmentMeta::STATUS_FAILED,
				'reason'   => 'missing_files',
				'files'    => array(),
				'metadata' => $metadata,
			);
		}

		// Read everything before any file changes; the original comes first.
		$reports = array();
		foreach ( $files as $path => $role ) {
			$reports[ $path ] = $processor->inspect( $path );
		}
		uksort( $reports, static fn( string $a, string $b ): int => ( 'original' === $files[ $b ] ) <=> ( 'original' === $files[ $a ] ) );

		foreach ( $reports as $report ) {
			AttachmentMeta::store_location( $attachment_id, $report );
		}

		// Camera fields belong to image_meta of images; videos keep the metadata WordPress read.
		if ( ! self::is_video( $attachment_id ) ) {
			$metadata = self::merge_camera( $attachment_id, $metadata, $reports );
		}

		// Remove where needed.
		$errors = array();
		foreach ( $reports as $path => $report ) {
			if ( $report->has_location() ) {
				$result = $processor->strip( $path );
				if ( '' !== $result['error'] ) {
					$errors[ $path ] = $result['error'];
				}
			} elseif ( array() !== $report->errors ) {
				$errors[ $path ] = $report->errors[0];
			}
		}

		// HEIF/AVIF original that cannot be cleaned: delete it once a converted file exists.
		foreach ( array_keys( $errors ) as $path ) {
			if ( 'original' !== $files[ $path ] || 'isobmff' !== $reports[ $path ]->format ) {
				continue;
			}

			$main = self::main_file( $attachment_id, $metadata );

			if ( '' !== $main && $main !== $path && is_file( $main ) && ! isset( $errors[ $main ] ) && 'isobmff' !== FileProcessor::detect( (string) self::head( $main ) ) ) {
				wp_delete_file( $path );

				if ( ! is_file( $path ) ) {
					unset( $metadata['original_image'], $errors[ $path ], $files[ $path ] );
				}
			}
		}

		// Read again: only files without location data count as clean.
		$summary = array();
		foreach ( array_keys( $files ) as $path ) {
			$after = $processor->inspect( $path );

			if ( ! isset( $errors[ $path ] ) && $after->has_location() ) {
				$errors[ $path ] = 'still_present';
			}

			$summary[ basename( $path ) ] = array(
				'format'   => $after->format,
				'location' => $after->has_location(),
				'sources'  => $after->sources,
				'error'    => $errors[ $path ] ?? '',
			);
		}

		if ( array() !== $errors ) {
			$status = AttachmentMeta::STATUS_FAILED;
			$reason = (string) reset( $errors );
		} else {
			$status = null !== AttachmentMeta::get_location( $attachment_id ) ? AttachmentMeta::STATUS_REMOVED : AttachmentMeta::STATUS_NONE;
			$reason = '';
		}

		AttachmentMeta::set_status( $attachment_id, $status, $reason, array_map( 'basename', array_keys( $errors ) ) );

		if ( AttachmentMeta::STATUS_REMOVED === $status && AttachmentMeta::STATUS_REMOVED !== $previous ) {
			/**
			 * Fires once the location data of an image or video was removed from all its files.
			 *
			 * The stored data stays available via hejmicroblog_get_attachment_gps().
			 *
			 * @since 0.3.0
			 * @since 1.0.0-rc.1 Renamed to the prefix hejmicroblog_ (old name in CHANGELOG.md).
			 * @since 1.0.0-rc.1 Also for videos.
			 *
			 * @param int                  $attachment_id Attachment ID.
			 * @param array<string, mixed> $location      Stored location data (private, never output it unasked).
			 */
			do_action( 'hejmicroblog_gps_removed', $attachment_id, AttachmentMeta::get_location( $attachment_id ) );
		}

		return array(
			'status'   => $status,
			'reason'   => $reason,
			'files'    => $summary,
			'metadata' => $metadata,
		);
	}

	/**
	 * Lists the existing files of an attachment.
	 *
	 * @since 0.3.0
	 *
	 * @param int                  $attachment_id Attachment ID.
	 * @param array<string, mixed> $metadata      Attachment metadata.
	 * @return array<string, string> Role (file, size, original) per absolute path.
	 */
	public static function files( int $attachment_id, array $metadata ): array {
		$attached = get_attached_file( $attachment_id, true );

		if ( ! is_string( $attached ) || '' === $attached ) {
			return array();
		}

		$dir   = dirname( $attached );
		$files = array( $attached => 'file' );

		if ( ! empty( $metadata['file'] ) && is_string( $metadata['file'] ) ) {
			$files[ $dir . '/' . wp_basename( $metadata['file'] ) ] = 'file';
		}

		if ( ! empty( $metadata['sizes'] ) && is_array( $metadata['sizes'] ) ) {
			foreach ( $metadata['sizes'] as $size ) {
				if ( ! empty( $size['file'] ) && is_string( $size['file'] ) ) {
					$files[ $dir . '/' . wp_basename( $size['file'] ) ] = 'size';
				}

				// Additional formats per size (e.g. modern image formats).
				if ( ! empty( $size['sources'] ) && is_array( $size['sources'] ) ) {
					foreach ( $size['sources'] as $source ) {
						if ( ! empty( $source['file'] ) && is_string( $source['file'] ) ) {
							$files[ $dir . '/' . wp_basename( $source['file'] ) ] = 'size';
						}
					}
				}
			}
		}

		if ( ! empty( $metadata['original_image'] ) && is_string( $metadata['original_image'] ) ) {
			$files[ $dir . '/' . wp_basename( $metadata['original_image'] ) ] = 'original';
		}

		return array_filter( $files, static fn( string $role, string $path ): bool => is_file( $path ), ARRAY_FILTER_USE_BOTH );
	}

	/**
	 * Adds camera fields to image_meta (never GPS: image_meta is public via REST).
	 *
	 * WordPress reads camera, aperture, focal length, ISO, shutter speed and
	 * orientation from JPEG with exif_read_data(), but nothing from HEIC and
	 * no lens or make. Empty fields are filled, the extras make, lens_make,
	 * lens_model, exposure_bias and focal_length_35mm are added.
	 *
	 * @since 0.3.0
	 *
	 * @param int                   $attachment_id Attachment ID.
	 * @param array<string, mixed>  $metadata      Attachment metadata.
	 * @param array<string, Report> $reports       Reports, original first.
	 * @return array<string, mixed>
	 */
	private static function merge_camera( int $attachment_id, array $metadata, array $reports ): array {
		$camera = self::$camera[ $attachment_id ] ?? array();

		foreach ( $reports as $report ) {
			$camera += $report->camera;
		}

		if ( array() === $camera ) {
			return $metadata;
		}

		$image_meta = isset( $metadata['image_meta'] ) && is_array( $metadata['image_meta'] ) ? $metadata['image_meta'] : array();

		foreach ( $camera as $key => $value ) {
			$current = $image_meta[ $key ] ?? '';

			if ( '' === $current || '0' === (string) $current || 0 === $current ) {
				$image_meta[ $key ] = is_string( $value ) ? sanitize_text_field( $value ) : (string) $value;
			}
		}

		$metadata['image_meta'] = $image_meta;

		return $metadata;
	}

	/**
	 * Path of the main file (the converted or scaled one).
	 *
	 * @since 0.3.0
	 *
	 * @param int                  $attachment_id Attachment ID.
	 * @param array<string, mixed> $metadata      Attachment metadata.
	 * @return string
	 */
	private static function main_file( int $attachment_id, array $metadata ): string {
		$attached = get_attached_file( $attachment_id, true );

		if ( ! is_string( $attached ) ) {
			return '';
		}

		if ( ! empty( $metadata['file'] ) && is_string( $metadata['file'] ) ) {
			return dirname( $attached ) . '/' . wp_basename( $metadata['file'] );
		}

		return $attached;
	}

	/**
	 * Reads the first bytes of a file (format detection).
	 *
	 * @since 0.3.0
	 * @since 1.0.0-rc.1 Reads as many bytes as FileProcessor::detect() needs.
	 *
	 * @param string $path Path.
	 * @return string
	 */
	private static function head( string $path ): string {
		return FileProcessor::head( $path );
	}

	/**
	 * Whether an attachment belongs to the scope: checked before or attached to a micro post.
	 *
	 * @since 0.3.0
	 *
	 * @param int $attachment_id Attachment ID.
	 * @return bool
	 */
	public static function in_scope( int $attachment_id ): bool {
		return '' !== AttachmentMeta::get_status( $attachment_id ) || self::has_micro_parent( $attachment_id );
	}

	/**
	 * Whether the attachment is attached to a micro post.
	 *
	 * @since 0.3.0
	 *
	 * @param int $attachment_id Attachment ID.
	 * @return bool
	 */
	private static function has_micro_parent( int $attachment_id ): bool {
		$parent = (int) wp_get_post_parent_id( $attachment_id );

		return $parent > 0 && PostType::NAME === get_post_type( $parent );
	}

	/**
	 * Whether the attachment is an image or video of a supported type.
	 *
	 * @since 0.3.0
	 * @since 1.0.0-rc.1 Also videos.
	 *
	 * @param int $attachment_id Attachment ID.
	 * @return bool
	 */
	public static function is_supported( int $attachment_id ): bool {
		return 'attachment' === get_post_type( $attachment_id ) && in_array( (string) get_post_mime_type( $attachment_id ), self::MIME_TYPES, true );
	}

	/**
	 * Whether the attachment is a video of a supported type.
	 *
	 * @since 1.0.0-rc.1
	 *
	 * @param int $attachment_id Attachment ID.
	 * @return bool
	 */
	public static function is_video( int $attachment_id ): bool {
		return 'attachment' === get_post_type( $attachment_id ) && in_array( (string) get_post_mime_type( $attachment_id ), self::VIDEO_MIME_TYPES, true );
	}
}
