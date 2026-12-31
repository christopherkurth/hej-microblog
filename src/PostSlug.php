<?php
/**
 * Timestamp slugs for micro posts.
 *
 * The slug (post_name) is the UNIX timestamp of post_date_gmt:
 * - status future: set on every save from the scheduled time, so a new
 *   schedule also changes the slug,
 * - status publish: set once, then locked with the meta _hejmicroblog_slug_locked
 *   and never changed automatically again,
 * - drafts keep whatever slug they have.
 *
 * Everything happens in wp_insert_post_data, so no extra post update is
 * triggered (integrations that react to updates see exactly one save).
 *
 * @package hej-microblog
 * @since   0.1.0
 */

declare(strict_types=1);

namespace HejChris\HejMicroblog;

use DateTimeImmutable;
use DateTimeZone;
use WP_Post;

defined( 'ABSPATH' ) || exit;

/**
 * Sets and locks the timestamp slug.
 *
 * @since 0.1.0
 */
final class PostSlug {

	/**
	 * Meta key: the slug is final.
	 *
	 * @since 0.1.0
	 * @var string
	 */
	public const string LOCK_META = '_hejmicroblog_slug_locked';

	/**
	 * Registers the hooks.
	 *
	 * @since 0.1.0
	 *
	 * @return void
	 */
	public static function register(): void {
		add_filter( 'wp_insert_post_data', array( self::class, 'filter_post_data' ), 10, 2 );
		add_action( 'wp_after_insert_post', array( self::class, 'lock' ), 10, 2 );
	}

	/**
	 * Sets the timestamp slug before the post is written.
	 *
	 * Also works for new posts without an ID (wp_unique_post_slug() with ID 0).
	 *
	 * @since 0.1.0
	 *
	 * @param mixed $data    Slashed, sanitized post data.
	 * @param mixed $postarr Slashed post data as passed to wp_insert_post().
	 * @return mixed
	 */
	public static function filter_post_data( $data, $postarr ) {
		if ( ! is_array( $data ) || PostType::NAME !== ( $data['post_type'] ?? '' ) ) {
			return $data;
		}

		$status = (string) ( $data['post_status'] ?? '' );

		if ( 'publish' !== $status && 'future' !== $status ) {
			return $data;
		}

		$post_id = is_array( $postarr ) ? (int) ( $postarr['ID'] ?? 0 ) : 0;

		if ( $post_id > 0 && self::is_locked( $post_id ) ) {
			return $data;
		}

		$timestamp = self::timestamp( (string) ( $data['post_date_gmt'] ?? '' ), (string) ( $data['post_date'] ?? '' ) );

		if ( null === $timestamp ) {
			return $data;
		}

		$data['post_name'] = wp_unique_post_slug( (string) $timestamp, $post_id, $status, PostType::NAME, (int) ( $data['post_parent'] ?? 0 ) );

		return $data;
	}

	/**
	 * Locks the slug once the post is published.
	 *
	 * Also runs for scheduled posts that WordPress publishes (wp_publish_post()).
	 *
	 * @since 0.1.0
	 *
	 * @param int     $post_id Post ID.
	 * @param WP_Post $post    Post object.
	 * @return void
	 */
	public static function lock( $post_id, $post ): void {
		if ( ! $post instanceof WP_Post || PostType::NAME !== $post->post_type || 'publish' !== $post->post_status ) {
			return;
		}

		if ( ! self::is_locked( (int) $post_id ) ) {
			update_post_meta( (int) $post_id, self::LOCK_META, '1' );
		}
	}

	/**
	 * Whether the slug of a post is locked.
	 *
	 * @since 0.1.0
	 *
	 * @param int $post_id Post ID.
	 * @return bool
	 */
	public static function is_locked( int $post_id ): bool {
		return '' !== (string) get_post_meta( $post_id, self::LOCK_META, true );
	}

	/**
	 * Returns the UNIX timestamp of a post date.
	 *
	 * @since 0.1.0
	 *
	 * @param string $date_gmt Date in GMT (Y-m-d H:i:s), may be empty or 0000-00-00 00:00:00.
	 * @param string $date     Local date as fallback.
	 * @return int|null Timestamp, null if no valid date exists.
	 */
	private static function timestamp( string $date_gmt, string $date ): ?int {
		if ( '' === $date_gmt || str_starts_with( $date_gmt, '0000-00-00' ) ) {
			if ( '' === $date || str_starts_with( $date, '0000-00-00' ) ) {
				return null;
			}
			$date_gmt = get_gmt_from_date( $date );
		}

		$datetime = DateTimeImmutable::createFromFormat( 'Y-m-d H:i:s', $date_gmt, new DateTimeZone( 'UTC' ) );

		return false === $datetime ? null : $datetime->getTimestamp();
	}
}
