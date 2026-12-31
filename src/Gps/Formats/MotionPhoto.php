<?php
/**
 * Videos inside photos (motion photos, Live Photo style).
 *
 * - JPEG: an MP4 appended after the end of the main image, also after
 *   embedded MPF images and vendor trailers. The search for "ftyp" runs on
 *   its own from the end of the main image: the start bytes of a JPEG can
 *   occur in video data by chance, so it must not depend on the search for
 *   embedded images. A hit counts only if the ftyp box is well-formed and
 *   names a video brand.
 * - HEIF: the video in a top-level mpvd box, an MP4 appended after the
 *   image boxes (a second ftyp), and moov of an image sequence.
 *
 * A video that is announced (XMP of Google or Samsung, vendor marker) or
 * recognizable but cannot be read gives video_unreadable.
 *
 * Plain PHP without WordPress functions, so it can be tested on its own.
 *
 * @package hej-microblog
 * @since   1.0.0-rc.1
 */

declare(strict_types=1);

namespace HejChris\HejMicroblog\Gps\Formats;

use HejChris\HejMicroblog\Gps\Report;
use HejChris\HejMicroblog\Gps\StringReader;
use RuntimeException;

defined( 'ABSPATH' ) || exit;

/**
 * Motion photos.
 *
 * @since 1.0.0-rc.1
 */
final class MotionPhoto {

	/**
	 * Maximum number of embedded videos.
	 *
	 * @since 1.0.0-rc.1
	 * @var int
	 */
	private const int MAX_VIDEOS = 8;

	/**
	 * Lists the videos of a photo.
	 *
	 * @since 1.0.0-rc.1
	 *
	 * @param string $bytes  File content.
	 * @param string $format jpeg or isobmff.
	 * @return array{videos: array<int, array{start: int, end: int, mode: string}>, error: string}
	 */
	public static function videos( string $bytes, string $format ): array {
		try {
			return 'jpeg' === $format ? self::jpeg_videos( $bytes ) : self::heif_videos( $bytes );
		} catch ( RuntimeException $e ) {
			// The photo parser reports a malformed photo itself.
			return array(
				'videos' => array(),
				'error'  => '',
			);
		}
	}

	/**
	 * Reads the location data of every video of a photo into its report.
	 *
	 * @since 1.0.0-rc.1
	 *
	 * @param Report $report Report of the photo.
	 * @param string $bytes  File content.
	 * @return array<int, string> Replacements (offset => bytes) that remove it.
	 */
	public static function inspect( Report $report, string $bytes ): array {
		if ( ! in_array( $report->format, array( 'jpeg', 'isobmff' ), true ) ) {
			return array();
		}

		$found = self::videos( $bytes, $report->format );

		if ( '' !== $found['error'] ) {
			$report->add_error( $found['error'] );
		}

		$reader  = new StringReader( $bytes );
		$patches = array();

		foreach ( $found['videos'] as $video ) {
			$scan  = Movie::scan( $reader, $video['start'], $video['end'], $video['mode'] );
			$movie = $scan['report'];

			// A recognized video that cannot be read: its own reason, the photo itself may be fine.
			$movie->errors = array_map( static fn( string $code ): string => 'parse_error' === $code ? 'video_unreadable' : $code, $movie->errors );

			$report->merge_location( $movie );
			$patches += $scan['patches'];
		}

		ksort( $patches );

		return $patches;
	}

	/**
	 * Checks that every video of a photo still has a valid structure.
	 *
	 * @since 1.0.0-rc.1
	 *
	 * @param string $bytes  File content.
	 * @param string $format jpeg or isobmff.
	 * @return string '' if valid.
	 */
	public static function validate( string $bytes, string $format ): string {
		$found  = self::videos( $bytes, $format );
		$reader = new StringReader( $bytes );

		if ( '' !== $found['error'] ) {
			return 'validation_failed';
		}

		foreach ( $found['videos'] as $video ) {
			if ( 'movie' === $video['mode'] && '' !== Movie::validate( $reader, $video['start'], $video['end'] ) ) {
				return 'validation_failed';
			}
		}

		return '';
	}

	/**
	 * Videos appended to a JPEG.
	 *
	 * @since 1.0.0-rc.1
	 *
	 * @param string $bytes File content.
	 * @return array{videos: array<int, array{start: int, end: int, mode: string}>, error: string}
	 * @throws RuntimeException If the main image is malformed.
	 */
	private static function jpeg_videos( string $bytes ): array {
		$length = strlen( $bytes );
		$main   = Jpeg::main_end( $bytes );
		$reader = new StringReader( $bytes );
		$videos = array();
		$pos    = $main + 4;

		for ( $i = 0; $i < self::MAX_VIDEOS && $pos < $length; $i++ ) {
			$hit = strpos( $bytes, 'ftyp', $pos );

			if ( false === $hit ) {
				break;
			}

			$start = $hit - 4;
			$pos   = $hit + 1;

			if ( ! self::is_video_ftyp( $bytes, $start ) ) {
				// Not a video: this hit does not count against the maximum.
				--$i;
				continue;
			}

			$end      = Boxes::extent( $reader, $start, $length );
			$videos[] = array(
				'start' => $start,
				'end'   => $end,
				'mode'  => 'movie',
			);
			$pos      = max( $pos, $end );
		}

		$error = '';

		if ( array() === $videos && self::announced( $bytes, $main ) ) {
			$error = 'video_unreadable';
		}

		return array(
			'videos' => $videos,
			'error'  => $error,
		);
	}

	/**
	 * Videos of a HEIF file.
	 *
	 * @since 1.0.0-rc.1
	 *
	 * @param string $bytes File content.
	 * @return array{videos: array<int, array{start: int, end: int, mode: string}>, error: string}
	 * @throws RuntimeException If the box structure is malformed.
	 */
	private static function heif_videos( string $bytes ): array {
		$top      = Isobmff::top_level( $bytes );
		$videos   = array();
		$error    = '';
		$appended = null;

		foreach ( $top as $index => $box ) {
			if ( 'mpvd' === $box['type'] ) {
				if ( self::is_video_ftyp( $bytes, $box['body'] ) ) {
					$videos[] = array(
						'start' => $box['body'],
						'end'   => $box['end'],
						'mode'  => 'movie',
					);
				} else {
					$error = 'video_unreadable';
				}
			} elseif ( 'ftyp' === $box['type'] && $index > 0 && null === $appended ) {
				$appended = $box['start'];
			}
		}

		if ( null !== $appended ) {
			$videos[] = array(
				'start' => $appended,
				'end'   => strlen( $bytes ),
				'mode'  => 'movie',
			);
		}

		// Image sequence: moov of the HEIF file itself (before an appended video).
		foreach ( $top as $box ) {
			if ( 'moov' === $box['type'] && ( null === $appended || $box['start'] < $appended ) ) {
				$videos[] = array(
					'start' => 0,
					'end'   => $appended ?? strlen( $bytes ),
					'mode'  => 'sequence',
				);
				break;
			}
		}

		return array(
			'videos' => $videos,
			'error'  => $error,
		);
	}

	/**
	 * Whether a well-formed ftyp box with a video brand starts at an offset.
	 *
	 * @since 1.0.0-rc.1
	 *
	 * @param string $bytes  File content.
	 * @param int    $offset Start of the box.
	 * @return bool
	 */
	private static function is_video_ftyp( string $bytes, int $offset ): bool {
		foreach ( Movie::brands( $bytes, $offset ) as $brand ) {
			if ( Movie::is_video_brand( $brand ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Whether the photo announces a video (XMP of Google or Samsung, vendor marker).
	 *
	 * @since 1.0.0-rc.1
	 *
	 * @param string $bytes File content.
	 * @param int    $main  End of the main image.
	 * @return bool
	 */
	private static function announced( string $bytes, int $main ): bool {
		if ( str_contains( substr( $bytes, $main ), 'MotionPhoto_Data' ) ) {
			return true;
		}

		$head = substr( $bytes, 0, $main );

		return 1 === preg_match( '/(?:MotionPhoto|MicroVideo)\s*(?:=\s*["\']\s*1|>\s*1\s*<)|Semantic\s*=\s*["\']MotionPhoto["\']/', $head );
	}
}
