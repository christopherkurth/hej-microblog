<?php
/**
 * Child process of video-test.php: cleans a large sparse video with a small
 * memory_limit and prints the result as JSON (last line).
 *
 * Usage: php -d memory_limit=32M video-large-test.php <dir> <layout> <size in MB>
 *
 * Layouts: moov-first, moov-last (brand mp42), unknown-brand (only the brand
 * pana, moov last), unknown-no-moov (brand pana, no moov), unknown-format
 * (no ftyp at all). The last two must fail with unsupported_format without
 * the file being loaded.
 *
 * @package hej-microblog
 * @since   1.0.0-rc.1
 */

declare(strict_types=1);

// phpcs:disable -- Test script outside of WordPress, never shipped (.distignore).

require __DIR__ . '/bootstrap.php';
require dirname( __DIR__ ) . '/fixtures/movie.php';

use HejChris\HejMicroblog\Gps\FileProcessor;

$dir    = (string) ( $argv[1] ?? '' );
$layout = (string) ( $argv[2] ?? 'moov-last' );
$mb     = max( 1, (int) ( $argv[3] ?? 400 ) );

if ( ! is_dir( $dir ) ) {
	echo wp_json( array( 'skip' => 'no folder' ) ), "\n";
	exit( 0 );
}

function wp_json( array $data ): string {
	return (string) json_encode( $data );
}

$free = @disk_free_space( $dir );
if ( false !== $free && $free < 3 * $mb * 1048576 ) {
	echo wp_json( array( 'skip' => 'not enough free disk space for ' . ( 2 * $mb ) . ' MB' ) ), "\n";
	exit( 0 );
}

list( $lat, $lng ) = random_coordinates();
$iso  = mov_iso6709( $lat, $lng );
$moov = mov_box( 'moov', mov_mvhd() . mov_video_trak() . mov_box( 'udta', mov_qt_text( "\xA9xyz", $iso ) ) );
$ftyp = mov_ftyp( 'mp42', array( 'mp42', 'isom' ) );
if ( str_starts_with( $layout, 'unknown-' ) ) {
	$ftyp = 'unknown-format' === $layout ? mov_box( 'abcd', str_repeat( "\0", 8 ) ) : mov_ftyp( 'pana', array( 'pana' ) );
	$moov = 'unknown-brand' === $layout ? $moov : mov_box( 'udta', mov_qt_text( "\xA9xyz", $iso ) );
}
$size = $mb * 1048576;
$path = "{$dir}/large-{$layout}.mp4";

// mdat with a 64-bit size and no data written: a sparse file on most file systems.
$h = fopen( $path, 'w+b' );
fwrite( $h, $ftyp );
if ( 'moov-first' === $layout ) {
	fwrite( $h, $moov );
}
$mdat_start = ftell( $h );
$mdat_size  = $size - $mdat_start - ( 'moov-first' !== $layout ? strlen( $moov ) : 0 );
fwrite( $h, pack( 'N', 1 ) . 'mdat' . pack( 'NN', intdiv( $mdat_size, 4294967296 ), $mdat_size % 4294967296 ) );
fseek( $h, $mdat_start + $mdat_size - 16 );
fwrite( $h, 'END-OF-MEDIA-DAT' );
if ( 'moov-first' !== $layout ) {
	fwrite( $h, $moov );
}
fclose( $h );

$tail_of = static function ( string $file ): string {
	$h = fopen( $file, 'rb' );
	fseek( $h, -65536, SEEK_END );
	$data = (string) fread( $h, 65536 );
	fclose( $h );
	// The value itself becomes spaces of the same length; everything else must stay.
	return str_replace( $GLOBALS['iso'] ?? '', str_repeat( ' ', strlen( $GLOBALS['iso'] ?? '' ) ), $data );
};
$GLOBALS['iso'] = $iso;
$tail_before    = $tail_of( $path );
$size_before    = filesize( $path );

$start     = microtime( true );
$processor = new FileProcessor();
$before    = $processor->inspect( $path );
$result    = $processor->strip( $path );
clearstatcache();
$after = $processor->inspect( $path );

$tail_after = $tail_of( $path );
$out        = array(
	'size_mb'   => round( $size_before / 1048576 ),
	'found'     => $before->has_location(),
	'error'     => $result['error'],
	'changed'   => $result['changed'],
	'format'    => $before->format,
	'errors'    => implode( ',', $before->errors ),
	'clean'     => ! $after->has_location() && array() === $after->errors,
	'same_size' => filesize( $path ) === $size_before,
	'tail_same' => $tail_before === $tail_after,
	'peak'      => memory_get_peak_usage( true ),
	'seconds'   => round( microtime( true ) - $start, 2 ),
);
unlink( $path );
echo wp_json( $out ), "\n";
