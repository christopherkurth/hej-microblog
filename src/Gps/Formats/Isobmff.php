<?php
/**
 * ISOBMFF container (HEIF/HEIC, AVIF): items "Exif" and XMP.
 *
 * The metadata are items of the meta box: iinf names their type, iloc says
 * where their bytes are (in mdat or in idat). They are changed in place with
 * the same length, so no box size and no iloc offset changes. Image items
 * are never touched. XMP in a top-level uuid box is handled as well.
 *
 * @package hej-microblog
 * @since   0.3.0
 */

declare(strict_types=1);

namespace HejChris\Microblog\Gps\Formats;

use HejChris\Microblog\Gps\Blocks;
use HejChris\Microblog\Gps\Report;
use HejChris\Microblog\Gps\Tiff;
use RuntimeException;

defined( 'ABSPATH' ) || exit;

/**
 * HEIF/AVIF parser.
 *
 * @since 0.3.0
 */
final class Isobmff implements Container {

	/**
	 * UUID of a top-level XMP box.
	 *
	 * @since 0.3.0
	 * @var string
	 */
	private const string XMP_UUID = "\xBE\x7A\xCF\xCB\x97\xA9\x42\xE8\x9C\x71\x99\x94\x91\xE3\xAF\xAC";

	/**
	 * Brands of still images that are processed.
	 *
	 * @since 0.3.0
	 * @var string[]
	 */
	public const array BRANDS = array( 'heic', 'heix', 'heim', 'heis', 'hevc', 'hevx', 'mif1', 'mif2', 'avif', 'avio', 'miaf' );

	/**
	 * Reads the location and camera data.
	 *
	 * @since 0.3.0
	 *
	 * @param string $bytes File content.
	 * @return Report
	 */
	public static function inspect( string $bytes ): Report {
		$report         = new Report();
		$report->format = 'isobmff';

		try {
			$blocks = self::blocks( $bytes );
		} catch ( RuntimeException $e ) {
			$report->add_error( $e->getMessage() );
			return $report;
		}

		foreach ( $blocks as $block ) {
			$content = self::read_extents( $bytes, $block['extents'] );

			if ( 'exif' === $block['kind'] ) {
				Blocks::read_exif( $report, substr( $content, $block['skip'] ) );
			} else {
				Blocks::read_xmp( $report, $content );
			}
		}

		return $report;
	}

	/**
	 * Removes the location data.
	 *
	 * @since 0.3.0
	 *
	 * @param string $bytes File content.
	 * @return string
	 * @throws RuntimeException If the file cannot be processed.
	 */
	public static function strip( string $bytes ): string {
		foreach ( self::blocks( $bytes ) as $block ) {
			$content = self::read_extents( $bytes, $block['extents'] );
			$head    = substr( $content, 0, $block['skip'] );
			$body    = substr( $content, $block['skip'] );
			$new     = $head . Blocks::strip( $block['kind'], $body );

			if ( $new === $content ) {
				continue;
			}

			$pos = 0;
			foreach ( $block['extents'] as list( $offset, $length ) ) {
				$bytes = substr_replace( $bytes, substr( $new, $pos, $length ), $offset, $length );
				$pos  += $length;
			}
		}

		return $bytes;
	}

	/**
	 * Checks the box structure: complete box tree, all item extents inside the file, EXIF readable.
	 *
	 * @since 0.3.0
	 *
	 * @param string $bytes File content.
	 * @return string '' if valid.
	 */
	public static function validate( string $bytes ): string {
		try {
			$top = self::boxes( $bytes, 0, strlen( $bytes ) );
			self::check_brand( $bytes, $top );

			$meta = self::find_box( $top, 'meta' );
			if ( null === $meta ) {
				return 'validation_failed';
			}

			$length = strlen( $bytes );
			foreach ( self::item_locations( $bytes, $meta ) as $location ) {
				foreach ( $location['extents'] as list( $offset, $size ) ) {
					if ( $offset < 0 || $offset + $size > $length ) {
						return 'validation_failed';
					}
				}
			}

			foreach ( self::blocks( $bytes ) as $block ) {
				if ( 'exif' === $block['kind'] ) {
					Tiff::read( substr( self::read_extents( $bytes, $block['extents'] ), $block['skip'] ) );
				}
			}
		} catch ( RuntimeException $e ) {
			return 'validation_failed';
		}

		return '';
	}

	/**
	 * Lists the metadata blocks with their file extents.
	 *
	 * @since 0.3.0
	 *
	 * @param string $bytes File content.
	 * @return array<int, array{kind: string, extents: array<int, array{0: int, 1: int}>, skip: int}>
	 * @throws RuntimeException If the structure is invalid or unsupported.
	 */
	private static function blocks( string $bytes ): array {
		$top = self::boxes( $bytes, 0, strlen( $bytes ) );
		self::check_brand( $bytes, $top );

		$blocks = array();

		foreach ( $top as $box ) {
			if ( 'uuid' === $box['type'] && substr( $bytes, $box['body'], 16 ) === self::XMP_UUID ) {
				$blocks[] = array(
					'kind'    => 'xmp',
					'extents' => array( array( $box['body'] + 16, $box['end'] - $box['body'] - 16 ) ),
					'skip'    => 0,
				);
			}
		}

		$meta = self::find_box( $top, 'meta' );

		if ( null === $meta ) {
			return $blocks;
		}

		$items     = self::item_infos( $bytes, $meta );
		$locations = self::item_locations( $bytes, $meta );

		foreach ( $items as $id => $item ) {
			$is_exif = 'Exif' === $item['type'];
			$is_xmp  = 'mime' === $item['type'] && 'application/rdf+xml' === strtolower( $item['content_type'] );

			if ( ! $is_exif && ! $is_xmp ) {
				continue;
			}

			if ( ! isset( $locations[ $id ] ) ) {
				throw new RuntimeException( 'parse_error' );
			}

			$location = $locations[ $id ];

			if ( $location['unsupported'] ) {
				throw new RuntimeException( 'unsupported_item' );
			}

			if ( $is_xmp && '' !== $item['encoding'] ) {
				throw new RuntimeException( 'compressed_xmp' );
			}

			$skip = 0;

			if ( $is_exif ) {
				// Exif item: 4-byte offset to the TIFF header, then e.g. "Exif\0\0".
				$head = self::read_extents( $bytes, $location['extents'] );
				if ( strlen( $head ) < 4 ) {
					throw new RuntimeException( 'parse_error' );
				}
				$skip = 4 + (int) unpack( 'N', $head )[1];
				if ( $skip >= strlen( $head ) ) {
					throw new RuntimeException( 'parse_error' );
				}
			}

			$blocks[] = array(
				'kind'    => $is_exif ? 'exif' : 'xmp',
				'extents' => $location['extents'],
				'skip'    => $skip,
			);
		}

		return $blocks;
	}

	/**
	 * Requires an ftyp box with a supported brand.
	 *
	 * @since 0.3.0
	 *
	 * @param string                           $bytes File content.
	 * @param array<int, array<string, mixed>> $top   Top-level boxes.
	 * @return void
	 * @throws RuntimeException If not supported.
	 */
	private static function check_brand( string $bytes, array $top ): void {
		$ftyp = self::find_box( $top, 'ftyp' );

		if ( null === $ftyp || $ftyp['end'] - $ftyp['body'] < 8 ) {
			throw new RuntimeException( 'unsupported_format' );
		}

		$brands = array( substr( $bytes, $ftyp['body'], 4 ) );
		for ( $pos = $ftyp['body'] + 8; $pos + 4 <= $ftyp['end']; $pos += 4 ) {
			$brands[] = substr( $bytes, $pos, 4 );
		}

		if ( array() === array_intersect( $brands, self::BRANDS ) ) {
			throw new RuntimeException( 'unsupported_format' );
		}
	}

	/**
	 * Parses the boxes of a range; they must fill it exactly.
	 *
	 * @since 0.3.0
	 *
	 * @param string $bytes File content.
	 * @param int    $start Start.
	 * @param int    $end   End.
	 * @return array<int, array{type: string, start: int, body: int, end: int}>
	 * @throws RuntimeException If a box exceeds the range.
	 */
	private static function boxes( string $bytes, int $start, int $end ): array {
		$boxes = array();
		$pos   = $start;

		while ( $pos < $end ) {
			if ( $pos + 8 > $end ) {
				throw new RuntimeException( 'parse_error' );
			}

			$size = (int) unpack( 'N', $bytes, $pos )[1];
			$type = substr( $bytes, $pos + 4, 4 );
			$body = $pos + 8;

			if ( 1 === $size ) {
				if ( $pos + 16 > $end ) {
					throw new RuntimeException( 'parse_error' );
				}
				$high = (int) unpack( 'N', $bytes, $pos + 8 )[1];
				$low  = (int) unpack( 'N', $bytes, $pos + 12 )[1];
				$size = $high * 4294967296 + $low;
				$body = $pos + 16;
			} elseif ( 0 === $size ) {
				$size = $end - $pos;
			}

			if ( $size < $body - $pos || $pos + $size > $end ) {
				throw new RuntimeException( 'parse_error' );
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
	 * Finds the first box of a type.
	 *
	 * @since 0.3.0
	 *
	 * @param array<int, array<string, mixed>> $boxes Boxes.
	 * @param string                           $type  Box type.
	 * @return array<string, mixed>|null
	 */
	private static function find_box( array $boxes, string $type ): ?array {
		foreach ( $boxes as $box ) {
			if ( $type === $box['type'] ) {
				return $box;
			}
		}

		return null;
	}

	/**
	 * Returns the child boxes of the meta box (a full box).
	 *
	 * @since 0.3.0
	 *
	 * @param string               $bytes File content.
	 * @param array<string, mixed> $meta  Meta box.
	 * @return array<int, array<string, mixed>>
	 * @throws RuntimeException If invalid.
	 */
	private static function meta_children( string $bytes, array $meta ): array {
		return self::boxes( $bytes, $meta['body'] + 4, $meta['end'] );
	}

	/**
	 * Reads the item infos (iinf).
	 *
	 * @since 0.3.0
	 *
	 * @param string               $bytes File content.
	 * @param array<string, mixed> $meta  Meta box.
	 * @return array<int, array{type: string, content_type: string, encoding: string}>
	 * @throws RuntimeException If invalid.
	 */
	private static function item_infos( string $bytes, array $meta ): array {
		$iinf = self::find_box( self::meta_children( $bytes, $meta ), 'iinf' );

		if ( null === $iinf ) {
			return array();
		}

		$version = ord( $bytes[ $iinf['body'] ] );
		$first   = $iinf['body'] + 4 + ( 0 === $version ? 2 : 4 );
		$items   = array();

		foreach ( self::boxes( $bytes, $first, $iinf['end'] ) as $infe ) {
			if ( 'infe' !== $infe['type'] ) {
				continue;
			}

			$infe_version = ord( $bytes[ $infe['body'] ] );

			// Versions 0 and 1 have no item type (no Exif or XMP items).
			if ( $infe_version < 2 ) {
				continue;
			}

			$pos = $infe['body'] + 4;

			if ( 2 === $infe_version ) {
				$id   = (int) unpack( 'n', $bytes, $pos )[1];
				$pos += 2;
			} else {
				$id   = (int) unpack( 'N', $bytes, $pos )[1];
				$pos += 4;
			}

			$pos += 2; // item_protection_index.
			$type = substr( $bytes, $pos, 4 );
			$pos += 4;

			$strings = explode( "\0", substr( $bytes, $pos, $infe['end'] - $pos ) );

			$items[ $id ] = array(
				'type'         => $type,
				'content_type' => 'mime' === $type ? (string) ( $strings[1] ?? '' ) : '',
				'encoding'     => 'mime' === $type ? (string) ( $strings[2] ?? '' ) : '',
			);
		}

		return $items;
	}

	/**
	 * Reads the item locations (iloc) as absolute file extents.
	 *
	 * @since 0.3.0
	 *
	 * @param string               $bytes File content.
	 * @param array<string, mixed> $meta  Meta box.
	 * @return array<int, array{extents: array<int, array{0: int, 1: int}>, unsupported: bool}>
	 * @throws RuntimeException If invalid.
	 */
	private static function item_locations( string $bytes, array $meta ): array {
		$children = self::meta_children( $bytes, $meta );
		$iloc     = self::find_box( $children, 'iloc' );
		$idat     = self::find_box( $children, 'idat' );

		if ( null === $iloc ) {
			return array();
		}

		$end     = $iloc['end'];
		$version = ord( $bytes[ $iloc['body'] ] );
		$pos     = $iloc['body'] + 4;

		$sizes       = ord( $bytes[ $pos ] );
		$offset_size = $sizes >> 4;
		$length_size = $sizes & 0x0F;
		$sizes       = ord( $bytes[ $pos + 1 ] );
		$base_size   = $sizes >> 4;
		$index_size  = $version >= 1 ? ( $sizes & 0x0F ) : 0;
		$pos        += 2;

		if ( $version < 2 ) {
			$count = self::uint( $bytes, $pos, 2, $end );
			$pos  += 2;
		} else {
			$count = self::uint( $bytes, $pos, 4, $end );
			$pos  += 4;
		}

		$locations = array();

		for ( $i = 0; $i < $count; $i++ ) {
			$id_size = $version < 2 ? 2 : 4;
			$id      = self::uint( $bytes, $pos, $id_size, $end );
			$pos    += $id_size;

			$method = 0;
			if ( $version >= 1 ) {
				$method = self::uint( $bytes, $pos, 2, $end ) & 0x0F;
				$pos   += 2;
			}

			$pos   += 2; // data_reference_index.
			$base   = self::uint( $bytes, $pos, $base_size, $end );
			$pos   += $base_size;
			$number = self::uint( $bytes, $pos, 2, $end );
			$pos   += 2;

			$extents = array();

			for ( $e = 0; $e < $number; $e++ ) {
				$pos   += $index_size;
				$offset = self::uint( $bytes, $pos, $offset_size, $end );
				$pos   += $offset_size;
				$length = self::uint( $bytes, $pos, $length_size, $end );
				$pos   += $length_size;

				$extents[] = array( $base + $offset, $length );
			}

			$unsupported = false;

			if ( 1 === $method ) {
				// Offsets relative to the data of the idat box.
				if ( null === $idat ) {
					$unsupported = true;
				} else {
					foreach ( $extents as $key => $extent ) {
						$extents[ $key ][0] = $idat['body'] + $extent[0];
					}
				}
			} elseif ( 0 !== $method ) {
				$unsupported = true;
			}

			// Length 0: up to the end of the file (method 0) or of idat.
			foreach ( $extents as $key => $extent ) {
				if ( 0 === $extent[1] ) {
					$limit              = ( 1 === $method && null !== $idat ) ? $idat['end'] : strlen( $bytes );
					$extents[ $key ][1] = $limit - $extent[0];
				}
			}

			$locations[ $id ] = array(
				'extents'     => $extents,
				'unsupported' => $unsupported,
			);
		}

		return $locations;
	}

	/**
	 * Concatenates the bytes of the extents.
	 *
	 * @since 0.3.0
	 *
	 * @param string                            $bytes   File content.
	 * @param array<int, array{0: int, 1: int}> $extents Extents.
	 * @return string
	 * @throws RuntimeException If an extent is outside of the file.
	 */
	private static function read_extents( string $bytes, array $extents ): string {
		$data   = '';
		$length = strlen( $bytes );

		foreach ( $extents as list( $offset, $size ) ) {
			if ( $offset < 0 || $size < 0 || $offset + $size > $length ) {
				throw new RuntimeException( 'parse_error' );
			}
			$data .= substr( $bytes, $offset, $size );
		}

		return $data;
	}

	/**
	 * Reads a big-endian unsigned integer of 0, 2, 4 or 8 bytes.
	 *
	 * @since 0.3.0
	 *
	 * @param string $bytes File content.
	 * @param int    $pos   Offset.
	 * @param int    $size  Byte size.
	 * @param int    $end   End of the box.
	 * @return int
	 * @throws RuntimeException If out of bounds or the size is invalid.
	 */
	private static function uint( string $bytes, int $pos, int $size, int $end ): int {
		if ( 0 === $size ) {
			return 0;
		}

		if ( ! in_array( $size, array( 2, 4, 8 ), true ) || $pos + $size > $end ) {
			throw new RuntimeException( 'parse_error' );
		}

		if ( 2 === $size ) {
			return (int) unpack( 'n', $bytes, $pos )[1];
		}

		if ( 4 === $size ) {
			return (int) unpack( 'N', $bytes, $pos )[1];
		}

		return (int) unpack( 'N', $bytes, $pos )[1] * 4294967296 + (int) unpack( 'N', $bytes, $pos + 4 )[1];
	}
}
