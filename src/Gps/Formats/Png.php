<?php
/**
 * PNG container: chunks eXIf, iTXt XMP and the "Raw profile type" text chunks of ImageMagick.
 *
 * PNG chunks carry no offsets to each other, so a changed chunk is written
 * with a new length and CRC. Image chunks (IHDR, IDAT …) are copied
 * unchanged.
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
 * PNG parser.
 *
 * @since 0.3.0
 */
final class Png implements Container {

	/**
	 * PNG signature.
	 *
	 * @since 0.3.0
	 * @var string
	 */
	public const string SIGNATURE = "\x89PNG\r\n\x1A\n";

	/**
	 * Keyword of the XMP iTXt chunk.
	 *
	 * @since 0.3.0
	 * @var string
	 */
	private const string XMP_KEYWORD = 'XML:com.adobe.xmp';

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
		$report->format = 'png';

		try {
			$chunks = self::chunks( $bytes );
		} catch ( RuntimeException $e ) {
			$report->add_error( 'parse_error' );
			return $report;
		}

		foreach ( $chunks as $chunk ) {
			$block = self::decode( $chunk );

			if ( null === $block ) {
				continue;
			}

			if ( '' === $block['kind'] ) {
				$report->add_error( 'parse_error' );
				continue;
			}

			match ( $block['kind'] ) {
				'exif'  => Blocks::read_exif( $report, $block['content'] ),
				'xmp'   => Blocks::read_xmp( $report, $block['content'] ),
				'iptc'  => Blocks::read_iptc( $report, $block['content'] ),
				default => null,
			};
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
		$out = self::SIGNATURE;

		foreach ( self::chunks( $bytes ) as $chunk ) {
			$block = self::decode( $chunk );

			if ( null === $block ) {
				$out .= self::encode_chunk( $chunk['type'], $chunk['data'] );
				continue;
			}

			if ( '' === $block['kind'] ) {
				throw new RuntimeException( 'parse_error' );
			}

			$stripped = Blocks::strip( $block['kind'], $block['content'] );
			$data     = $stripped === $block['content'] ? $chunk['data'] : self::encode( $chunk, $block, $stripped );
			$out     .= self::encode_chunk( $chunk['type'], $data );
		}

		return $out;
	}

	/**
	 * Checks signature, chunk CRCs, IHDR first and IEND last.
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

		$first = $chunks[0]['type'] ?? '';
		$last  = $chunks[ count( $chunks ) - 1 ]['type'] ?? '';

		return ( 'IHDR' === $first && 'IEND' === $last ) ? '' : 'validation_failed';
	}

	/**
	 * Lists the chunks; checks length and CRC of each.
	 *
	 * @since 0.3.0
	 *
	 * @param string $bytes File content.
	 * @return array<int, array{type: string, data: string}>
	 * @throws RuntimeException If invalid.
	 */
	private static function chunks( string $bytes ): array {
		if ( self::SIGNATURE !== substr( $bytes, 0, 8 ) ) {
			throw new RuntimeException( 'parse_error' );
		}

		$length = strlen( $bytes );
		$pos    = 8;
		$chunks = array();

		while ( $pos < $length ) {
			if ( $pos + 12 > $length ) {
				throw new RuntimeException( 'parse_error' );
			}

			$size = (int) unpack( 'N', $bytes, $pos )[1];
			$type = substr( $bytes, $pos + 4, 4 );

			if ( $pos + 12 + $size > $length ) {
				throw new RuntimeException( 'parse_error' );
			}

			$data = substr( $bytes, $pos + 8, $size );
			$crc  = (int) unpack( 'N', $bytes, $pos + 8 + $size )[1];

			if ( crc32( $type . $data ) !== $crc ) {
				throw new RuntimeException( 'parse_error' );
			}

			$chunks[] = array(
				'type' => $type,
				'data' => $data,
			);

			$pos += 12 + $size;

			if ( 'IEND' === $type ) {
				break;
			}
		}

		return $chunks;
	}

	/**
	 * Extracts a metadata block from a chunk.
	 *
	 * @since 0.3.0
	 *
	 * @param array{type: string, data: string} $chunk Chunk.
	 * @return array{kind: string, content: string, format: string, keyword?: string, header?: string}|null Null if no metadata chunk, kind '' if unreadable.
	 */
	private static function decode( array $chunk ): ?array {
		if ( 'eXIf' === $chunk['type'] ) {
			return array(
				'kind'    => 'exif',
				'content' => $chunk['data'],
				'format'  => 'exif',
			);
		}

		if ( ! in_array( $chunk['type'], array( 'iTXt', 'tEXt', 'zTXt' ), true ) ) {
			return null;
		}

		$nul = strpos( $chunk['data'], "\0" );

		if ( false === $nul ) {
			return null;
		}

		$keyword = substr( $chunk['data'], 0, $nul );
		$rest    = substr( $chunk['data'], $nul + 1 );

		if ( 'iTXt' === $chunk['type'] ) {
			if ( self::XMP_KEYWORD !== $keyword || strlen( $rest ) < 2 ) {
				return null;
			}

			$compressed = "\x01" === $rest[0];
			$parts      = explode( "\0", substr( $rest, 2 ), 3 );

			if ( 3 !== count( $parts ) ) {
				return array(
					'kind'    => '',
					'content' => '',
					'format'  => '',
				);
			}

			$text = $compressed ? self::inflate( $parts[2] ) : $parts[2];

			return array(
				'kind'    => null === $text ? '' : 'xmp',
				'content' => (string) $text,
				'format'  => $compressed ? 'itxt_z' : 'itxt',
				'header'  => substr( $chunk['data'], 0, $nul + 3 ) . $parts[0] . "\0" . $parts[1] . "\0",
			);
		}

		// ImageMagick: "Raw profile type exif|xmp|iptc|app1", hex encoded.
		if ( ! preg_match( '/^Raw profile type (exif|xmp|iptc|app1)$/i', $keyword, $match ) ) {
			return null;
		}

		$text = 'zTXt' === $chunk['type'] ? self::inflate( substr( $rest, 1 ) ) : $rest;

		if ( null === $text || ! preg_match( '/^\s*\S+\s+(\d+)\s+([0-9a-fA-F\s]+)$/', $text, $raw ) ) {
			return array(
				'kind'    => '',
				'content' => '',
				'format'  => '',
			);
		}

		$binary = (string) hex2bin( (string) preg_replace( '/\s+/', '', $raw[2] ) );
		$name   = strtolower( $match[1] );
		$kind   = match ( $name ) {
			'xmp'   => 'xmp',
			'iptc'  => 'iptc',
			default => 'exif',
		};
		$prefix = '';

		if ( 'exif' === $kind && str_starts_with( $binary, "Exif\0\0" ) ) {
			$prefix = "Exif\0\0";
		} elseif ( 'iptc' === $kind && str_starts_with( $binary, "Photoshop 3.0\0" ) ) {
			$prefix = "Photoshop 3.0\0";
		}

		return array(
			'kind'    => $kind,
			'content' => substr( $binary, strlen( $prefix ) ),
			'format'  => 'zTXt' === $chunk['type'] ? 'raw_z' : 'raw',
			'keyword' => $keyword,
			'header'  => $prefix,
		);
	}

	/**
	 * Builds the data of a chunk with the stripped block.
	 *
	 * @since 0.3.0
	 *
	 * @param array{type: string, data: string} $chunk    Original chunk.
	 * @param array<string, string>             $block    Decoded block.
	 * @param string                            $stripped Stripped block content.
	 * @return string
	 * @throws RuntimeException If compression fails.
	 */
	private static function encode( array $chunk, array $block, string $stripped ): string {
		switch ( $block['format'] ) {
			case 'exif':
			case 'itxt':
				return 'exif' === $block['format'] ? $stripped : $block['header'] . $stripped;

			case 'itxt_z':
				return $block['header'] . self::deflate( $stripped );

			default:
				$binary = $block['header'] . $stripped;
				$text   = "\n" . strtolower( substr( $block['keyword'], strlen( 'Raw profile type ' ) ) ) . "\n" . sprintf( '%8d', strlen( $binary ) ) . "\n" . chunk_split( bin2hex( $binary ), 72, "\n" );

				if ( 'raw_z' === $block['format'] ) {
					return $block['keyword'] . "\0\0" . self::deflate( $text );
				}

				return $block['keyword'] . "\0" . $text;
		}
	}

	/**
	 * Encodes a chunk with length and CRC.
	 *
	 * @since 0.3.0
	 *
	 * @param string $type Chunk type.
	 * @param string $data Chunk data.
	 * @return string
	 */
	private static function encode_chunk( string $type, string $data ): string {
		return pack( 'N', strlen( $data ) ) . $type . $data . pack( 'N', crc32( $type . $data ) );
	}

	/**
	 * Decompresses zlib data.
	 *
	 * @since 0.3.0
	 *
	 * @param string $data Compressed data.
	 * @return string|null Null on error or without zlib.
	 */
	private static function inflate( string $data ): ?string {
		if ( ! function_exists( 'gzuncompress' ) ) {
			return null;
		}

		$text = @gzuncompress( $data ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Invalid data is reported as parse error.

		return false === $text ? null : $text;
	}

	/**
	 * Compresses with zlib.
	 *
	 * @since 0.3.0
	 *
	 * @param string $text Data.
	 * @return string
	 * @throws RuntimeException Without zlib.
	 */
	private static function deflate( string $text ): string {
		if ( ! function_exists( 'gzcompress' ) ) {
			throw new RuntimeException( 'parse_error' );
		}

		return (string) gzcompress( $text, 9 );
	}
}
