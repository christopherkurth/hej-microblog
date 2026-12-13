<?php
/**
 * Inspects image files and removes their location data safely.
 *
 * Removal never replaces a file blindly:
 * 1. the new content is built in memory and checked: container structure,
 *    no location data left, camera data (make, model, lens, orientation)
 *    unchanged,
 * 2. it is written to a temporary file in the same folder, read back
 *    (must be byte-identical) and decoded (GD or Imagick; HEIF/AVIF
 *    structurally),
 * 3. only then the temporary file replaces the original (rename, same
 *    permissions), and the result is read again.
 * If a step fails, the original stays untouched and the temporary file is
 * deleted.
 *
 * Plain PHP without WordPress functions, so it can be tested on its own.
 *
 * @package hej-microblog
 * @since   0.3.0
 */

declare(strict_types=1);

namespace HejChris\Microblog\Gps;

use HejChris\Microblog\Gps\Formats\Container;
use HejChris\Microblog\Gps\Formats\Isobmff;
use HejChris\Microblog\Gps\Formats\Jpeg;
use HejChris\Microblog\Gps\Formats\Png;
use HejChris\Microblog\Gps\Formats\Webp;
use RuntimeException;
use Throwable;

defined( 'ABSPATH' ) || exit;

/**
 * File level operations.
 *
 * @since 0.3.0
 */
final class FileProcessor {

	/**
	 * Container classes per format.
	 *
	 * @since 0.3.0
	 * @var array<string, class-string<Container>>
	 */
	private const array CONTAINERS = array(
		'jpeg'    => Jpeg::class,
		'png'     => Png::class,
		'webp'    => Webp::class,
		'isobmff' => Isobmff::class,
	);

	/**
	 * Camera fields that must not change.
	 *
	 * @since 0.3.0
	 * @var string[]
	 */
	private const array KEPT_CAMERA_FIELDS = array( 'make', 'camera', 'lens_model', 'orientation', 'created_timestamp' );

	/**
	 * Optional callback with the path of the temporary file before it is checked (tests).
	 *
	 * @since 0.3.0
	 * @var callable|null
	 */
	private $before_replace;

	/**
	 * Constructor.
	 *
	 * @since 0.3.0
	 *
	 * @param callable|null $before_replace Optional. Receives the path of the temporary file.
	 */
	public function __construct( ?callable $before_replace = null ) {
		$this->before_replace = $before_replace;
	}

	/**
	 * Detects the container format by its magic bytes.
	 *
	 * @since 0.3.0
	 *
	 * @param string $bytes File content (the first 32 bytes suffice).
	 * @return string jpeg, png, webp, isobmff, gif or '' (unknown).
	 */
	public static function detect( string $bytes ): string {
		if ( str_starts_with( $bytes, "\xFF\xD8\xFF" ) ) {
			return 'jpeg';
		}

		if ( str_starts_with( $bytes, Png::SIGNATURE ) ) {
			return 'png';
		}

		if ( str_starts_with( $bytes, 'RIFF' ) && 'WEBP' === substr( $bytes, 8, 4 ) ) {
			return 'webp';
		}

		if ( 'ftyp' === substr( $bytes, 4, 4 ) && in_array( substr( $bytes, 8, 4 ), Isobmff::BRANDS, true ) ) {
			return 'isobmff';
		}

		if ( str_starts_with( $bytes, 'GIF8' ) ) {
			return 'gif';
		}

		return '';
	}

	/**
	 * Inspects file content.
	 *
	 * @since 0.3.0
	 *
	 * @param string $bytes File content.
	 * @return Report
	 */
	public static function inspect_bytes( string $bytes ): Report {
		$format = self::detect( $bytes );

		if ( ! isset( self::CONTAINERS[ $format ] ) ) {
			$report         = new Report();
			$report->format = $format;

			// GIF has no metadata blocks for location data; everything else is unknown.
			if ( 'gif' !== $format ) {
				$report->add_error( 'unsupported_format' );
			}

			return $report;
		}

		$class = self::CONTAINERS[ $format ];

		return $class::inspect( $bytes );
	}

	/**
	 * Inspects a file.
	 *
	 * @since 0.3.0
	 *
	 * @param string $path Absolute path.
	 * @return Report
	 */
	public function inspect( string $path ): Report {
		$bytes = self::read_file( $path );

		if ( null === $bytes ) {
			$report = new Report();
			$report->add_error( 'unreadable' );
			return $report;
		}

		return self::inspect_bytes( $bytes );
	}

	/**
	 * Removes the location data of a file.
	 *
	 * @since 0.3.0
	 *
	 * @param string $path Absolute path.
	 * @return array{before: Report, after: Report, changed: bool, error: string}
	 *         error is '' on success (or if there was nothing to remove).
	 */
	public function strip( string $path ): array {
		$bytes  = self::read_file( $path );
		$result = array(
			'before'  => new Report(),
			'after'   => new Report(),
			'changed' => false,
			'error'   => '',
		);

		if ( null === $bytes ) {
			$result['error'] = 'unreadable';
			$result['before']->add_error( 'unreadable' );
			$result['after'] = $result['before'];
			return $result;
		}

		$before           = self::inspect_bytes( $bytes );
		$result['before'] = $before;
		$result['after']  = $before;

		if ( ! $before->has_location() ) {
			$result['error'] = $before->errors[0] ?? '';
			return $result;
		}

		$error = self::blocking_error( $before );

		if ( '' !== $error ) {
			$result['error'] = $error;
			return $result;
		}

		try {
			$new = self::strip_bytes( $before, $bytes );
		} catch ( RuntimeException $e ) {
			$result['error'] = $e->getMessage();
			return $result;
		}

		$error = $this->replace( $path, $before->format, $new );

		if ( '' !== $error ) {
			$result['error'] = $error;
			return $result;
		}

		$result['changed'] = true;
		$result['after']   = $this->inspect( $path );

		if ( $result['after']->has_location() ) {
			$result['error'] = 'still_present';
		} elseif ( array() !== $result['after']->errors ) {
			$result['error'] = $result['after']->errors[0];
		}

		return $result;
	}

	/**
	 * Errors that make a complete removal impossible.
	 *
	 * @since 0.3.0
	 *
	 * @param Report $report Report.
	 * @return string Reason code, '' if none.
	 */
	private static function blocking_error( Report $report ): string {
		foreach ( array( 'extended_xmp', 'compressed_xmp', 'unsupported_item', 'unsupported_format', 'parse_error' ) as $code ) {
			if ( in_array( $code, $report->errors, true ) ) {
				return $code;
			}
		}

		return '';
	}

	/**
	 * Builds and checks the new content in memory.
	 *
	 * @since 0.3.0
	 *
	 * @param Report $before Report of the original.
	 * @param string $bytes  Original content.
	 * @return string New content.
	 * @throws RuntimeException With the reason code.
	 */
	private static function strip_bytes( Report $before, string $bytes ): string {
		$class = self::CONTAINERS[ $before->format ];

		try {
			$new = $class::strip( $bytes );
		} catch ( RuntimeException $e ) {
			throw $e;
		} catch ( Throwable $e ) {
			throw new RuntimeException( 'parse_error' );
		}

		// Only PNG rebuilds chunks; every other format keeps the exact length.
		if ( 'png' !== $before->format && strlen( $new ) !== strlen( $bytes ) ) {
			throw new RuntimeException( 'length_changed' );
		}

		$invalid = $class::validate( $new );
		if ( '' !== $invalid ) {
			throw new RuntimeException( $invalid ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Internal reason code, never output.
		}

		$after = $class::inspect( $new );

		if ( $after->has_location() ) {
			throw new RuntimeException( 'still_present' );
		}

		if ( array() !== $after->errors ) {
			throw new RuntimeException( $after->errors[0] ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Internal reason code, never output.
		}

		foreach ( self::KEPT_CAMERA_FIELDS as $field ) {
			if ( ( $before->camera[ $field ] ?? '' ) !== ( $after->camera[ $field ] ?? '' ) ) {
				throw new RuntimeException( 'camera_changed' );
			}
		}

		return $new;
	}

	/**
	 * Writes the new content via a checked temporary file.
	 *
	 * @since 0.3.0
	 *
	 * @param string $path   Original path.
	 * @param string $format Container format.
	 * @param string $content New content.
	 * @return string Reason code, '' on success.
	 */
	private function replace( string $path, string $format, string $content ): string {
		$temp = dirname( $path ) . '/.' . basename( $path ) . '.hej-micro-' . bin2hex( random_bytes( 4 ) ) . '.tmp';

		// Plain PHP library, also used outside of WordPress (tests); errors are reported as reason code.
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents, WordPress.PHP.NoSilencedErrors.Discouraged
		if ( strlen( $content ) !== @file_put_contents( $temp, $content, LOCK_EX ) ) {
			self::delete( $temp );
			return 'write_failed';
		}

		if ( null !== $this->before_replace ) {
			( $this->before_replace )( $temp );
		}

		$written = self::read_file( $temp );

		if ( null === $written || ! hash_equals( hash( 'sha256', $content ), hash( 'sha256', $written ) ) ) {
			self::delete( $temp );
			return 'write_failed';
		}

		if ( ! self::decodes( $temp, $format, $written ) ) {
			self::delete( $temp );
			return 'decode_failed';
		}

		$perms = @fileperms( $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Missing permissions keep the default.
		if ( false !== $perms ) {
			@chmod( $temp, $perms & 0777 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_chmod -- Plain PHP library.
		}

		// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.rename_rename -- Atomic replacement in the same folder.
		if ( ! @rename( $temp, $path ) ) {
			self::delete( $temp );
			return 'write_failed';
		}

		clearstatcache( true, $path );

		return '';
	}

	/**
	 * Whether a written file can be decoded as an image.
	 *
	 * JPEG, PNG and WebP are decoded completely with Imagick or GD (GD only
	 * if the decoded image fits into the memory limit), HEIF/AVIF are checked
	 * structurally (PHP has no reliable decoder for them).
	 *
	 * @since 0.3.0
	 *
	 * @param string $path   Path of the temporary file.
	 * @param string $format Container format.
	 * @param string $bytes  Its content.
	 * @return bool
	 */
	private static function decodes( string $path, string $format, string $bytes ): bool {
		$class = self::CONTAINERS[ $format ];

		if ( '' !== $class::validate( $bytes ) ) {
			return false;
		}

		if ( 'isobmff' === $format ) {
			return true;
		}

		$size = @getimagesizefromstring( $bytes ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Invalid images return false.

		if ( false === $size || $size[0] < 1 || $size[1] < 1 ) {
			return false;
		}

		if ( class_exists( 'Imagick' ) ) {
			try {
				$image = new \Imagick();
				$image->readImageBlob( $bytes );
				$ok = $image->getImageWidth() === $size[0];
				$image->clear();
				return $ok;
			} catch ( Throwable $e ) {
				// Imagick without a delegate for this format: try GD.
				unset( $e );
			}
		}

		$function = array(
			'jpeg' => 'imagecreatefromjpeg',
			'png'  => 'imagecreatefrompng',
			'webp' => 'imagecreatefromwebp',
		)[ $format ];

		if ( ! function_exists( $function ) || ! self::fits_memory( (int) $size[0], (int) $size[1] ) ) {
			// No full decoder available: the structural checks above must do.
			return true;
		}

		$image = @$function( $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Invalid images return false.

		if ( false === $image ) {
			return false;
		}

		$ok = imagesx( $image ) === $size[0] && imagesy( $image ) === $size[1];
		unset( $image );

		return $ok;
	}

	/**
	 * Whether a GD image of this size fits into the free memory.
	 *
	 * @since 0.3.0
	 *
	 * @param int $width  Width.
	 * @param int $height Height.
	 * @return bool
	 */
	private static function fits_memory( int $width, int $height ): bool {
		$limit = trim( (string) ini_get( 'memory_limit' ) );

		if ( '' === $limit || '-1' === $limit ) {
			return true;
		}

		$unit  = strtolower( substr( $limit, -1 ) );
		$bytes = (int) $limit;
		$bytes = match ( $unit ) {
			'g'     => $bytes * 1024 * 1024 * 1024,
			'm'     => $bytes * 1024 * 1024,
			'k'     => $bytes * 1024,
			default => $bytes,
		};

		// Truecolor: 4 bytes per pixel plus overhead.
		$needed = (int) ( $width * $height * 5 * 1.2 );

		return memory_get_usage() + $needed < $bytes;
	}

	/**
	 * Reads a file.
	 *
	 * @since 0.3.0
	 *
	 * @param string $path Path.
	 * @return string|null Null if unreadable.
	 */
	private static function read_file( string $path ): ?string {
		if ( ! is_file( $path ) || ! is_readable( $path ) ) {
			return null;
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents, WordPress.PHP.NoSilencedErrors.Discouraged -- Local file, plain PHP library.
		$bytes = @file_get_contents( $path );

		return false === $bytes ? null : $bytes;
	}

	/**
	 * Deletes a temporary file.
	 *
	 * @since 0.3.0
	 *
	 * @param string $path Path.
	 * @return void
	 */
	private static function delete( string $path ): void {
		if ( is_file( $path ) ) {
			@unlink( $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.unlink_unlink -- Plain PHP library.
		}
	}
}
