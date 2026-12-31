<?php
/**
 * Rewrite rules: post format archives and the one-time flush.
 *
 * The post type registers /<slug>/, /<slug>/feed/ and /<slug>/page/N/.
 * This class adds /<slug>/<format>/ with feeds and pagination for every
 * allowed core format, and regenerates the rules once whenever the plugin
 * version or the slug changes (no flush on every request).
 *
 * Core's request filter _post_format_request() replaces the post type of a
 * post_format query with all object types of the taxonomy (post and
 * hejmicroblog). The format archives would then list regular posts as well and
 * would not be post type archives (template, is_post_type_archive()). The
 * request filters below restore post_type=hejmicroblog for these queries.
 *
 * @package hej-microblog
 * @since   0.1.0
 * @since   0.4.0 Format archives keep the post type hejmicroblog.
 */

declare(strict_types=1);

namespace HejChris\HejMicroblog;

defined( 'ABSPATH' ) || exit;

/**
 * Format archive rules and rewrite flush.
 *
 * @since 0.1.0
 */
final class Rewrite {

	/**
	 * Whether the current request is a format archive of the microblog.
	 *
	 * @since 0.4.0
	 * @var bool
	 */
	private static bool $format_archive = false;

	/**
	 * Registers the hooks.
	 *
	 * @since 0.1.0
	 *
	 * @return void
	 */
	public static function register(): void {
		add_action( 'init', array( self::class, 'add_format_rules' ), 10 );
		add_action( 'init', array( self::class, 'maybe_flush' ), 99 );
		add_filter( 'request', array( self::class, 'detect_format_archive' ), 9 );
		add_filter( 'request', array( self::class, 'restore_post_type' ), 11 );
	}

	/**
	 * Remembers a format archive request (before core's _post_format_request()).
	 *
	 * @since 0.4.0
	 *
	 * @param mixed $query_vars Query variables of the request.
	 * @return mixed
	 */
	public static function detect_format_archive( $query_vars ) {
		self::$format_archive = is_array( $query_vars )
			&& isset( $query_vars['post_type'], $query_vars['post_format'] )
			&& PostType::NAME === $query_vars['post_type'];

		return $query_vars;
	}

	/**
	 * Restores post_type=hejmicroblog on format archives (after core's _post_format_request()).
	 *
	 * @since 0.4.0
	 *
	 * @param mixed $query_vars Query variables of the request.
	 * @return mixed
	 */
	public static function restore_post_type( $query_vars ) {
		if ( self::$format_archive && is_array( $query_vars ) && ! is_admin() ) {
			$query_vars['post_type'] = PostType::NAME;
		}

		self::$format_archive = false;

		return $query_vars;
	}

	/**
	 * Adds the rewrite rules of the format archives.
	 *
	 * @since 0.1.0
	 *
	 * @return void
	 */
	public static function add_format_rules(): void {
		foreach ( self::format_rules() as $regex => $query ) {
			add_rewrite_rule( $regex, $query, 'top' );
		}
	}

	/**
	 * Removes the rewrite rules of the format archives (deactivation).
	 *
	 * @since 0.1.0
	 *
	 * @return void
	 */
	public static function remove_format_rules(): void {
		global $wp_rewrite;

		if ( ! $wp_rewrite instanceof \WP_Rewrite ) {
			return;
		}

		foreach ( array_keys( self::format_rules() ) as $regex ) {
			unset( $wp_rewrite->extra_rules_top[ $regex ] );
		}
	}

	/**
	 * Regenerates the rewrite rules once if the plugin version or the slug changed.
	 *
	 * @since 0.1.0
	 *
	 * @return void
	 */
	public static function maybe_flush(): void {
		$state = self::state();

		if ( get_option( Options::REWRITE_STATE ) === $state ) {
			return;
		}

		flush_rewrite_rules( false );
		update_option( Options::REWRITE_STATE, $state, true );
	}

	/**
	 * Returns the current state "<version>|<slug>".
	 *
	 * @since 0.1.0
	 *
	 * @return string
	 */
	public static function state(): string {
		return HEJMICROBLOG_VERSION . '|' . Options::get_slug();
	}

	/**
	 * Returns the format archive rules (regex => query).
	 *
	 * @since 0.1.0
	 *
	 * @return array<string, string>
	 */
	private static function format_rules(): array {
		global $wp_rewrite;

		$formats = PostType::formats();

		if ( array() === $formats ) {
			return array();
		}

		$base   = preg_quote( Options::get_slug(), '#' );
		$format = '(' . implode( '|', array_map( static fn( string $slug ): string => preg_quote( $slug, '#' ), $formats ) ) . ')';
		$feeds  = $wp_rewrite instanceof \WP_Rewrite && array() !== $wp_rewrite->feeds ? $wp_rewrite->feeds : array( 'feed', 'rdf', 'rss', 'rss2', 'atom' );
		$feed   = '(' . implode( '|', array_map( static fn( string $name ): string => preg_quote( $name, '#' ), $feeds ) ) . ')';
		$query  = 'index.php?post_type=' . PostType::NAME . '&post_format=$matches[1]';

		return array(
			"^{$base}/{$format}/feed/{$feed}/?$"     => $query . '&feed=$matches[2]',
			"^{$base}/{$format}/{$feed}/?$"          => $query . '&feed=$matches[2]',
			"^{$base}/{$format}/page/([0-9]{1,})/?$" => $query . '&paged=$matches[2]',
			"^{$base}/{$format}/?$"                  => $query,
		);
	}
}
