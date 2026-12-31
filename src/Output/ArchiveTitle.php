<?php
/**
 * Titles of the microblog archives.
 *
 * Core titles format archives after the shared taxonomy post_format
 * ("Images") and prefixes the post type archive ("Archives: …"). For
 * /<slug>/ this returns "Micro posts", for /<slug>/<format>/
 * "Micro posts: Image", in every theme (also Bricks {archive_title}).
 *
 * @package hej-microblog
 * @since   0.4.0
 */

declare(strict_types=1);

namespace HejChris\HejMicroblog\Output;

use HejChris\HejMicroblog\PostType;

defined( 'ABSPATH' ) || exit;

/**
 * Archive titles.
 *
 * @since 0.4.0
 */
final class ArchiveTitle {

	/**
	 * Registers the hooks.
	 *
	 * @since 0.4.0
	 *
	 * @return void
	 */
	public static function register(): void {
		add_filter( 'get_the_archive_title', array( self::class, 'filter_title' ), 20 );
	}

	/**
	 * Replaces the archive title on microblog archives.
	 *
	 * @since 0.4.0
	 *
	 * @param mixed $title Archive title (may contain markup).
	 * @return mixed
	 */
	public static function filter_title( $title ) {
		if ( ! is_post_type_archive( PostType::NAME ) ) {
			return $title;
		}

		$custom = self::title( PostData::current_archive_format() );

		return '' === $custom ? $title : esc_html( $custom );
	}

	/**
	 * Returns the title of the microblog archive or a format archive.
	 *
	 * @since 0.4.0
	 *
	 * @param string $format Format slug, '' for the whole microblog.
	 * @return string Plain text.
	 */
	public static function title( string $format ): string {
		$object = get_post_type_object( PostType::NAME );
		$name   = $object instanceof \WP_Post_Type ? (string) $object->labels->name : '';
		$label  = '' === $format ? '' : PostData::format_label( $format );

		/* translators: %s: post format label, e.g. "Image". */
		$title = '' === $label ? $name : sprintf( __( 'Micro posts: %s', 'hej-microblog' ), $label );

		/**
		 * Filters the title of the microblog archive and its format archives.
		 *
		 * @since 0.4.0
		 * @since 1.0.0-rc.1 Renamed to the prefix hejmicroblog_ (old name in CHANGELOG.md).
		 *
		 * @param string $title  Plain text title.
		 * @param string $format Format slug, '' for the whole microblog.
		 */
		$filtered = apply_filters( 'hejmicroblog_archive_title', $title, $format );

		return is_string( $filtered ) ? $filtered : $title;
	}
}
