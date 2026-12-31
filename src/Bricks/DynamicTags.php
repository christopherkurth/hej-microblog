<?php
/**
 * Bricks dynamic data tags of the group "Microblog".
 *
 * {hejmicroblog_format}, {hejmicroblog_format_label}, {hejmicroblog_format_icon},
 * {hejmicroblog_format_url}, {hejmicroblog_title}, {hejmicroblog_camera}, {hejmicroblog_camera_body},
 * {hejmicroblog_camera_lens}, {hejmicroblog_camera_exposure}, {hejmicroblog_location},
 * {hejmicroblog_comments_url}, {hejmicroblog_comments_label}.
 *
 * Values are escaped here: text with esc_html, the URL with esc_url (raw in
 * the link context, Bricks escapes the attribute). {hejmicroblog_format_icon} is a
 * sanitized inline SVG and is not escaped. Without a micro post or without
 * data the tag renders as ''. Camera data only if it is shown
 * (hejmicroblog_show_exif()), the location only if it is public; both only on
 * the page of the micro post or with the option for lists
 * (hejmicroblog_show_details()). The comments tags work everywhere (e.g. a
 * link "Write a comment" in the archive).
 *
 * @package hej-microblog
 * @since   0.4.0
 * @since   0.6.0 Added {hejmicroblog_comments_url} and {hejmicroblog_comments_label}.
 */

declare(strict_types=1);

namespace HejChris\HejMicroblog\Bricks;

use HejChris\HejMicroblog\Display;
use HejChris\HejMicroblog\Output\PostData;
use WP_Post;

defined( 'ABSPATH' ) || exit;

/**
 * Bricks dynamic tags.
 *
 * @since 0.4.0
 */
final class DynamicTags {

	/**
	 * Tags with details (camera data, location), see hejmicroblog_show_details().
	 *
	 * @since 0.4.0
	 * @var string[]
	 */
	private const array DETAIL_TAGS = array( 'hejmicroblog_camera', 'hejmicroblog_camera_body', 'hejmicroblog_camera_lens', 'hejmicroblog_camera_exposure', 'hejmicroblog_location' );

	/**
	 * Pattern of a tag in content, e.g. {hejmicroblog_format} or {hejmicroblog_format:anything}.
	 *
	 * @since 0.4.0
	 * @var string
	 */
	private const string PATTERN = '/\{(hejmicroblog_[a-z_]+)(?::[^{}]*)?\}/';

	/**
	 * Returns the tag names with their labels.
	 *
	 * @since 0.4.0
	 * @since 0.6.0 Added the comments tags.
	 *
	 * @return array<string, string> Tag name without braces => label.
	 */
	public static function tags(): array {
		return array(
			'hejmicroblog_format'          => __( 'Post format (slug)', 'hej-microblog' ),
			'hejmicroblog_format_label'    => __( 'Post format label', 'hej-microblog' ),
			'hejmicroblog_format_icon'     => __( 'Post format icon (SVG)', 'hej-microblog' ),
			'hejmicroblog_format_url'      => __( 'Post format archive URL', 'hej-microblog' ),
			'hejmicroblog_title'           => __( 'Fallback title', 'hej-microblog' ),
			'hejmicroblog_camera'          => __( 'Camera data', 'hej-microblog' ),
			'hejmicroblog_camera_body'     => __( 'Camera', 'hej-microblog' ),
			'hejmicroblog_camera_lens'     => __( 'Lens', 'hej-microblog' ),
			'hejmicroblog_camera_exposure' => __( 'Exposure (focal length, aperture, shutter speed, ISO)', 'hej-microblog' ),
			'hejmicroblog_location'        => __( 'Location', 'hej-microblog' ),
			'hejmicroblog_comments_url'    => __( 'Comments URL (#comments, #respond without comments)', 'hej-microblog' ),
			'hejmicroblog_comments_label'  => __( 'Comments label ("Write a comment", "3 comments")', 'hej-microblog' ),
		);
	}

	/**
	 * Adds the tags to the builder (group "Microblog").
	 *
	 * @since 0.4.0
	 *
	 * @param mixed $tags Tags of the builder.
	 * @return mixed
	 */
	public static function add_tags( $tags ) {
		if ( ! is_array( $tags ) ) {
			return $tags;
		}

		$group = _x( 'Microblog', 'Bricks group', 'hej-microblog' );

		foreach ( self::tags() as $name => $label ) {
			$tags[] = array(
				'name'  => '{' . $name . '}',
				'label' => $label,
				'group' => $group,
			);
		}

		return $tags;
	}

	/**
	 * Renders a single tag.
	 *
	 * @since 0.4.0
	 *
	 * @param mixed $tag     Tag, with or without braces, optionally with arguments.
	 * @param mixed $post    Post of Bricks.
	 * @param mixed $context Render context (text, link, image …).
	 * @return mixed The value, or the tag unchanged if it is not ours.
	 */
	public static function render_tag( $tag, $post = null, $context = 'text' ) {
		if ( ! is_string( $tag ) ) {
			return $tag;
		}

		$name = strtok( trim( $tag, '{} ' ), ':' );

		if ( ! is_string( $name ) || ! array_key_exists( $name, self::tags() ) ) {
			return $tag;
		}

		return self::value( $name, $post, is_string( $context ) ? $context : 'text' );
	}

	/**
	 * Replaces the tags in content.
	 *
	 * @since 0.4.0
	 *
	 * @param mixed $content Content.
	 * @param mixed $post    Post of Bricks.
	 * @param mixed $context Render context.
	 * @return mixed
	 */
	public static function render_content( $content, $post = null, $context = 'text' ) {
		if ( ! is_string( $content ) || ! str_contains( $content, '{hejmicroblog_' ) ) {
			return $content;
		}

		$context = is_string( $context ) ? $context : 'text';
		$tags    = self::tags();

		return (string) preg_replace_callback(
			self::PATTERN,
			static fn( array $matches ): string => array_key_exists( $matches[1], $tags ) ? self::value( $matches[1], $post, $context ) : $matches[0],
			$content
		);
	}

	/**
	 * Returns the value of a tag.
	 *
	 * @since 0.4.0
	 * @since 0.6.0 Added the comments tags.
	 *
	 * @param string $name    Tag name without braces.
	 * @param mixed  $post    Post of Bricks.
	 * @param string $context Render context.
	 * @return string Escaped value, '' without a micro post or data.
	 */
	public static function value( string $name, $post, string $context = 'text' ): string {
		$post = PostData::micro_post( $post instanceof WP_Post ? $post : Integration::current_post() );

		if ( null === $post ) {
			return '';
		}

		if ( in_array( $name, self::DETAIL_TAGS, true ) && ! Display::show_details( $post ) ) {
			return '';
		}

		$format = PostData::format( $post );

		switch ( $name ) {
			case 'hejmicroblog_format':
				// "standard" without a format, like data-micro-format of the templates.
				return esc_html( $format );

			case 'hejmicroblog_format_label':
				return esc_html( PostData::format_label( $format ) );

			case 'hejmicroblog_format_icon':
				// Sanitized inline SVG (wp_kses in Formats), must not be escaped.
				return PostData::format_icon( $format );

			case 'hejmicroblog_format_url':
				$url = PostData::format_url( $format );
				return 'link' === $context ? esc_url_raw( $url ) : esc_url( $url );

			case 'hejmicroblog_title':
				return esc_html( PostData::title( $post ) );

			case 'hejmicroblog_camera':
				return esc_html( PostData::camera( $post ) );

			case 'hejmicroblog_camera_body':
				return esc_html( PostData::camera( $post, 'body' ) );

			case 'hejmicroblog_camera_lens':
				return esc_html( PostData::camera( $post, 'lens' ) );

			case 'hejmicroblog_camera_exposure':
				return esc_html( PostData::camera( $post, 'exposure' ) );

			case 'hejmicroblog_location':
				$location = PostData::location( $post );
				return null === $location ? '' : esc_html( $location['text'] );

			case 'hejmicroblog_comments_url':
				$url = PostData::comments_url( $post );
				return 'link' === $context ? esc_url_raw( $url ) : esc_url( $url );

			case 'hejmicroblog_comments_label':
				return esc_html( PostData::comments_label( $post ) );
		}

		return '';
	}
}
