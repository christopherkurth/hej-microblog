<?php
/**
 * Sitemaps contain only indexable micro posts.
 *
 * - Core sitemap (/wp-sitemap.xml): wp_sitemaps_posts_query_args selects
 *   indexable micro posts; wp_sitemaps_post_types removes the post type if
 *   none is indexable.
 * - SEOPress sitemap (/sitemaps.xml): seopress_sitemaps_single_query (list)
 *   and seopress_sitemaps_index_post_types_query (count in the index) select
 *   the same posts. SEOPress lists a post type in its index even if it has no
 *   posts, so on sitemap requests the post type is removed from the SEOPress
 *   option seopress_xml_sitemap_option_name if none is indexable (also makes
 *   /hejmicroblog-sitemap1.xml a 404). The stored option stays unchanged.
 *
 * The selection runs in the database (SitemapQuery): at most two ID queries,
 * cached until posts or terms change.
 *
 * @package hej-microblog
 * @since   0.5.0
 */

declare(strict_types=1);

namespace HejChris\HejMicroblog\Seo;

use HejChris\HejMicroblog\Options;
use HejChris\HejMicroblog\PostType;
use WP_Query;

defined( 'ABSPATH' ) || exit;

/**
 * Sitemap filters.
 *
 * @since 0.5.0
 */
final class Sitemaps {

	/**
	 * Cache group.
	 *
	 * @since 0.5.0
	 * @var string
	 */
	private const string CACHE_GROUP = 'hejmicroblog';

	/**
	 * Registers the hooks.
	 *
	 * @since 0.5.0
	 *
	 * @return void
	 */
	public static function register(): void {
		add_filter( 'wp_sitemaps_posts_query_args', array( self::class, 'filter_core_args' ), 10, 2 );
		add_filter( 'wp_sitemaps_post_types', array( self::class, 'filter_core_post_types' ) );
		add_filter( 'seopress_sitemaps_single_query', array( self::class, 'filter_seopress_args' ), 10, 2 );
		add_filter( 'seopress_sitemaps_index_post_types_query', array( self::class, 'filter_seopress_args' ), 10, 2 );
		add_filter( 'option_' . SeoPress::SITEMAP_OPTION, array( self::class, 'filter_seopress_option' ) );
	}

	/**
	 * Selects indexable micro posts in the core sitemap.
	 *
	 * @since 0.5.0
	 *
	 * @param mixed $args      Query arguments.
	 * @param mixed $post_type Post type.
	 * @return mixed
	 */
	public static function filter_core_args( $args, $post_type = '' ) {
		return PostType::NAME === $post_type && is_array( $args ) ? self::apply( $args ) : $args;
	}

	/**
	 * Removes the post type from the core sitemap if no micro post is indexable.
	 *
	 * @since 0.5.0
	 *
	 * @param mixed $post_types Post type objects by name.
	 * @return mixed
	 */
	public static function filter_core_post_types( $post_types ) {
		if ( is_array( $post_types ) && isset( $post_types[ PostType::NAME ] ) && ! self::has_indexable() ) {
			unset( $post_types[ PostType::NAME ] );
		}

		return $post_types;
	}

	/**
	 * Selects indexable micro posts in the SEOPress sitemap.
	 *
	 * @since 0.5.0
	 *
	 * @param mixed $args      Query arguments.
	 * @param mixed $post_type Post type of the sitemap.
	 * @return mixed
	 */
	public static function filter_seopress_args( $args, $post_type = '' ) {
		return PostType::NAME === $post_type && is_array( $args ) ? self::apply( $args ) : $args;
	}

	/**
	 * Removes micro posts from the SEOPress sitemap if none is indexable (sitemap requests only).
	 *
	 * @since 0.5.0
	 *
	 * @param mixed $value Option value.
	 * @return mixed
	 */
	public static function filter_seopress_option( $value ) {
		if ( ! is_array( $value ) || ! self::is_seopress_sitemap_request() ) {
			return $value;
		}

		$include = $value['seopress_xml_sitemap_post_types_list'][ PostType::NAME ]['include'] ?? null;

		if ( '1' === (string) $include && ! self::has_indexable() ) {
			$value['seopress_xml_sitemap_post_types_list'][ PostType::NAME ]['include'] = '0';
		}

		return $value;
	}

	/**
	 * Adds the selection of indexable micro posts to query arguments.
	 *
	 * @since 0.5.0
	 *
	 * @param array<string, mixed> $args Query arguments for hejmicroblog.
	 * @return array<string, mixed>
	 */
	public static function apply( array $args ): array {
		$plan = self::plan();

		if ( SitemapQuery::MIXED === $plan['mode'] ) {
			$ids = self::mixed_ids( $plan );

			if ( isset( $args['post__in'] ) && is_array( $args['post__in'] ) && array() !== $args['post__in'] ) {
				$ids = array_values( array_intersect( $ids, array_map( 'intval', $args['post__in'] ) ) );
			}

			$args['post__in'] = array() === $ids ? array( 0 ) : $ids;
		} else {
			$ours               = $plan['args']['meta_query'];
			$args['meta_query'] = isset( $args['meta_query'] ) && is_array( $args['meta_query'] ) && array() !== $args['meta_query'] // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Sitemap selection, one query.
				? array(
					'relation' => 'AND',
					$args['meta_query'],
					$ours,
				)
				: $ours;
		}

		/**
		 * Filters the query arguments of micro posts in the core and SEOPress sitemaps.
		 *
		 * @since 0.5.0
		 * @since 1.0.0-rc.1 Renamed to the prefix hejmicroblog_ (old name in CHANGELOG.md).
		 *
		 * @param array<string, mixed> $args Query arguments.
		 * @param array<string, mixed> $plan Selection (SitemapQuery::plan()).
		 */
		$filtered = apply_filters( 'hejmicroblog_sitemap_query_args', $args, $plan );

		return is_array( $filtered ) ? $filtered : $args;
	}

	/**
	 * Whether at least one micro post is indexable (cached).
	 *
	 * @since 0.5.0
	 *
	 * @return bool
	 */
	public static function has_indexable(): bool {
		$plan = self::plan();

		if ( SitemapQuery::MIXED === $plan['mode'] ) {
			return array() !== self::mixed_ids( $plan );
		}

		return array() !== self::ids( array_merge( $plan['args'], array( 'posts_per_page' => 1 ) ) );
	}

	/**
	 * Returns the selection for the current settings.
	 *
	 * @since 0.5.0
	 *
	 * @return array{mode: string, args: array<string, mixed>, queries: array<int, array<string, mixed>>}
	 */
	public static function plan(): array {
		return SitemapQuery::plan( Options::robots(), PostType::formats(), Integration::seopress_active() );
	}

	/**
	 * Returns the IDs of the indexable micro posts for mixed settings.
	 *
	 * @since 0.5.0
	 *
	 * @param array{mode: string, args: array<string, mixed>, queries: array<int, array<string, mixed>>} $plan Selection.
	 * @return int[]
	 */
	private static function mixed_ids( array $plan ): array {
		$ids = array();

		foreach ( $plan['queries'] as $query ) {
			$ids = array_merge( $ids, self::ids( $query ) );
		}

		$ids = array_values( array_unique( array_map( 'intval', $ids ) ) );
		sort( $ids );

		return $ids;
	}

	/**
	 * Runs an ID query of published micro posts (cached until posts or terms change).
	 *
	 * @since 0.5.0
	 *
	 * @param array<string, mixed> $query Additional query arguments (tax_query, meta_query, posts_per_page).
	 * @return int[]
	 */
	private static function ids( array $query ): array {
		$args = array_merge(
			array(
				'post_type'              => PostType::NAME,
				'post_status'            => 'publish',
				'has_password'           => false,
				'fields'                 => 'ids',
				'posts_per_page'         => -1,
				'orderby'                => 'ID',
				'order'                  => 'ASC',
				'no_found_rows'          => true,
				'ignore_sticky_posts'    => true,
				'suppress_filters'       => true, // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.SuppressFilters_suppress_filters -- Plain ID selection, cached across requests: query filters of other plugins must not change it.
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
			),
			$query
		);

		$key    = 'sitemap_ids:' . md5( (string) wp_json_encode( $args ) ) . ':' . wp_cache_get_last_changed( 'posts' ) . ':' . wp_cache_get_last_changed( 'terms' );
		$cached = wp_cache_get( $key, self::CACHE_GROUP );

		if ( is_array( $cached ) ) {
			return $cached;
		}

		$result = new WP_Query( $args );
		$ids    = array_map( 'intval', $result->posts );

		wp_cache_set( $key, $ids, self::CACHE_GROUP );

		return $ids;
	}

	/**
	 * Whether the request is a sitemap of SEOPress.
	 *
	 * @since 0.5.0
	 *
	 * @return bool
	 */
	private static function is_seopress_sitemap_request(): bool {
		global $wp;

		if ( is_admin() || wp_is_serving_rest_request() || ! did_action( 'parse_request' ) || ! $wp instanceof \WP ) {
			return false;
		}

		return ! empty( $wp->query_vars['seopress_sitemap'] ) || ! empty( $wp->query_vars['seopress_cpt'] );
	}
}
