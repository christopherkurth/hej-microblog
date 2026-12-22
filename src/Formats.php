<?php
/**
 * Labels and icons of the post formats.
 *
 * Single source for the editor (format bar) and, in a later stage, the
 * frontend. Icons are SVG files (Tabler Icons, MIT, see
 * assets/icons/NOTICE.md), rendered inline and hidden from assistive
 * technology; the label is the accessible name.
 *
 * "standard" (posts without format) has a label and an icon too, for the
 * admin list; it is not part of available().
 *
 * @package hej-microblog
 * @since   0.2.0
 * @since   0.6.0 Label and icon of "standard".
 * @since   0.6.1 read_svg() is public (icon of the comments link).
 */

declare(strict_types=1);

namespace HejChris\Microblog;

use WP_HTML_Tag_Processor;

defined( 'ABSPATH' ) || exit;

/**
 * Post format labels and icons.
 *
 * @since 0.2.0
 */
final class Formats {

	/**
	 * Display order of the formats.
	 *
	 * @since 0.2.0
	 * @var string[]
	 */
	public const array ORDER = array( 'status', 'image', 'gallery', 'link', 'quote', 'video', 'audio', 'aside', 'chat' );

	/**
	 * Folder of the icons, relative to the plugin folder.
	 *
	 * @since 0.2.0
	 * @var string
	 */
	public const string ICON_DIR = 'assets/icons/formats';

	/**
	 * Largest icon file that is read, in bytes.
	 *
	 * @since 0.2.0
	 * @var int
	 */
	private const int MAX_ICON_SIZE = 20480;

	/**
	 * Inline SVG markup by format (per request).
	 *
	 * @since 0.2.0
	 * @var array<string, string>
	 */
	private static array $svg_cache = array();

	/**
	 * Returns the formats of micro posts in display order.
	 *
	 * @since 0.2.0
	 *
	 * @return string[] Format slugs without "standard".
	 */
	public static function available(): array {
		$formats = PostType::formats();
		$ordered = array_values( array_intersect( self::ORDER, $formats ) );

		return array_values( array_unique( array_merge( $ordered, $formats ) ) );
	}

	/**
	 * Returns the labels of all formats.
	 *
	 * @since 0.2.0
	 * @since 0.6.0 Includes "standard".
	 *
	 * @return array<string, string> Format slug => label.
	 */
	public static function labels(): array {
		$defaults = array(
			'standard' => _x( 'Standard', 'post format', 'hej-microblog' ),
			'status'   => _x( 'Status', 'post format', 'hej-microblog' ),
			'image'    => _x( 'Image', 'post format', 'hej-microblog' ),
			'gallery'  => _x( 'Gallery', 'post format', 'hej-microblog' ),
			'link'     => _x( 'Link', 'post format', 'hej-microblog' ),
			'quote'    => _x( 'Quote', 'post format', 'hej-microblog' ),
			'video'    => _x( 'Video', 'post format', 'hej-microblog' ),
			'audio'    => _x( 'Audio', 'post format', 'hej-microblog' ),
			'aside'    => _x( 'Aside', 'post format', 'hej-microblog' ),
			'chat'     => _x( 'Chat', 'post format', 'hej-microblog' ),
		);

		/**
		 * Filters the labels of the post formats.
		 *
		 * @since 0.2.0
		 * @since 1.0.0-beta.2 Renamed to the prefix hej_microblog_ (old name in CHANGELOG.md).
		 *
		 * @param array<string, string> $labels Format slug => label.
		 */
		$labels = apply_filters( 'hej_microblog_format_labels', $defaults );

		if ( ! is_array( $labels ) ) {
			return $defaults;
		}

		$result = array();

		foreach ( $labels as $format => $label ) {
			if ( is_string( $format ) && is_string( $label ) && '' !== trim( $label ) ) {
				$result[ $format ] = $label;
			}
		}

		return $result + $defaults;
	}

	/**
	 * Returns the label of a format.
	 *
	 * @since 0.2.0
	 *
	 * @param string $format Format slug.
	 * @return string Label, the slug if there is none.
	 */
	public static function label( string $format ): string {
		return self::labels()[ $format ] ?? $format;
	}

	/**
	 * Returns the icon files of all formats.
	 *
	 * @since 0.2.0
	 * @since 0.6.0 Includes "standard".
	 *
	 * @return array<string, string> Format slug => absolute path of an SVG file.
	 */
	public static function icons(): array {
		$defaults = array();

		foreach ( array_merge( array( 'standard' ), self::ORDER ) as $format ) {
			$defaults[ $format ] = Assets::path( self::ICON_DIR . '/' . $format . '.svg' );
		}

		/**
		 * Filters the icon files of the post formats.
		 *
		 * Values are absolute paths of SVG files. The SVG is rendered inline,
		 * so it should use currentColor.
		 *
		 * @since 0.2.0
		 * @since 1.0.0-beta.2 Renamed to the prefix hej_microblog_ (old name in CHANGELOG.md).
		 *
		 * @param array<string, string> $icons Format slug => absolute path of an SVG file.
		 */
		$icons = apply_filters( 'hej_microblog_format_icons', $defaults );

		if ( ! is_array( $icons ) ) {
			return $defaults;
		}

		$result = array();

		foreach ( $icons as $format => $path ) {
			if ( is_string( $format ) && is_string( $path ) && '' !== $path ) {
				$result[ $format ] = $path;
			}
		}

		return $result;
	}

	/**
	 * Returns the inline SVG of a format icon.
	 *
	 * @since 0.2.0
	 *
	 * @param string $format Format slug.
	 * @return string Sanitized SVG with aria-hidden="true", '' if there is no icon.
	 */
	public static function icon_svg( string $format ): string {
		if ( isset( self::$svg_cache[ $format ] ) ) {
			return self::$svg_cache[ $format ];
		}

		$path = self::icons()[ $format ] ?? '';
		$svg  = '' === $path ? '' : self::read_svg( $path );

		self::$svg_cache[ $format ] = $svg;

		return $svg;
	}

	/**
	 * Returns label and icon of the given formats for scripts.
	 *
	 * @since 0.2.0
	 *
	 * @param string[] $formats Format slugs in display order.
	 * @return array<int, array{slug: string, label: string, icon: string}>
	 */
	public static function for_script( array $formats ): array {
		$result = array();

		foreach ( $formats as $format ) {
			$result[] = array(
				'slug'  => $format,
				'label' => self::label( $format ),
				'icon'  => self::icon_svg( $format ),
			);
		}

		return $result;
	}

	/**
	 * Reads and sanitizes an SVG file.
	 *
	 * Also used for other icons of the plugin (comments link).
	 *
	 * @since 0.2.0
	 * @since 0.6.1 Public.
	 *
	 * @param string $path Absolute path of the SVG file.
	 * @return string Sanitized SVG with aria-hidden="true", '' if the file is missing or invalid.
	 */
	public static function read_svg( string $path ): string {
		if ( ! str_ends_with( strtolower( $path ), '.svg' ) || ! is_file( $path ) || ! is_readable( $path ) ) {
			return '';
		}

		$size = filesize( $path );

		if ( false === $size || $size > self::MAX_ICON_SIZE ) {
			return '';
		}

		$raw = file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local file of the plugin.

		if ( ! is_string( $raw ) || '' === $raw ) {
			return '';
		}

		$svg = trim( wp_kses( $raw, self::allowed_svg() ) );

		if ( '' === $svg ) {
			return '';
		}

		$processor = new WP_HTML_Tag_Processor( $svg );

		if ( ! $processor->next_tag( 'svg' ) ) {
			return '';
		}

		$processor->remove_attribute( 'class' );
		$processor->remove_attribute( 'width' );
		$processor->remove_attribute( 'height' );
		$processor->set_attribute( 'aria-hidden', 'true' );
		$processor->set_attribute( 'focusable', 'false' );

		// kses lowercases attribute names; SVG needs viewBox in camel case.
		$svg = (string) preg_replace( '/\sviewbox=/i', ' viewBox=', $processor->get_updated_html() );
		$svg = (string) preg_replace( '/\s{2,}/', ' ', $svg );

		return (string) preg_replace( '/>\s+</', '><', $svg );
	}

	/**
	 * Returns the elements and attributes allowed in icons.
	 *
	 * @since 0.2.0
	 *
	 * @return array<string, array<string, bool>>
	 */
	private static function allowed_svg(): array {
		$presentation = array(
			'fill'              => true,
			'stroke'            => true,
			'stroke-width'      => true,
			'stroke-linecap'    => true,
			'stroke-linejoin'   => true,
			'stroke-miterlimit' => true,
			'fill-rule'         => true,
			'clip-rule'         => true,
			'opacity'           => true,
			'transform'         => true,
		);

		return array(
			'svg'      => $presentation + array(
				'xmlns'   => true,
				'viewbox' => true,
				'width'   => true,
				'height'  => true,
				'class'   => true,
			),
			'g'        => $presentation,
			'path'     => $presentation + array( 'd' => true ),
			'circle'   => $presentation + array(
				'cx' => true,
				'cy' => true,
				'r'  => true,
			),
			'ellipse'  => $presentation + array(
				'cx' => true,
				'cy' => true,
				'rx' => true,
				'ry' => true,
			),
			'rect'     => $presentation + array(
				'x'      => true,
				'y'      => true,
				'width'  => true,
				'height' => true,
				'rx'     => true,
				'ry'     => true,
			),
			'line'     => $presentation + array(
				'x1' => true,
				'y1' => true,
				'x2' => true,
				'y2' => true,
			),
			'polyline' => $presentation + array( 'points' => true ),
			'polygon'  => $presentation + array( 'points' => true ),
		);
	}
}
