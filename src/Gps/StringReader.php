<?php
/**
 * Reader over a string in memory.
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
 * String reader.
 *
 * @since 1.0.0-rc.1
 */
final class StringReader implements Reader {

	/**
	 * The bytes.
	 *
	 * @since 1.0.0-rc.1
	 * @var string
	 */
	private string $bytes;

	/**
	 * Constructor.
	 *
	 * @since 1.0.0-rc.1
	 *
	 * @param string $bytes Data.
	 */
	public function __construct( string $bytes ) {
		$this->bytes = $bytes;
	}

	/**
	 * Total length in bytes.
	 *
	 * @since 1.0.0-rc.1
	 *
	 * @return int
	 */
	public function size(): int {
		return strlen( $this->bytes );
	}

	/**
	 * Reads a range.
	 *
	 * @since 1.0.0-rc.1
	 *
	 * @param int $offset Start.
	 * @param int $length Number of bytes.
	 * @return string
	 * @throws RuntimeException If the range is outside of the data.
	 */
	public function read( int $offset, int $length ): string {
		if ( $offset < 0 || $length < 0 || $offset + $length > strlen( $this->bytes ) ) {
			throw new RuntimeException( 'parse_error' );
		}

		return substr( $this->bytes, $offset, $length );
	}
}
