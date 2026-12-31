<?php
/**
 * Finds the images (and the media checked for location data) used by a micro post.
 *
 * The method ids() lists the images for SEO and the post data API;
 * media_ids() adds the videos, for everything that checks location data
 * (removal on save, federation gate, WP-CLI, "Location from photo").
 *
 * @package hej-microblog
 * @since   0.3.0
 * @since   1.0.0-rc.1 Added media_ids() with the videos.
 */

declare(strict_types=1);

namespace HejChris\HejMicroblog\Media;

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
	 * Returns the IDs of all attachments of a post whose location data is checked.
	 *
	 * The images of ids() plus videos: video blocks, videos of media & text
	 * and cover blocks, and video files of the site used in classic markup
	 * (video elements and the video shortcode).
	 *
	 * @since 1.0.0-rc.1
	 *
	 * @param WP_Post $post Post.
	 * @return int[] Unique attachment IDs, images first.
	 */
	public static function media_ids( WP_Post $post ): array {
		$content = (string) $post->post_content;
		$ids     = array_merge( self::ids( $post ), self::videos_from_blocks( parse_blocks( $content ) ) );

		// Classic markup and shortcodes name videos only by URL.
		if ( preg_match_all( '/(?:<(?:video|source)\b[^>]*?\ssrc|\[video\b[^\]]*?\s(?:src|mp4|m4v|mov|3gp))\s*=\s*["\']?([^"\'\s>\]]+)/i', $content, $matches ) ) {
			foreach ( array_slice( array_unique( $matches[1] ), 0, 20 ) as $url ) {
				$ids[] = attachment_url_to_postid( html_entity_decode( $url, ENT_QUOTES ) );
			}
		}

		$ids = array_values( array_unique( array_filter( array_map( 'intval', $ids ), static fn( int $id ): bool => $id > 0 ) ) );

		return array_values( array_filter( $ids, static fn( int $id ): bool => 'attachment' === get_post_type( $id ) ) );
	}

	/**
	 * Collects the IDs of videos from parsed blocks (recursive).
	 *
	 * @since 1.0.0-rc.1
	 *
	 * @param array<int, array<string, mixed>> $blocks Parsed blocks.
	 * @return int[]
	 */
	private static function videos_from_blocks( array $blocks ): array {
		$ids = array();

		foreach ( $blocks as $block ) {
			$attrs = isset( $block['attrs'] ) && is_array( $block['attrs'] ) ? $block['attrs'] : array();

			switch ( $block['blockName'] ?? '' ) {
				case 'core/video':
					if ( isset( $attrs['id'] ) ) {
						$ids[] = (int) $attrs['id'];
					}
					break;

				case 'core/media-text':
					if ( isset( $attrs['mediaId'] ) && 'video' === ( $attrs['mediaType'] ?? '' ) ) {
						$ids[] = (int) $attrs['mediaId'];
					}
					break;

				case 'core/cover':
					if ( isset( $attrs['id'] ) && 'video' === ( $attrs['backgroundType'] ?? '' ) ) {
						$ids[] = (int) $attrs['id'];
					}
					break;
			}

			if ( ! empty( $block['innerBlocks'] ) && is_array( $block['innerBlocks'] ) ) {
				$ids = array_merge( $ids, self::videos_from_blocks( $block['innerBlocks'] ) );
			}
		}

		return $ids;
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
