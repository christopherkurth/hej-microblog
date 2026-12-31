<?php
/**
 * HEJ Location: who manages the location of micro posts, and GPS data of photos.
 *
 * HEJ Location manages the location of a post type once it is enabled in its
 * settings; it then registers its own meta fields for the type on init
 * (priority 25). is_responsible() reads that registration, so everything
 * here follows one decision without reading the settings of HEJ Location.
 *
 * HEJ Microblog removes the location data from the image files of micro
 * posts, so HEJ Location cannot read it from the file any more. It asks the
 * filter hejlocation_attachment_gps first; this class answers it with the
 * data the plugin stored before the removal (_hejmicroblog_gps).
 *
 * Without HEJ Location the filter is never applied and the field is never
 * registered, so nothing happens.
 *
 * @package hej-microblog
 * @since   1.0.0-beta.2
 * @since   1.0.0-rc.1 Added is_responsible() and has_location().
 */

declare(strict_types=1);

namespace HejChris\HejMicroblog\Location;

use HejChris\HejMicroblog\PostType;

defined( 'ABSPATH' ) || exit;

/**
 * Integration with HEJ Location.
 *
 * @since 1.0.0-beta.2
 */
final class HejLocation {

	/**
	 * Meta field of HEJ Location with the exact coordinates.
	 *
	 * Registered for a post type: HEJ Location manages its locations.
	 * Stored for a post: HEJ Location set the location of that post.
	 *
	 * @since 1.0.0-rc.1
	 * @var string
	 */
	public const string EXACT_META = '_hejlocation_exact';

	/**
	 * Filter of HEJ Location asked before it reads an image file.
	 *
	 * @since 1.0.0-beta.2
	 * @since 1.0.0-rc.1 The name of HEJ Location 1.0.4.
	 * @var string
	 */
	public const string GPS_FILTER = 'hejlocation_attachment_gps';

	/**
	 * Registers the hooks.
	 *
	 * @since 1.0.0-beta.2
	 *
	 * @return void
	 */
	public static function register(): void {
		add_filter( self::GPS_FILTER, array( self::class, 'attachment_gps' ), 10, 2 );
	}

	/**
	 * Whether HEJ Location manages the location of micro posts on this site.
	 *
	 * Reliable after init priority 25, where HEJ Location registers its fields.
	 *
	 * @since 1.0.0-rc.1
	 *
	 * @return bool
	 */
	public static function is_responsible(): bool {
		return registered_meta_key_exists( 'post', self::EXACT_META, PostType::NAME );
	}

	/**
	 * Whether the location of a post was set with HEJ Location.
	 *
	 * Also true while HEJ Location is not active or not enabled for micro
	 * posts. Its geo_* fields are then rounded to the output precision the
	 * author chose; exact coordinates of a photo would undo that.
	 *
	 * @since 1.0.0-rc.1
	 *
	 * @param int $post_id Post ID.
	 * @return bool
	 */
	public static function has_location( int $post_id ): bool {
		return metadata_exists( 'post', $post_id, self::EXACT_META );
	}

	/**
	 * Why "Location from photo" must not write to a post although the panel is shown.
	 *
	 * @since 1.0.0-rc.1
	 *
	 * @param int $post_id Post ID.
	 * @return string Message for the editor, '' if it may write.
	 */
	public static function photo_refusal( int $post_id ): string {
		return self::has_location( $post_id )
			? __( 'The location of this micro post was set with HEJ Location. To take it from a photo, enable micro posts in the settings of HEJ Location. You can still show, hide or remove the location here.', 'hej-microblog' )
			: '';
	}

	/**
	 * Answers hejlocation_attachment_gps in the format of HEJ Location.
	 *
	 * An answer of an earlier callback is kept. Not typed: filter callback.
	 *
	 * @since 1.0.0-beta.2
	 *
	 * @param mixed $gps           Answer so far, null by default.
	 * @param mixed $attachment_id Attachment ID.
	 * @return mixed array{lat: float, lng: float, captured_at: int|null}, null without stored data,
	 *               or the unchanged earlier answer.
	 */
	public static function attachment_gps( $gps, $attachment_id ) {
		if ( null !== $gps ) {
			return $gps;
		}

		if ( ! is_numeric( $attachment_id ) || (int) $attachment_id <= 0 ) {
			return null;
		}

		return self::to_hej_location( (int) $attachment_id, hejmicroblog_get_attachment_gps( (int) $attachment_id ) );
	}

	/**
	 * Converts stored location data to the format of HEJ Location.
	 *
	 * @since 1.0.0-beta.2
	 *
	 * @param int                       $attachment_id Attachment ID.
	 * @param array<string, mixed>|null $data          Location data of hejmicroblog_get_attachment_gps().
	 * @return array{lat: float, lng: float, captured_at: int|null}|null
	 */
	public static function to_hej_location( int $attachment_id, ?array $data ): ?array {
		$coordinates = FromImage::coordinates( $data );

		if ( null === $coordinates ) {
			return null;
		}

		return array(
			'lat'         => $coordinates[0],
			'lng'         => $coordinates[1],
			'captured_at' => self::captured_at( $attachment_id, (array) $data ),
		);
	}

	/**
	 * Capture time as Unix time.
	 *
	 * The GPS time stamp is UTC and exact. Without it the capture time that
	 * WordPress read from the camera data (local camera time stored as UTC,
	 * as HEJ Location does without an offset), for videos the creation time
	 * WordPress read from the video.
	 *
	 * @since 1.0.0-beta.2
	 * @since 1.0.0-rc.1 Creation time of videos.
	 *
	 * @param int                  $attachment_id Attachment ID.
	 * @param array<string, mixed> $data          Location data.
	 * @return int|null
	 */
	private static function captured_at( int $attachment_id, array $data ): ?int {
		if ( isset( $data['timestamp'] ) && is_string( $data['timestamp'] ) && '' !== $data['timestamp'] ) {
			$time = strtotime( $data['timestamp'] );

			if ( false !== $time ) {
				return $time;
			}
		}

		$meta    = wp_get_attachment_metadata( $attachment_id );
		$created = is_array( $meta ) && isset( $meta['image_meta'] ) && is_array( $meta['image_meta'] ) ? ( $meta['image_meta']['created_timestamp'] ?? 0 ) : 0;

		// wp_read_video_metadata() stores it at the top level.
		if ( ( ! is_numeric( $created ) || (int) $created <= 0 ) && is_array( $meta ) ) {
			$created = $meta['created_timestamp'] ?? 0;
		}

		return is_numeric( $created ) && (int) $created > 0 ? (int) $created : null;
	}
}
