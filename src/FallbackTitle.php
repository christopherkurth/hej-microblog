<?php
/**
 * Display titles for micro posts.
 *
 * Micro posts have no title: post_title stays empty and nothing is stored.
 * For the admin list and the document <title>, the first words of the content
 * are shown, otherwise "Micro post from {date}, {time}".
 *
 * A post with a password always gets the date: titles end up in <title>, SEO
 * tags, page caches and generated images, where the cookie of one visitor must
 * not decide. Only the admin shows the text to users who may edit the post.
 *
 * @package hej-microblog
 * @since   0.1.0
 * @since   0.2.0 "Micro post from …" instead of "Micro from …".
 * @since   0.5.0 Added plain_text() for the meta description.
 */

declare(strict_types=1);

namespace HejChris\HejMicroblog;

use WP_Post;

defined( 'ABSPATH' ) || exit;

/**
 * Builds and applies the fallback title.
 *
 * @since 0.1.0
 */
final class FallbackTitle {

	/**
	 * Default number of words taken from the content.
	 *
	 * @since 0.1.0
	 * @var int
	 */
	public const int WORDS = 8;

	/**
	 * Registers the hooks.
	 *
	 * @since 0.1.0
	 *
	 * @return void
	 */
	public static function register(): void {
		add_filter( 'the_title', array( self::class, 'filter_admin_title' ), 10, 2 );
		add_filter( 'document_title_parts', array( self::class, 'filter_document_title' ) );
	}

	/**
	 * Returns the fallback title of a micro post.
	 *
	 * Always the date for a post with a password, also after it was entered.
	 *
	 * @since 0.1.0
	 * @since 1.0.0-rc.1 The date for posts with a password.
	 *
	 * @param WP_Post $post Post object.
	 * @return string Plain text, not escaped.
	 */
	public static function get( WP_Post $post ): string {
		// Before the filters: they could build the title from the content.
		return '' !== (string) $post->post_password ? self::from_date( $post ) : self::with_text( $post );
	}

	/**
	 * Returns the title from the text, also for a post with a password.
	 *
	 * Only for users who may read the text.
	 *
	 * @since 1.0.0-rc.1
	 *
	 * @param WP_Post $post Post object.
	 * @return string Plain text, not escaped.
	 */
	private static function with_text( WP_Post $post ): string {
		$title = self::from_content( $post );

		if ( '' === $title ) {
			$title = self::from_date( $post );
		}

		/**
		 * Filters the fallback title of a micro post.
		 *
		 * Not asked for the date title of posts with a password or without
		 * permission. Used for the admin list and the document title; integrations
		 * (e.g. SEO plugins) can use hejmicroblog_get_fallback_title().
		 *
		 * @since 0.1.0
		 *
		 * @param string  $title Plain text title.
		 * @param WP_Post $post  Post object.
		 */
		$filtered = apply_filters( 'hejmicroblog_fallback_title', $title, $post );

		return is_string( $filtered ) ? $filtered : $title;
	}

	/**
	 * Shows the fallback title in the admin for micro posts without a title.
	 *
	 * The list also shows drafts, private and protected posts of other users:
	 * the text only for users who may read the post (with a password: edit
	 * it), the date for everyone else.
	 *
	 * @since 0.1.0
	 * @since 1.0.0-rc.1 Checks read_post, with a password edit_post.
	 *
	 * @param mixed $title   Post title.
	 * @param mixed $post_id Optional. Post ID.
	 * @return mixed
	 */
	public static function filter_admin_title( $title, $post_id = 0 ) {
		if ( ! is_admin() || ! is_string( $title ) || '' !== trim( $title ) ) {
			return $title;
		}

		$post = get_post( (int) $post_id );

		if ( ! $post instanceof WP_Post || PostType::NAME !== $post->post_type ) {
			return $title;
		}

		$capability = '' !== (string) $post->post_password ? 'edit_post' : 'read_post';

		return current_user_can( $capability, $post->ID ) ? self::with_text( $post ) : self::from_date( $post );
	}

	/**
	 * Sets the document title of a single micro post without a title.
	 *
	 * @since 0.1.0
	 *
	 * @param mixed $parts Title parts (title, page, tagline, site).
	 * @return mixed
	 */
	public static function filter_document_title( $parts ) {
		if ( ! is_array( $parts ) || ! is_singular( PostType::NAME ) || '' !== trim( (string) ( $parts['title'] ?? '' ) ) ) {
			return $parts;
		}

		$post = get_queried_object();

		if ( $post instanceof WP_Post ) {
			$parts['title'] = self::get( $post );
		}

		return $parts;
	}

	/**
	 * Returns the first words of the content (without HTML, shortcodes and non-text blocks).
	 *
	 * @since 0.1.0
	 *
	 * @param WP_Post $post Post object.
	 * @return string Empty if the content has no text.
	 */
	private static function from_content( WP_Post $post ): string {
		/**
		 * Filters the number of words of the fallback title.
		 *
		 * @since 0.1.0
		 *
		 * @param int     $words Number of words. Default 8.
		 * @param WP_Post $post  Post object.
		 */
		$words = (int) apply_filters( 'hejmicroblog_fallback_title_words', self::WORDS, $post );
		$words = $words > 0 ? $words : self::WORDS;
		$text  = self::plain_text( $post );

		if ( '' === $text ) {
			return '';
		}

		return wp_trim_words( $text, $words, '…' );
	}

	/**
	 * Returns the text of a micro post as plain text on one line.
	 *
	 * Without HTML, shortcodes and non-text blocks (images, galleries,
	 * embeds); entities decoded, whitespace collapsed.
	 *
	 * @since 0.5.0
	 *
	 * @param WP_Post $post Post object.
	 * @return string Plain text, not escaped; '' if the content has no text.
	 */
	public static function plain_text( WP_Post $post ): string {
		$text = excerpt_remove_blocks( $post->post_content );
		$text = strip_shortcodes( $text );
		$text = wp_strip_all_tags( $text, true );
		$text = html_entity_decode( $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' );

		return trim( (string) preg_replace( '/\s+/u', ' ', $text ) );
	}

	/**
	 * Returns "Micro post from {date}, {time}" in the date and time format of the site.
	 *
	 * @since 0.1.0
	 * @since 0.2.0 "Micro post from …" instead of "Micro from …".
	 *
	 * @param WP_Post $post Post object.
	 * @return string
	 */
	private static function from_date( WP_Post $post ): string {
		$timestamp = get_post_timestamp( $post );

		if ( false === $timestamp ) {
			return _x( 'Micro post', 'post type singular name', 'hej-microblog' );
		}

		return sprintf(
			/* translators: 1: post date, 2: post time (date and time format of the site). */
			__( 'Micro post from %1$s, %2$s', 'hej-microblog' ),
			wp_date( (string) get_option( 'date_format' ), $timestamp ),
			wp_date( (string) get_option( 'time_format' ), $timestamp )
		);
	}
}
