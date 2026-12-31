<?php
/**
 * Markup and title of micro posts in feeds.
 *
 * - Title: empty by default (the convention of microblogs; readers then show
 *   the content). Filter hejmicroblog_feed_title, e.g. for the fallback title.
 * - Full content, also with "For each post in a feed, include: Excerpt":
 *   the option rss_use_excerpt is read per item inside the feed loop and
 *   returns 0 for micro posts.
 * - Galleries: a plain sequence of images with their captions instead of the
 *   slider (GallerySlider calls gallery() in syndication contexts). In the
 *   federated content, images that ActivityPub sends as attachments are
 *   left out (only their captions stay).
 * - No camera data line and no location (Display::show_details() is false
 *   in feeds), no empty paragraphs (ContentFilters).
 *
 * @package hej-microblog
 * @since   0.5.0
 * @since   0.6.0 Galleries can leave out images (attachments of federated content).
 */

declare(strict_types=1);

namespace HejChris\HejMicroblog\Feed;

use HejChris\HejMicroblog\Output\ContentFilters;
use HejChris\HejMicroblog\Output\PostData;
use WP_HTML_Tag_Processor;
use WP_Post;

defined( 'ABSPATH' ) || exit;

/**
 * Feed output of micro posts.
 *
 * @since 0.5.0
 */
final class FeedContent {

	/**
	 * Registers the hooks.
	 *
	 * @since 0.5.0
	 *
	 * @return void
	 */
	public static function register(): void {
		add_filter( 'the_title_rss', array( self::class, 'filter_title' ), 20 );
		add_filter( 'pre_option_rss_use_excerpt', array( self::class, 'full_content' ) );
	}

	/**
	 * Returns the feed title of a micro post (empty by default).
	 *
	 * @since 0.5.0
	 *
	 * @param mixed $title Title of the feed item.
	 * @return mixed
	 */
	public static function filter_title( $title ) {
		$post = PostData::micro_post();

		if ( null === $post ) {
			return $title;
		}

		return self::title( $post, is_string( $title ) ? $title : '' );
	}

	/**
	 * Returns the feed title of a micro post.
	 *
	 * @since 0.5.0
	 *
	 * @param WP_Post $post  Micro post.
	 * @param string  $title Optional. Title WordPress would use.
	 * @return string Plain text.
	 */
	public static function title( WP_Post $post, string $title = '' ): string {
		/**
		 * Filters the title of a micro post in feeds.
		 *
		 * Default '': feed readers show the content instead (the convention
		 * of microblogs). Return hejmicroblog_get_fallback_title( $post ) to
		 * use the fallback title.
		 *
		 * @since 0.5.0
		 * @since 1.0.0-rc.1 Renamed to the prefix hejmicroblog_ (old name in CHANGELOG.md).
		 *
		 * @param string  $feed_title Default ''.
		 * @param WP_Post $post       Micro post.
		 * @param string  $title      Title WordPress would use.
		 */
		$feed_title = apply_filters( 'hejmicroblog_feed_title', '', $post, $title );

		return is_string( $feed_title ) ? $feed_title : '';
	}

	/**
	 * Returns 0 for rss_use_excerpt inside the feed loop of micro posts (full content).
	 *
	 * @since 0.5.0
	 *
	 * @param mixed $pre Short-circuit value, false to read the option.
	 * @return mixed
	 */
	public static function full_content( $pre ) {
		if ( ! is_feed() || ! in_the_loop() || null === PostData::micro_post() ) {
			return $pre;
		}

		return '0';
	}

	/**
	 * Turns a rendered gallery into a plain sequence of images with captions.
	 *
	 * Each image keeps its figure, image, link and caption; classes, styles
	 * and data attributes of the figures and captions and lightbox buttons
	 * are dropped. Images in $skip become their caption as paragraph. The
	 * caption of the gallery follows as a paragraph.
	 *
	 * @since 0.5.0
	 * @since 0.6.0 Added $skip.
	 *
	 * @param string $content Rendered core/gallery.
	 * @param int[]  $skip    Attachment IDs to leave out (only their captions stay).
	 * @return string Unchanged if the markup is not a gallery with images.
	 */
	public static function gallery( string $content, array $skip = array() ): string {
		if ( ! preg_match( '#^\s*<figure\b[^>]*>(.*)</figure>\s*$#is', $content, $parts ) ) {
			return $content;
		}

		$inner   = $parts[1];
		$caption = '';

		if ( preg_match( '#<figcaption\b[^>]*\bblocks-gallery-caption\b[^>]*>(.*?)</figcaption>\s*$#is', $inner, $match, PREG_OFFSET_CAPTURE ) ) {
			$caption = trim( $match[1][0] );
			$inner   = substr( $inner, 0, (int) $match[0][1] );
		}

		if ( ! preg_match_all( '#<figure\b[^>]*\bwp-block-image\b[^>]*>.*?</figure>#is', $inner, $figures ) ) {
			return $content;
		}

		$html = '';

		foreach ( $figures[0] as $figure ) {
			if ( array() !== $skip && preg_match( '/\bwp-image-(\d+)\b/', $figure, $id ) && in_array( (int) $id[1], $skip, true ) ) {
				$html .= ContentFilters::caption_paragraph( $figure );
				continue;
			}

			$html .= self::plain_figure( $figure );
		}

		if ( '' !== $caption ) {
			$html .= '<p>' . $caption . '</p>';
		}

		return $html;
	}

	/**
	 * Removes presentation attributes and lightbox buttons from an image figure.
	 *
	 * @since 0.5.0
	 *
	 * @param string $figure Image figure.
	 * @return string
	 */
	private static function plain_figure( string $figure ): string {
		$figure    = (string) preg_replace( '#<button\b[^>]*>.*?</button>#is', '', $figure );
		$processor = new WP_HTML_Tag_Processor( $figure );

		while ( $processor->next_tag() ) {
			$tag = $processor->get_tag();

			if ( 'FIGURE' !== $tag && 'FIGCAPTION' !== $tag && 'IMG' !== $tag ) {
				continue;
			}

			$names = array_merge(
				(array) $processor->get_attribute_names_with_prefix( 'data-' ),
				'IMG' === $tag ? array() : array( 'class', 'style', 'id' )
			);

			foreach ( $names as $name ) {
				$processor->remove_attribute( $name );
			}
		}

		return (string) preg_replace( '#<(figure|figcaption)\s+>#i', '<$1>', $processor->get_updated_html() );
	}
}
