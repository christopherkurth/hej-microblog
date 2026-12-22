<?php
/**
 * Shared setup of the standalone tests (no WordPress): autoloader, check
 * functions, seeded random values and the summary with all skipped checks.
 *
 * Random values come from one seed: printed at the start, set with the
 * environment variable HEJ_TESTS_SEED to repeat a run exactly.
 *
 * @package hej-microblog
 * @since   1.0.0-rc.1
 */

declare(strict_types=1);

// phpcs:disable -- Test script outside of WordPress, never shipped (.distignore).

if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', __DIR__ . '/' );
}
if ( ! defined( 'HEJ_MICROBLOG_TEST_SRC' ) ) {
	define( 'HEJ_MICROBLOG_TEST_SRC', dirname( __DIR__, 2 ) . '/src/' );
}

spl_autoload_register(
	static function ( string $class_name ): void {
		$prefix = 'HejChris\\Microblog\\';
		if ( str_starts_with( $class_name, $prefix ) ) {
			$file = HEJ_MICROBLOG_TEST_SRC . str_replace( '\\', '/', substr( $class_name, strlen( $prefix ) ) ) . '.php';
			if ( is_readable( $file ) ) {
				require_once $file;
			}
		}
	}
);

error_reporting( E_ALL );
set_error_handler(
	static function ( int $errno, string $message, string $file, int $line ): bool {
		// Deprecations and warnings of the plugin are test failures, unless silenced on purpose (@).
		if ( str_starts_with( $file, HEJ_MICROBLOG_TEST_SRC ) && 0 !== ( error_reporting() & $errno ) ) {
			fail( sprintf( 'PHP error %d in %s:%d: %s', $errno, basename( $file ), $line, $message ) );
		}
		return false;
	}
);

$GLOBALS['failures'] = 0;
$GLOBALS['passes']   = 0;
$GLOBALS['skips']    = array();
$GLOBALS['section']  = '';

/**
 * The seed of this run: HEJ_TESTS_SEED or a new one.
 */
function test_seed(): int {
	static $seed = null;
	if ( null === $seed ) {
		$env  = getenv( 'HEJ_TESTS_SEED' );
		$seed = ( false !== $env && '' !== $env && is_numeric( $env ) ) ? (int) $env : random_int( 1, 2147483647 );
	}
	return $seed;
}

/**
 * Seeded generator, independent of mt_srand() calls elsewhere.
 */
function test_random(): \Random\Randomizer {
	static $random = null;
	if ( null === $random ) {
		$random = new \Random\Randomizer( new \Random\Engine\Mt19937( test_seed() ) );
	}
	return $random;
}

function test_int( int $min, int $max ): int {
	return test_random()->getInt( $min, $max );
}

function fail( string $message ): void {
	++$GLOBALS['failures'];
	fwrite( STDOUT, "  \033[31mFAIL\033[0m {$message}\n" );
}

function check( bool $condition, string $message ): void {
	if ( $condition ) {
		++$GLOBALS['passes'];
		return;
	}
	fail( $message );
}

function section( string $title ): void {
	$GLOBALS['section'] = $title;
	fwrite( STDOUT, "\n{$title}\n" );
}

function skip( string $message ): void {
	$GLOBALS['skips'][] = ( '' === $GLOBALS['section'] ? '' : $GLOBALS['section'] . ': ' ) . $message;
	fwrite( STDOUT, "  \033[33mSKIP\033[0m {$message}\n" );
}

/**
 * Prints the seed (call once at the start).
 */
function test_start( string $name ): void {
	fwrite( STDOUT, sprintf( "%s – seed %d (repeat with HEJ_TESTS_SEED=%d)\n", $name, test_seed(), test_seed() ) );
}

/**
 * Prints the summary with every skipped check and exits.
 */
function test_finish(): never {
	if ( array() !== $GLOBALS['skips'] ) {
		fwrite( STDOUT, sprintf( "\nSkipped (%d):\n", count( $GLOBALS['skips'] ) ) );
		foreach ( $GLOBALS['skips'] as $skip ) {
			fwrite( STDOUT, "  - {$skip}\n" );
		}
	}
	fwrite( STDOUT, sprintf( "\n%d passed, %d failed, %d skipped (seed %d)\n", $GLOBALS['passes'], $GLOBALS['failures'], count( $GLOBALS['skips'] ), test_seed() ) );
	exit( $GLOBALS['failures'] > 0 ? 1 : 0 );
}

/**
 * Random coordinates with four decimals, drawn from the seed.
 *
 * @return array{0: float, 1: float} Latitude, longitude.
 */
function random_coordinates(): array {
	return array( test_int( -600000, 600000 ) / 10000, test_int( -1700000, 1700000 ) / 10000 );
}

/**
 * Deletes a temporary test folder with all files, hidden ones included.
 */
function remove_dir( string $dir ): void {
	if ( ! is_dir( $dir ) ) {
		return;
	}
	foreach ( (array) scandir( $dir ) as $entry ) {
		if ( '.' === $entry || '..' === $entry ) {
			continue;
		}
		$path = $dir . '/' . $entry;
		is_dir( $path ) ? remove_dir( $path ) : unlink( $path );
	}
	rmdir( $dir );
}
