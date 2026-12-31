<?php
/**
 * Reads and removes GPS data in a TIFF (EXIF) block.
 *
 * Removal works in place and keeps the length of the block: the entry
 * GPSInfo (0x8825) is removed from its IFD (the following entries move up,
 * the freed 12 bytes become zeros) and the GPS IFD with its values is
 * overwritten with zeros. No other offset changes, so maker notes, thumbnails
 * and everything that points into the block stay valid. Pixel data is never
 * touched.
 *
 * Plain PHP without WordPress functions, so it can be tested on its own.
 *
 * @package hej-microblog
 * @since   0.3.0
 */

declare(strict_types=1);

namespace HejChris\HejMicroblog\Gps;

use RuntimeException;

defined( 'ABSPATH' ) || exit;

/**
 * TIFF/EXIF parser.
 *
 * @since 0.3.0
 */
final class Tiff {

	/**
	 * Tag of the pointer to the EXIF IFD.
	 *
	 * @since 0.3.0
	 * @var int
	 */
	public const int TAG_EXIF_IFD = 0x8769;

	/**
	 * Tag of the pointer to the GPS IFD.
	 *
	 * @since 0.3.0
	 * @var int
	 */
	public const int TAG_GPS_IFD = 0x8825;

	/**
	 * Tag of the pointer to the interoperability IFD.
	 *
	 * @since 0.3.0
	 * @var int
	 */
	public const int TAG_INTEROP_IFD = 0xA005;

	/**
	 * Byte size of one value per TIFF field type.
	 *
	 * @since 0.3.0
	 * @var array<int, int>
	 */
	private const array TYPE_SIZES = array(
		1  => 1,
		2  => 1,
		3  => 2,
		4  => 4,
		5  => 8,
		6  => 1,
		7  => 1,
		8  => 2,
		9  => 4,
		10 => 8,
		11 => 4,
		12 => 8,
		13 => 4,
	);

	/**
	 * Maximum number of IFDs in the IFD0 chain (protection against loops).
	 *
	 * @since 0.3.0
	 * @var int
	 */
	private const int MAX_CHAIN = 4;

	/**
	 * Reads GPS and camera data.
	 *
	 * @since 0.3.0
	 *
	 * @param string $tiff TIFF block, starting with the byte order mark.
	 * @return array{gps_found: bool, gps: array<string, float|string>, camera: array<string, string>}
	 * @throws RuntimeException If the block is malformed.
	 */
	public static function read( string $tiff ): array {
		$le   = self::byte_order( $tiff );
		$ifds = self::ifds( $tiff, $le );

		$camera = array();
		$ifd0   = $ifds['ifd0'][0] ?? array();
		$exif   = $ifds['exif'] ?? array();

		$camera['make']        = self::ascii( $tiff, $le, $ifd0, 0x010F );
		$camera['camera']      = self::ascii( $tiff, $le, $ifd0, 0x0110 );
		$camera['orientation'] = self::int_string( $tiff, $le, $ifd0, 0x0112 );

		$camera['aperture']          = self::rational_string( $tiff, $le, $exif, 0x829D, 2 );
		$camera['shutter_speed']     = self::rational_string( $tiff, $le, $exif, 0x829A, 10 );
		$camera['iso']               = self::int_string( $tiff, $le, $exif, 0x8827 );
		$camera['focal_length']      = self::rational_string( $tiff, $le, $exif, 0x920A, 2 );
		$camera['exposure_bias']     = self::rational_string( $tiff, $le, $exif, 0x9204, 2 );
		$camera['focal_length_35mm'] = self::int_string( $tiff, $le, $exif, 0xA405 );
		$camera['lens_make']         = self::ascii( $tiff, $le, $exif, 0xA433 );
		$camera['lens_model']        = self::ascii( $tiff, $le, $exif, 0xA434 );

		$taken = self::ascii( $tiff, $le, $exif, 0x9003 );
		if ( '' !== $taken ) {
			$camera['created_timestamp'] = self::exif_date_to_timestamp( $taken );
		}

		$camera = array_filter( $camera, static fn( string $value ): bool => '' !== $value );

		$gps_found = false;
		$gps       = array();

		foreach ( $ifds['gps_pointers'] as $pointer ) {
			$gps_found = true;

			if ( array() === $gps && null !== $pointer['target'] ) {
				$gps = self::decode_gps( $tiff, $le, $pointer['target'] );
			}
		}

		return array(
			'gps_found' => $gps_found,
			'gps'       => $gps,
			'camera'    => $camera,
		);
	}

	/**
	 * Removes all GPS data; the result has the same length.
	 *
	 * @since 0.3.0
	 *
	 * @param string $tiff TIFF block.
	 * @return string
	 * @throws RuntimeException If the block is malformed.
	 */
	public static function strip( string $tiff ): string {
		$le   = self::byte_order( $tiff );
		$ifds = self::ifds( $tiff, $le );

		if ( array() === $ifds['gps_pointers'] ) {
			return $tiff;
		}

		$keep   = $ifds['tables'];
		$length = strlen( $tiff );

		// Zero the GPS IFDs first: their entries are needed to find the values.
		foreach ( $ifds['gps_pointers'] as $pointer ) {
			if ( null === $pointer['target'] ) {
				continue;
			}

			foreach ( $pointer['target'] as $entry ) {
				if ( $entry['size'] > 4 ) {
					$tiff = self::zero( $tiff, $entry['data'], $entry['size'], $keep );
				}
			}

			$table = 2 + 12 * count( $pointer['target'] ) + 4;
			$tiff  = self::zero( $tiff, $pointer['offset'], $table, $keep );
		}

		// Remove the pointer entries, the last entry index first per IFD.
		$by_ifd = array();
		foreach ( $ifds['gps_pointers'] as $pointer ) {
			$by_ifd[ $pointer['ifd'] ][] = $pointer['index'];
		}

		foreach ( $by_ifd as $ifd_offset => $indexes ) {
			rsort( $indexes );
			foreach ( $indexes as $index ) {
				$tiff = self::remove_entry( $tiff, $le, (int) $ifd_offset, $index );
			}
		}

		if ( strlen( $tiff ) !== $length ) {
			throw new RuntimeException( 'length_changed' );
		}

		return $tiff;
	}

	/**
	 * Returns true for little endian ("II"), false for big endian ("MM").
	 *
	 * @since 0.3.0
	 *
	 * @param string $tiff TIFF block.
	 * @return bool
	 * @throws RuntimeException If the header is invalid.
	 */
	private static function byte_order( string $tiff ): bool {
		if ( strlen( $tiff ) < 8 ) {
			throw new RuntimeException( 'parse_error' );
		}

		$mark = substr( $tiff, 0, 2 );

		if ( 'II' !== $mark && 'MM' !== $mark ) {
			throw new RuntimeException( 'parse_error' );
		}

		$le = 'II' === $mark;

		if ( 42 !== self::u16( $tiff, 2, $le ) ) {
			throw new RuntimeException( 'parse_error' );
		}

		return $le;
	}

	/**
	 * Collects the IFDs of the block.
	 *
	 * @since 0.3.0
	 *
	 * @param string $tiff TIFF block.
	 * @param bool   $le   Little endian.
	 * @return array{ifd0: array<int, array<int, array<string, int>>>, exif: array<int, array<string, int>>, tables: array<int, array{0: int, 1: int}>, gps_pointers: array<int, array<string, mixed>>}
	 * @throws RuntimeException If the IFD0 is malformed.
	 */
	private static function ifds( string $tiff, bool $le ): array {
		$chain   = array();
		$tables  = array();
		$visited = array();
		$offset  = self::u32( $tiff, 4, $le );

		// IFD0 is required; every following IFD is optional.
		for ( $i = 0; $i < self::MAX_CHAIN && $offset > 0 && ! isset( $visited[ $offset ] ); $i++ ) {
			$visited[ $offset ] = true;

			try {
				$entries = self::entries( $tiff, $le, $offset );
			} catch ( RuntimeException $e ) {
				if ( 0 === $i ) {
					throw $e;
				}
				break;
			}

			$chain[ $offset ] = $entries;
			$tables[]         = array( $offset, 2 + 12 * count( $entries ) + 4 );
			$offset           = self::u32( $tiff, $offset + 2 + 12 * count( $entries ), $le );
		}

		// Sub IFDs that may contain a GPS pointer as well (not by the standard, but seen in the wild).
		$containers = $chain;
		$exif       = array();

		foreach ( $chain as $entries ) {
			foreach ( $entries as $entry ) {
				if ( ! in_array( $entry['tag'], array( self::TAG_EXIF_IFD, self::TAG_INTEROP_IFD ), true ) ) {
					continue;
				}

				$sub = self::pointer_value( $tiff, $le, $entry );

				if ( $sub <= 0 || isset( $visited[ $sub ] ) ) {
					continue;
				}
				$visited[ $sub ] = true;

				try {
					$sub_entries = self::entries( $tiff, $le, $sub );
				} catch ( RuntimeException $e ) {
					continue;
				}

				$containers[ $sub ] = $sub_entries;
				$tables[]           = array( $sub, 2 + 12 * count( $sub_entries ) + 4 );

				if ( self::TAG_EXIF_IFD === $entry['tag'] && array() === $exif ) {
					$exif = $sub_entries;
				}
			}
		}

		$gps_pointers = array();

		foreach ( $containers as $ifd_offset => $entries ) {
			foreach ( $entries as $index => $entry ) {
				if ( self::TAG_GPS_IFD !== $entry['tag'] ) {
					continue;
				}

				$target_offset = self::pointer_value( $tiff, $le, $entry );
				$target        = null;

				if ( $target_offset > 0 ) {
					try {
						$target = self::entries( $tiff, $le, $target_offset );
					} catch ( RuntimeException $e ) {
						$target = null;
					}
				}

				$gps_pointers[] = array(
					'ifd'    => $ifd_offset,
					'index'  => $index,
					'offset' => $target_offset,
					'target' => $target,
				);
			}
		}

		return array(
			'ifd0'         => array_values( $chain ),
			'exif'         => $exif,
			'tables'       => $tables,
			'gps_pointers' => $gps_pointers,
		);
	}

	/**
	 * Reads the entries of one IFD.
	 *
	 * @since 0.3.0
	 *
	 * @param string $tiff   TIFF block.
	 * @param bool   $le     Little endian.
	 * @param int    $offset Offset of the IFD.
	 * @return array<int, array<string, int>> Entries with tag, type, count, size, data (offset of the value).
	 * @throws RuntimeException If the IFD is outside of the block.
	 */
	private static function entries( string $tiff, bool $le, int $offset ): array {
		$length = strlen( $tiff );

		if ( $offset < 8 || $offset + 2 > $length ) {
			throw new RuntimeException( 'parse_error' );
		}

		$count = self::u16( $tiff, $offset, $le );

		if ( $offset + 2 + 12 * $count + 4 > $length ) {
			throw new RuntimeException( 'parse_error' );
		}

		$entries = array();

		for ( $i = 0; $i < $count; $i++ ) {
			$pos    = $offset + 2 + 12 * $i;
			$type   = self::u16( $tiff, $pos + 2, $le );
			$number = self::u32( $tiff, $pos + 4, $le );
			$size   = ( self::TYPE_SIZES[ $type ] ?? 0 ) * $number;
			$data   = $size > 4 ? self::u32( $tiff, $pos + 8, $le ) : $pos + 8;

			$entries[] = array(
				'tag'   => self::u16( $tiff, $pos, $le ),
				'type'  => $type,
				'count' => $number,
				'size'  => $size,
				'data'  => $data,
				'pos'   => $pos,
			);
		}

		return $entries;
	}

	/**
	 * Reads the target offset of a pointer entry (LONG or IFD type).
	 *
	 * @since 0.3.0
	 *
	 * @param string             $tiff  TIFF block.
	 * @param bool               $le    Little endian.
	 * @param array<string, int> $entry Entry.
	 * @return int 0 if invalid.
	 */
	private static function pointer_value( string $tiff, bool $le, array $entry ): int {
		if ( ! in_array( $entry['type'], array( 4, 13 ), true ) || $entry['count'] < 1 ) {
			return 0;
		}

		return self::u32( $tiff, $entry['pos'] + 8, $le );
	}

	/**
	 * Removes one entry from an IFD without changing its byte length.
	 *
	 * @since 0.3.0
	 *
	 * @param string $tiff   TIFF block.
	 * @param bool   $le     Little endian.
	 * @param int    $offset Offset of the IFD.
	 * @param int    $index  Index of the entry.
	 * @return string
	 */
	private static function remove_entry( string $tiff, bool $le, int $offset, int $index ): string {
		$count   = self::u16( $tiff, $offset, $le );
		$table   = substr( $tiff, $offset + 2, 12 * $count );
		$next    = substr( $tiff, $offset + 2 + 12 * $count, 4 );
		$entries = substr( $table, 0, 12 * $index ) . substr( $table, 12 * ( $index + 1 ) );
		$block   = ( $le ? pack( 'v', $count - 1 ) : pack( 'n', $count - 1 ) ) . $entries . $next . str_repeat( "\0", 12 );

		return substr_replace( $tiff, $block, $offset, strlen( $block ) );
	}

	/**
	 * Overwrites a range with zeros, unless it overlaps an IFD table that is kept.
	 *
	 * @since 0.3.0
	 *
	 * @param string                            $tiff      TIFF block.
	 * @param int                               $offset    Start.
	 * @param int                               $length    Length.
	 * @param array<int, array{0: int, 1: int}> $keep Ranges (offset, length) of IFD tables that stay.
	 * @return string
	 */
	private static function zero( string $tiff, int $offset, int $length, array $keep ): string {
		if ( $offset < 8 || $length <= 0 || $offset + $length > strlen( $tiff ) ) {
			return $tiff;
		}

		foreach ( $keep as list( $start, $size ) ) {
			if ( $offset < $start + $size && $start < $offset + $length ) {
				return $tiff;
			}
		}

		return substr_replace( $tiff, str_repeat( "\0", $length ), $offset, $length );
	}

	/**
	 * Decodes the GPS IFD to decimal values.
	 *
	 * @since 0.3.0
	 *
	 * @param string                         $tiff    TIFF block.
	 * @param bool                           $le      Little endian.
	 * @param array<int, array<string, int>> $entries GPS IFD entries.
	 * @return array<string, float|string>
	 */
	private static function decode_gps( string $tiff, bool $le, array $entries ): array {
		$gps = array();

		$lat = self::rationals( $tiff, $le, $entries, 0x02 );
		if ( count( $lat ) >= 1 ) {
			$value           = self::dms( $lat );
			$gps['latitude'] = round( 'S' === strtoupper( self::ascii( $tiff, $le, $entries, 0x01 ) ) ? -$value : $value, 7 );
		}

		$lng = self::rationals( $tiff, $le, $entries, 0x04 );
		if ( count( $lng ) >= 1 ) {
			$value            = self::dms( $lng );
			$gps['longitude'] = round( 'W' === strtoupper( self::ascii( $tiff, $le, $entries, 0x03 ) ) ? -$value : $value, 7 );
		}

		$alt = self::rationals( $tiff, $le, $entries, 0x06 );
		if ( count( $alt ) >= 1 ) {
			$ref             = self::raw( $tiff, $entries, 0x05 );
			$below           = '' !== $ref && 1 === ord( $ref[0] );
			$gps['altitude'] = round( $below ? -$alt[0] : $alt[0], 2 );
		}

		$direction = self::rationals( $tiff, $le, $entries, 0x11 );
		if ( count( $direction ) >= 1 ) {
			$gps['direction'] = round( $direction[0], 2 );
			$ref              = strtoupper( self::ascii( $tiff, $le, $entries, 0x10 ) );
			if ( 'T' === $ref || 'M' === $ref ) {
				$gps['direction_ref'] = $ref;
			}
		}

		$time = self::rationals( $tiff, $le, $entries, 0x07 );
		$date = self::ascii( $tiff, $le, $entries, 0x1D );
		if ( 3 === count( $time ) && preg_match( '/^(\d{4}):(\d{2}):(\d{2})/', $date, $match ) ) {
			$gps['timestamp'] = sprintf( '%s-%s-%sT%02d:%02d:%02dZ', $match[1], $match[2], $match[3], (int) $time[0], (int) $time[1], (int) $time[2] );
		}

		return $gps;
	}

	/**
	 * Degrees, minutes, seconds to decimal degrees.
	 *
	 * @since 0.3.0
	 *
	 * @param float[] $parts Degrees, minutes, seconds.
	 * @return float
	 */
	private static function dms( array $parts ): float {
		return (float) ( $parts[0] ?? 0 ) + (float) ( $parts[1] ?? 0 ) / 60 + (float) ( $parts[2] ?? 0 ) / 3600;
	}

	/**
	 * Finds an entry by tag.
	 *
	 * @since 0.3.0
	 *
	 * @param array<int, array<string, int>> $entries Entries.
	 * @param int                            $tag     Tag.
	 * @return array<string, int>|null
	 */
	private static function find( array $entries, int $tag ): ?array {
		foreach ( $entries as $entry ) {
			if ( $tag === $entry['tag'] ) {
				return $entry;
			}
		}

		return null;
	}

	/**
	 * Returns the raw bytes of an entry.
	 *
	 * @since 0.3.0
	 *
	 * @param string                         $tiff    TIFF block.
	 * @param array<int, array<string, int>> $entries Entries.
	 * @param int                            $tag     Tag.
	 * @return string '' if missing or out of bounds.
	 */
	private static function raw( string $tiff, array $entries, int $tag ): string {
		$entry = self::find( $entries, $tag );

		if ( null === $entry || $entry['size'] <= 0 || $entry['data'] + $entry['size'] > strlen( $tiff ) ) {
			return '';
		}

		return substr( $tiff, $entry['data'], $entry['size'] );
	}

	/**
	 * Reads an ASCII value.
	 *
	 * @since 0.3.0
	 *
	 * @param string                         $tiff    TIFF block.
	 * @param bool                           $le      Little endian. Unused for ASCII.
	 * @param array<int, array<string, int>> $entries Entries.
	 * @param int                            $tag     Tag.
	 * @return string Trimmed value, '' if missing.
	 */
	private static function ascii( string $tiff, bool $le, array $entries, int $tag ): string {
		unset( $le );

		$value = self::raw( $tiff, $entries, $tag );
		$nul   = strpos( $value, "\0" );

		if ( false !== $nul ) {
			$value = substr( $value, 0, $nul );
		}

		$value = trim( $value );

		// Only valid UTF-8 without control characters.
		if ( '' === $value || 1 !== preg_match( '//u', $value ) ) {
			return '';
		}

		return (string) preg_replace( '/[\x00-\x1F\x7F]/', '', $value );
	}

	/**
	 * Reads an integer (BYTE, SHORT, LONG) as string.
	 *
	 * @since 0.3.0
	 *
	 * @param string                         $tiff    TIFF block.
	 * @param bool                           $le      Little endian.
	 * @param array<int, array<string, int>> $entries Entries.
	 * @param int                            $tag     Tag.
	 * @return string '' if missing.
	 */
	private static function int_string( string $tiff, bool $le, array $entries, int $tag ): string {
		$entry = self::find( $entries, $tag );

		if ( null === $entry || $entry['count'] < 1 || $entry['data'] + $entry['size'] > strlen( $tiff ) ) {
			return '';
		}

		return match ( $entry['type'] ) {
			1, 7    => (string) ord( $tiff[ $entry['data'] ] ),
			3       => (string) self::u16( $tiff, $entry['data'], $le ),
			4       => (string) self::u32( $tiff, $entry['data'], $le ),
			default => '',
		};
	}

	/**
	 * Reads the first rational value as string.
	 *
	 * @since 0.3.0
	 *
	 * @param string                         $tiff     TIFF block.
	 * @param bool                           $le       Little endian.
	 * @param array<int, array<string, int>> $entries  Entries.
	 * @param int                            $tag      Tag.
	 * @param int                            $decimals Decimals.
	 * @return string '' if missing.
	 */
	private static function rational_string( string $tiff, bool $le, array $entries, int $tag, int $decimals ): string {
		$values = self::rationals( $tiff, $le, $entries, $tag );

		return array() === $values ? '' : (string) round( $values[0], $decimals );
	}

	/**
	 * Reads RATIONAL or SRATIONAL values.
	 *
	 * @since 0.3.0
	 *
	 * @param string                         $tiff    TIFF block.
	 * @param bool                           $le      Little endian.
	 * @param array<int, array<string, int>> $entries Entries.
	 * @param int                            $tag     Tag.
	 * @return float[] Empty if missing or a denominator is 0.
	 */
	private static function rationals( string $tiff, bool $le, array $entries, int $tag ): array {
		$entry = self::find( $entries, $tag );

		if ( null === $entry || ! in_array( $entry['type'], array( 5, 10 ), true ) || $entry['data'] + $entry['size'] > strlen( $tiff ) ) {
			return array();
		}

		$values = array();

		for ( $i = 0; $i < $entry['count']; $i++ ) {
			$num = self::u32( $tiff, $entry['data'] + 8 * $i, $le );
			$den = self::u32( $tiff, $entry['data'] + 8 * $i + 4, $le );

			if ( 10 === $entry['type'] ) {
				$num = $num >= 0x80000000 ? $num - 0x100000000 : $num;
				$den = $den >= 0x80000000 ? $den - 0x100000000 : $den;
			}

			if ( 0 === $den ) {
				return array();
			}

			$values[] = $num / $den;
		}

		return $values;
	}

	/**
	 * Converts an EXIF date ("YYYY:MM:DD HH:MM:SS") to a UNIX timestamp, like WordPress (UTC).
	 *
	 * @since 0.3.0
	 *
	 * @param string $date EXIF date.
	 * @return string Timestamp, '' if invalid.
	 */
	private static function exif_date_to_timestamp( string $date ): string {
		if ( ! preg_match( '/^(\d{4}):(\d{2}):(\d{2}) (\d{2}):(\d{2}):(\d{2})/', $date, $m ) ) {
			return '';
		}

		$time = gmmktime( (int) $m[4], (int) $m[5], (int) $m[6], (int) $m[2], (int) $m[3], (int) $m[1] );

		return false === $time ? '' : (string) $time;
	}

	/**
	 * Reads an unsigned 16-bit integer.
	 *
	 * @since 0.3.0
	 *
	 * @param string $data   Bytes.
	 * @param int    $offset Offset.
	 * @param bool   $le     Little endian.
	 * @return int
	 * @throws RuntimeException If out of bounds.
	 */
	public static function u16( string $data, int $offset, bool $le ): int {
		if ( $offset < 0 || $offset + 2 > strlen( $data ) ) {
			throw new RuntimeException( 'parse_error' );
		}

		return (int) unpack( $le ? 'v' : 'n', $data, $offset )[1];
	}

	/**
	 * Reads an unsigned 32-bit integer.
	 *
	 * @since 0.3.0
	 *
	 * @param string $data   Bytes.
	 * @param int    $offset Offset.
	 * @param bool   $le     Little endian.
	 * @return int
	 * @throws RuntimeException If out of bounds.
	 */
	public static function u32( string $data, int $offset, bool $le ): int {
		if ( $offset < 0 || $offset + 4 > strlen( $data ) ) {
			throw new RuntimeException( 'parse_error' );
		}

		return (int) unpack( $le ? 'V' : 'N', $data, $offset )[1];
	}
}
