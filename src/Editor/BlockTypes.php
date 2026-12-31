<?php
/**
 * Allowed blocks in the editor of micro posts.
 *
 * Other post types keep their blocks.
 *
 * @package hej-microblog
 * @since   0.2.0
 */

declare(strict_types=1);

namespace HejChris\HejMicroblog\Editor;

use HejChris\HejMicroblog\PostType;
use WP_Block_Editor_Context;

defined( 'ABSPATH' ) || exit;

/**
 * Restricts the block types for hejmicroblog.
 *
 * @since 0.2.0
 */
final class BlockTypes {

	/**
	 * Default blocks of micro posts.
	 *
	 * @since 0.2.0
	 * @var string[]
	 */
	public const array DEFAULT = array(
		'core/paragraph',
		'core/image',
		'core/gallery',
		'core/embed',
		'core/quote',
		'core/audio',
		'core/video',
	);

	/**
	 * Registers the hooks.
	 *
	 * @since 0.2.0
	 *
	 * @return void
	 */
	public static function register(): void {
		add_filter( 'allowed_block_types_all', array( self::class, 'filter_allowed' ), 20, 2 );
	}

	/**
	 * Returns the allowed block types of micro posts.
	 *
	 * @since 0.2.0
	 *
	 * @return string[] Block names, e.g. "core/paragraph".
	 */
	public static function allowed(): array {
		/**
		 * Filters the block types available in the editor of micro posts.
		 *
		 * @since 0.2.0
		 * @since 1.0.0-rc.1 Renamed to the prefix hejmicroblog_ (old name in CHANGELOG.md).
		 *
		 * @param string[] $blocks Block names. Default paragraph, image, gallery, embed, quote, audio, video.
		 */
		$blocks = apply_filters( 'hejmicroblog_allowed_blocks', self::DEFAULT );

		if ( ! is_array( $blocks ) ) {
			return self::DEFAULT;
		}

		$blocks = array_filter( $blocks, static fn( $name ): bool => is_string( $name ) && 1 === preg_match( '#^[a-z0-9-]+/[a-z0-9-]+$#', $name ) );

		return array_values( array_unique( $blocks ) );
	}

	/**
	 * Restricts the block types when a micro post is edited.
	 *
	 * @since 0.2.0
	 *
	 * @param mixed $allowed Allowed block types (true, false or names).
	 * @param mixed $context Block editor context.
	 * @return mixed
	 */
	public static function filter_allowed( $allowed, $context ) {
		if ( ! $context instanceof WP_Block_Editor_Context || ! $context->post instanceof \WP_Post || PostType::NAME !== $context->post->post_type ) {
			return $allowed;
		}

		return self::allowed();
	}
}
