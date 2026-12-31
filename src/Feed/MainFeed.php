<?php
/**
 * Micro posts in the main feed.
 *
 * With the option hejmicroblog_in_main_feed, the main feed (/feed/ and its
 * variants /feed/atom/, /feed/rdf/ …) lists micro posts in addition to
 * posts. Category, tag, author, date, search, comment and post type feeds
 * stay unchanged. The feeds of the microblog (/micro/feed/ and
 * /micro/<format>/feed/) always exist.
 *
 * @package hej-microblog
 * @since   0.5.0
 */

declare(strict_types=1);

namespace HejChris\HejMicroblog\Feed;

use HejChris\HejMicroblog\Options;
use HejChris\HejMicroblog\PostType;
use WP_Query;

defined( 'ABSPATH' ) || exit;

/**
 * Adds micro posts to the main feed query.
 *
 * @since 0.5.0
 */
final class MainFeed {

	/**
	 * Registers the hooks.
	 *
	 * @since 0.5.0
	 *
	 * @return void
	 */
	public static function register(): void {
		add_action( 'pre_get_posts', array( self::class, 'include_micro_posts' ) );
	}

	/**
	 * Adds the post type to the main feed query.
	 *
	 * @since 0.5.0
	 *
	 * @param mixed $query Query.
	 * @return void
	 */
	public static function include_micro_posts( $query ): void {
		if ( ! $query instanceof WP_Query || ! self::is_main_feed( $query ) || ! Options::in_main_feed() ) {
			return;
		}

		/**
		 * Filters the post types of the main feed when micro posts are included.
		 *
		 * @since 0.5.0
		 * @since 1.0.0-rc.1 Renamed to the prefix hejmicroblog_ (old name in CHANGELOG.md).
		 *
		 * @param string[] $post_types Default post and hejmicroblog.
		 * @param WP_Query $query      Main feed query.
		 */
		$post_types = apply_filters( 'hejmicroblog_main_feed_post_types', array( 'post', PostType::NAME ), $query );

		if ( is_array( $post_types ) && array() !== $post_types ) {
			$query->set( 'post_type', array_values( $post_types ) );
		}
	}

	/**
	 * Whether a query is the main feed (no archive, single, search or comment feed).
	 *
	 * @since 0.5.0
	 *
	 * @param WP_Query $query Query.
	 * @return bool
	 */
	public static function is_main_feed( WP_Query $query ): bool {
		return ! is_admin()
			&& $query->is_main_query()
			&& $query->is_feed()
			&& ! $query->is_comment_feed()
			&& ! $query->is_archive()
			&& ! $query->is_singular()
			&& ! $query->is_search()
			&& in_array( $query->get( 'post_type' ), array( '', 'post' ), true );
	}
}
