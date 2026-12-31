<?php
/**
 * Meta description of micro posts.
 *
 * The excerpt if there is one, otherwise the text of the micro post (without
 * HTML, shortcodes and non-text blocks), shortened at a word boundary.
 * Used for SEOPress when the micro post has no description of its own.
 *
 * @package hej-microblog
 * @since   0.5.0
 */

declare(strict_types=1);

namespace HejChris\HejMicroblog\Seo;

use HejChris\HejMicroblog\FallbackTitle;
use WP_Post;

defined( 'ABSPATH' ) || exit;

/**
 * Builds the meta description.
 *
 * @since 0.5.0
 */
final class Description {

	/**
	 * Default maximum length in characters.
	 *
	 * @since 0.5.0
	 * @var int
	 */
	public const int LENGTH = 160;

	/**
	 * Returns the meta description of a micro post.
	 *
	 * @since 0.5.0
	 * @since 1.0.0-rc.1 Empty for posts with a password.
	 *
	 * @param WP_Post $post Micro post.
	 * @return string Plain text, not escaped; '' if the post has no text or a password.
	 */
	public static function for_post( WP_Post $post ): string {
		// The stored password, not the cookie: the description ends up in caches. Before the filters.
		if ( '' !== (string) $post->post_password ) {
			return '';
		}

		$excerpt = trim( (string) preg_replace( '/\s+/u', ' ', html_entity_decode( wp_strip_all_tags( (string) $post->post_excerpt, true ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) );
		$text    = '' !== $excerpt ? $excerpt : FallbackTitle::plain_text( $post );

		/**
		 * Filters the maximum length of the meta description of a micro post.
		 *
		 * @since 0.5.0
		 *
		 * @param int     $length Characters. Default 160.
		 * @param WP_Post $post   Micro post.
		 */
		$length = (int) apply_filters( 'hejmicroblog_meta_description_length', self::LENGTH, $post );

		$description = self::shorten( $text, $length > 0 ? $length : self::LENGTH );

		/**
		 * Filters the meta description of a micro post.
		 *
		 * @since 0.5.0
		 *
		 * @param string  $description Plain text.
		 * @param WP_Post $post        Micro post.
		 */
		$filtered = apply_filters( 'hejmicroblog_meta_description', $description, $post );

		return is_string( $filtered ) ? $filtered : $description;
	}

	/**
	 * Shortens a text at a word boundary and adds "…".
	 *
	 * @since 0.5.0
	 *
	 * @param string $text   Plain text.
	 * @param int    $length Maximum length in characters (including "…").
	 * @return string
	 */
	public static function shorten( string $text, int $length ): string {
		$text = trim( $text );

		if ( mb_strlen( $text ) <= $length ) {
			return $text;
		}

		$cut   = mb_substr( $text, 0, $length - 1 );
		$space = mb_strrpos( $cut, ' ' );

		if ( false !== $space && $space > (int) ( $length / 2 ) ) {
			$cut = mb_substr( $cut, 0, $space );
		}

		return (string) preg_replace( '/[\s,;:.\-–—]+$/u', '', $cut ) . '…';
	}
}
