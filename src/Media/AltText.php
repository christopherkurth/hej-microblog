<?php
/**
 * Detects missing or meaningless alternative texts of images.
 *
 * An alternative text is missing if it is empty, and meaningless if it is
 * the file name, the title WordPress made from the file name (e.g.
 * "IMG_3067" or "img 3067") or looks like a camera file name. The editor
 * warns about both, because screen readers and the Fediverse (image
 * descriptions) show the alternative text.
 *
 * The editor script applies the same normalization with the patterns of
 * patterns(), passed in its configuration: this class is the only source
 * of the patterns.
 *
 * @package hej-microblog
 * @since   0.6.0
 */

declare(strict_types=1);

namespace HejChris\Microblog\Media;

defined( 'ABSPATH' ) || exit;

/**
 * Alternative text check.
 *
 * @since 0.6.0
 */
final class AltText {

	/**
	 * Default patterns of camera file names, applied to the normalized text.
	 *
	 * IMG 3067, DSC 0042, DSCF1234, PXL 20240101 123456789, P1010001, GOPR0001,
	 * also with a suffix like "IMG 3067 2" or "IMG 3067 scaled".
	 *
	 * @since 0.6.0
	 * @var string[]
	 */
	private const array PATTERNS = array(
		'^(img|dsc|dscf|dscn|dji|gopr|mvimg|pxl|photo|image|screenshot)\s?\d[\d\s]*(scaled|edited|copy|\d)*$',
		'^p\d{5,}$',
		'^\d[\d\s]*$',
	);

	/**
	 * Returns the patterns of camera file names (JavaScript compatible, case-insensitive).
	 *
	 * @since 0.6.0
	 *
	 * @return string[] Regular expressions without delimiters.
	 */
	public static function patterns(): array {
		/**
		 * Filters the patterns of file names that are no alternative text.
		 *
		 * They are applied case-insensitively to the normalized text: lower
		 * case, without file extension, "-", "_" and "." as spaces. Use
		 * syntax that PHP (PCRE) and JavaScript understand alike.
		 *
		 * @since 0.6.0
		 * @since 1.0.0-beta.2 Renamed to the prefix hej_microblog_ (old name in CHANGELOG.md).
		 *
		 * @param string[] $patterns Regular expressions without delimiters.
		 */
		$patterns = apply_filters( 'hej_microblog_alt_filename_patterns', self::PATTERNS );

		return is_array( $patterns ) ? array_values( array_filter( $patterns, 'is_string' ) ) : self::PATTERNS;
	}

	/**
	 * Normalizes a text or file name for the comparison.
	 *
	 * @since 0.6.0
	 *
	 * @param string $text Text or file name.
	 * @return string Lower case, without extension, "-", "_" and "." as single spaces.
	 */
	public static function normalize( string $text ): string {
		$text = mb_strtolower( trim( $text ) );
		$text = (string) preg_replace( '/\.(jpe?g|png|webp|gif|heic|heif|avif|tiff?)$/u', '', $text );
		$text = (string) preg_replace( '/[\s._-]+/u', ' ', $text );

		return trim( $text );
	}

	/**
	 * Whether an alternative text is missing or looks like a file name.
	 *
	 * @since 0.6.0
	 *
	 * @param string $alt      Alternative text of the image (block or attachment).
	 * @param string $filename File name of the attachment, e.g. "IMG_3067.jpg".
	 * @param string $title    Title of the attachment, e.g. "IMG_3067".
	 * @return bool
	 */
	public static function needs_attention( string $alt, string $filename = '', string $title = '' ): bool {
		$normalized = self::normalize( $alt );

		if ( '' === $normalized ) {
			return true;
		}

		foreach ( array( $filename, $title ) as $name ) {
			if ( '' !== $name && self::normalize( $name ) === $normalized ) {
				return true;
			}
		}

		foreach ( self::patterns() as $pattern ) {
			if ( 1 === @preg_match( '/' . str_replace( '/', '\/', $pattern ) . '/iu', $normalized ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Invalid filtered patterns are skipped.
				return true;
			}
		}

		return false;
	}
}
