<?php
/**
 * Bricks: format-<slug> and data-micro-format on the root of elements.
 *
 * Added automatically, without a builder setting, to
 * - the root of an element that repeats a query loop over micro posts
 *   (every loop item gets the format of its post),
 * - the root of the element "Post Content" if it renders a micro post.
 *
 * Existing classes and attributes are only added to, never replaced:
 * a data-micro-format set in the builder (e.g. {hejmicroblog_format}) wins.
 *
 * @package hej-microblog
 * @since   0.4.0
 */

declare(strict_types=1);

namespace HejChris\HejMicroblog\Bricks;

use HejChris\HejMicroblog\Output\PostData;
use WP_Post;

defined( 'ABSPATH' ) || exit;

/**
 * Format attributes on Bricks element roots.
 *
 * @since 0.4.0
 */
final class FormatAttributes {

	/**
	 * Name of the Bricks element "Post Content".
	 *
	 * @since 0.4.0
	 */
	private const POST_CONTENT = 'post-content';

	/**
	 * Adds format-<slug> and data-micro-format to the root attributes.
	 *
	 * Filter bricks/element/set_root_attributes, runs for every render of an
	 * element, so for every loop item.
	 *
	 * @since 0.4.0
	 *
	 * @param mixed $attributes Root attributes ('class' is a list of classes).
	 * @param mixed $element    Bricks element instance.
	 * @return mixed
	 */
	public static function filter_root_attributes( $attributes, $element ) {
		if ( ! is_array( $attributes ) || ! is_object( $element ) ) {
			return $attributes;
		}

		$post = self::post_for( $element );

		if ( null === $post ) {
			return $attributes;
		}

		/**
		 * Filters whether Bricks elements get format-<slug> and data-micro-format.
		 *
		 * @since 0.4.0
		 * @since 1.0.0-rc.1 Renamed to the prefix hejmicroblog_ (old name in CHANGELOG.md).
		 *
		 * @param bool    $enabled Default true.
		 * @param WP_Post $post    Micro post rendered by the element.
		 * @param object  $element Bricks element instance.
		 */
		if ( ! apply_filters( 'hejmicroblog_bricks_format_attributes', true, $post, $element ) ) {
			return $attributes;
		}

		$format = PostData::format( $post );
		$class  = 'format-' . sanitize_html_class( $format );

		$classes = $attributes['class'] ?? array();
		$classes = is_array( $classes ) ? $classes : preg_split( '/\s+/', (string) $classes, -1, PREG_SPLIT_NO_EMPTY );

		if ( ! in_array( $class, $classes, true ) ) {
			$classes[] = $class;
		}

		$attributes['class'] = $classes;

		if ( ! array_key_exists( 'data-micro-format', $attributes ) ) {
			$attributes['data-micro-format'] = $format;
		}

		return $attributes;
	}

	/**
	 * Returns the micro post an element renders: Post Content or a loop root.
	 *
	 * @since 0.4.0
	 *
	 * @param object $element Bricks element instance.
	 * @return WP_Post|null
	 */
	private static function post_for( object $element ): ?WP_Post {
		$post = null;

		if ( self::POST_CONTENT === ( $element->name ?? '' ) ) {
			$post_id = (int) ( $element->post_id ?? 0 );
			$post    = $post_id > 0 ? get_post( $post_id ) : null;
		} elseif ( self::is_loop_root( $element ) ) {
			$post = Integration::current_post();
		}

		return $post instanceof WP_Post ? PostData::micro_post( $post ) : null;
	}

	/**
	 * Whether the element is the repeated root of the current query loop.
	 *
	 * Bricks renders the loop element once per item with 'looped' set and
	 * its own query as the current one.
	 *
	 * @since 0.4.0
	 *
	 * @param object $element Bricks element instance.
	 * @return bool
	 */
	private static function is_loop_root( object $element ): bool {
		$data = $element->element ?? null;

		if ( ! is_array( $data ) || empty( $data['looped'] ) ) {
			return false;
		}

		if ( ! class_exists( '\Bricks\Query' )
			|| ! method_exists( '\Bricks\Query', 'is_looping' ) || ! method_exists( '\Bricks\Query', 'get_query_element_id' )
			|| ! \Bricks\Query::is_looping() ) {
			return false;
		}

		return (string) \Bricks\Query::get_query_element_id() === (string) ( $element->id ?? '' );
	}
}
