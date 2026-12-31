<?php
/**
 * Reads and removes place names in IPTC-IIM (Photoshop image resource 0x0404).
 *
 * The datasets 2:90 (city), 2:92 (sublocation), 2:95 (province/state),
 * 2:100 (country code) and 2:101 (country name) are overwritten with spaces
 * in place. Their length stays, so no other byte moves. If the resources
 * contain the IPTC digest (0x0425), it is updated to the new IPTC data, so
 * other programs do not report the block as modified by a foreign tool.
 *
 * Plain PHP without WordPress functions, so it can be tested on its own.
 *
 * @package hej-microblog
 * @since   0.3.0
 */

declare(strict_types=1);

namespace HejChris\HejMicroblog\Gps;

defined( 'ABSPATH' ) || exit;

/**
 * IPTC-IIM parser for Photoshop image resource blocks (JPEG APP13).
 *
 * @since 0.3.0
 */
final class Iptc {

	/**
	 * Place datasets of record 2.
	 *
	 * @since 0.3.0
	 * @var array<int, string>
	 */
	private const array PLACE_DATASETS = array(
		90  => 'city',
		92  => 'sublocation',
		95  => 'region',
		100 => 'country_code',
		101 => 'country',
	);

	/**
	 * Resource ID of the IPTC-IIM data.
	 *
	 * @since 0.3.0
	 * @var int
	 */
	private const int RESOURCE_IPTC = 0x0404;

	/**
	 * Resource ID of the MD5 digest of the IPTC-IIM data.
	 *
	 * @since 0.3.0
	 * @var int
	 */
	private const int RESOURCE_DIGEST = 0x0425;

	/**
	 * Reads the place names.
	 *
	 * @since 0.3.0
	 *
	 * @param string $resources Image resource blocks (APP13 payload after "Photoshop 3.0\0").
	 * @return array{place_found: bool, place: array<string, string>}
	 */
	public static function read( string $resources ): array {
		$place = array();
		$found = false;

		foreach ( self::resources( $resources ) as $resource ) {
			if ( self::RESOURCE_IPTC !== $resource['id'] ) {
				continue;
			}

			$data = substr( $resources, $resource['data'], $resource['size'] );
			$utf8 = str_contains( $data, "\x1B%G" );

			foreach ( self::datasets( $data ) as $dataset ) {
				if ( 2 !== $dataset['record'] || ! isset( self::PLACE_DATASETS[ $dataset['number'] ] ) ) {
					continue;
				}

				$value = trim( substr( $data, $dataset['data'], $dataset['size'] ) );

				if ( '' === $value ) {
					continue;
				}

				$found = true;
				$field = self::PLACE_DATASETS[ $dataset['number'] ];

				if ( ! isset( $place[ $field ] ) ) {
					$place[ $field ] = self::to_utf8( $value, $utf8 );
				}
			}
		}

		return array(
			'place_found' => $found,
			'place'       => array_filter( $place, static fn( string $value ): bool => '' !== $value ),
		);
	}

	/**
	 * Overwrites the place datasets with spaces; the result has the same length.
	 *
	 * @since 0.3.0
	 *
	 * @param string $resources Image resource blocks.
	 * @return string
	 */
	public static function strip( string $resources ): string {
		$list   = self::resources( $resources );
		$digest = null;

		foreach ( $list as $resource ) {
			if ( self::RESOURCE_IPTC !== $resource['id'] ) {
				continue;
			}

			$data    = substr( $resources, $resource['data'], $resource['size'] );
			$changed = false;

			foreach ( self::datasets( $data ) as $dataset ) {
				if ( 2 === $dataset['record'] && isset( self::PLACE_DATASETS[ $dataset['number'] ] ) && '' !== trim( substr( $data, $dataset['data'], $dataset['size'] ) ) ) {
					$data    = substr_replace( $data, str_repeat( ' ', $dataset['size'] ), $dataset['data'], $dataset['size'] );
					$changed = true;
				}
			}

			if ( $changed ) {
				$resources = substr_replace( $resources, $data, $resource['data'], $resource['size'] );
				$digest    = md5( $data, true );
			}
		}

		if ( null !== $digest ) {
			foreach ( $list as $resource ) {
				if ( self::RESOURCE_DIGEST === $resource['id'] && 16 === $resource['size'] ) {
					$resources = substr_replace( $resources, $digest, $resource['data'], 16 );
				}
			}
		}

		return $resources;
	}

	/**
	 * Lists the image resources.
	 *
	 * @since 0.3.0
	 *
	 * @param string $resources Image resource blocks.
	 * @return array<int, array{id: int, data: int, size: int}>
	 */
	private static function resources( string $resources ): array {
		$list   = array();
		$pos    = 0;
		$length = strlen( $resources );

		while ( $pos + 12 <= $length ) {
			// Signature "8BIM" (older tools also use other four-letter codes).
			if ( ! preg_match( '/^[\x20-\x7E]{4}$/', substr( $resources, $pos, 4 ) ) ) {
				break;
			}

			$id       = (int) unpack( 'n', $resources, $pos + 4 )[1];
			$name_len = ord( $resources[ $pos + 6 ] );
			$name     = 1 + $name_len;
			$name    += $name % 2;
			$size_pos = $pos + 6 + $name;

			if ( $size_pos + 4 > $length ) {
				break;
			}

			$size = (int) unpack( 'N', $resources, $size_pos )[1];
			$data = $size_pos + 4;

			if ( $data + $size > $length ) {
				break;
			}

			$list[] = array(
				'id'   => $id,
				'data' => $data,
				'size' => $size,
			);

			$pos = $data + $size + ( $size % 2 );
		}

		return $list;
	}

	/**
	 * Lists the IIM datasets.
	 *
	 * @since 0.3.0
	 *
	 * @param string $data IPTC-IIM data.
	 * @return array<int, array{record: int, number: int, data: int, size: int}>
	 */
	private static function datasets( string $data ): array {
		$list   = array();
		$pos    = 0;
		$length = strlen( $data );

		while ( $pos + 5 <= $length && "\x1C" === $data[ $pos ] ) {
			$record = ord( $data[ $pos + 1 ] );
			$number = ord( $data[ $pos + 2 ] );
			$size   = (int) unpack( 'n', $data, $pos + 3 )[1];
			$start  = $pos + 5;

			// Extended dataset: the lower 15 bits give the size of the length field.
			if ( $size & 0x8000 ) {
				$bytes = $size & 0x7FFF;

				if ( $bytes < 1 || $bytes > 4 || $start + $bytes > $length ) {
					break;
				}

				$size = 0;
				for ( $i = 0; $i < $bytes; $i++ ) {
					$size = ( $size << 8 ) | ord( $data[ $start + $i ] );
				}
				$start += $bytes;
			}

			if ( $start + $size > $length ) {
				break;
			}

			$list[] = array(
				'record' => $record,
				'number' => $number,
				'data'   => $start,
				'size'   => $size,
			);

			$pos = $start + $size;
		}

		return $list;
	}

	/**
	 * Converts a dataset value to UTF-8.
	 *
	 * @since 0.3.0
	 *
	 * @param string $value Value.
	 * @param bool   $utf8  Whether the record declares UTF-8 (1:90).
	 * @return string '' if it cannot be converted.
	 */
	private static function to_utf8( string $value, bool $utf8 ): string {
		if ( 1 === preg_match( '//u', $value ) ) {
			return $value;
		}

		if ( ! $utf8 && function_exists( 'mb_convert_encoding' ) ) {
			return (string) mb_convert_encoding( $value, 'UTF-8', 'ISO-8859-1' );
		}

		return '';
	}
}
