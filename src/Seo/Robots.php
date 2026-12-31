<?php
/**
 * Indexing of micro posts and the microblog archives.
 *
 * Central resolution: the post meta _hejmicroblog_robots ("index" or
 * "noindex") wins, otherwise the default of the post format (option
 * hejmicroblog_robots, "noindex" unless set to "index"). With SEOPress, its
 * checkbox "noindex" of the post applies in addition. Archives (/micro/ and
 * /micro/<format>/) follow the option hejmicroblog_robots_archive (default
 * "index").
 *
 * Output: noindex is always "noindex, follow". Without an SEO plugin via
 * wp_robots; with SEOPress the result is passed to SEOPress (SeoPress), so
 * there is exactly one robots tag; with another SEO plugin nothing is
 * rendered.
 *
 * @package hej-microblog
 * @since   0.5.0
 */

declare(strict_types=1);

namespace HejChris\HejMicroblog\Seo;

use HejChris\HejMicroblog\Options;
use HejChris\HejMicroblog\Output\PostData;
use HejChris\HejMicroblog\PostMeta;
use HejChris\HejMicroblog\PostType;
use WP_Post;

defined( 'ABSPATH' ) || exit;

/**
 * Robots resolution and wp_robots output.
 *
 * @since 0.5.0
 */
final class Robots {

	/**
	 * Registers the hooks.
	 *
	 * @since 0.5.0
	 *
	 * @return void
	 */
	public static function register(): void {
		add_filter( 'wp_robots', array( self::class, 'filter_wp_robots' ), 20 );
	}

	/**
	 * Resolves the indexing of a micro post from its values (no WordPress calls).
	 *
	 * @since 0.5.0
	 *
	 * @param string                $meta     Post meta: '', 'index' or 'noindex'.
	 * @param string                $format   Format slug, "standard" without format.
	 * @param array<string, string> $defaults Format slug => 'index' or 'noindex'.
	 * @return bool Whether the micro post may be indexed.
	 */
	public static function resolve( string $meta, string $format, array $defaults ): bool {
		if ( Options::INDEX === $meta ) {
			return true;
		}

		if ( Options::NOINDEX === $meta ) {
			return false;
		}

		return Options::INDEX === ( $defaults[ $format ] ?? Options::NOINDEX );
	}

	/**
	 * Whether a micro post may be indexed.
	 *
	 * Only published micro posts without a password. With SEOPress, its
	 * checkbox "noindex" of the post also leads to noindex.
	 *
	 * @since 0.5.0
	 *
	 * @param WP_Post $post Post.
	 * @return bool False for anything that is not a published, public micro post.
	 */
	public static function is_indexable( WP_Post $post ): bool {
		if ( PostType::NAME !== $post->post_type ) {
			return false;
		}

		$indexable = 'publish' === $post->post_status
			&& '' === (string) $post->post_password
			&& self::resolve( PostMeta::get_robots( $post->ID ), PostData::format( $post ), Options::robots() )
			&& ! SeoPress::post_noindex( $post );

		/**
		 * Filters whether search engines may index a micro post.
		 *
		 * Applies to the robots tag and hejmicroblog_is_indexable(). The sitemaps
		 * select micro posts in the database with the stored settings; use
		 * hejmicroblog_sitemap_query_args to change them as well.
		 *
		 * @since 0.5.0
		 * @since 1.0.0-rc.1 Renamed to the prefix hejmicroblog_ (old name in CHANGELOG.md).
		 *
		 * @param bool    $indexable Whether the post may be indexed.
		 * @param WP_Post $post      Micro post.
		 */
		return (bool) apply_filters( 'hejmicroblog_indexable', $indexable, $post );
	}

	/**
	 * Whether the microblog archive or a format archive may be indexed.
	 *
	 * @since 0.5.0
	 *
	 * @param string $format Optional. Format slug of a format archive, '' for /micro/.
	 * @return bool
	 */
	public static function archive_indexable( string $format = '' ): bool {
		/**
		 * Filters whether search engines may index the microblog archives.
		 *
		 * @since 0.5.0
		 * @since 1.0.0-rc.1 Renamed to the prefix hejmicroblog_ (old name in CHANGELOG.md).
		 *
		 * @param bool   $indexable Default: option hejmicroblog_robots_archive.
		 * @param string $format    Format slug of a format archive, '' for the microblog archive.
		 */
		return (bool) apply_filters( 'hejmicroblog_archive_indexable', Options::INDEX === Options::robots_archive(), $format );
	}

	/**
	 * Returns the indexing of the current request.
	 *
	 * @since 0.5.0
	 *
	 * @return bool|null True for noindex, false for index, null if the request
	 *                   is neither a micro post nor a microblog archive.
	 */
	public static function noindex_for_request(): ?bool {
		if ( is_singular( PostType::NAME ) ) {
			$post = get_queried_object();

			return $post instanceof WP_Post ? ! self::is_indexable( $post ) : null;
		}

		if ( is_post_type_archive( PostType::NAME ) && ! is_feed() ) {
			return ! self::archive_indexable( PostData::current_archive_format() );
		}

		return null;
	}

	/**
	 * Adds "noindex, follow" to the robots directives (only without an SEO plugin).
	 *
	 * @since 0.5.0
	 *
	 * @param mixed $robots Directives.
	 * @return mixed
	 */
	public static function filter_wp_robots( $robots ) {
		if ( ! is_array( $robots ) || Integration::CORE !== Integration::mode() || true !== self::noindex_for_request() ) {
			return $robots;
		}

		unset( $robots['index'], $robots['max-image-preview'], $robots['max-snippet'], $robots['max-video-preview'] );

		$robots['noindex'] = true;

		if ( empty( $robots['nofollow'] ) ) {
			$robots['follow'] = true;
		}

		return $robots;
	}
}
