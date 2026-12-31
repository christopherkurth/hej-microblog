<?php
/**
 * JPEG container: APP1 (EXIF, XMP, extended XMP) and APP13 (IPTC).
 *
 * Walks the segments of the main image and of every image embedded after
 * its end (Multi-Picture Format, e.g. the HDR gain map of phone photos).
 * Every block is changed in place with the same length, so no segment
 * length and no MPF offset changes. Scan data is never touched.
 *
 * @package hej-microblog
 * @since   0.3.0
 */

declare(strict_types=1);

namespace HejChris\HejMicroblog\Gps\Formats;

use HejChris\HejMicroblog\Gps\Blocks;
use HejChris\HejMicroblog\Gps\Report;
use RuntimeException;

defined( 'ABSPATH' ) || exit;

/**
 * JPEG parser.
 *
 * @since 0.3.0
 */
final class Jpeg implements Container {

	/**
	 * Header of an EXIF APP1 segment.
	 *
	 * @since 0.3.0
	 * @var string
	 */
	private const string EXIF = "Exif\0\0";

	/**
	 * Header of an XMP APP1 segment.
	 *
	 * @since 0.3.0
	 * @var string
	 */
	private const string XMP = "http://ns.adobe.com/xap/1.0/\0";

	/**
	 * Header of an extended XMP APP1 segment (followed by GUID, full length, offset).
	 *
	 * @since 0.3.0
	 * @var string
	 */
	private const string XMP_EXTENDED = "http://ns.adobe.com/xmp/extension/\0";

	/**
	 * Header of a Photoshop APP13 segment.
	 *
	 * @since 0.3.0
	 * @var string
	 */
	private const string PHOTOSHOP = "Photoshop 3.0\0";

	/**
	 * Maximum number of embedded images.
	 *
	 * @since 0.3.0
	 * @var int
	 */
	private const int MAX_EMBEDDED = 16;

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
		$report->format = 'jpeg';

		try {
			$blocks = self::blocks( $bytes );
		} catch ( RuntimeException $e ) {
			$report->add_error( 'parse_error' );
			return $report;
		}

		$extended = array();

		foreach ( $blocks as $block ) {
			$content = substr( $bytes, $block['offset'], $block['length'] );

			switch ( $block['kind'] ) {
				case 'exif':
					Blocks::read_exif( $report, $content );
					break;
				case 'xmp':
					Blocks::read_xmp( $report, $content );
					break;
				case 'iptc':
					Blocks::read_iptc( $report, $content );
					break;
				case 'xmp_extended':
					$extended[] = $content;
					break;
			}
		}

		if ( array() !== $extended ) {
			Blocks::read_extended_xmp( $report, implode( '', $extended ) );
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
			if ( 'xmp_extended' === $block['kind'] ) {
				continue;
			}

			$content  = substr( $bytes, $block['offset'], $block['length'] );
			$stripped = Blocks::strip( $block['kind'], $content );

			if ( $stripped !== $content ) {
				$bytes = substr_replace( $bytes, $stripped, $block['offset'], $block['length'] );
			}
		}

		return $bytes;
	}

	/**
	 * Checks the segment structure of the main image.
	 *
	 * @since 0.3.0
	 *
	 * @param string $bytes File content.
	 * @return string '' if valid.
	 */
	public static function validate( string $bytes ): string {
		try {
			$image = self::segments( $bytes, 0, true );
		} catch ( RuntimeException $e ) {
			return 'validation_failed';
		}

		return $image['scan'] ? '' : 'validation_failed';
	}

	/**
	 * End of the main image (after its EOI marker), where appended data starts.
	 *
	 * @since 1.0.0-rc.1
	 *
	 * @param string $bytes File content.
	 * @return int
	 * @throws RuntimeException If the main image is malformed.
	 */
	public static function main_end( string $bytes ): int {
		return self::segments( $bytes, 0, true )['end'];
	}

	/**
	 * Lists the metadata blocks of the main image and the embedded images.
	 *
	 * @since 0.3.0
	 *
	 * @param string $bytes File content.
	 * @return array<int, array{kind: string, offset: int, length: int}>
	 * @throws RuntimeException If the main image is malformed.
	 */
	private static function blocks( string $bytes ): array {
		$main   = self::segments( $bytes, 0, true );
		$blocks = $main['blocks'];
		$pos    = $main['end'];

		// Embedded images (MPF): "FF D8 FF" cannot occur in scan data.
		for ( $i = 0; $i < self::MAX_EMBEDDED; $i++ ) {
			$start = strpos( $bytes, "\xFF\xD8\xFF", $pos );

			if ( false === $start ) {
				break;
			}

			try {
				$image = self::segments( $bytes, $start, false );
			} catch ( RuntimeException $e ) {
				$pos = $start + 3;
				continue;
			}

			$blocks = array_merge( $blocks, $image['blocks'] );
			$pos    = max( $image['end'], $start + 3 );
		}

		return $blocks;
	}

	/**
	 * Walks the segments of one image.
	 *
	 * @since 0.3.0
	 *
	 * @param string $bytes  File content.
	 * @param int    $start  Offset of the SOI marker.
	 * @param bool   $strict Whether the image must be complete (main image).
	 * @return array{blocks: array<int, array{kind: string, offset: int, length: int}>, end: int, scan: bool}
	 * @throws RuntimeException If the image is malformed.
	 */
	private static function segments( string $bytes, int $start, bool $strict ): array {
		$length = strlen( $bytes );

		if ( "\xFF\xD8" !== substr( $bytes, $start, 2 ) ) {
			throw new RuntimeException( 'parse_error' );
		}

		$blocks = array();
		$pos    = $start + 2;
		$scan   = false;

		while ( $pos < $length ) {
			if ( "\xFF" !== $bytes[ $pos ] ) {
				throw new RuntimeException( 'parse_error' );
			}

			// Fill bytes.
			while ( $pos + 1 < $length && "\xFF" === $bytes[ $pos + 1 ] ) {
				++$pos;
			}

			if ( $pos + 1 >= $length ) {
				break;
			}

			$marker = ord( $bytes[ $pos + 1 ] );

			if ( 0xD9 === $marker ) {
				return array(
					'blocks' => $blocks,
					'end'    => $pos + 2,
					'scan'   => $scan,
				);
			}

			if ( 0x01 === $marker || ( $marker >= 0xD0 && $marker <= 0xD7 ) ) {
				$pos += 2;
				continue;
			}

			if ( $pos + 4 > $length ) {
				throw new RuntimeException( 'parse_error' );
			}

			$size    = (int) unpack( 'n', $bytes, $pos + 2 )[1];
			$payload = $pos + 4;
			$end     = $pos + 2 + $size;

			if ( $size < 2 || $end > $length ) {
				throw new RuntimeException( 'parse_error' );
			}

			if ( 0xE1 === $marker || 0xED === $marker ) {
				$block = self::block( $bytes, $marker, $payload, $end - $payload );
				if ( null !== $block ) {
					$blocks[] = $block;
				}
			}

			$pos = $end;

			if ( 0xDA === $marker ) {
				$scan = true;
				$pos  = self::skip_scan( $bytes, $pos );

				if ( ! $strict ) {
					// Embedded images only need their header segments.
					return array(
						'blocks' => $blocks,
						'end'    => $pos,
						'scan'   => true,
					);
				}
			}
		}

		if ( $strict && ! $scan ) {
			throw new RuntimeException( 'parse_error' );
		}

		// Missing EOI (truncated file): the blocks are still known.
		return array(
			'blocks' => $blocks,
			'end'    => $length,
			'scan'   => $scan,
		);
	}

	/**
	 * Classifies an APP1/APP13 segment.
	 *
	 * @since 0.3.0
	 *
	 * @param string $bytes   File content.
	 * @param int    $marker  Marker byte.
	 * @param int    $payload Offset of the payload.
	 * @param int    $size    Length of the payload.
	 * @return array{kind: string, offset: int, length: int}|null
	 */
	private static function block( string $bytes, int $marker, int $payload, int $size ): ?array {
		$headers = 0xE1 === $marker
			? array(
				'exif'         => self::EXIF,
				'xmp'          => self::XMP,
				'xmp_extended' => self::XMP_EXTENDED,
			)
			: array( 'iptc' => self::PHOTOSHOP );

		foreach ( $headers as $kind => $header ) {
			if ( substr( $bytes, $payload, strlen( $header ) ) !== $header ) {
				continue;
			}

			// Extended XMP: GUID (32), full length (4) and offset (4) precede the data.
			$skip = strlen( $header ) + ( 'xmp_extended' === $kind ? 40 : 0 );

			if ( $skip >= $size ) {
				return null;
			}

			return array(
				'kind'   => $kind,
				'offset' => $payload + $skip,
				'length' => $size - $skip,
			);
		}

		return null;
	}

	/**
	 * Skips entropy-coded scan data.
	 *
	 * @since 0.3.0
	 *
	 * @param string $bytes File content.
	 * @param int    $pos   Offset after the SOS segment.
	 * @return int Offset of the next marker.
	 */
	private static function skip_scan( string $bytes, int $pos ): int {
		$length = strlen( $bytes );

		while ( true ) {
			$pos = strpos( $bytes, "\xFF", $pos );

			if ( false === $pos || $pos + 1 >= $length ) {
				return $length;
			}

			$next = ord( $bytes[ $pos + 1 ] );

			// Stuffed byte, restart marker or fill byte: still scan data.
			if ( 0x00 === $next || ( $next >= 0xD0 && $next <= 0xD7 ) || 0xFF === $next ) {
				$pos += ( 0xFF === $next ) ? 1 : 2;
				continue;
			}

			return $pos;
		}
	}
}
