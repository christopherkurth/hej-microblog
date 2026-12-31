<?php
/**
 * Common interface of the image container parsers.
 *
 * @package hej-microblog
 * @since   0.3.0
 */

declare(strict_types=1);

namespace HejChris\HejMicroblog\Gps\Formats;

use HejChris\HejMicroblog\Gps\Report;
use RuntimeException;

defined( 'ABSPATH' ) || exit;

/**
 * Reads, removes and validates the metadata blocks of one container format.
 *
 * @since 0.3.0
 */
interface Container {

	/**
	 * Reads the location and camera data of all metadata blocks.
	 *
	 * @since 0.3.0
	 *
	 * @param string $bytes File content.
	 * @return Report
	 */
	public static function inspect( string $bytes ): Report;

	/**
	 * Removes the location data of all metadata blocks.
	 *
	 * @since 0.3.0
	 *
	 * @param string $bytes File content.
	 * @return string New file content.
	 * @throws RuntimeException If the file cannot be processed (message = reason code).
	 */
	public static function strip( string $bytes ): string;

	/**
	 * Checks the structure of a file.
	 *
	 * @since 0.3.0
	 *
	 * @param string $bytes File content.
	 * @return string '' if valid, otherwise a reason code.
	 */
	public static function validate( string $bytes ): string;
}
