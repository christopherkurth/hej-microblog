<?php
/**
 * Finds the images used by a micro post.
 *
 * @package hej-microblog
 * @since   0.3.0
 */

declare(strict_types=1);

namespace HejChris\Microblog\Media;

use WP_Post;

defined( 'ABSPATH' ) || exit;

/**
 * Collects attachment IDs from the blocks, the markup and the featured image.
 *
 * @since 0.3.0
 */
final class PostImages {

	/**
	 * Returns the IDs of the attachments a post uses.
	 *
	 * Image and gallery blocks (inner image blocks and the legacy "ids"
	 * attribute), cover and media & text blocks, "wp-image-<id>" classes of
	 * classic markup and the featured image.
	 *
	 * @since 0.3.0
	 *
	 * @param WP_Post $post Post.
	 * @return int[] Unique attachment IDs in order of appearance.
	 */
	public static function ids( WP_Post $post ): array {
		$ids = self::from_blocks( parse_blocks( (string) $post->post_content ) );

		if ( preg_match_all( '/\bwp-image-(\d+)\b/', (string) $post->post_content, $matches ) ) {
			$ids = array_merge( $ids, array_map( 'intval', $matches[1] ) );
		}

		$thumbnail = (int) get_post_meta( $post->ID, '_thumbnail_id', true );
		if ( $thumbnail > 0 ) {
			$ids[] = $thumbnail;
		}

		$ids = array_values( array_unique( array_filter( $ids, static fn( int $id ): bool => $id > 0 ) ) );

		return array_values( array_filter( $ids, static fn( int $id ): bool => 'attachment' === get_post_type( $id ) ) );
	}

	/**
	 * Collects attachment IDs from parsed blocks (recursive).
	 *
	 * @since 0.3.0
	 *
	 * @param array<int, array<string, mixed>> $blocks Parsed blocks.
	 * @return int[]
	 */
	private static function from_blocks( array $blocks ): array {
		$ids = array();

		foreach ( $blocks as $block ) {
			$attrs = isset( $block['attrs'] ) && is_array( $block['attrs'] ) ? $block['attrs'] : array();

			switch ( $block['blockName'] ?? '' ) {
				case 'core/image':
				case 'core/cover':
					if ( isset( $attrs['id'] ) ) {
						$ids[] = (int) $attrs['id'];
					}
					break;

				case 'core/gallery':
					if ( isset( $attrs['ids'] ) && is_array( $attrs['ids'] ) ) {
						$ids = array_merge( $ids, array_map( 'intval', $attrs['ids'] ) );
					}
					break;

				case 'core/media-text':
					if ( isset( $attrs['mediaId'] ) ) {
						$ids[] = (int) $attrs['mediaId'];
					}
					break;
			}

			if ( ! empty( $block['innerBlocks'] ) && is_array( $block['innerBlocks'] ) ) {
				$ids = array_merge( $ids, self::from_blocks( $block['innerBlocks'] ) );
			}
		}

		return $ids;
	}
}
