<?php
/**
 * Random access to the bytes of a file or a string.
 *
 * The box parsers read through this interface, so a video is never loaded
 * into memory as a whole: FileReader seeks, StringReader serves images that
 * are already in memory.
 *
 * Plain PHP without WordPress functions, so it can be tested on its own.
 *
 * @package hej-microblog
 * @since   1.0.0-rc.1
 */

declare(strict_types=1);

namespace HejChris\HejMicroblog\Gps;

use RuntimeException;

defined( 'ABSPATH' ) || exit;

/**
 * Byte source.
 *
 * @since 1.0.0-rc.1
 */
interface Reader {

	/**
	 * Total length in bytes.
	 *
	 * @since 1.0.0-rc.1
	 *
	 * @return int
	 */
	public function size(): int;

	/**
	 * Reads a range.
	 *
	 * @since 1.0.0-rc.1
	 *
	 * @param int $offset Start.
	 * @param int $length Number of bytes.
	 * @return string Exactly $length bytes.
	 * @throws RuntimeException With the reason code parse_error if the range is outside of the data.
	 */
	public function read( int $offset, int $length ): string;
}
