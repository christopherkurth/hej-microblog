<?php
/**
 * Camera data of images, formatted for output.
 *
 * Reads image_meta of an attachment (WordPress core fields plus make,
 * lens_make, lens_model, focal_length_35mm from AttachmentGps) and builds
 * short, translatable parts such as "Fujifilm X100VI", "23 mm", "f/2.8",
 * "1/250 s" and "ISO 400". Empty parts are left out.
 *
 * @package hej-microblog
 * @since   0.4.0
 */

declare(strict_types=1);

namespace HejChris\Microblog\Output;

defined( 'ABSPATH' ) || exit;

/**
 * Formats camera data.
 *
 * @since 0.4.0
 */
final class CameraData {

	/**
	 * Keys of the exposure parts, in display order.
	 *
	 * @since 0.4.0
	 * @var string[]
	 */
	public const array EXPOSURE_KEYS = array( 'focal_length', 'aperture', 'shutter', 'iso' );

	/**
	 * Company suffixes removed from the camera make.
	 *
	 * @since 0.4.0
	 * @var string
	 */
	private const string MAKE_SUFFIXES = '/[\s,]+(corporation|corp\.?|co\.?,?\s*ltd\.?|company|imaging|optical|digital|ltd\.?|inc\.?|gmbh|ag)\s*$/i';

	/**
	 * Focal lengths below this (mm) come from small sensors (phones,
	 * compacts) and get the 35 mm equivalent, which says more there.
	 *
	 * @since 0.4.0
	 * @var float
	 */
	private const float SMALL_SENSOR_FOCAL = 10.0;

	/**
	 * Formatted parts per attachment (per request).
	 *
	 * @since 0.4.0
	 * @var array<int, array<string, string>>
	 */
	private static array $cache = array();

	/**
	 * Returns the formatted parts of an image.
	 *
	 * Keys in display order: body, lens, focal_length, aperture, shutter, iso.
	 *
	 * @since 0.4.0
	 *
	 * @param int $attachment_id Attachment ID.
	 * @return array<string, string> Plain text parts, not escaped; empty if there is no camera data.
	 */
	public static function parts( int $attachment_id ): array {
		if ( isset( self::$cache[ $attachment_id ] ) ) {
			return self::$cache[ $attachment_id ];
		}

		$meta = self::image_meta( $attachment_id );

		$parts = array(
			'body'         => self::body( $meta ),
			'lens'         => self::lens( $meta ),
			'focal_length' => self::focal_length( $meta ),
			'aperture'     => self::aperture( $meta ),
			'shutter'      => self::shutter( $meta ),
			'iso'          => self::iso( $meta ),
		);

		/**
		 * Filters the parts of the camera data of an image.
		 *
		 * Keys: body, lens, focal_length, aperture, shutter, iso. Remove a key
		 * to hide a part; values are plain text and are escaped on output.
		 *
		 * @since 0.4.0
		 * @since 1.0.0-beta.2 Renamed to the prefix hej_microblog_ (old name in CHANGELOG.md).
		 *
		 * @param array<string, string> $parts         Formatted parts.
		 * @param int                   $attachment_id Attachment ID.
		 * @param array<string, mixed>  $image_meta    image_meta of the attachment.
		 */
		$filtered = apply_filters( 'hej_microblog_camera_data_parts', $parts, $attachment_id, $meta );
		$parts    = is_array( $filtered ) ? $filtered : $parts;

		$result = array();
		foreach ( $parts as $key => $value ) {
			if ( is_string( $key ) && is_scalar( $value ) && '' !== trim( (string) $value ) ) {
				$result[ $key ] = trim( (string) $value );
			}
		}

		self::$cache[ $attachment_id ] = $result;

		return $result;
	}

	/**
	 * Returns the separator between the parts.
	 *
	 * @since 0.4.0
	 *
	 * @return string Plain text.
	 */
	public static function separator(): string {
		/**
		 * Filters the separator between the parts of the camera data.
		 *
		 * @since 0.4.0
		 * @since 1.0.0-beta.2 Renamed to the prefix hej_microblog_ (old name in CHANGELOG.md).
		 *
		 * @param string $separator Default " · ".
		 */
		$separator = apply_filters( 'hej_microblog_camera_data_separator', ' · ' );

		return is_string( $separator ) ? $separator : ' · ';
	}

	/**
	 * Returns the complete line, e.g. "Fujifilm X100VI · 23 mm · f/2.8 · 1/250 s · ISO 400".
	 *
	 * @since 0.4.0
	 *
	 * @param int $attachment_id Attachment ID.
	 * @return string Plain text, '' if there is no camera data.
	 */
	public static function line( int $attachment_id ): string {
		return implode( self::separator(), self::parts( $attachment_id ) );
	}

	/**
	 * Returns one group of the camera data: body, lens or exposure.
	 *
	 * @since 0.4.0
	 *
	 * @param int    $attachment_id Attachment ID.
	 * @param string $group         body, lens or exposure (focal length, aperture, shutter, ISO).
	 * @return string Plain text, '' if empty.
	 */
	public static function group( int $attachment_id, string $group ): string {
		$parts = self::parts( $attachment_id );

		if ( 'exposure' === $group ) {
			return implode( self::separator(), array_intersect_key( $parts, array_flip( self::EXPOSURE_KEYS ) ) );
		}

		return $parts[ $group ] ?? '';
	}

	/**
	 * Clears the per-request cache (tests, changed metadata).
	 *
	 * @since 0.4.0
	 *
	 * @return void
	 */
	public static function flush(): void {
		self::$cache = array();
	}

	/**
	 * Returns image_meta of an attachment.
	 *
	 * @since 0.4.0
	 *
	 * @param int $attachment_id Attachment ID.
	 * @return array<string, mixed>
	 */
	private static function image_meta( int $attachment_id ): array {
		if ( $attachment_id <= 0 ) {
			return array();
		}

		$metadata = wp_get_attachment_metadata( $attachment_id );

		return is_array( $metadata ) && isset( $metadata['image_meta'] ) && is_array( $metadata['image_meta'] ) ? $metadata['image_meta'] : array();
	}

	/**
	 * Camera body: make and model without repeating the make.
	 *
	 * @since 0.4.0
	 *
	 * @param array<string, mixed> $meta image_meta.
	 * @return string
	 */
	private static function body( array $meta ): string {
		$make  = self::make( self::text( $meta, 'make' ) );
		$model = self::text( $meta, 'camera' );

		if ( '' === $model ) {
			return '';
		}

		if ( '' === $make ) {
			return $model;
		}

		// The model often starts with the make ("Canon EOS R5", "NIKON Z 6"): use the make once, normalized.
		if ( str_starts_with( strtolower( $model ), strtolower( $make ) ) ) {
			return $make . substr( $model, strlen( $make ) );
		}

		// Some models repeat the make in capitals ("NIKON Z 6" with make "Nikon").
		$first = strtolower( (string) strtok( $model, ' ' ) );
		if ( '' !== $first && str_starts_with( strtolower( $make ), $first ) ) {
			return $make . substr( $model, strlen( $first ) );
		}

		return $make . ' ' . $model;
	}

	/**
	 * Normalizes the make: without company suffixes, capitals only for short names.
	 *
	 * @since 0.4.0
	 *
	 * @param string $make Raw make, e.g. "FUJIFILM" or "NIKON CORPORATION".
	 * @return string E.g. "Fujifilm", "Nikon", "DJI", "Apple".
	 */
	private static function make( string $make ): string {
		$make = trim( (string) preg_replace( self::MAKE_SUFFIXES, '', $make ) );

		if ( strlen( $make ) > 3 && strtoupper( $make ) === $make && preg_match( '/^[A-Z][A-Z\s-]+$/', $make ) ) {
			$make = ucwords( strtolower( $make ), " \t-" );
		}

		return $make;
	}

	/**
	 * Lens model, left out if it only repeats the camera (phones, fixed lenses).
	 *
	 * @since 0.4.0
	 *
	 * @param array<string, mixed> $meta image_meta.
	 * @return string
	 */
	private static function lens( array $meta ): string {
		$lens  = self::text( $meta, 'lens_model' );
		$model = self::text( $meta, 'camera' );

		if ( '' === $lens ) {
			return '';
		}

		if ( '' !== $model && str_contains( strtolower( $lens ), strtolower( $model ) ) ) {
			return '';
		}

		return $lens;
	}

	/**
	 * Focal length; for small sensors (below 10 mm) with the 35 mm equivalent.
	 *
	 * @since 0.4.0
	 *
	 * @param array<string, mixed> $meta image_meta.
	 * @return string E.g. "23 mm" or "6.8 mm (24 mm equiv.)".
	 */
	private static function focal_length( array $meta ): string {
		$focal = self::number( $meta, 'focal_length' );
		$full  = self::number( $meta, 'focal_length_35mm' );

		if ( $focal <= 0 && $full <= 0 ) {
			return '';
		}

		if ( $focal <= 0 ) {
			/* translators: %s: focal length in millimeters (35 mm equivalent). */
			return sprintf( __( '%s mm (35 mm equiv.)', 'hej-microblog' ), number_format_i18n( $full ) );
		}

		/* translators: %s: focal length in millimeters. */
		$text = sprintf( __( '%s mm', 'hej-microblog' ), self::decimal( $focal ) );

		if ( $focal < self::SMALL_SENSOR_FOCAL && $full > 0 && abs( $full - $focal ) > 1 ) {
			/* translators: 1: focal length, e.g. "6.8 mm", 2: 35 mm equivalent focal length in millimeters. */
			$text = sprintf( __( '%1$s (%2$s mm equiv.)', 'hej-microblog' ), $text, number_format_i18n( $full ) );
		}

		return $text;
	}

	/**
	 * Aperture, e.g. "f/2.8".
	 *
	 * @since 0.4.0
	 *
	 * @param array<string, mixed> $meta image_meta.
	 * @return string
	 */
	private static function aperture( array $meta ): string {
		$aperture = self::number( $meta, 'aperture' );

		if ( $aperture <= 0 ) {
			return '';
		}

		/* translators: %s: f-number, e.g. "2.8". */
		return sprintf( __( 'f/%s', 'hej-microblog' ), self::decimal( $aperture ) );
	}

	/**
	 * Shutter speed, e.g. "1/250 s" or "2 s".
	 *
	 * @since 0.4.0
	 *
	 * @param array<string, mixed> $meta image_meta.
	 * @return string
	 */
	private static function shutter( array $meta ): string {
		$seconds = self::number( $meta, 'shutter_speed' );

		if ( $seconds <= 0 ) {
			return '';
		}

		if ( $seconds < 0.3 ) {
			/* translators: %s: denominator of the exposure time, e.g. "250" for 1/250 s. */
			return sprintf( __( '1/%s s', 'hej-microblog' ), number_format_i18n( round( 1 / $seconds ) ) );
		}

		/* translators: %s: exposure time in seconds. */
		return sprintf( __( '%s s', 'hej-microblog' ), self::decimal( $seconds ) );
	}

	/**
	 * ISO, e.g. "ISO 400".
	 *
	 * @since 0.4.0
	 *
	 * @param array<string, mixed> $meta image_meta.
	 * @return string
	 */
	private static function iso( array $meta ): string {
		$iso = self::number( $meta, 'iso' );

		if ( $iso <= 0 ) {
			return '';
		}

		/* translators: %s: ISO sensitivity, e.g. "400". */
		return sprintf( __( 'ISO %s', 'hej-microblog' ), (string) (int) round( $iso ) );
	}

	/**
	 * A number with at most one decimal (localized), without ".0".
	 *
	 * @since 0.4.0
	 *
	 * @param float $value Number.
	 * @return string
	 */
	private static function decimal( float $value ): string {
		$value = $value >= 10 ? round( $value ) : round( $value, 1 );

		return number_format_i18n( $value, floor( $value ) === $value ? 0 : 1 );
	}

	/**
	 * Reads a text field.
	 *
	 * @since 0.4.0
	 *
	 * @param array<string, mixed> $meta image_meta.
	 * @param string               $key  Field.
	 * @return string
	 */
	private static function text( array $meta, string $key ): string {
		return isset( $meta[ $key ] ) && is_scalar( $meta[ $key ] ) ? trim( sanitize_text_field( (string) $meta[ $key ] ) ) : '';
	}

	/**
	 * Reads a numeric field.
	 *
	 * @since 0.4.0
	 *
	 * @param array<string, mixed> $meta image_meta.
	 * @param string               $key  Field.
	 * @return float 0 if missing or not numeric.
	 */
	private static function number( array $meta, string $key ): float {
		return isset( $meta[ $key ] ) && is_numeric( $meta[ $key ] ) ? (float) $meta[ $key ] : 0.0;
	}
}
