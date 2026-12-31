<?php
/**
 * Database selection of indexable micro posts for sitemaps.
 *
 * Pure PHP without WordPress calls (testable). A micro post is indexable if
 * its meta _hejmicroblog_robots is "index", or if it is not "noindex" and its
 * format defaults to "index". With SEOPress, the checkbox "noindex" of the
 * post (_seopress_robots_index = yes) excludes it as well.
 *
 * - All formats "index": one meta_query (meta not "noindex").
 * - All formats "noindex": one meta_query (meta "index").
 * - Mixed: WP_Query combines tax_query and meta_query only with AND, so the
 *   indexable posts are the union of two queries: A (format with "index"
 *   and meta not "noindex") and B (meta "index"). Sitemaps then select the
 *   result with post__in (two ID queries in all, never one per post).
 *
 * @package hej-microblog
 * @since   0.5.0
 */

declare(strict_types=1);

namespace HejChris\HejMicroblog\Seo;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.SlowDBQuery -- Sitemap selection in the database is the point: at most two ID queries instead of one per post.

/**
 * Builds the query arguments.
 *
 * @since 0.5.0
 */
final class SitemapQuery {

	/**
	 * Mode: every micro post without "noindex" meta.
	 *
	 * @since 0.5.0
	 * @var string
	 */
	public const string ALL = 'all';

	/**
	 * Mode: only micro posts with "index" meta.
	 *
	 * @since 0.5.0
	 * @var string
	 */
	public const string NONE = 'none';

	/**
	 * Mode: union of two queries.
	 *
	 * @since 0.5.0
	 * @var string
	 */
	public const string MIXED = 'mixed';

	/**
	 * Meta key of the indexing of a micro post (PostMeta::ROBOTS).
	 *
	 * @since 0.5.0
	 * @var string
	 */
	private const string META = '_hejmicroblog_robots';

	/**
	 * Returns how indexable micro posts are selected.
	 *
	 * @since 0.5.0
	 *
	 * @param array<string, string> $defaults Format slug => 'index' or 'noindex'.
	 * @param string[]              $formats  Format slugs without "standard".
	 * @param bool                  $seopress Whether the SEOPress checkbox "noindex" applies.
	 * @return array{mode: string, args: array<string, mixed>, queries: array<int, array<string, mixed>>}
	 *         "args" for ALL/NONE, "queries" (A, B) for MIXED.
	 */
	public static function plan( array $defaults, array $formats, bool $seopress ): array {
		$index   = array();
		$noindex = array();

		foreach ( array_merge( array( 'standard' ), $formats ) as $format ) {
			if ( 'index' === ( $defaults[ $format ] ?? 'noindex' ) ) {
				$index[] = $format;
			} else {
				$noindex[] = $format;
			}
		}

		$not_noindex = array(
			'relation' => 'OR',
			array(
				'key'     => self::META,
				'compare' => 'NOT EXISTS',
			),
			array(
				'key'     => self::META,
				'value'   => 'noindex',
				'compare' => '!=',
			),
		);
		$is_index    = array(
			'key'   => self::META,
			'value' => 'index',
		);

		if ( array() === $noindex ) {
			return array(
				'mode'    => self::ALL,
				'args'    => array( 'meta_query' => self::meta_query( $not_noindex, $seopress ) ),
				'queries' => array(),
			);
		}

		if ( array() === $index ) {
			return array(
				'mode'    => self::NONE,
				'args'    => array( 'meta_query' => self::meta_query( $is_index, $seopress ) ),
				'queries' => array(),
			);
		}

		return array(
			'mode'    => self::MIXED,
			'args'    => array(),
			'queries' => array(
				array(
					'tax_query'  => self::format_tax_query( $index ),
					'meta_query' => self::meta_query( $not_noindex, $seopress ),
				),
				array( 'meta_query' => self::meta_query( $is_index, $seopress ) ),
			),
		);
	}

	/**
	 * Returns a tax_query for formats ("standard" = no format term).
	 *
	 * @since 0.5.0
	 *
	 * @param string[] $formats Format slugs, may contain "standard".
	 * @return array<int|string, mixed>
	 */
	public static function format_tax_query( array $formats ): array {
		$clauses = array();
		$terms   = array();

		foreach ( $formats as $format ) {
			if ( 'standard' !== $format ) {
				$terms[] = 'post-format-' . $format;
			}
		}

		if ( array() !== $terms ) {
			$clauses[] = array(
				'taxonomy' => 'post_format',
				'field'    => 'slug',
				'terms'    => $terms,
				'operator' => 'IN',
			);
		}

		if ( in_array( 'standard', $formats, true ) ) {
			$clauses[] = array(
				'taxonomy' => 'post_format',
				'operator' => 'NOT EXISTS',
			);
		}

		return count( $clauses ) > 1 ? array_merge( array( 'relation' => 'OR' ), $clauses ) : $clauses;
	}

	/**
	 * Combines a meta clause with the SEOPress exclusion.
	 *
	 * @since 0.5.0
	 *
	 * @param array<int|string, mixed> $clause   Meta clause.
	 * @param bool                     $seopress Whether to exclude _seopress_robots_index = yes.
	 * @return array<int|string, mixed>
	 */
	private static function meta_query( array $clause, bool $seopress ): array {
		$query = array(
			'relation' => 'AND',
			$clause,
		);

		if ( $seopress ) {
			$query[] = array(
				'relation' => 'OR',
				array(
					'key'     => '_seopress_robots_index',
					'compare' => 'NOT EXISTS',
				),
				array(
					'key'     => '_seopress_robots_index',
					'value'   => 'yes',
					'compare' => '!=',
				),
			);
		}

		return $query;
	}
}

// phpcs:enable WordPress.DB.SlowDBQuery
