<?php
/**
 * Reader over a file: seeks and reads only the requested ranges.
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
 * File reader.
 *
 * @since 1.0.0-rc.1
 */
final class FileReader implements Reader {

	/**
	 * Open file handle.
	 *
	 * @since 1.0.0-rc.1
	 * @var resource
	 */
	private $handle;

	/**
	 * File size.
	 *
	 * @since 1.0.0-rc.1
	 * @var int
	 */
	private int $size;

	/**
	 * Opens a file.
	 *
	 * @since 1.0.0-rc.1
	 *
	 * @param string $path Path.
	 * @throws RuntimeException With the reason code unreadable.
	 */
	public function __construct( string $path ) {
		// Plain PHP library, also used outside of WordPress (tests): no WP_Filesystem.
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen, WordPress.PHP.NoSilencedErrors.Discouraged
		$handle = is_file( $path ) ? @fopen( $path, 'rb' ) : false;

		if ( false === $handle ) {
			throw new RuntimeException( 'unreadable' );
		}

		$stat = fstat( $handle );

		if ( false === $stat ) {
			fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Plain PHP library.
			throw new RuntimeException( 'unreadable' );
		}

		$this->handle = $handle;
		$this->size   = (int) $stat['size'];
	}

	/**
	 * Closes the file.
	 *
	 * @since 1.0.0-rc.1
	 */
	public function __destruct() {
		if ( is_resource( $this->handle ) ) {
			fclose( $this->handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Plain PHP library.
		}
	}

	/**
	 * Total length in bytes.
	 *
	 * @since 1.0.0-rc.1
	 *
	 * @return int
	 */
	public function size(): int {
		return $this->size;
	}

	/**
	 * Reads a range.
	 *
	 * @since 1.0.0-rc.1
	 *
	 * @param int $offset Start.
	 * @param int $length Number of bytes.
	 * @return string
	 * @throws RuntimeException If the range is outside of the file or cannot be read.
	 */
	public function read( int $offset, int $length ): string {
		if ( $offset < 0 || $length < 0 || $offset + $length > $this->size ) {
			throw new RuntimeException( 'parse_error' );
		}

		if ( 0 === $length ) {
			return '';
		}

		if ( 0 !== fseek( $this->handle, $offset ) ) {
			throw new RuntimeException( 'unreadable' );
		}

		$data = '';
		$left = $length;

		while ( $left > 0 ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread -- Plain PHP library.
			$chunk = fread( $this->handle, $left );

			if ( false === $chunk || '' === $chunk ) {
				throw new RuntimeException( 'unreadable' );
			}

			$data .= $chunk;
			$left -= strlen( $chunk );
		}

		return $data;
	}
}
