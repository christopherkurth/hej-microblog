<?php
/**
 * Output data of micro posts.
 *
 * One API for the blocks (FSE), the Bricks integration and themes: format
 * (slug, label, icon, archive URL), fallback title, public location and
 * camera data. Everything returned is plain text or sanitized markup
 * (icons); callers escape on output.
 *
 * Location: the WordPress Geodata fields geo_latitude, geo_longitude,
 * geo_address and geo_public are only read here. A location is public only
 * if geo_public is 1 in every row the post has (at least one), and never
 * while the post asks for a password.
 *
 * Comments: link and label for lists ("Write a comment", "3 comments").
 *
 * @package hej-microblog
 * @since   0.4.0
 * @since   0.6.0 Added the comments link and label.
 */

declare(strict_types=1);

namespace HejChris\HejMicroblog\Output;

use HejChris\HejMicroblog\Display;
use HejChris\HejMicroblog\FallbackTitle;
use HejChris\HejMicroblog\Formats;
use HejChris\HejMicroblog\Media\PostImages;
use HejChris\HejMicroblog\Options;
use HejChris\HejMicroblog\PostType;
use WP_Post;
use WP_Query;

defined( 'ABSPATH' ) || exit;

/**
 * Data API of the output.
 *
 * @since 0.4.0
 */
final class PostData {

	/**
	 * Format slug of posts without a format.
	 *
	 * @since 0.4.0
	 * @var string
	 */
	public const string STANDARD = 'standard';

	/**
	 * Cache group.
	 *
	 * @since 0.4.0
	 * @var string
	 */
	private const string CACHE_GROUP = 'hejmicroblog';

	/**
	 * Returns the post if it is a micro post.
	 *
	 * @since 0.4.0
	 *
	 * @param int|WP_Post|null $post Post ID or object, null for the current post.
	 * @return WP_Post|null
	 */
	public static function micro_post( $post = null ): ?WP_Post {
		$post = get_post( $post );

		return $post instanceof WP_Post && PostType::NAME === $post->post_type ? $post : null;
	}

	/**
	 * Returns the format slug of a post.
	 *
	 * @since 0.4.0
	 *
	 * @param WP_Post $post Post.
	 * @return string Format slug, "standard" if the post has none.
	 */
	public static function format( WP_Post $post ): string {
		$format = get_post_format( $post );

		return is_string( $format ) && '' !== $format ? $format : self::STANDARD;
	}

	/**
	 * Returns the label of a format.
	 *
	 * @since 0.4.0
	 *
	 * @param string $format Format slug.
	 * @return string Plain text, '' for "standard".
	 */
	public static function format_label( string $format ): string {
		return self::STANDARD === $format ? '' : Formats::label( $format );
	}

	/**
	 * Returns the inline SVG icon of a format.
	 *
	 * @since 0.4.0
	 *
	 * @param string $format Format slug.
	 * @return string Sanitized SVG with aria-hidden="true", '' if none.
	 */
	public static function format_icon( string $format ): string {
		return self::STANDARD === $format ? '' : Formats::icon_svg( $format );
	}

	/**
	 * Returns the URL of the archive of a format, e.g. /micro/image/.
	 *
	 * @since 0.4.0
	 *
	 * @param string $format Format slug.
	 * @return string URL (not escaped), '' for "standard" or unknown formats.
	 */
	public static function format_url( string $format ): string {
		if ( ! in_array( $format, PostType::formats(), true ) ) {
			return '';
		}

		if ( '' === (string) get_option( 'permalink_structure' ) ) {
			return add_query_arg(
				array(
					'post_type'   => PostType::NAME,
					'post_format' => $format,
				),
				home_url( '/' )
			);
		}

		return home_url( user_trailingslashit( Options::get_slug() . '/' . $format ) );
	}

	/**
	 * Returns the archive URLs of all formats.
	 *
	 * @since 0.4.0
	 *
	 * @return array<string, string> Format slug => URL, in display order.
	 */
	public static function format_urls(): array {
		$urls = array();

		foreach ( Formats::available() as $format ) {
			$url = self::format_url( $format );
			if ( '' !== $url ) {
				$urls[ $format ] = $url;
			}
		}

		return $urls;
	}

	/**
	 * Returns the URL of the microblog archive.
	 *
	 * @since 0.4.0
	 *
	 * @return string URL (not escaped), '' if there is none.
	 */
	public static function archive_url(): string {
		$url = get_post_type_archive_link( PostType::NAME );

		return is_string( $url ) ? $url : '';
	}

	/**
	 * Returns the formats that have at least one published micro post.
	 *
	 * Counted per format, because the term counts of post_format include
	 * regular posts. Cached until posts change.
	 *
	 * @since 0.4.0
	 *
	 * @return string[] Format slugs in display order.
	 */
	public static function formats_with_posts(): array {
		$key    = 'formats_with_posts:' . wp_cache_get_last_changed( 'posts' ) . ':' . wp_cache_get_last_changed( 'terms' );
		$cached = wp_cache_get( $key, self::CACHE_GROUP );

		if ( is_array( $cached ) ) {
			return $cached;
		}

		$formats = array();

		foreach ( Formats::available() as $format ) {
			$query = new WP_Query(
				array(
					'post_type'              => PostType::NAME,
					'post_status'            => 'publish',
					'posts_per_page'         => 1,
					'fields'                 => 'ids',
					'no_found_rows'          => true,
					'ignore_sticky_posts'    => true,
					'update_post_meta_cache' => false,
					'update_post_term_cache' => false,
					'tax_query'              => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- One small query per format, cached.
						array(
							'taxonomy' => 'post_format',
							'field'    => 'slug',
							'terms'    => 'post-format-' . $format,
						),
					),
				)
			);

			if ( array() !== $query->posts ) {
				$formats[] = $format;
			}
		}

		wp_cache_set( $key, $formats, self::CACHE_GROUP );

		return $formats;
	}

	/**
	 * Returns the format of the current format archive.
	 *
	 * @since 0.4.0
	 *
	 * @return string Format slug, '' if this is no micro format archive.
	 */
	public static function current_archive_format(): string {
		if ( ! is_post_type_archive( PostType::NAME ) || ! is_tax( 'post_format' ) ) {
			return '';
		}

		$term = get_queried_object();

		if ( ! $term instanceof \WP_Term || ! str_starts_with( $term->slug, 'post-format-' ) ) {
			$slug = get_query_var( 'post_format' );
			$slug = is_string( $slug ) ? $slug : '';
		} else {
			$slug = $term->slug;
		}

		return (string) preg_replace( '/^post-format-/', '', $slug );
	}

	/**
	 * Returns the fallback title of a micro post.
	 *
	 * @since 0.4.0
	 *
	 * @param WP_Post $post Post.
	 * @return string Plain text.
	 */
	public static function title( WP_Post $post ): string {
		return FallbackTitle::get( $post );
	}

	/**
	 * Returns the public location of a micro post (Geodata fields, read only).
	 *
	 * @since 0.4.0
	 * @since 1.0.0-rc.1 Null while the post asks for a password; contradicting geo_public rows are private.
	 *
	 * @param WP_Post $post Post.
	 * @return array{address: string, latitude: float|null, longitude: float|null, text: string}|null
	 *         Null if the location is not public or empty. "text" is the address,
	 *         otherwise the coordinates.
	 */
	public static function location( WP_Post $post ): ?array {
		// Before every filter: the location belongs to the protected content.
		if ( post_password_required( $post ) ) {
			return null;
		}

		$public = self::is_location_public( (int) $post->ID );

		/**
		 * Filters whether the location of a micro post is public.
		 *
		 * Default: only if the Geodata field geo_public is 1; a missing field
		 * and contradicting rows mean private. Not asked while the post asks
		 * for a password.
		 *
		 * @since 0.4.0
		 *
		 * @param bool    $public Whether the location may be shown.
		 * @param WP_Post $post   Post.
		 */
		if ( ! apply_filters( 'hejmicroblog_location_public', $public, $post ) ) {
			return null;
		}

		$address   = trim( sanitize_text_field( (string) get_post_meta( $post->ID, 'geo_address', true ) ) );
		$latitude  = self::coordinate( get_post_meta( $post->ID, 'geo_latitude', true ), 90 );
		$longitude = self::coordinate( get_post_meta( $post->ID, 'geo_longitude', true ), 180 );

		if ( null === $latitude || null === $longitude ) {
			$latitude  = null;
			$longitude = null;
		}

		$text = $address;
		if ( '' === $text && null !== $latitude && null !== $longitude ) {
			$text = self::coordinates_text( $latitude, $longitude );
		}

		$location = '' === $text ? null : array(
			'address'   => $address,
			'latitude'  => $latitude,
			'longitude' => $longitude,
			'text'      => $text,
		);

		/**
		 * Filters the public location of a micro post.
		 *
		 * @since 0.4.0
		 *
		 * @param array<string, mixed>|null $location Keys address, latitude, longitude, text; null for none.
		 * @param WP_Post                   $post     Post.
		 */
		$location = apply_filters( 'hejmicroblog_location', $location, $post );

		if ( ! is_array( $location ) || ! isset( $location['text'] ) || '' === (string) $location['text'] ) {
			return null;
		}

		return array(
			'address'   => (string) ( $location['address'] ?? '' ),
			'latitude'  => isset( $location['latitude'] ) && is_numeric( $location['latitude'] ) ? (float) $location['latitude'] : null,
			'longitude' => isset( $location['longitude'] ) && is_numeric( $location['longitude'] ) ? (float) $location['longitude'] : null,
			'text'      => (string) $location['text'],
		);
	}

	/**
	 * Whether geo_public marks the location of a post as public.
	 *
	 * Same rule as in HEJ Location: at least one row, and every row is 1.
	 * Imports and custom field APIs can add rows instead of replacing them;
	 * if they contradict each other, private wins.
	 *
	 * @since 1.0.0-rc.1
	 *
	 * @param int $post_id Post ID.
	 * @return bool
	 */
	private static function is_location_public( int $post_id ): bool {
		// Raw: get_post_meta() would answer with a registered default where no row exists.
		$values = get_metadata_raw( 'post', $post_id, 'geo_public', false );

		if ( ! is_array( $values ) || array() === $values ) {
			return false;
		}

		foreach ( $values as $value ) {
			if ( ! is_scalar( $value ) || '1' !== (string) $value ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Formats coordinates, e.g. "52.5200, 13.4050" (localized decimals).
	 *
	 * @since 0.4.0
	 *
	 * @param float $latitude  Latitude.
	 * @param float $longitude Longitude.
	 * @return string
	 */
	public static function coordinates_text( float $latitude, float $longitude ): string {
		/* translators: 1: latitude, 2: longitude (decimal degrees). */
		return sprintf( __( '%1$s, %2$s', 'hej-microblog' ), number_format_i18n( $latitude, 4 ), number_format_i18n( $longitude, 4 ) );
	}

	/**
	 * Returns the image whose camera data represents the post.
	 *
	 * The first image of the post that has camera data, only if the camera
	 * data of the post is shown (hejmicroblog_show_exif()). None while the post
	 * asks for a password.
	 *
	 * @since 0.4.0
	 * @since 1.0.0-rc.1 0 while the post asks for a password.
	 *
	 * @param WP_Post $post Post.
	 * @return int Attachment ID, 0 if none.
	 */
	public static function camera_attachment( WP_Post $post ): int {
		// The password first, before every filter: camera data belongs to the protected content.
		if ( PostType::NAME !== $post->post_type || post_password_required( $post ) || ! Display::show_exif( $post ) ) {
			return 0;
		}

		foreach ( PostImages::ids( $post ) as $attachment_id ) {
			if ( array() !== CameraData::parts( $attachment_id ) ) {
				return $attachment_id;
			}
		}

		return 0;
	}

	/**
	 * Returns the camera data of a post (first image with camera data).
	 *
	 * @since 0.4.0
	 *
	 * @param WP_Post $post  Post.
	 * @param string  $group Optional. '' for the complete line, otherwise body, lens or exposure.
	 * @return string Plain text, '' if hidden or none.
	 */
	public static function camera( WP_Post $post, string $group = '' ): string {
		$attachment_id = self::camera_attachment( $post );

		if ( 0 === $attachment_id ) {
			return '';
		}

		return '' === $group ? CameraData::line( $attachment_id ) : CameraData::group( $attachment_id, $group );
	}

	/**
	 * Returns the camera data of an image in a micro post.
	 *
	 * @since 0.4.0
	 * @since 1.0.0-rc.1 Empty while the post asks for a password.
	 *
	 * @param WP_Post $post          Micro post the image is shown in.
	 * @param int     $attachment_id Attachment ID.
	 * @return string Plain text, '' if hidden or none.
	 */
	public static function image_camera( WP_Post $post, int $attachment_id ): string {
		if ( PostType::NAME !== $post->post_type || $attachment_id <= 0 || post_password_required( $post ) || ! Display::show_exif( $post ) ) {
			return '';
		}

		return CameraData::line( $attachment_id );
	}

	/**
	 * Returns the link to the comments of a micro post.
	 *
	 * The permalink with #comments, or #respond (the comment form) while the
	 * post has no comments.
	 *
	 * @since 0.6.0
	 *
	 * @param WP_Post $post Post.
	 * @return string URL (not escaped), '' if comments are closed and there are none.
	 */
	public static function comments_url( WP_Post $post ): string {
		$count = (int) get_comments_number( $post );

		if ( 0 === $count && ! comments_open( $post ) ) {
			return '';
		}

		$url = get_permalink( $post );

		return is_string( $url ) ? $url . ( $count > 0 ? '#comments' : '#respond' ) : '';
	}

	/**
	 * Returns the label of the comments link of a micro post.
	 *
	 * @since 0.6.0
	 *
	 * @param WP_Post $post Post.
	 * @return string "Write a comment", "1 comment", "3 comments"; '' if comments are closed and there are none.
	 */
	public static function comments_label( WP_Post $post ): string {
		$count = (int) get_comments_number( $post );

		if ( 0 === $count ) {
			$label = comments_open( $post ) ? __( 'Write a comment', 'hej-microblog' ) : '';
		} else {
			/* translators: %s: number of comments. */
			$label = sprintf( _n( '%s comment', '%s comments', $count, 'hej-microblog' ), number_format_i18n( $count ) );
		}

		/**
		 * Filters the label of the comments link of a micro post.
		 *
		 * @since 0.6.0
		 *
		 * @param string  $label Plain text.
		 * @param int     $count Number of comments.
		 * @param WP_Post $post  Post.
		 */
		return (string) apply_filters( 'hejmicroblog_comments_label', $label, $count, $post );
	}

	/**
	 * Parses a coordinate.
	 *
	 * @since 0.4.0
	 *
	 * @param mixed $value Raw meta value.
	 * @param int   $limit Largest absolute value (90 or 180).
	 * @return float|null
	 */
	private static function coordinate( $value, int $limit ): ?float {
		if ( ! is_numeric( $value ) ) {
			return null;
		}

		$value = (float) $value;

		return abs( $value ) <= $limit ? $value : null;
	}
}
