<?php
/**
 * Box structure of ISOBMFF and QuickTime files, shared by the HEIF/AVIF and
 * the video parser.
 *
 * Plain PHP without WordPress functions, so it can be tested on its own.
 *
 * @package hej-microblog
 * @since   1.0.0-rc.1
 */

declare(strict_types=1);

namespace HejChris\HejMicroblog\Gps\Formats;

use HejChris\HejMicroblog\Gps\Reader;
use RuntimeException;

defined( 'ABSPATH' ) || exit;

/**
 * Box reader.
 *
 * @since 1.0.0-rc.1
 */
final class Boxes {

	/**
	 * Parses the boxes of a range; they must fill it exactly.
	 *
	 * A size of 1 means a 64-bit size follows, 0 means "up to the end of
	 * the range" (only valid for the last box).
	 *
	 * @since 1.0.0-rc.1
	 *
	 * @param Reader        $reader     Data.
	 * @param int           $start      Start.
	 * @param int           $end        End.
	 * @param callable|null $count      Optional. Called once per box (limits of the caller).
	 * @param bool          $terminator Optional. Whether trailing zero bytes shorter than a box
	 *                                  header are allowed (QuickTime ends user data with four).
	 * @return array<int, array{type: string, start: int, body: int, end: int}>
	 * @throws RuntimeException If a box exceeds the range (parse_error) or the callback refuses.
	 */
	public static function parse( Reader $reader, int $start, int $end, ?callable $count = null, bool $terminator = false ): array {
		$boxes = array();
		$pos   = $start;

		while ( $pos < $end ) {
			if ( $terminator && $end - $pos < 8 && '' === trim( $reader->read( $pos, $end - $pos ), "\0" ) ) {
				break;
			}

			if ( $pos + 8 > $end ) {
				throw new RuntimeException( 'parse_error' );
			}

			$header = $reader->read( $pos, min( 16, $end - $pos ) );
			$size   = (int) unpack( 'N', $header )[1];
			$type   = substr( $header, 4, 4 );
			$body   = $pos + 8;

			if ( 1 === $size ) {
				if ( $pos + 16 > $end ) {
					throw new RuntimeException( 'parse_error' );
				}
				$high = (int) unpack( 'N', $header, 8 )[1];
				$low  = (int) unpack( 'N', $header, 12 )[1];
				$size = $high * 4294967296 + $low;
				$body = $pos + 16;
			} elseif ( 0 === $size ) {
				$size = $end - $pos;
			}

			if ( $size < $body - $pos || $pos + $size > $end ) {
				throw new RuntimeException( 'parse_error' );
			}

			if ( null !== $count ) {
				$count();
			}

			$boxes[] = array(
				'type'  => $type,
				'start' => $pos,
				'body'  => $body,
				'end'   => $pos + $size,
			);

			$pos += $size;
		}

		return $boxes;
	}

	/**
	 * Follows a run of boxes as long as their headers are plausible.
	 *
	 * Used for data appended to a photo, where the video may be followed by
	 * a vendor trailer that is no box.
	 *
	 * @since 1.0.0-rc.1
	 *
	 * @param Reader $reader Data.
	 * @param int    $start  Start of the first box.
	 * @param int    $end    End of the data.
	 * @param int    $max    Maximum number of boxes.
	 * @return int End of the last plausible box.
	 */
	public static function extent( Reader $reader, int $start, int $end, int $max = 100000 ): int {
		$pos = $start;

		for ( $i = 0; $i < $max && $pos + 8 <= $end; $i++ ) {
			$header = $reader->read( $pos, min( 16, $end - $pos ) );
			$size   = (int) unpack( 'N', $header )[1];

			if ( ! self::plausible_type( substr( $header, 4, 4 ) ) ) {
				break;
			}

			if ( 1 === $size ) {
				if ( strlen( $header ) < 16 ) {
					break;
				}
				$size = (int) unpack( 'N', $header, 8 )[1] * 4294967296 + (int) unpack( 'N', $header, 12 )[1];
				if ( $size < 16 ) {
					break;
				}
			} elseif ( 0 === $size ) {
				$size = $end - $pos;
			}

			if ( $size < 8 || $pos + $size > $end ) {
				break;
			}

			$pos += $size;
		}

		return $pos;
	}

	/**
	 * Whether four bytes can be a box type (printable ASCII or the © of QuickTime).
	 *
	 * @since 1.0.0-rc.1
	 *
	 * @param string $type Box type.
	 * @return bool
	 */
	public static function plausible_type( string $type ): bool {
		return 1 === preg_match( '/^[\x20-\x7E\xA9]{4}$/', $type );
	}

	/**
	 * Finds the first box of a type.
	 *
	 * @since 1.0.0-rc.1
	 *
	 * @param array<int, array<string, mixed>> $boxes Boxes.
	 * @param string                           $type  Box type.
	 * @return array<string, mixed>|null
	 */
	public static function find( array $boxes, string $type ): ?array {
		foreach ( $boxes as $box ) {
			if ( $type === $box['type'] ) {
				return $box;
			}
		}

		return null;
	}

	/**
	 * Start of the children of a meta box.
	 *
	 * ISO meta is a full box (version and flags before the children),
	 * QuickTime meta is not. The first child is always hdlr (or another
	 * box with a plausible type), which tells the two apart.
	 *
	 * @since 1.0.0-rc.1
	 *
	 * @param Reader               $reader Data.
	 * @param array<string, mixed> $meta   Meta box.
	 * @return int
	 * @throws RuntimeException If neither layout fits.
	 */
	public static function meta_children_start( Reader $reader, array $meta ): int {
		$length = $meta['end'] - $meta['body'];

		if ( 0 === $length ) {
			return $meta['body'];
		}

		foreach ( array( 0, 4 ) as $skip ) {
			if ( $length - $skip < 8 ) {
				continue;
			}

			$header = $reader->read( $meta['body'] + $skip, 8 );
			$size   = (int) unpack( 'N', $header )[1];

			if ( self::plausible_type( substr( $header, 4, 4 ) ) && $size >= 8 && $size <= $length - $skip ) {
				// "hdlr" at offset 4 of an ISO meta looks like a QuickTime child of size 0 or 1.
				if ( 0 === $skip && in_array( substr( $header, 4, 4 ), array( 'hdlr', 'keys', 'ilst', 'iinf', 'iloc', 'pitm', 'xml ', 'bxml', 'uuid', 'free' ), true ) ) {
					return $meta['body'];
				}
				if ( 4 === $skip ) {
					return $meta['body'] + 4;
				}
			}
		}

		throw new RuntimeException( 'parse_error' );
	}
}
