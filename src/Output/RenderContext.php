<?php
/**
 * Finds the micro post a block is rendered for.
 *
 * Core passes the current post as block context postId (render_block() and
 * the Query Loop); Bricks loops set the global post. Both are covered.
 *
 * @package hej-microblog
 * @since   0.4.0
 */

declare(strict_types=1);

namespace HejChris\HejMicroblog\Output;

use WP_Block;
use WP_Post;

defined( 'ABSPATH' ) || exit;

/**
 * Render context of blocks.
 *
 * @since 0.4.0
 */
final class RenderContext {

	/**
	 * Returns the micro post a block is rendered for.
	 *
	 * @since 0.4.0
	 *
	 * @param mixed $instance Block instance (WP_Block) or anything else.
	 * @return WP_Post|null Null if the block does not belong to a micro post.
	 */
	public static function micro_post( $instance = null ): ?WP_Post {
		if ( $instance instanceof WP_Block && isset( $instance->context['postId'] ) && is_numeric( $instance->context['postId'] ) ) {
			$post = PostData::micro_post( (int) $instance->context['postId'] );

			if ( null !== $post ) {
				return $post;
			}
		}

		return PostData::micro_post();
	}
}
