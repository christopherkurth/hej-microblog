<?php
/**
 * Private location meta of attachments and the status of the GPS removal.
 *
 * - _hejmicroblog_gps: location data read before removal (latitude, longitude,
 *   altitude, direction, direction_ref, timestamp as decimal values/ISO 8601,
 *   place with city, region, country, country_code, sublocation, plus
 *   sources and read_at). Never in the REST API, never public.
 * - _hejmicroblog_gps_status: none, pending, removed or failed.
 * - _hejmicroblog_gps_report: reason (code), time (UNIX), files (basenames that
 *   still contain location data).
 *
 * @package hej-microblog
 * @since   0.3.0
 */

declare(strict_types=1);

namespace HejChris\HejMicroblog\Media;

use HejChris\HejMicroblog\Gps\Report;

defined( 'ABSPATH' ) || exit;

/**
 * Attachment meta of the location data.
 *
 * @since 0.3.0
 */
final class AttachmentMeta {

	/**
	 * Meta key: stored location data.
	 *
	 * @since 0.3.0
	 * @var string
	 */
	public const string GPS = '_hejmicroblog_gps';

	/**
	 * Meta key: status of the removal.
	 *
	 * @since 0.3.0
	 * @var string
	 */
	public const string STATUS = '_hejmicroblog_gps_status';

	/**
	 * Meta key: details of the last check.
	 *
	 * @since 0.3.0
	 * @var string
	 */
	public const string REPORT = '_hejmicroblog_gps_report';

	/**
	 * Status: no location data found.
	 *
	 * @since 0.3.0
	 * @var string
	 */
	public const string STATUS_NONE = 'none';

	/**
	 * Status: read, removal not finished yet (upload in progress).
	 *
	 * @since 0.3.0
	 * @var string
	 */
	public const string STATUS_PENDING = 'pending';

	/**
	 * Status: location data removed from every file.
	 *
	 * @since 0.3.0
	 * @var string
	 */
	public const string STATUS_REMOVED = 'removed';

	/**
	 * Status: at least one file still contains location data or could not be checked.
	 *
	 * @since 0.3.0
	 * @var string
	 */
	public const string STATUS_FAILED = 'failed';

	/**
	 * GPS fields that are stored.
	 *
	 * @since 0.3.0
	 * @var string[]
	 */
	private const array GPS_FIELDS = array( 'latitude', 'longitude', 'altitude', 'direction', 'direction_ref', 'timestamp' );

	/**
	 * Registers the hooks.
	 *
	 * @since 0.3.0
	 *
	 * @return void
	 */
	public static function register(): void {
		add_action( 'init', array( self::class, 'register_meta' ) );
	}

	/**
	 * Registers the meta keys for attachments, all without REST access.
	 *
	 * @since 0.3.0
	 *
	 * @return void
	 */
	public static function register_meta(): void {
		$common = array(
			'single'        => true,
			'show_in_rest'  => false,
			'auth_callback' => array( self::class, 'can_edit' ),
		);

		register_post_meta(
			'attachment',
			self::GPS,
			$common + array(
				'type'        => 'object',
				'description' => __( 'Location data of the image or video, read before it was removed from the files. Private.', 'hej-microblog' ),
			)
		);
		register_post_meta(
			'attachment',
			self::STATUS,
			$common + array(
				'type'              => 'string',
				'description'       => __( 'Status of the removal of location data.', 'hej-microblog' ),
				'sanitize_callback' => array( self::class, 'sanitize_status' ),
			)
		);
		register_post_meta(
			'attachment',
			self::REPORT,
			$common + array(
				'type'        => 'object',
				'description' => __( 'Details of the last check for location data.', 'hej-microblog' ),
			)
		);
	}

	/**
	 * Whether the current user may edit the meta of an attachment.
	 *
	 * @since 0.3.0
	 *
	 * @param mixed  $allowed  Unused.
	 * @param string $meta_key Unused.
	 * @param int    $post_id  Attachment ID.
	 * @return bool
	 */
	public static function can_edit( $allowed, $meta_key, $post_id ): bool {
		unset( $allowed, $meta_key );

		return current_user_can( 'edit_post', (int) $post_id );
	}

	/**
	 * Sanitizes a status; unknown values become ''.
	 *
	 * @since 0.3.0
	 *
	 * @param mixed $value Raw value.
	 * @return string
	 */
	public static function sanitize_status( $value ): string {
		$value = is_string( $value ) ? $value : '';

		return in_array( $value, array( self::STATUS_NONE, self::STATUS_PENDING, self::STATUS_REMOVED, self::STATUS_FAILED ), true ) ? $value : '';
	}

	/**
	 * Returns the status of an attachment.
	 *
	 * @since 0.3.0
	 *
	 * @param int $attachment_id Attachment ID.
	 * @return string '' if never checked.
	 */
	public static function get_status( int $attachment_id ): string {
		return self::sanitize_status( get_post_meta( $attachment_id, self::STATUS, true ) );
	}

	/**
	 * Returns the details of the last check.
	 *
	 * @since 0.3.0
	 *
	 * @param int $attachment_id Attachment ID.
	 * @return array{reason: string, time: int, files: string[]}
	 */
	public static function get_report( int $attachment_id ): array {
		$report = get_post_meta( $attachment_id, self::REPORT, true );
		$report = is_array( $report ) ? $report : array();

		return array(
			'reason' => isset( $report['reason'] ) ? (string) $report['reason'] : '',
			'time'   => isset( $report['time'] ) ? (int) $report['time'] : 0,
			'files'  => isset( $report['files'] ) && is_array( $report['files'] ) ? array_map( 'strval', $report['files'] ) : array(),
		);
	}

	/**
	 * Stores status and details.
	 *
	 * @since 0.3.0
	 *
	 * @param int      $attachment_id Attachment ID.
	 * @param string   $status        Status.
	 * @param string   $reason        Reason code ('' if none).
	 * @param string[] $files         Basenames of files that still contain location data or failed.
	 * @return void
	 */
	public static function set_status( int $attachment_id, string $status, string $reason = '', array $files = array() ): void {
		update_post_meta( $attachment_id, self::STATUS, self::sanitize_status( $status ) );
		update_post_meta(
			$attachment_id,
			self::REPORT,
			array(
				'reason' => sanitize_key( $reason ),
				'time'   => time(),
				'files'  => array_values( array_map( 'sanitize_file_name', $files ) ),
			)
		);
	}

	/**
	 * Returns the stored location data.
	 *
	 * @since 0.3.0
	 *
	 * @param int $attachment_id Attachment ID.
	 * @return array<string, mixed>|null Null if none was stored.
	 */
	public static function get_location( int $attachment_id ): ?array {
		$data = get_post_meta( $attachment_id, self::GPS, true );

		return is_array( $data ) && array() !== $data ? $data : null;
	}

	/**
	 * Stores the location data of a report; values that are already stored win.
	 *
	 * @since 0.3.0
	 *
	 * @param int    $attachment_id Attachment ID.
	 * @param Report $report        Report of a file before removal.
	 * @return bool Whether something was stored.
	 */
	public static function store_location( int $attachment_id, Report $report ): bool {
		if ( ! $report->has_location() ) {
			return false;
		}

		$stored = self::get_location( $attachment_id ) ?? array();
		$data   = $stored;

		foreach ( self::GPS_FIELDS as $field ) {
			if ( ! isset( $data[ $field ] ) && isset( $report->gps[ $field ] ) ) {
				$data[ $field ] = is_float( $report->gps[ $field ] ) ? $report->gps[ $field ] : sanitize_text_field( (string) $report->gps[ $field ] );
			}
		}

		$place = isset( $data['place'] ) && is_array( $data['place'] ) ? $data['place'] : array();
		foreach ( $report->place as $field => $value ) {
			if ( ! isset( $place[ $field ] ) ) {
				$place[ $field ] = sanitize_text_field( $value );
			}
		}
		if ( array() !== $place ) {
			$data['place'] = $place;
		}

		$sources         = isset( $data['sources'] ) && is_array( $data['sources'] ) ? $data['sources'] : array();
		$data['sources'] = array_values( array_unique( array_merge( $sources, $report->sources ) ) );
		$data['read_at'] = $data['read_at'] ?? gmdate( 'c' );

		if ( $data === $stored ) {
			return false;
		}

		update_post_meta( $attachment_id, self::GPS, $data );

		return true;
	}

	/**
	 * Label of a status.
	 *
	 * @since 0.3.0
	 *
	 * @param string $status Status ('' = never checked).
	 * @return string
	 */
	public static function status_label( string $status ): string {
		return match ( $status ) {
			self::STATUS_NONE    => __( 'No location data', 'hej-microblog' ),
			self::STATUS_PENDING => __( 'Check in progress', 'hej-microblog' ),
			self::STATUS_REMOVED => __( 'Location data removed', 'hej-microblog' ),
			self::STATUS_FAILED  => __( 'Location data could not be removed', 'hej-microblog' ),
			default              => __( 'Not checked yet', 'hej-microblog' ),
		};
	}

	/**
	 * Message of a reason code.
	 *
	 * @since 0.3.0
	 * @since 1.0.0-rc.1 Reasons of videos and motion photos.
	 *
	 * @param string $reason Reason code.
	 * @return string '' for no reason.
	 */
	public static function reason_message( string $reason ): string {
		return match ( $reason ) {
			''                   => '',
			'unreadable'         => __( 'A file of the image or video could not be read.', 'hej-microblog' ),
			'unsupported_format' => __( 'The file format is not supported.', 'hej-microblog' ),
			'parse_error'        => __( 'The metadata of a file could not be read completely.', 'hej-microblog' ),
			'extended_xmp'       => __( 'A file contains location data in extended XMP metadata, which cannot be removed without rewriting the file.', 'hej-microblog' ),
			'compressed_xmp'     => __( 'A file contains compressed XMP metadata, which cannot be checked.', 'hej-microblog' ),
			'unsupported_item'   => __( 'The metadata of the HEIF/AVIF file are stored in an unsupported way.', 'hej-microblog' ),
			'write_failed'       => __( 'A cleaned file could not be written. Check the permissions of the uploads folder.', 'hej-microblog' ),
			'decode_failed'      => __( 'A cleaned file could not be decoded, so the original was kept.', 'hej-microblog' ),
			'validation_failed', 'length_changed' => __( 'A cleaned file failed the structure check, so the original was kept.', 'hej-microblog' ),
			'camera_changed'     => __( 'Cleaning would have changed the camera data, so the original was kept.', 'hej-microblog' ),
			'still_present'      => __( 'A file still contains location data after cleaning.', 'hej-microblog' ),
			'missing_files'      => __( 'The image or video has no files.', 'hej-microblog' ),
			'location_track'     => __( 'The video records the location continuously in a metadata track (e.g. GPS of an action camera or drone). The plugin cannot remove it, so the original was kept.', 'hej-microblog' ),
			'unknown_track'      => __( 'The video contains a metadata track of an unknown kind, which the plugin cannot check for location data.', 'hej-microblog' ),
			'video_unreadable'   => __( 'The photo contains a video (motion photo) that could not be read.', 'hej-microblog' ),
			'limit_exceeded'     => __( 'The metadata of a file are too large or too deeply nested to be checked safely.', 'hej-microblog' ),
			'xmp_encoding'       => __( 'A file contains XMP metadata in an encoding whose location data cannot be removed without changing its length.', 'hej-microblog' ),
			'compressed_movie'   => __( 'The video stores its metadata compressed, so the plugin cannot check it for location data. The original was kept.', 'hej-microblog' ),
			'residual_location'  => __( 'The metadata of a file contain coordinates that the plugin cannot remove safely, so the original was kept.', 'hej-microblog' ),
			'unexpected_error'   => __( 'An unexpected error occurred while checking or cleaning a file, so the original was kept.', 'hej-microblog' ),
			default              => __( 'Unknown error.', 'hej-microblog' ),
		};
	}
}
