<?php
/**
 * Images of micro posts that ActivityPub sends as attachments.
 *
 * ActivityPub (9.5.0) collects the media of a post in get_attachment():
 * featured image first, then the media of the blocks (inner blocks before
 * their parent: image, cover, media & text, gallery images, audio, video),
 * keeps only the type of the post format if there is media of that type,
 * then filters activitypub_attachment_ids, removes duplicates and keeps the
 * first get_max_attachments() (default 4, Mastodon shows at most 4).
 *
 * These images are not repeated in the content: while ActivityPub generates
 * the content, ContentFilters (image blocks) and FeedContent (galleries)
 * drop them and keep their captions. Images beyond the maximum stay in the
 * content as plain figures.
 *
 * The list comes from activitypub_attachment_ids (ActivityPub computes the
 * attachments before the content); ids() rebuilds it the same way if it
 * was not captured, e.g. for the editor.
 *
 * Only active if ActivityPub federates micro posts (ActivityPub::handles()).
 *
 * @package hej-microblog
 * @since   0.6.0
 */

declare(strict_types=1);

namespace HejChris\Microblog\Fediverse;

use WP_Post;

defined( 'ABSPATH' ) || exit;

/**
 * Attachments of federated micro posts.
 *
 * @since 0.6.0
 */
final class Attachments {

	/**
	 * Captured attachment IDs per post.
	 *
	 * @since 0.6.0
	 * @var array<int, int[]>
	 */
	private static array $captured = array();

	/**
	 * Registers the hooks.
	 *
	 * @since 0.6.0
	 *
	 * @return void
	 */
	public static function register(): void {
		add_filter( 'activitypub_attachment_ids', array( self::class, 'capture' ), PHP_INT_MAX, 2 );
	}

	/**
	 * Remembers the media IDs ActivityPub attaches to a micro post (unchanged).
	 *
	 * @since 0.6.0
	 *
	 * @param mixed $media Media items (each optionally with "id").
	 * @param mixed $post  Post.
	 * @return mixed
	 */
	public static function capture( $media, $post ) {
		if ( ! ActivityPub::handles( $post ) || ! is_array( $media ) ) {
			return $media;
		}

		self::$captured[ (int) $post->ID ] = self::limit( self::ids_of( $media ), ActivityPub::max_attachments( (int) $post->ID ) );

		return $media;
	}

	/**
	 * Forgets the captured IDs (tests, long running processes).
	 *
	 * @since 0.6.0
	 *
	 * @return void
	 */
	public static function reset(): void {
		self::$captured = array();
	}

	/**
	 * Returns the IDs of the media ActivityPub sends as attachments.
	 *
	 * @since 0.6.0
	 *
	 * @param WP_Post $post Micro post.
	 * @return int[] In the order of the attachments.
	 */
	public static function ids( WP_Post $post ): array {
		return self::$captured[ (int) $post->ID ] ?? self::limit( self::candidates( $post ), ActivityPub::max_attachments( (int) $post->ID ) );
	}

	/**
	 * Returns all media IDs that ActivityPub would consider, before the maximum.
	 *
	 * @since 0.6.0
	 *
	 * @param WP_Post $post Micro post.
	 * @return int[]
	 */
	public static function candidates( WP_Post $post ): array {
		$media = array(
			'image' => array(),
			'audio' => array(),
			'video' => array(),
		);

		$thumbnail = (int) get_post_thumbnail_id( $post );
		if ( $thumbnail > 0 ) {
			$media['image'][] = $thumbnail;
		}

		$media  = self::from_blocks( parse_blocks( (string) $post->post_content ), $media );
		$format = get_post_format( $post );
		$type   = is_string( $format ) ? strtolower( $format ) : '';

		$ids = '' !== $type && ! empty( $media[ $type ] ) ? $media[ $type ] : array_merge( $media['image'], $media['audio'], $media['video'] );

		return array_values( array_unique( array_filter( $ids, static fn( int $id ): bool => $id > 0 ) ) );
	}

	/**
	 * Whether ActivityPub sends an image of a micro post as attachment.
	 *
	 * @since 0.6.0
	 *
	 * @param WP_Post $post          Micro post.
	 * @param int     $attachment_id Attachment ID.
	 * @return bool
	 */
	public static function is_attached( WP_Post $post, int $attachment_id ): bool {
		return $attachment_id > 0 && in_array( $attachment_id, self::ids( $post ), true );
	}

	/**
	 * Whether images that are attachments are dropped from the content right now.
	 *
	 * @since 0.6.0
	 *
	 * @param WP_Post $post Micro post.
	 * @return bool
	 */
	public static function dedupe_now( WP_Post $post ): bool {
		/**
		 * Filters whether images that ActivityPub sends as attachments are
		 * removed from the federated content of a micro post.
		 *
		 * @since 0.6.0
		 * @since 1.0.0-beta.2 Renamed to the prefix hej_microblog_ (old name in CHANGELOG.md).
		 *
		 * @param bool    $dedupe Default true.
		 * @param WP_Post $post   Micro post.
		 */
		return ActivityPub::in_content() && (bool) apply_filters( 'hej_microblog_activitypub_dedupe_images', true, $post );
	}

	/**
	 * Collects media IDs from parsed blocks like ActivityPub (inner blocks first).
	 *
	 * @since 0.6.0
	 *
	 * @param array<int, array<string, mixed>> $blocks Parsed blocks.
	 * @param array<string, int[]>             $media  Media IDs per type.
	 * @return array<string, int[]>
	 */
	private static function from_blocks( array $blocks, array $media ): array {
		foreach ( $blocks as $block ) {
			if ( ! empty( $block['innerBlocks'] ) && is_array( $block['innerBlocks'] ) ) {
				$media = self::from_blocks( $block['innerBlocks'], $media );
			}

			$attrs = isset( $block['attrs'] ) && is_array( $block['attrs'] ) ? $block['attrs'] : array();

			switch ( $block['blockName'] ?? '' ) {
				case 'core/image':
				case 'core/cover':
					if ( ! empty( $attrs['id'] ) ) {
						$media['image'][] = (int) $attrs['id'];
					}
					break;

				case 'core/media-text':
					if ( ! empty( $attrs['mediaId'] ) ) {
						$type             = isset( $attrs['mediaType'] ) && 'video' === $attrs['mediaType'] ? 'video' : 'image';
						$media[ $type ][] = (int) $attrs['mediaId'];
					}
					break;

				case 'core/audio':
				case 'core/video':
					if ( ! empty( $attrs['id'] ) ) {
						$media[ 'core/audio' === $block['blockName'] ? 'audio' : 'video' ][] = (int) $attrs['id'];
					}
					break;
			}
		}

		return $media;
	}

	/**
	 * Returns the IDs of media items.
	 *
	 * @since 0.6.0
	 *
	 * @param array<int|string, mixed> $media Media items.
	 * @return int[]
	 */
	private static function ids_of( array $media ): array {
		$ids = array();

		// ActivityPub passes a flat list (after filtering by post format); accept grouped lists too.
		if ( isset( $media['image'] ) || isset( $media['audio'] ) || isset( $media['video'] ) ) {
			$media = array_merge( ...array_values( array_filter( $media, 'is_array' ) ) );
		}

		foreach ( $media as $item ) {
			if ( is_array( $item ) && isset( $item['id'] ) && is_numeric( $item['id'] ) ) {
				$ids[] = (int) $item['id'];
			} elseif ( is_array( $item ) ) {
				// Items without ID (enclosures) still take a place.
				$ids[] = 0;
			}
		}

		return $ids;
	}

	/**
	 * Removes duplicates and applies the maximum, like ActivityPub.
	 *
	 * @since 0.6.0
	 *
	 * @param int[] $ids IDs (0 for items without ID).
	 * @param int   $max Maximum.
	 * @return int[] IDs without 0.
	 */
	private static function limit( array $ids, int $max ): array {
		$seen   = array();
		$unique = array();

		foreach ( $ids as $id ) {
			if ( $id > 0 && isset( $seen[ $id ] ) ) {
				continue;
			}
			$seen[ $id ] = true;
			$unique[]    = $id;
		}

		return array_values( array_filter( array_slice( $unique, 0, max( 0, $max ) ) ) );
	}
}
