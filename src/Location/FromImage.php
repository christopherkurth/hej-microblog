<?php
/**
 * Takes the location of a micro post from one of its images or videos.
 *
 * The image or video keeps its location data privately in _hejmicroblog_gps
 * (read before it was removed from the files). This class copies coordinates and
 * place name into the Geodata fields of the post. The location starts
 * private (geo_public = 0); the author decides whether it is shown.
 *
 * A location plugin can take over with the filter
 * hejmicroblog_location_from_image (return false) or react to the action
 * hejmicroblog_location_from_image_saved. While the location panel is
 * hidden (hejmicroblog_location_ui), nothing is written at all.
 *
 * @package hej-microblog
 * @since   0.6.0
 */

declare(strict_types=1);

namespace HejChris\HejMicroblog\Location;

use HejChris\HejMicroblog\Media\PostImages;
use HejChris\HejMicroblog\PostType;
use WP_Error;
use WP_Post;

defined( 'ABSPATH' ) || exit;

/**
 * Location from an image.
 *
 * @since 0.6.0
 */
final class FromImage {

	/**
	 * Parts of the place used for the address, in order.
	 *
	 * @since 0.6.0
	 * @var string[]
	 */
	private const array ADDRESS_PARTS = array( 'city', 'region', 'country' );

	/**
	 * Builds the address of a place, e.g. "Jena, Thüringen, Deutschland".
	 *
	 * City, region and country; missing parts and repeated names are left out.
	 *
	 * @since 0.6.0
	 *
	 * @param array<string, mixed> $place Place of _hejmicroblog_gps (city, region, country …).
	 * @return string Plain text, '' if the place has no name.
	 */
	public static function place_text( array $place ): string {
		$parts = array();

		foreach ( self::ADDRESS_PARTS as $field ) {
			$value = isset( $place[ $field ] ) && is_scalar( $place[ $field ] ) ? trim( sanitize_text_field( (string) $place[ $field ] ) ) : '';

			if ( '' !== $value && ! in_array( mb_strtolower( $value ), array_map( 'mb_strtolower', $parts ), true ) ) {
				$parts[] = $value;
			}
		}

		return implode( ', ', $parts );
	}

	/**
	 * Returns the address written to geo_address.
	 *
	 * @since 0.6.0
	 *
	 * @param array<string, mixed> $place         Place of the image.
	 * @param WP_Post              $post          Micro post.
	 * @param int                  $attachment_id Attachment ID.
	 * @return string
	 */
	public static function address( array $place, WP_Post $post, int $attachment_id ): string {
		$address = self::place_text( $place );

		/**
		 * Filters the address that "Location from photo" writes to geo_address.
		 *
		 * @since 0.6.0
		 * @since 1.0.0-rc.1 Renamed to the prefix hejmicroblog_ (old name in CHANGELOG.md).
		 *
		 * @param string               $address       Default "City, Region, Country" without missing parts.
		 * @param array<string, mixed> $place         Place of the image (city, region, country, country_code, sublocation).
		 * @param WP_Post              $post          Micro post.
		 * @param int                  $attachment_id Attachment ID.
		 */
		$filtered = apply_filters( 'hejmicroblog_location_address', $address, $place, $post, $attachment_id );

		return is_string( $filtered ) ? GeoMeta::sanitize_address( $filtered ) : $address;
	}

	/**
	 * Returns the place name of an image for the selection in the editor.
	 *
	 * @since 0.6.0
	 *
	 * @param int $attachment_id Attachment ID.
	 * @return string Plain text, '' if the image has no place name.
	 */
	public static function place_label( int $attachment_id ): string {
		$gps = hejmicroblog_get_attachment_gps( $attachment_id );

		return null !== $gps && isset( $gps['place'] ) && is_array( $gps['place'] ) ? self::place_text( $gps['place'] ) : '';
	}

	/**
	 * Whether an image has coordinates that can become the location of a post.
	 *
	 * @since 0.6.0
	 *
	 * @param int $attachment_id Attachment ID.
	 * @return bool
	 */
	public static function has_coordinates( int $attachment_id ): bool {
		return null !== self::coordinates( hejmicroblog_get_attachment_gps( $attachment_id ) );
	}

	/**
	 * Whether an image or video belongs to a micro post.
	 *
	 * Used in the saved content, in the latest autosave of the current user
	 * (unsaved changes in the editor) or uploaded to the post.
	 *
	 * @since 0.6.0
	 * @since 1.0.0-rc.1 Also videos (PostImages::media_ids()).
	 *
	 * @param WP_Post $post          Micro post.
	 * @param int     $attachment_id Attachment ID.
	 * @return bool
	 */
	public static function in_post( WP_Post $post, int $attachment_id ): bool {
		if ( (int) wp_get_post_parent_id( $attachment_id ) === (int) $post->ID || in_array( $attachment_id, PostImages::media_ids( $post ), true ) ) {
			return true;
		}

		$autosave = wp_get_post_autosave( $post->ID, get_current_user_id() );

		return $autosave instanceof WP_Post && in_array( $attachment_id, PostImages::media_ids( $autosave ), true );
	}

	/**
	 * Writes the location of an image to the Geodata fields of a micro post.
	 *
	 * Callers check the permissions (edit_post for post and attachment).
	 *
	 * @since 0.6.0
	 * @since 1.0.0-beta.2 Refuses while the location panel is hidden (hejmicroblog_location_ui).
	 * @since 1.0.0-rc.1 Refuses while HEJ Location manages micro posts or set the location of the post.
	 *
	 * @param WP_Post $post          Micro post.
	 * @param int     $attachment_id Attachment ID.
	 * @return array{latitude: string, longitude: string, address: string, public: int}|WP_Error
	 *         The values of the post after the call.
	 */
	public static function apply( WP_Post $post, int $attachment_id ) {
		if ( PostType::NAME !== $post->post_type ) {
			return new WP_Error( 'hejmicroblog_invalid_post', __( 'This is not a micro post.', 'hej-microblog' ), array( 'status' => 400 ) );
		}

		// A location plugin that hides the panel owns geo_*: exact coordinates from here would bypass it.
		if ( ! LocationUi::enabled( $post ) ) {
			return new WP_Error(
				'hejmicroblog_location_managed_elsewhere',
				__( 'The location of micro posts is managed by another plugin on this site. Use its location panel to take the location from a photo.', 'hej-microblog' ),
				array( 'status' => 409 )
			);
		}

		$refusal = HejLocation::photo_refusal( (int) $post->ID );

		if ( '' !== $refusal ) {
			return new WP_Error( 'hejmicroblog_location_set_by_hej_location', $refusal, array( 'status' => 409 ) );
		}

		if ( ! self::in_post( $post, $attachment_id ) ) {
			return new WP_Error( 'hejmicroblog_image_not_in_post', __( 'The image or video is not used in this micro post. Save the micro post first.', 'hej-microblog' ), array( 'status' => 400 ) );
		}

		$gps         = hejmicroblog_get_attachment_gps( $attachment_id );
		$coordinates = self::coordinates( $gps );

		if ( null === $gps || null === $coordinates ) {
			return new WP_Error( 'hejmicroblog_no_location', __( 'The image or video has no stored location.', 'hej-microblog' ), array( 'status' => 400 ) );
		}

		$place  = isset( $gps['place'] ) && is_array( $gps['place'] ) ? $gps['place'] : array();
		$values = array(
			'latitude'  => GeoMeta::format_coordinate( $coordinates[0] ),
			'longitude' => GeoMeta::format_coordinate( $coordinates[1] ),
			'address'   => self::address( $place, $post, $attachment_id ),
			'public'    => 0,
		);

		/**
		 * Filters the location that "Location from photo" writes, before it is written.
		 *
		 * Return false if another plugin (e.g. a location plugin) stores the
		 * location itself: nothing is written then. Return a WP_Error to
		 * cancel with a message. The location starts private (public 0).
		 *
		 * @since 0.6.0
		 * @since 1.0.0-rc.1 Renamed to the prefix hejmicroblog_ (old name in CHANGELOG.md).
		 *
		 * @param array{latitude: string, longitude: string, address: string, public: int}|false|WP_Error $values
		 *        Values for geo_latitude, geo_longitude, geo_address and geo_public.
		 * @param WP_Post              $post          Micro post.
		 * @param int                  $attachment_id Attachment ID.
		 * @param array<string, mixed> $gps           Stored location data of the image (private).
		 */
		$filtered = apply_filters( 'hejmicroblog_location_from_image', $values, $post, $attachment_id, $gps );

		if ( $filtered instanceof WP_Error ) {
			return $filtered;
		}

		if ( false === $filtered ) {
			return self::current( $post->ID );
		}

		if ( is_array( $filtered ) ) {
			$values = array(
				'latitude'  => GeoMeta::sanitize_latitude( $filtered['latitude'] ?? '' ),
				'longitude' => GeoMeta::sanitize_longitude( $filtered['longitude'] ?? '' ),
				'address'   => GeoMeta::sanitize_address( $filtered['address'] ?? '' ),
				'public'    => GeoMeta::sanitize_public( $filtered['public'] ?? 0 ),
			);
		}

		update_post_meta( $post->ID, GeoMeta::LATITUDE, $values['latitude'] );
		update_post_meta( $post->ID, GeoMeta::LONGITUDE, $values['longitude'] );
		update_post_meta( $post->ID, GeoMeta::PUBLIC, $values['public'] );

		if ( '' === $values['address'] ) {
			delete_post_meta( $post->ID, GeoMeta::ADDRESS );
		} else {
			update_post_meta( $post->ID, GeoMeta::ADDRESS, $values['address'] );
		}

		/**
		 * Fires after "Location from photo" wrote the location of a micro post.
		 *
		 * @since 0.6.0
		 * @since 1.0.0-rc.1 Renamed to the prefix hejmicroblog_ (old name in CHANGELOG.md).
		 *
		 * @param WP_Post              $post          Micro post.
		 * @param int                  $attachment_id Attachment ID.
		 * @param array<string, mixed> $values        Written values (latitude, longitude, address, public).
		 */
		do_action( 'hejmicroblog_location_from_image_saved', $post, $attachment_id, $values );

		return self::current( $post->ID );
	}

	/**
	 * Returns the Geodata fields of a post.
	 *
	 * @since 0.6.0
	 *
	 * @param int $post_id Post ID.
	 * @return array{latitude: string, longitude: string, address: string, public: int}
	 */
	public static function current( int $post_id ): array {
		return array(
			'latitude'  => GeoMeta::sanitize_latitude( get_post_meta( $post_id, GeoMeta::LATITUDE, true ) ),
			'longitude' => GeoMeta::sanitize_longitude( get_post_meta( $post_id, GeoMeta::LONGITUDE, true ) ),
			'address'   => GeoMeta::sanitize_address( get_post_meta( $post_id, GeoMeta::ADDRESS, true ) ),
			'public'    => GeoMeta::sanitize_public( get_post_meta( $post_id, GeoMeta::PUBLIC, true ) ),
		);
	}

	/**
	 * Returns valid coordinates of stored location data.
	 *
	 * @since 0.6.0
	 *
	 * @param array<string, mixed>|null $gps Location data.
	 * @since 1.0.0-beta.2 Public, for HejLocation.
	 *
	 * @return array{0: float, 1: float}|null
	 */
	public static function coordinates( ?array $gps ): ?array {
		if ( null === $gps || ! isset( $gps['latitude'], $gps['longitude'] ) || ! is_numeric( $gps['latitude'] ) || ! is_numeric( $gps['longitude'] ) ) {
			return null;
		}

		$latitude  = (float) $gps['latitude'];
		$longitude = (float) $gps['longitude'];

		return abs( $latitude ) <= 90 && abs( $longitude ) <= 180 ? array( $latitude, $longitude ) : null;
	}
}
