<?php
/**
 * Display decisions for micro posts.
 *
 * Resolves per-post settings against the site defaults.
 *
 * Details (camera data and location) are shown on the page of the micro post
 * itself ("single") and in lists ("list": archives, query loops, a micro
 * post inside another page) only if the option hej_micro_details_in_lists
 * is on.
 *
 * Feeds ("feed") and the Fediverse ("federation": the ActivityPub plugin
 * builds the content of a micro post) are syndication contexts: the content
 * leaves the website, so it gets plain markup (no slider, no camera data
 * line, no location). Further contexts join with the filters
 * hej_microblog_contexts and hej_microblog_syndication_contexts.
 *
 * @package hej-microblog
 * @since   0.2.0
 * @since   0.4.0 Added the details context (single or list).
 * @since   0.5.0 Added the context feed and syndication contexts.
 * @since   0.6.0 Added the context federation.
 */

declare(strict_types=1);

namespace HejChris\Microblog;

use HejChris\Microblog\Fediverse\ActivityPub;
use WP_Post;

defined( 'ABSPATH' ) || exit;

/**
 * Resolves display settings.
 *
 * @since 0.2.0
 */
final class Display {

	/**
	 * Context: the page of the micro post itself.
	 *
	 * @since 0.4.0
	 * @var string
	 */
	public const string CONTEXT_SINGLE = 'single';

	/**
	 * Context: archives, query loops, any other page.
	 *
	 * @since 0.4.0
	 * @var string
	 */
	public const string CONTEXT_LIST = 'list';

	/**
	 * Context: feeds (RSS, Atom).
	 *
	 * @since 0.5.0
	 * @var string
	 */
	public const string CONTEXT_FEED = 'feed';

	/**
	 * Context: the ActivityPub plugin builds the object of a micro post
	 * (content and attachments), in any request (editor, cron, JSON view).
	 *
	 * @since 0.6.0
	 * @var string
	 */
	public const string CONTEXT_FEDERATION = 'federation';

	/**
	 * Built-in contexts.
	 *
	 * @since 0.5.0
	 * @since 0.6.0 Added federation.
	 * @var string[]
	 */
	public const array CONTEXTS = array( self::CONTEXT_SINGLE, self::CONTEXT_LIST, self::CONTEXT_FEED, self::CONTEXT_FEDERATION );

	/**
	 * Built-in syndication contexts: content that leaves the website.
	 *
	 * @since 0.5.0
	 * @since 0.6.0 Added federation.
	 * @var string[]
	 */
	public const array SYNDICATION_CONTEXTS = array( self::CONTEXT_FEED, self::CONTEXT_FEDERATION );

	/**
	 * Whether the camera data (EXIF) of a micro post is shown.
	 *
	 * Meta _hej_micro_show_exif "show" or "hide" wins, otherwise the option
	 * hej_micro_show_exif decides.
	 *
	 * @since 0.2.0
	 *
	 * @param WP_Post $post Post object.
	 * @return bool
	 */
	public static function show_exif( WP_Post $post ): bool {
		$show = match ( PostMeta::get_show_exif( $post->ID ) ) {
			'show'  => true,
			'hide'  => false,
			default => Options::show_exif_default(),
		};

		/**
		 * Filters whether the camera data of a micro post is shown.
		 *
		 * @since 0.2.0
		 * @since 1.0.0-beta.2 Renamed to the prefix hej_microblog_ (old name in CHANGELOG.md).
		 *
		 * @param bool    $show Whether the camera data is shown.
		 * @param WP_Post $post Post object.
		 */
		return (bool) apply_filters( 'hej_microblog_show_exif', $show, $post );
	}

	/**
	 * Returns the known contexts.
	 *
	 * @since 0.5.0
	 *
	 * @return string[]
	 */
	public static function contexts(): array {
		/**
		 * Filters the known render contexts of micro posts.
		 *
		 * Add a context (e.g. "federation") here and return it from
		 * hej_microblog_details_context; add it to hej_microblog_syndication_contexts
		 * if its content leaves the website.
		 *
		 * @since 0.5.0
		 * @since 1.0.0-beta.2 Renamed to the prefix hej_microblog_ (old name in CHANGELOG.md).
		 *
		 * @param string[] $contexts Default single, list, feed, federation.
		 */
		$contexts = apply_filters( 'hej_microblog_contexts', self::CONTEXTS );

		return is_array( $contexts ) ? array_values( array_unique( array_merge( self::CONTEXTS, array_filter( $contexts, 'is_string' ) ) ) ) : self::CONTEXTS;
	}

	/**
	 * Whether a context is a syndication context (plain markup, no details).
	 *
	 * @since 0.5.0
	 *
	 * @param string $context Context.
	 * @return bool
	 */
	public static function is_syndication( string $context ): bool {
		/**
		 * Filters the syndication contexts: content that leaves the website.
		 *
		 * Micro posts get plain markup there: galleries as a sequence of
		 * images, no slider, no camera data line, no location.
		 *
		 * @since 0.5.0
		 * @since 1.0.0-beta.2 Renamed to the prefix hej_microblog_ (old name in CHANGELOG.md).
		 *
		 * @param string[] $contexts Default feed, federation.
		 */
		$contexts = apply_filters( 'hej_microblog_syndication_contexts', self::SYNDICATION_CONTEXTS );

		return is_array( $contexts ) && in_array( $context, $contexts, true );
	}

	/**
	 * Returns the render context of a micro post: single, list, feed or federation.
	 *
	 * Federation: the ActivityPub plugin transforms a post right now, in
	 * whatever request (REST save in the editor, cron, JSON view). It wins
	 * over everything else and is not filtered, so neither REST ("single")
	 * nor cron ("list") nor the Bricks preview can add details to federated
	 * content. Feed: the request is a feed (is_feed()). Single: the main
	 * query is the page of this micro post (is_singular() and the queried
	 * object). Other REST requests count as single, so the editor previews
	 * (ServerSideRender) show the details. Everything else is a list. Bricks
	 * corrects its builder preview with the filter hej_microblog_details_context.
	 *
	 * @since 0.4.0
	 * @since 0.5.0 Returns "feed" in feeds; accepts the contexts of hej_microblog_contexts.
	 * @since 0.6.0 Returns "federation" while ActivityPub transforms a post.
	 *
	 * @param WP_Post $post Post object.
	 * @return string One of contexts().
	 */
	public static function details_context( WP_Post $post ): string {
		if ( ActivityPub::is_transforming() ) {
			return self::CONTEXT_FEDERATION;
		}

		if ( is_feed() ) {
			$context = self::CONTEXT_FEED;
		} elseif ( ( is_singular( PostType::NAME ) && (int) get_queried_object_id() === (int) $post->ID ) || wp_is_serving_rest_request() ) {
			$context = self::CONTEXT_SINGLE;
		} else {
			$context = self::CONTEXT_LIST;
		}

		/**
		 * Filters the render context of a micro post.
		 *
		 * @since 0.4.0
		 * @since 0.5.0 Also "feed" and the contexts of hej_microblog_contexts.
		 * @since 1.0.0-beta.2 Renamed to the prefix hej_microblog_ (old name in CHANGELOG.md).
		 *
		 * @param string  $context 'single', 'list' or 'feed' ("federation" is never filtered).
		 * @param WP_Post $post    Post object.
		 */
		$filtered = apply_filters( 'hej_microblog_details_context', $context, $post );

		if ( is_string( $filtered ) && in_array( $filtered, self::contexts(), true ) ) {
			return $filtered;
		}

		return self::CONTEXT_SINGLE === $filtered ? self::CONTEXT_SINGLE : self::CONTEXT_LIST;
	}

	/**
	 * Whether the details (camera data, location) of a micro post are shown here.
	 *
	 * Always in the single context, in lists only with the option
	 * hej_micro_details_in_lists, never in syndication contexts (feeds,
	 * federation). Camera data additionally needs show_exif(), the location
	 * geo_public.
	 *
	 * @since 0.4.0
	 * @since 0.5.0 Never in syndication contexts.
	 *
	 * @param WP_Post $post    Post object.
	 * @param string  $context Optional. One of contexts(); default the current context.
	 * @return bool
	 */
	public static function show_details( WP_Post $post, string $context = '' ): bool {
		if ( ! in_array( $context, self::contexts(), true ) ) {
			$context = self::details_context( $post );
		}

		if ( self::is_syndication( $context ) ) {
			$show = false;
		} else {
			$show = self::CONTEXT_SINGLE === $context || Options::details_in_lists();
		}

		/**
		 * Filters whether the details (camera data, location) of a micro post are shown.
		 *
		 * @since 0.4.0
		 * @since 1.0.0-beta.2 Renamed to the prefix hej_microblog_ (old name in CHANGELOG.md).
		 *
		 * @param bool    $show    Whether they are shown.
		 * @param WP_Post $post    Post object.
		 * @param string  $context 'single', 'list', 'feed' or 'federation'.
		 */
		return (bool) apply_filters( 'hej_microblog_show_details', $show, $post, $context );
	}
}
