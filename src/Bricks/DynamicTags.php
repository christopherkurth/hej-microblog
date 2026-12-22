<?php
/**
 * Bricks dynamic data tags of the group "Microblog".
 *
 * {micro_format}, {micro_format_label}, {micro_format_icon},
 * {micro_format_url}, {micro_title}, {micro_camera}, {micro_camera_body},
 * {micro_camera_lens}, {micro_camera_exposure}, {micro_location},
 * {micro_comments_url}, {micro_comments_label}.
 *
 * Values are escaped here: text with esc_html, the URL with esc_url (raw in
 * the link context, Bricks escapes the attribute). {micro_format_icon} is a
 * sanitized inline SVG and is not escaped. Without a micro post or without
 * data the tag renders as ''. Camera data only if it is shown
 * (hej_microblog_show_exif()), the location only if it is public; both only on
 * the page of the micro post or with the option for lists
 * (hej_microblog_show_details()). The comments tags work everywhere (e.g. a
 * link "Write a comment" in the archive).
 *
 * @package hej-microblog
 * @since   0.4.0
 * @since   0.6.0 Added {micro_comments_url} and {micro_comments_label}.
 */

declare(strict_types=1);

namespace HejChris\Microblog\Bricks;

use HejChris\Microblog\Display;
use HejChris\Microblog\Output\PostData;
use WP_Post;

defined( 'ABSPATH' ) || exit;

/**
 * Bricks dynamic tags.
 *
 * @since 0.4.0
 */
final class DynamicTags {

	/**
	 * Tags with details (camera data, location), see hej_microblog_show_details().
	 *
	 * @since 0.4.0
	 * @var string[]
	 */
	private const array DETAIL_TAGS = array( 'micro_camera', 'micro_camera_body', 'micro_camera_lens', 'micro_camera_exposure', 'micro_location' );

	/**
	 * Pattern of a tag in content, e.g. {micro_format} or {micro_format:anything}.
	 *
	 * @since 0.4.0
	 * @var string
	 */
	private const string PATTERN = '/\{(micro_[a-z_]+)(?::[^{}]*)?\}/';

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
			'micro_format'          => __( 'Post format (slug)', 'hej-microblog' ),
			'micro_format_label'    => __( 'Post format label', 'hej-microblog' ),
			'micro_format_icon'     => __( 'Post format icon (SVG)', 'hej-microblog' ),
			'micro_format_url'      => __( 'Post format archive URL', 'hej-microblog' ),
			'micro_title'           => __( 'Fallback title', 'hej-microblog' ),
			'micro_camera'          => __( 'Camera data', 'hej-microblog' ),
			'micro_camera_body'     => __( 'Camera', 'hej-microblog' ),
			'micro_camera_lens'     => __( 'Lens', 'hej-microblog' ),
			'micro_camera_exposure' => __( 'Exposure (focal length, aperture, shutter speed, ISO)', 'hej-microblog' ),
			'micro_location'        => __( 'Location', 'hej-microblog' ),
			'micro_comments_url'    => __( 'Comments URL (#comments, #respond without comments)', 'hej-microblog' ),
			'micro_comments_label'  => __( 'Comments label ("Write a comment", "3 comments")', 'hej-microblog' ),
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
		if ( ! is_string( $content ) || ! str_contains( $content, '{micro_' ) ) {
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
			case 'micro_format':
				// "standard" without a format, like data-micro-format of the templates.
				return esc_html( $format );

			case 'micro_format_label':
				return esc_html( PostData::format_label( $format ) );

			case 'micro_format_icon':
				// Sanitized inline SVG (wp_kses in Formats), must not be escaped.
				return PostData::format_icon( $format );

			case 'micro_format_url':
				$url = PostData::format_url( $format );
				return 'link' === $context ? esc_url_raw( $url ) : esc_url( $url );

			case 'micro_title':
				return esc_html( PostData::title( $post ) );

			case 'micro_camera':
				return esc_html( PostData::camera( $post ) );

			case 'micro_camera_body':
				return esc_html( PostData::camera( $post, 'body' ) );

			case 'micro_camera_lens':
				return esc_html( PostData::camera( $post, 'lens' ) );

			case 'micro_camera_exposure':
				return esc_html( PostData::camera( $post, 'exposure' ) );

			case 'micro_location':
				$location = PostData::location( $post );
				return null === $location ? '' : esc_html( $location['text'] );

			case 'micro_comments_url':
				$url = PostData::comments_url( $post );
				return 'link' === $context ? esc_url_raw( $url ) : esc_url( $url );

			case 'micro_comments_label':
				return esc_html( PostData::comments_label( $post ) );
		}

		return '';
	}
}
