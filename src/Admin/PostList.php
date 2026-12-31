<?php
/**
 * Format in the admin list of micro posts (edit.php?post_type=hejmicroblog).
 *
 * - Column "Format" right before the title: icon and label from Formats,
 *   linked to the list filtered by this format. "Standard" for posts
 *   without format. On small screens only the icon is visible, the label
 *   stays the accessible name.
 * - Filter "All formats" with "Standard" and all available formats instead
 *   of the core drop-down (which only lists used formats and has no
 *   "Standard"). The field is the core query var post_format, so the filter
 *   stays on pagination and search and combines with the status views.
 * - Query: the core taxonomy query; "standard" means posts without a
 *   post_format term (tax_query NOT EXISTS).
 *
 * The taxonomy post_format is not registered for hejmicroblog (core only
 * registers it for post), so WP_Query does not prime the format terms of
 * the rows. prime_formats() loads them for all rows of the list in one
 * query, so there is no query per row.
 *
 * @package hej-microblog
 * @since   0.6.0
 */

declare(strict_types=1);

namespace HejChris\HejMicroblog\Admin;

use HejChris\HejMicroblog\Assets;
use HejChris\HejMicroblog\Formats;
use HejChris\HejMicroblog\Output\PostData;
use HejChris\HejMicroblog\PostType;
use WP_Post;
use WP_Query;
use WP_Screen;

defined( 'ABSPATH' ) || exit;

/**
 * Admin list of micro posts.
 *
 * @since 0.6.0
 */
final class PostList {

	/**
	 * Key of the column.
	 *
	 * @since 0.6.0
	 * @var string
	 */
	public const string COLUMN = 'hejmicroblog_format';

	/**
	 * Query var of the filter (the core query var of the taxonomy post_format).
	 *
	 * @since 0.6.0
	 * @var string
	 */
	public const string QUERY_VAR = 'post_format';

	/**
	 * Handle of the stylesheet.
	 *
	 * @since 0.6.0
	 * @var string
	 */
	private const string STYLE = 'hejmicroblog-post-list';

	/**
	 * Stylesheet, relative to the plugin folder.
	 *
	 * @since 0.6.0
	 * @var string
	 */
	private const string STYLE_FILE = 'assets/css/post-list.css';

	/**
	 * Prefix of the terms of the taxonomy post_format.
	 *
	 * @since 0.6.0
	 * @var string
	 */
	private const string TERM_PREFIX = 'post-format-';

	/**
	 * Registers the hooks (admin only).
	 *
	 * @since 0.6.0
	 *
	 * @return void
	 */
	public static function register(): void {
		add_filter( 'manage_' . PostType::NAME . '_posts_columns', array( self::class, 'add_column' ) );
		add_action( 'manage_' . PostType::NAME . '_posts_custom_column', array( self::class, 'render_column' ), 10, 2 );
		add_filter( 'disable_formats_dropdown', array( self::class, 'disable_core_dropdown' ), 10, 2 );
		add_action( 'restrict_manage_posts', array( self::class, 'render_filter' ), 10, 2 );
		add_action( 'pre_get_posts', array( self::class, 'filter_admin_query' ) );
		add_filter( 'the_posts', array( self::class, 'filter_admin_posts' ), 10, 2 );
		add_action( 'admin_enqueue_scripts', array( self::class, 'enqueue' ) );
	}

	/**
	 * Adds the column "Format" right before the title.
	 *
	 * @since 0.6.0
	 *
	 * @param mixed $columns Columns (key => label).
	 * @return mixed
	 */
	public static function add_column( $columns ) {
		if ( ! is_array( $columns ) ) {
			return $columns;
		}

		$label  = __( 'Format', 'hej-microblog' );
		$result = array();

		foreach ( $columns as $key => $value ) {
			if ( 'title' === $key ) {
				$result[ self::COLUMN ] = $label;
			}
			$result[ $key ] = $value;
		}

		if ( ! isset( $result[ self::COLUMN ] ) ) {
			$result[ self::COLUMN ] = $label;
		}

		return $result;
	}

	/**
	 * Renders the column.
	 *
	 * @since 0.6.0
	 *
	 * @param mixed $column  Column key.
	 * @param mixed $post_id Post ID.
	 * @return void
	 */
	public static function render_column( $column, $post_id ): void {
		if ( self::COLUMN !== $column ) {
			return;
		}

		$post = get_post( (int) $post_id );

		if ( $post instanceof WP_Post ) {
			echo self::column_html( $post, self::current_status() ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in column_html(), the SVG is sanitized by Formats.
		}
	}

	/**
	 * Returns the markup of the column: icon and label, linked to the filtered list.
	 *
	 * @since 0.6.0
	 *
	 * @param WP_Post $post   Micro post.
	 * @param string  $status Post status of the current view, '' for all.
	 * @return string Escaped HTML.
	 */
	public static function column_html( WP_Post $post, string $status = '' ): string {
		$format = self::format_of( $post );
		$icon   = Formats::icon_svg( $format );

		return sprintf(
			'<a class="hej-microblog-format-column" href="%1$s">%2$s<span class="hej-microblog-format-column__label">%3$s</span></a>',
			esc_url( self::filter_url( $format, $status ) ),
			'' === $icon ? '' : '<span class="hej-microblog-format-column__icon">' . $icon . '</span>',
			esc_html( Formats::label( $format ) )
		);
	}

	/**
	 * Returns the URL of the list filtered by a format.
	 *
	 * @since 0.6.0
	 *
	 * @param string $format Format slug, "standard" for posts without format.
	 * @param string $status Post status of the current view, '' for all.
	 * @return string Unescaped URL.
	 */
	public static function filter_url( string $format, string $status = '' ): string {
		$args = array(
			'post_type'     => PostType::NAME,
			self::QUERY_VAR => $format,
		);

		if ( '' !== $status ) {
			$args['post_status'] = $status;
		}

		return add_query_arg( $args, admin_url( 'edit.php' ) );
	}

	/**
	 * Hides the core format drop-down in the list of micro posts.
	 *
	 * @since 0.6.0
	 *
	 * @param mixed $disable   Whether to hide it.
	 * @param mixed $post_type Post type of the list.
	 * @return mixed
	 */
	public static function disable_core_dropdown( $disable, $post_type = '' ) {
		return PostType::NAME === $post_type ? true : $disable;
	}

	/**
	 * Renders the filter above the list.
	 *
	 * @since 0.6.0
	 *
	 * @param mixed $post_type Post type of the list.
	 * @param mixed $which     Position: top or bottom.
	 * @return void
	 */
	public static function render_filter( $post_type, $which = 'top' ): void {
		if ( PostType::NAME !== $post_type || 'top' !== $which ) {
			return;
		}

		echo self::filter_html( self::current_format() ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in filter_html().
	}

	/**
	 * Returns the markup of the filter.
	 *
	 * @since 0.6.0
	 *
	 * @param string $current Selected format, '' for all.
	 * @return string Escaped HTML.
	 */
	public static function filter_html( string $current ): string {
		$options = sprintf( '<option value=""%1$s>%2$s</option>', selected( $current, '', false ), esc_html__( 'All formats', 'hej-microblog' ) );

		foreach ( self::filter_formats() as $format ) {
			$options .= sprintf(
				'<option value="%1$s"%2$s>%3$s</option>',
				esc_attr( $format ),
				selected( $current, $format, false ),
				esc_html( Formats::label( $format ) )
			);
		}

		return sprintf(
			'<label for="hej-microblog-filter-by-format" class="screen-reader-text">%1$s</label><select name="%2$s" id="hej-microblog-filter-by-format">%3$s</select>',
			esc_html__( 'Filter by format', 'hej-microblog' ),
			esc_attr( self::QUERY_VAR ),
			$options
		);
	}

	/**
	 * Returns the formats of the filter: "standard" and all available formats.
	 *
	 * @since 0.6.0
	 *
	 * @return string[]
	 */
	public static function filter_formats(): array {
		return array_merge( array( PostData::STANDARD ), Formats::available() );
	}

	/**
	 * Applies the format filter to the main query of the list.
	 *
	 * @since 0.6.0
	 *
	 * @param mixed $query Query.
	 * @return void
	 */
	public static function filter_admin_query( $query ): void {
		if ( ! $query instanceof WP_Query || ! is_admin() || ! $query->is_main_query() || 'edit.php' !== ( $GLOBALS['pagenow'] ?? '' ) ) {
			return;
		}

		self::apply_format_filter( $query );
	}

	/**
	 * Primes the format terms of the rows of the list.
	 *
	 * @since 0.6.0
	 *
	 * @param mixed $posts Posts of the query.
	 * @param mixed $query Query.
	 * @return mixed
	 */
	public static function filter_admin_posts( $posts, $query = null ) {
		if ( is_array( $posts ) && $query instanceof WP_Query && is_admin() && $query->is_main_query() && 'edit.php' === ( $GLOBALS['pagenow'] ?? '' ) && PostType::NAME === $query->get( 'post_type' ) ) {
			self::prime_formats( $posts );
		}

		return $posts;
	}

	/**
	 * Loads the format terms of posts into the object cache with one query.
	 *
	 * Fills the cache group post_format_relationships like
	 * update_object_term_cache(), which only covers the taxonomies
	 * registered for the post type.
	 *
	 * @since 0.6.0
	 *
	 * @param array<int, mixed> $posts Posts or post IDs.
	 * @return void
	 */
	public static function prime_formats( array $posts ): void {
		$missing = array();

		foreach ( $posts as $post ) {
			$id = $post instanceof WP_Post ? (int) $post->ID : (int) $post;

			if ( $id > 0 && false === wp_cache_get( $id, 'post_format_relationships' ) ) {
				$missing[ $id ] = array();
			}
		}

		if ( array() === $missing ) {
			return;
		}

		$terms = wp_get_object_terms(
			array_keys( $missing ),
			'post_format',
			array(
				'fields'                 => 'all_with_object_id',
				'orderby'                => 'name',
				'update_term_meta_cache' => false,
			)
		);

		if ( is_wp_error( $terms ) ) {
			return;
		}

		foreach ( $terms as $term ) {
			if ( isset( $missing[ (int) $term->object_id ] ) ) {
				$missing[ (int) $term->object_id ][] = (int) $term->term_id;
			}
		}

		foreach ( $missing as $id => $term_ids ) {
			wp_cache_add( $id, $term_ids, 'post_format_relationships' );
		}
	}

	/**
	 * Turns the format of a query of micro posts into a taxonomy query.
	 *
	 * "standard" (core turns it into the term post-format-standard, which
	 * does not exist) becomes "no post_format term" (NOT EXISTS); a format
	 * slug without prefix becomes its term. Unknown values stay unchanged.
	 *
	 * @since 0.6.0
	 *
	 * @param WP_Query $query Query (post_type hejmicroblog).
	 * @return void
	 */
	public static function apply_format_filter( WP_Query $query ): void {
		if ( PostType::NAME !== $query->get( 'post_type' ) ) {
			return;
		}

		$value = $query->get( self::QUERY_VAR );

		if ( ! is_string( $value ) || '' === $value ) {
			return;
		}

		$format = str_starts_with( $value, self::TERM_PREFIX ) ? substr( $value, strlen( self::TERM_PREFIX ) ) : $value;

		if ( PostData::STANDARD === $format ) {
			$tax_query   = $query->get( 'tax_query' );
			$tax_query   = is_array( $tax_query ) ? $tax_query : array();
			$tax_query[] = array(
				'taxonomy' => 'post_format',
				'operator' => 'NOT EXISTS',
			);

			$query->set( self::QUERY_VAR, '' );
			$query->set( 'tax_query', $tax_query );
			return;
		}

		if ( in_array( $format, Formats::available(), true ) ) {
			$query->set( self::QUERY_VAR, self::TERM_PREFIX . $format );
		}
	}

	/**
	 * Enqueues the stylesheet on the list of micro posts.
	 *
	 * @since 0.6.0
	 *
	 * @param mixed $hook_suffix Admin page.
	 * @return void
	 */
	public static function enqueue( $hook_suffix ): void {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;

		if ( 'edit.php' !== $hook_suffix || ! $screen instanceof WP_Screen || PostType::NAME !== $screen->post_type ) {
			return;
		}

		wp_enqueue_style( self::STYLE, Assets::url( self::STYLE_FILE ), array(), Assets::version( self::STYLE_FILE ) );
	}

	/**
	 * Returns the format of a micro post.
	 *
	 * @since 0.6.0
	 *
	 * @param WP_Post $post Micro post.
	 * @return string Format slug, "standard" without format.
	 */
	private static function format_of( WP_Post $post ): string {
		$format = get_post_format( $post );

		return is_string( $format ) && '' !== $format ? $format : PostData::STANDARD;
	}

	/**
	 * Returns the selected format of the request.
	 *
	 * @since 0.6.0
	 *
	 * @return string Format slug, '' for all.
	 */
	private static function current_format(): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only list filter.
		$value = isset( $_GET[ self::QUERY_VAR ] ) && is_string( $_GET[ self::QUERY_VAR ] ) ? sanitize_key( wp_unslash( $_GET[ self::QUERY_VAR ] ) ) : '';

		return in_array( $value, self::filter_formats(), true ) ? $value : '';
	}

	/**
	 * Returns the post status of the current view.
	 *
	 * @since 0.6.0
	 *
	 * @return string Status, '' for all.
	 */
	private static function current_status(): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only list view.
		$value = isset( $_GET['post_status'] ) && is_string( $_GET['post_status'] ) ? sanitize_key( wp_unslash( $_GET['post_status'] ) ) : '';

		return '' !== $value && in_array( $value, get_post_stati(), true ) ? $value : '';
	}
}
