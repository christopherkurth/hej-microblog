<?php
/**
 * WebP container (RIFF): chunks "EXIF" and "XMP ".
 *
 * Chunks are changed in place with the same length, image chunks are never
 * touched.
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
 * WebP parser.
 *
 * @since 0.3.0
 */
final class Webp implements Container {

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
		$report->format = 'webp';

		try {
			$blocks = self::blocks( $bytes );
		} catch ( RuntimeException $e ) {
			$report->add_error( 'parse_error' );
			return $report;
		}

		foreach ( $blocks as $block ) {
			$content = substr( $bytes, $block['offset'], $block['length'] );

			if ( 'exif' === $block['kind'] ) {
				Blocks::read_exif( $report, $content );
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
			$content  = substr( $bytes, $block['offset'], $block['length'] );
			$stripped = Blocks::strip( $block['kind'], $content );

			if ( $stripped !== $content ) {
				$bytes = substr_replace( $bytes, $stripped, $block['offset'], $block['length'] );
			}
		}

		return $bytes;
	}

	/**
	 * Checks the chunk structure and the presence of image data.
	 *
	 * @since 0.3.0
	 *
	 * @param string $bytes File content.
	 * @return string '' if valid.
	 */
	public static function validate( string $bytes ): string {
		try {
			$chunks = self::chunks( $bytes );
		} catch ( RuntimeException $e ) {
			return 'validation_failed';
		}

		foreach ( $chunks as $chunk ) {
			if ( in_array( $chunk['type'], array( 'VP8 ', 'VP8L', 'ANMF' ), true ) ) {
				return '';
			}
		}

		return 'validation_failed';
	}

	/**
	 * Lists the metadata chunks.
	 *
	 * @since 0.3.0
	 *
	 * @param string $bytes File content.
	 * @return array<int, array{kind: string, offset: int, length: int}>
	 * @throws RuntimeException If the structure is invalid.
	 */
	private static function blocks( string $bytes ): array {
		$blocks = array();

		foreach ( self::chunks( $bytes ) as $chunk ) {
			if ( 'EXIF' === $chunk['type'] ) {
				// Some writers keep the JPEG header "Exif\0\0".
				$skip     = "Exif\0\0" === substr( $bytes, $chunk['data'], 6 ) ? 6 : 0;
				$blocks[] = array(
					'kind'   => 'exif',
					'offset' => $chunk['data'] + $skip,
					'length' => $chunk['size'] - $skip,
				);
			} elseif ( 'XMP ' === $chunk['type'] ) {
				$blocks[] = array(
					'kind'   => 'xmp',
					'offset' => $chunk['data'],
					'length' => $chunk['size'],
				);
			}
		}

		return $blocks;
	}

	/**
	 * Lists the chunks; they must fill the RIFF size exactly.
	 *
	 * @since 0.3.0
	 *
	 * @param string $bytes File content.
	 * @return array<int, array{type: string, data: int, size: int}>
	 * @throws RuntimeException If invalid.
	 */
	private static function chunks( string $bytes ): array {
		$length = strlen( $bytes );

		if ( $length < 12 || 'RIFF' !== substr( $bytes, 0, 4 ) || 'WEBP' !== substr( $bytes, 8, 4 ) ) {
			throw new RuntimeException( 'parse_error' );
		}

		$end = 8 + (int) unpack( 'V', $bytes, 4 )[1];

		if ( $end > $length ) {
			throw new RuntimeException( 'parse_error' );
		}

		$chunks = array();
		$pos    = 12;

		while ( $pos < $end ) {
			if ( $pos + 8 > $end ) {
				throw new RuntimeException( 'parse_error' );
			}

			$size = (int) unpack( 'V', $bytes, $pos + 4 )[1];
			$data = $pos + 8;

			if ( $data + $size > $end ) {
				throw new RuntimeException( 'parse_error' );
			}

			$chunks[] = array(
				'type' => substr( $bytes, $pos, 4 ),
				'data' => $data,
				'size' => $size,
			);

			$pos = $data + $size + ( $size % 2 );
		}

		return $chunks;
	}
}
