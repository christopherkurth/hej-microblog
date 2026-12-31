<?php
/**
 * Shared handling of the metadata blocks (EXIF, XMP, IPTC) for all containers.
 *
 * @package hej-microblog
 * @since   0.3.0
 */

declare(strict_types=1);

namespace HejChris\HejMicroblog\Gps;

use RuntimeException;

defined( 'ABSPATH' ) || exit;

/**
 * Reads and strips one metadata block and records the result in a report.
 *
 * @since 0.3.0
 */
final class Blocks {

	/**
	 * Reads a TIFF (EXIF) block into the report.
	 *
	 * @since 0.3.0
	 *
	 * @param Report $report Report.
	 * @param string $tiff   TIFF block.
	 * @return void
	 */
	public static function read_exif( Report $report, string $tiff ): void {
		try {
			$report->merge( Tiff::read( $tiff ), 'exif' );
		} catch ( RuntimeException $e ) {
			$report->add_error( 'parse_error' );
		}
	}

	/**
	 * Reads an XMP packet into the report.
	 *
	 * @since 0.3.0
	 * @since 1.0.0-rc.1 Records xmp_encoding if a UTF-16/UTF-32 packet cannot be decoded.
	 *
	 * @param Report $report Report.
	 * @param string $xml    XMP packet.
	 * @return void
	 */
	public static function read_xmp( Report $report, string $xml ): void {
		$values = Xmp::read( $xml );

		if ( isset( $values['error'] ) ) {
			$report->add_error( $values['error'] );
		}

		$report->merge( $values, 'xmp' );
	}

	/**
	 * Reads extended XMP: location data there cannot be removed in place.
	 *
	 * @since 0.3.0
	 *
	 * @param Report $report Report.
	 * @param string $xml    Concatenated extended XMP.
	 * @return void
	 */
	public static function read_extended_xmp( Report $report, string $xml ): void {
		$values = Xmp::read( $xml );

		if ( $values['gps_found'] || $values['place_found'] ) {
			$report->merge( $values, 'xmp-extended' );
			$report->add_error( 'extended_xmp' );
		}
	}

	/**
	 * Reads Photoshop image resources (IPTC-IIM) into the report.
	 *
	 * @since 0.3.0
	 *
	 * @param Report $report    Report.
	 * @param string $resources Image resource blocks.
	 * @return void
	 */
	public static function read_iptc( Report $report, string $resources ): void {
		$report->merge( Iptc::read( $resources ), 'iptc' );
	}

	/**
	 * Strips a block and makes sure its length stays.
	 *
	 * @since 0.3.0
	 *
	 * @param string $kind  exif, xmp or iptc.
	 * @param string $block Block content.
	 * @return string
	 * @throws RuntimeException If the block cannot be processed.
	 */
	public static function strip( string $kind, string $block ): string {
		$stripped = match ( $kind ) {
			'exif'  => Tiff::strip( $block ),
			'xmp'   => Xmp::strip( $block ),
			'iptc'  => Iptc::strip( $block ),
			default => $block,
		};

		if ( strlen( $stripped ) !== strlen( $block ) ) {
			throw new RuntimeException( 'length_changed' );
		}

		return $stripped;
	}
}
