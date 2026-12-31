<?php
/**
 * Inspects image and video files and removes their location data safely.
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
 * Videos (MP4, MOV, M4V, 3GP; Formats\Movie) are never loaded as a whole:
 * they are read through a FileReader, copied by stream to a temporary file
 * in the same folder, only the found ranges are overwritten there, and the
 * copy is checked (same length, byte-identical outside of the ranges, valid
 * box structure, no location data left, camera data unchanged) before it
 * replaces the original. Without location data no copy is made. The video
 * of a motion photo (Formats\MotionPhoto) is cleaned together with the
 * still image, which is not changed otherwise.
 *
 * The format is detected by content, never by the file name.
 *
 * Plain PHP without WordPress functions, so it can be tested on its own.
 *
 * @package hej-microblog
 * @since   0.3.0
 * @since   1.0.0-rc.1 Videos and motion photos.
 */

declare(strict_types=1);

namespace HejChris\HejMicroblog\Gps;

use HejChris\HejMicroblog\Gps\Formats\Boxes;
use HejChris\HejMicroblog\Gps\Formats\Container;
use HejChris\HejMicroblog\Gps\Formats\Isobmff;
use HejChris\HejMicroblog\Gps\Formats\Jpeg;
use HejChris\HejMicroblog\Gps\Formats\MotionPhoto;
use HejChris\HejMicroblog\Gps\Formats\Movie;
use HejChris\HejMicroblog\Gps\Formats\Png;
use HejChris\HejMicroblog\Gps\Formats\Webp;
use RuntimeException;
use Throwable;

defined( 'ABSPATH' ) || exit;

/**
 * File level operations.
 *
 * A file with a well-formed ftyp but no known brand is checked as a video
 * (by stream) if it has a moov box, otherwise it is unsupported_format; a
 * file of an unknown format is never loaded.
 *
 * An unexpected error (any Throwable) while checking or cleaning never
 * escapes: it becomes the reason unexpected_error, the original stays and
 * the temporary file is deleted, so an upload or a save goes on.
 *
 * The guard against direct access must stay within the first 50 lines of the
 * file (Plugin Check looks no further), so details live here.
 *
 * @since 0.3.0
 * @since 1.0.0-rc.1 Unknown brands, unexpected errors.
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
	 * Bytes read for the detection of the format.
	 *
	 * @since 1.0.0-rc.1
	 * @var int
	 */
	public const int HEAD = 256;

	/**
	 * Reason codes that make a complete removal impossible; the file stays untouched.
	 *
	 * @since 1.0.0-rc.1
	 * @since 1.0.0-rc.1 compressed_movie, residual_location, unexpected_error.
	 * @var string[]
	 */
	private const array BLOCKING = array( 'location_track', 'unknown_track', 'compressed_movie', 'residual_location', 'video_unreadable', 'limit_exceeded', 'xmp_encoding', 'extended_xmp', 'compressed_xmp', 'unsupported_item', 'unsupported_format', 'unreadable', 'parse_error', 'unexpected_error' );

	/**
	 * Chunk size of the comparison of a video copy.
	 *
	 * @since 1.0.0-rc.1
	 * @var int
	 */
	private const int CHUNK = 1048576;

	/**
	 * Most top-level boxes walked to find moov in a file with an unknown brand.
	 *
	 * @since 1.0.0-rc.1
	 * @var int
	 */
	private const int TOP_LEVEL_BOXES = 100000;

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
	 * ISOBMFF files are told apart by their brands (major and compatible):
	 * image brands (HEIF, AVIF) win over video brands. QuickTime files
	 * without ftyp are recognized by their first box.
	 *
	 * @since 0.3.0
	 * @since 1.0.0-rc.1 Detects videos; compatible brands count.
	 *
	 * @param string $bytes File content (the first HEAD bytes suffice).
	 * @return string jpeg, png, webp, isobmff, video, gif or '' (unknown).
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

		if ( 'ftyp' === substr( $bytes, 4, 4 ) ) {
			$brands = Movie::brands( $bytes );

			// A well-formed ftyp is required for videos; images keep the check of their parser.
			if ( in_array( substr( $bytes, 8, 4 ), Isobmff::BRANDS, true ) || array() !== array_intersect( $brands, Isobmff::BRANDS ) ) {
				return 'isobmff';
			}

			foreach ( $brands as $brand ) {
				if ( Movie::is_video_brand( $brand ) ) {
					return 'video';
				}
			}

			return '';
		}

		if ( Movie::is_legacy( $bytes ) ) {
			return 'video';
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
	 * @since 1.0.0-rc.1 Videos, and the videos of motion photos.
	 *
	 * @since 1.0.0-rc.1 Unexpected errors become unexpected_error.
	 *
	 * @param string $bytes File content.
	 * @return Report
	 */
	public static function inspect_bytes( string $bytes ): Report {
		try {
			return self::inspect_with_patches( $bytes )['report'];
		} catch ( Throwable $e ) {
			return self::unexpected( self::detect( $bytes ) );
		}
	}

	/**
	 * Inspects file content and returns the replacements of the videos in it.
	 *
	 * @since 1.0.0-rc.1
	 *
	 * @param string $bytes File content.
	 * @return array{report: Report, patches: array<int, string>}
	 */
	private static function inspect_with_patches( string $bytes ): array {
		$reader = new StringReader( $bytes );
		$format = self::resolve( self::detect( $bytes ), $bytes, $reader );

		if ( 'video' === $format ) {
			return Movie::scan( $reader, 0, strlen( $bytes ) );
		}

		if ( ! isset( self::CONTAINERS[ $format ] ) ) {
			return array(
				'report'  => self::without_container( $format ),
				'patches' => array(),
			);
		}

		$class   = self::CONTAINERS[ $format ];
		$report  = $class::inspect( $bytes );
		$patches = MotionPhoto::inspect( $report, $bytes );

		return array(
			'report'  => $report,
			'patches' => $patches,
		);
	}

	/**
	 * Inspects a file.
	 *
	 * @since 0.3.0
	 * @since 1.0.0-rc.1 Reads videos through a FileReader instead of loading them; never loads an
	 *                   unknown format; unexpected errors become unexpected_error.
	 *
	 * @param string $path Absolute path.
	 * @return Report
	 */
	public function inspect( string $path ): Report {
		try {
			return self::inspect_path( $path );
		} catch ( Throwable $e ) {
			return self::unexpected( self::detect( self::head( $path ) ) );
		}
	}

	/**
	 * Inspects a file; may throw on a bug.
	 *
	 * @since 1.0.0-rc.1
	 *
	 * @param string $path Absolute path.
	 * @return Report
	 */
	private static function inspect_path( string $path ): Report {
		$format = self::format_of( $path );

		if ( 'video' === $format ) {
			return self::scan_file( $path )['report'];
		}

		// Only the image containers are read as a whole; an unknown format never is.
		$bytes = isset( self::CONTAINERS[ $format ] ) ? self::read_file( $path ) : null;

		if ( null === $bytes && ( ! is_file( $path ) || ! is_readable( $path ) || isset( self::CONTAINERS[ $format ] ) ) ) {
			$report = new Report();
			$report->add_error( 'unreadable' );
			return $report;
		}

		return null === $bytes ? self::without_container( $format ) : self::inspect_bytes( $bytes );
	}

	/**
	 * Removes the location data of a file.
	 *
	 * @since 0.3.0
	 * @since 1.0.0-rc.1 Videos and motion photos; unexpected errors become unexpected_error.
	 *
	 * @param string $path Absolute path.
	 * @return array{before: Report, after: Report, changed: bool, error: string}
	 *         error is '' on success (or if there was nothing to remove).
	 */
	public function strip( string $path ): array {
		try {
			return $this->strip_path( $path );
		} catch ( Throwable $e ) {
			// The temporary file is gone already (replace() and replace_video() delete it before rethrowing).
			$report = self::unexpected( self::detect( self::head( $path ) ) );

			return array(
				'before'  => $report,
				'after'   => $report,
				'changed' => false,
				'error'   => 'unexpected_error',
			);
		}
	}

	/**
	 * Removes the location data of a file; may throw on a bug.
	 *
	 * @since 1.0.0-rc.1
	 *
	 * @param string $path Absolute path.
	 * @return array{before: Report, after: Report, changed: bool, error: string}
	 */
	private function strip_path( string $path ): array {
		$format = self::format_of( $path );

		if ( 'video' === $format ) {
			return $this->strip_video( $path );
		}

		if ( ! isset( self::CONTAINERS[ $format ] ) ) {
			$before = self::inspect_path( $path );

			return array(
				'before'  => $before,
				'after'   => $before,
				'changed' => false,
				'error'   => $before->errors[0] ?? '',
			);
		}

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
	 * @since 1.0.0-rc.1 Reasons of videos and motion photos.
	 *
	 * @param Report $report Report.
	 * @return string Reason code, '' if none.
	 */
	private static function blocking_error( Report $report ): string {
		foreach ( self::BLOCKING as $code ) {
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
	 * @since 1.0.0-rc.1 Also removes the location data of the video of a motion photo.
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

		// The video of a motion photo: its ranges lie behind the still image, which keeps its bytes.
		foreach ( self::inspect_with_patches( $bytes )['patches'] as $offset => $patch ) {
			if ( substr( $new, $offset, strlen( $patch ) ) !== substr( $bytes, $offset, strlen( $patch ) ) ) {
				throw new RuntimeException( 'validation_failed' );
			}
			$new = substr_replace( $new, $patch, $offset, strlen( $patch ) );
		}

		if ( strlen( $new ) !== strlen( $bytes ) && 'png' !== $before->format ) {
			throw new RuntimeException( 'length_changed' );
		}

		$invalid = $class::validate( $new );
		if ( '' === $invalid && in_array( $before->format, array( 'jpeg', 'isobmff' ), true ) ) {
			$invalid = MotionPhoto::validate( $new, $before->format );
		}
		if ( '' !== $invalid ) {
			throw new RuntimeException( $invalid ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Internal reason code, never output.
		}

		$after = self::inspect_bytes( $new );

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
	 * Scans a video file.
	 *
	 * @since 1.0.0-rc.1
	 *
	 * @param string $path Path.
	 * @return array{report: Report, patches: array<int, string>}
	 */
	private static function scan_file( string $path ): array {
		try {
			$reader = new FileReader( $path );
		} catch ( RuntimeException $e ) {
			$report         = new Report();
			$report->format = 'video';
			$report->add_error( 'unreadable' );

			return array(
				'report'  => $report,
				'patches' => array(),
			);
		}

		return Movie::scan( $reader, 0, $reader->size() );
	}

	/**
	 * Removes the location data of a video without loading it.
	 *
	 * @since 1.0.0-rc.1
	 *
	 * @param string $path Absolute path.
	 * @return array{before: Report, after: Report, changed: bool, error: string}
	 */
	private function strip_video( string $path ): array {
		$scan   = self::scan_file( $path );
		$before = $scan['report'];
		$result = array(
			'before'  => $before,
			'after'   => $before,
			'changed' => false,
			'error'   => '',
		);

		if ( ! $before->has_location() ) {
			$result['error'] = self::blocking_error( $before );
			$result['error'] = '' === $result['error'] ? ( $before->errors[0] ?? '' ) : $result['error'];
			return $result;
		}

		$error = self::blocking_error( $before );

		if ( '' === $error && array() === $scan['patches'] ) {
			$error = 'still_present';
		}

		if ( '' !== $error ) {
			$result['error'] = $error;
			return $result;
		}

		$error = $this->replace_video( $path, $scan['patches'], $before );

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
	 * Copies a video to a temporary file, applies the replacements there, checks it and replaces the original.
	 *
	 * An unexpected error deletes the temporary file before it is passed on.
	 *
	 * @since 1.0.0-rc.1
	 *
	 * @param string             $path    Original path.
	 * @param array<int, string> $patches Replacements (offset => bytes), sorted.
	 * @param Report             $before  Report of the original.
	 * @return string Reason code, '' on success.
	 * @throws Throwable Passed on after the temporary file was deleted.
	 */
	private function replace_video( string $path, array $patches, Report $before ): string {
		$temp = self::temp_path( $path );

		try {
			return $this->write_video( $path, $temp, $patches, $before );
		} catch ( Throwable $e ) {
			self::delete( $temp );
			throw $e;
		}
	}

	/**
	 * Writes, checks and renames the copy of a video (see replace_video()).
	 *
	 * @since 1.0.0-rc.1
	 *
	 * @param string             $path    Original path.
	 * @param string             $temp    Path of the temporary copy.
	 * @param array<int, string> $patches Replacements (offset => bytes), sorted.
	 * @param Report             $before  Report of the original.
	 * @return string Reason code, '' on success.
	 */
	private function write_video( string $path, string $temp, array $patches, Report $before ): string {
		// PHP caches file sizes: a file rewritten in the same request would be compared with its old size.
		clearstatcache( true, $path );

		$size = (int) filesize( $path );

		// Plain PHP library, also used outside of WordPress (tests): no WP_Filesystem; failures become a reason code.
		$in  = @fopen( $path, 'rb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen, WordPress.PHP.NoSilencedErrors.Discouraged -- Stream copy of a large file, plain PHP library.
		$out = @fopen( $temp, 'xb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen, WordPress.PHP.NoSilencedErrors.Discouraged -- New temporary file, never an existing one.

		$ok = false !== $in && false !== $out && (int) stream_copy_to_stream( $in, $out ) === $size;

		foreach ( $patches as $offset => $bytes ) {
			$ok = $ok && $offset + strlen( $bytes ) <= $size && 0 === fseek( $out, $offset ) && fwrite( $out, $bytes ) === strlen( $bytes ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- Writes into the temporary copy, plain PHP library.
		}

		$ok = $ok && fflush( $out );

		if ( false !== $in ) {
			fclose( $in ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Plain PHP library.
		}
		if ( false !== $out ) {
			fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Plain PHP library.
		}

		if ( ! $ok ) {
			self::delete( $temp );
			return 'write_failed';
		}

		if ( null !== $this->before_replace ) {
			( $this->before_replace )( $temp );
		}

		clearstatcache( true, $temp );

		$error = self::check_video_copy( $path, $temp, $patches, $before );

		if ( '' !== $error ) {
			self::delete( $temp );
			return $error;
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
	 * Checks the copy of a video before it replaces the original.
	 *
	 * @since 1.0.0-rc.1
	 *
	 * @param string             $path    Original.
	 * @param string             $temp    Copy.
	 * @param array<int, string> $patches Replacements, sorted.
	 * @param Report             $before  Report of the original.
	 * @return string Reason code, '' if the copy may replace the original.
	 */
	private static function check_video_copy( string $path, string $temp, array $patches, Report $before ): string {
		if ( ! is_file( $temp ) || filesize( $temp ) !== filesize( $path ) ) {
			return 'length_changed';
		}

		try {
			$original = new FileReader( $path );
			$copy     = new FileReader( $temp );

			// Byte-identical outside of the ranges, the new bytes inside.
			$pos = 0;
			foreach ( $patches as $offset => $bytes ) {
				if ( ! self::same_range( $original, $copy, $pos, $offset ) || $copy->read( $offset, strlen( $bytes ) ) !== $bytes ) {
					return 'write_failed';
				}
				$pos = $offset + strlen( $bytes );
			}
			if ( ! self::same_range( $original, $copy, $pos, $original->size() ) ) {
				return 'write_failed';
			}

			if ( '' !== Movie::validate( $copy ) ) {
				return 'validation_failed';
			}

			$after = Movie::scan( $copy, 0, $copy->size() )['report'];
		} catch ( RuntimeException $e ) {
			return 'write_failed';
		}

		if ( $after->has_location() ) {
			return 'still_present';
		}

		if ( array() !== $after->errors ) {
			return $after->errors[0];
		}

		foreach ( self::KEPT_CAMERA_FIELDS as $field ) {
			if ( ( $before->camera[ $field ] ?? '' ) !== ( $after->camera[ $field ] ?? '' ) ) {
				return 'camera_changed';
			}
		}

		return '';
	}

	/**
	 * Whether two files have the same bytes in a range (read in chunks).
	 *
	 * @since 1.0.0-rc.1
	 *
	 * @param FileReader $a     First file.
	 * @param FileReader $b     Second file.
	 * @param int        $start Start.
	 * @param int        $end   End.
	 * @return bool
	 * @throws RuntimeException If a file cannot be read.
	 */
	private static function same_range( FileReader $a, FileReader $b, int $start, int $end ): bool {
		for ( $pos = $start; $pos < $end; $pos += self::CHUNK ) {
			$length = min( self::CHUNK, $end - $pos );

			if ( $a->read( $pos, $length ) !== $b->read( $pos, $length ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Path of a temporary file next to the original.
	 *
	 * @since 1.0.0-rc.1
	 *
	 * @param string $path Original.
	 * @return string
	 */
	private static function temp_path( string $path ): string {
		return dirname( $path ) . '/.' . basename( $path ) . '.hej-microblog-' . bin2hex( random_bytes( 4 ) ) . '.tmp';
	}

	/**
	 * Writes the new content via a checked temporary file.
	 *
	 * @since 0.3.0
	 * @since 1.0.0-rc.1 An unexpected error deletes the temporary file before it is passed on.
	 *
	 * @param string $path   Original path.
	 * @param string $format Container format.
	 * @param string $content New content.
	 * @return string Reason code, '' on success.
	 * @throws Throwable Passed on after the temporary file was deleted.
	 */
	private function replace( string $path, string $format, string $content ): string {
		$temp = self::temp_path( $path );

		try {
			return $this->write_checked( $path, $temp, $format, $content );
		} catch ( Throwable $e ) {
			self::delete( $temp );
			throw $e;
		}
	}

	/**
	 * Writes, checks and renames the temporary file of an image (see replace()).
	 *
	 * @since 1.0.0-rc.1
	 *
	 * @param string $path    Original path.
	 * @param string $temp    Path of the temporary file.
	 * @param string $format  Container format.
	 * @param string $content New content.
	 * @return string Reason code, '' on success.
	 */
	private function write_checked( string $path, string $temp, string $format, string $content ): string {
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
	 * Format of a file: detect(), and video for a well-formed ftyp of an unknown brand with a moov box.
	 *
	 * @since 1.0.0-rc.1
	 *
	 * @param string $path Path.
	 * @return string Format as detect() names it.
	 */
	private static function format_of( string $path ): string {
		$head   = self::head( $path );
		$format = self::detect( $head );

		if ( '' !== $format || array() === Movie::brands( $head ) ) {
			return $format;
		}

		try {
			return self::resolve( $format, $head, new FileReader( $path ) );
		} catch ( RuntimeException $e ) {
			return '';
		}
	}

	/**
	 * Turns an unknown ISOBMFF brand into video if the data has a moov box.
	 *
	 * Cameras write brands of their own (e.g. "pana"); detect() does not know them and must not guess.
	 * Only the top-level box headers are read, so even a large file is never loaded.
	 *
	 * @since 1.0.0-rc.1
	 *
	 * @param string $format Format from detect().
	 * @param string $head   First bytes.
	 * @param Reader $reader Data.
	 * @return string video, or $format unchanged.
	 */
	private static function resolve( string $format, string $head, Reader $reader ): string {
		if ( '' !== $format || array() === Movie::brands( $head ) ) {
			return $format;
		}

		$count = 0;

		try {
			$boxes = Boxes::parse(
				$reader,
				0,
				$reader->size(),
				static function () use ( &$count ): void {
					if ( ++$count > self::TOP_LEVEL_BOXES ) {
						throw new RuntimeException( 'limit_exceeded' );
					}
				}
			);
		} catch ( RuntimeException $e ) {
			return $format;
		}

		return null === Boxes::find( $boxes, 'moov' ) ? $format : 'video';
	}

	/**
	 * Report of a file without a container that is checked: GIF is fine, anything else unsupported_format.
	 *
	 * @since 1.0.0-rc.1
	 *
	 * @param string $format Format from detect().
	 * @return Report
	 */
	private static function without_container( string $format ): Report {
		$report         = new Report();
		$report->format = $format;

		// GIF has no metadata blocks for location data; everything else is unknown.
		if ( 'gif' !== $format ) {
			$report->add_error( 'unsupported_format' );
		}

		return $report;
	}

	/**
	 * Report of a file whose check stopped with an unexpected error.
	 *
	 * @since 1.0.0-rc.1
	 *
	 * @param string $format Format, as far as known.
	 * @return Report
	 */
	private static function unexpected( string $format ): Report {
		$report         = new Report();
		$report->format = $format;
		$report->add_error( 'unexpected_error' );

		return $report;
	}

	/**
	 * Reads the first bytes of a file (format detection).
	 *
	 * @since 1.0.0-rc.1
	 *
	 * @param string $path Path.
	 * @return string '' if unreadable.
	 */
	public static function head( string $path ): string {
		if ( ! is_file( $path ) || ! is_readable( $path ) ) {
			return '';
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents, WordPress.PHP.NoSilencedErrors.Discouraged -- Local file, first bytes only.
		$bytes = @file_get_contents( $path, false, null, 0, self::HEAD );

		return false === $bytes ? '' : $bytes;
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
