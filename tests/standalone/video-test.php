<?php
/**
 * Tests of the location data removal for videos (MP4, MOV, 3GP, M4V).
 *
 * Standalone, without WordPress: php tests/standalone/video-test.php
 * (composer test). Every test file is built at runtime in a temporary
 * folder (tests/fixtures/movie.php) and deleted afterwards. Coordinates come
 * from the seed printed at the start (HEJ_TESTS_SEED repeats a run).
 *
 * Uses exiftool for a second, independent check if installed. The large
 * video (a sparse file of several hundred MB) runs in a child process with
 * a small memory_limit (tests/standalone/video-large-test.php).
 *
 * @package hej-microblog
 * @since   1.0.0-rc.1
 */

declare(strict_types=1);

// phpcs:disable -- Test script outside of WordPress, never shipped (.distignore).

require __DIR__ . '/bootstrap.php';
require dirname( __DIR__ ) . '/fixtures/images.php';
require dirname( __DIR__ ) . '/fixtures/movie.php';

use HejChris\Microblog\Gps\FileProcessor;
use HejChris\Microblog\Gps\FileReader;
use HejChris\Microblog\Gps\Formats\Movie;
use HejChris\Microblog\Gps\StringReader;

test_start( 'Location data of videos' );

list( $GLOBALS['lat'], $GLOBALS['lng'] )                   = random_coordinates();
list( $GLOBALS['embedded_lat'], $GLOBALS['embedded_lng'] ) = random_coordinates();
$lat = $GLOBALS['lat'];
$lng = $GLOBALS['lng'];

$dir = sys_get_temp_dir() . '/hej-micro-video-test-' . bin2hex( random_bytes( 4 ) );
mkdir( $dir );
$processor = new FileProcessor();
$exiftool  = trim( (string) shell_exec( 'command -v exiftool 2>/dev/null' ) );

if ( '' === $exiftool ) {
	skip( 'exiftool not installed: no independent check of the cleaned videos' );
}

/**
 * Ranges [start, end) of every occurrence of the given values in a file.
 */
function value_ranges( string $bytes, array $values ): array {
	$ranges = array();
	foreach ( $values as $value ) {
		$pos = 0;
		while ( '' !== $value && false !== ( $found = strpos( $bytes, $value, $pos ) ) ) {
			$ranges[] = array( $found, $found + strlen( $value ) );
			$pos      = $found + 1;
		}
	}
	return $ranges;
}

/**
 * Whether exiftool still finds GPS tags (never prints them).
 */
function exiftool_has_gps( string $path ): ?bool {
	global $exiftool;
	if ( '' === $exiftool ) {
		return null;
	}
	$out = (string) shell_exec( escapeshellarg( $exiftool ) . ' -m -q -q -ee -n -s -G1 -api LargeFileSupport=1 ' . escapeshellarg( $path ) . ' 2>/dev/null' );
	return 1 === preg_match( '/(?:GPS(?:Coordinates|Latitude|Longitude|Position)|LocationInformation)[ \t]*:(?![ \t]*\(Binary data)[^\n]*[1-9]/i', $out );
}

/**
 * Whether exiftool can read the file without an error or warning about its structure.
 */
function exiftool_reads( string $path ): ?bool {
	global $exiftool;
	if ( '' === $exiftool ) {
		return null;
	}
	$out = (string) shell_exec( escapeshellarg( $exiftool ) . ' -m -validate -warning -error -s ' . escapeshellarg( $path ) . ' 2>&1' );
	return 0 === preg_match( '/\b(Error|Truncated|Invalid atom|corrupt)/i', $out );
}

/**
 * Writes a video, cleans it and runs the usual checks.
 *
 * @param string   $name     Test name.
 * @param string   $bytes    File content.
 * @param string[] $values   Values with location data (the only bytes that may change).
 * @param string   $source   Expected source.
 * @param bool     $coords   Whether the coordinates must be decoded.
 * @param string   $ext      File extension.
 */
function video_case( string $name, string $bytes, array $values, string $source = 'quicktime', bool $coords = true, string $ext = 'mp4' ): void {
	global $dir, $processor, $lat, $lng;

	section( "Video: {$name}" );
	$path = "{$dir}/" . preg_replace( '/[^a-z0-9]+/', '-', strtolower( $name ) ) . ".{$ext}";
	file_put_contents( $path, $bytes );

	$before = $processor->inspect( $path );
	check( 'video' === $before->format, "format video ({$before->format})" );
	check( $before->has_location(), 'location found' );
	check( array() === $before->errors, 'no errors (' . implode( ',', $before->errors ) . ')' );
	check( in_array( $source, $before->sources, true ), "source {$source} (" . implode( ',', $before->sources ) . ')' );
	if ( $coords ) {
		check( abs( ( $before->gps['latitude'] ?? 999 ) - $lat ) < 0.0001 && abs( ( $before->gps['longitude'] ?? 999 ) - $lng ) < 0.0001, 'coordinates decoded' );
	}

	$result = $processor->strip( $path );
	check( '' === $result['error'] && $result['changed'], 'strip without error (' . $result['error'] . ')' );

	$after_bytes = (string) file_get_contents( $path );
	check( strlen( $after_bytes ) === strlen( $bytes ), 'same file size' );
	check( 0 === diff_outside( $bytes, $after_bytes, value_ranges( $bytes, $values ) ), 'only the location values changed' );
	check( $bytes !== $after_bytes, 'file content changed' );
	check( ! $processor->inspect( $path )->has_location(), 'no location after strip' );
	check( array() === $processor->inspect( $path )->errors, 'no errors after strip' );
	check( '' === Movie::validate( new FileReader( $path ) ), 'box structure valid' );
	check( $before->camera === $processor->inspect( $path )->camera, 'camera data identical' );
	check( array() === glob( "{$dir}/.*.tmp" ), 'no temporary file left' );

	$exif_gps = exiftool_has_gps( $path );
	if ( null !== $exif_gps ) {
		check( false === $exif_gps, 'exiftool: no GPS after strip' );
		check( true === exiftool_reads( $path ), 'exiftool: reads the cleaned file' );
	}

	$again = $processor->strip( $path );
	check( ! $again['changed'] && '' === $again['error'], 'second run changes nothing' );
}

/**
 * Writes a video that must fail; the original must stay untouched.
 */
function failing_case( string $name, string $bytes, string $reason ): void {
	global $dir, $processor;

	section( "Video fails: {$name}" );
	$path = "{$dir}/fail-" . preg_replace( '/[^a-z0-9]+/', '-', strtolower( $name ) ) . '.mp4';
	file_put_contents( $path, $bytes );
	$hash  = md5_file( $path );
	$mtime = filemtime( $path );

	$report = $processor->inspect( $path );
	check( in_array( $reason, $report->errors, true ), "error {$reason} (" . implode( ',', $report->errors ) . ')' );

	$result = $processor->strip( $path );
	check( $reason === $result['error'] && ! $result['changed'], "strip fails with {$reason} (" . $result['error'] . ')' );
	check( md5_file( $path ) === $hash && filemtime( $path ) === $mtime, 'original untouched' );
	check( array() === glob( "{$dir}/.*.tmp" ), 'no temporary file left' );
}

$iso      = mov_iso6709( $lat, $lng, 34.567 );
$xyz      = mov_qt_text( "\xA9xyz", $iso );
$make     = mov_qt_text( "\xA9mak", SAMPLE_MAKE ) . mov_qt_text( "\xA9mod", SAMPLE_MODEL );
$apple    = array(
	array( 'com.apple.quicktime.location.accuracy.horizontal', 1, '14.123456' ),
	array( 'com.apple.quicktime.location.ISO6709', 1, $iso ),
	array( 'com.apple.quicktime.make', 1, SAMPLE_MAKE ),
	array( 'com.apple.quicktime.model', 1, SAMPLE_MODEL ),
	array( 'com.apple.quicktime.creationdate', 1, '2001-02-03T14:30:00+0100' ),
);
$iphone_tracks = array(
	mov_video_trak(),
	mov_sound_trak(),
	mov_trak( 'meta', array( mov_mebx( array( 'com.apple.quicktime.video-orientation' ) ) ) ),
	mov_trak( 'meta', array( mov_mebx( array( 'com.apple.quicktime.detected-face', 'com.apple.quicktime.detected-face.bounds' ) ) ) ),
	mov_trak( 'meta', array( mov_mebx( array( 'com.apple.quicktime.live-photo-info' ) ) ) ),
);

// ---------------------------------------------------------------------------
// Detection.
// ---------------------------------------------------------------------------

section( 'Detection by content' );
foreach ( array( 'isom', 'iso2', 'mp41', 'mp42', 'avc1', 'M4V ', 'qt  ', '3gp4', '3gp5', '3gp6', '3g2a' ) as $brand ) {
	check( 'video' === FileProcessor::detect( mov_ftyp( $brand, array( $brand ) ) . mov_box( 'moov', '' ) ), "brand '{$brand}' is a video" );
}
check( 'video' === FileProcessor::detect( mov_ftyp( 'abcd', array( 'abcd', 'mp42' ) ) ), 'compatible brand mp42 is enough' );
check( 'isobmff' === FileProcessor::detect( mov_ftyp( 'mp42', array( 'mp42', 'heic', 'mif1' ) ) ), 'image brands win over video brands' );
check( 'isobmff' === FileProcessor::detect( mov_ftyp( 'msf1', array( 'msf1', 'iso8', 'mif1' ) ) ), 'HEIF sequence (msf1 with mif1) is an image' );
check( '' === FileProcessor::detect( mov_ftyp( 'M4A ', array( 'M4A ', 'M4B ' ) ) ), 'pure audio (M4A) is not a video' );
check( 'video' === FileProcessor::detect( mov_box( 'wide', '' ) . mov_box( 'mdat', 'x' ) ), 'legacy MOV without ftyp (wide, mdat)' );
check( 'video' === FileProcessor::detect( mov_box( 'moov', mov_mvhd() ) ), 'legacy MOV without ftyp (moov first)' );
check( '' === FileProcessor::detect( "\0\0\0\x08abcd" ), 'unknown first box is not a video' );

// ---------------------------------------------------------------------------
// Every place of location data.
// ---------------------------------------------------------------------------

video_case( 'udta xyz movie level', mov_movie( mov_box( 'udta', $xyz . $make ) ), array( $iso ) );
video_case( 'udta xyz track level', mov_movie( '', array( mov_video_trak( mov_box( 'udta', $xyz ) ), mov_sound_trak() ) ), array( $iso ) );
video_case( 'udta with QuickTime terminator', mov_movie( mov_box( 'udta', $xyz . "\0\0\0\0" ) ), array( $iso ) );

$loci = mov_loci( $lat, $lng, 'Example Place' );
video_case( '3GPP loci', mov_movie( mov_box( 'udta', $loci ) ), array( $loci ), 'quicktime', true, '3gp' );

video_case( 'keys ilst QuickTime meta (iPhone)', mov_movie( mov_keys_meta( $apple ), $iphone_tracks, false, mov_ftyp( 'qt  ', array( 'qt  ' ) ) ), array( $iso, '14.123456' ), 'quicktime', true, 'mov' );
video_case( 'keys ilst ISO meta track level', mov_movie( '', array( mov_video_trak( mov_keys_meta( array( $apple[1] ), true ) ), mov_sound_trak() ) ), array( $iso ) );
video_case( 'keys ilst UTF-16 value', mov_movie( mov_keys_meta( array( array( 'com.apple.quicktime.location.ISO6709', 2, mb_convert_encoding( $iso, 'UTF-16BE', 'UTF-8' ) ) ) ) ), array( mb_convert_encoding( $iso, 'UTF-16BE', 'UTF-8' ) ), 'quicktime', false );
$float_lat = pack( 'E', $lat );
video_case( 'other location key with a float value', mov_movie( mov_keys_meta( array( array( 'com.example.camera.gps.latitude', 24, $float_lat ), array( 'com.example.description', 1, 'Nothing here' ) ) ) ), array( pack( 'N', 24 ) . pack( 'N', 0 ) . $float_lat ), 'quicktime', false );
video_case( 'ilst xyz item (mdir)', mov_movie( mov_box( 'udta', mov_mdir_meta( array( array( "\xA9xyz", 1, $iso ) ) ) ) ), array( $iso ) );

$xmp = mov_xmp( $lat, $lng );
video_case( 'XMP uuid top level', mov_movie() . mov_uuid_xmp( $xmp ), array( substr( $xmp, 0, -1 ) ), 'xmp' );
video_case( 'XMP in udta XMP_', mov_movie( mov_box( 'udta', mov_box( 'XMP_', $xmp ) ) ), array( substr( $xmp, 0, -1 ) ), 'xmp' );
$xmp16 = "\xFF\xFE" . mb_convert_encoding( $xmp, 'UTF-16LE', 'UTF-8' );
video_case( 'XMP UTF-16 in uuid', mov_movie( mov_uuid_xmp( $xmp16 ) ), array( $xmp16 ), 'xmp' );

$fragmented = mov_movie( mov_box( 'mvex', mov_full( 'trex', pack( 'NNNNN', 1, 1, 0, 0, 0 ) ) ) ) . mov_moof( mov_box( 'udta', $xyz ) ) . mov_mdat( 512 ) . mov_moof( '', mov_keys_meta( array( $apple[1] ) ) ) . mov_mdat( 512 );
video_case( 'fragmented moof traf', $fragmented, array( $iso ) );

video_case( 'moov after mdat', mov_movie( mov_box( 'udta', $xyz ), null, true ), array( $iso ) );
video_case( '64-bit mdat size', mov_movie( mov_box( 'udta', $xyz ), null, true, null, '', mov_box64( 'mdat', str_repeat( "\x42", 4096 ) ) ), array( $iso ) );
$size0 = mov_ftyp() . mov_box( 'moov', mov_mvhd() . mov_video_trak() . mov_box( 'udta', $xyz ) ) . pack( 'N', 0 ) . 'mdat' . str_repeat( "\x42", 3000 );
video_case( 'last mdat with size 0', $size0, array( $iso ) );
video_case( 'legacy MOV without ftyp', mov_movie( mov_box( 'udta', $xyz ), null, true, '' ), array( $iso ), 'quicktime', true, 'mov' );

$cover = sample_jpeg();
video_case( 'cover image with EXIF GPS', mov_movie( mov_box( 'udta', mov_mdir_meta( array( array( 'covr', 13, $cover ) ) ) ) ), array_map( static fn( array $r ): string => substr( $cover, $r[0], $r[1] - $r[0] ), metadata_ranges( $cover ) ), 'exif', true );

// ---------------------------------------------------------------------------
// Metadata tracks.
// ---------------------------------------------------------------------------

section( 'mebx without location keys (iPhone)' );
$path = "{$dir}/iphone-clean.mov";
file_put_contents( $path, mov_movie( mov_keys_meta( array( $apple[2], $apple[3] ) ), $iphone_tracks, false, mov_ftyp( 'qt  ', array( 'qt  ' ) ) ) );
$hash   = md5_file( $path );
$report = $processor->inspect( $path );
check( ! $report->has_location() && array() === $report->errors, 'no location, no error (' . implode( ',', $report->errors ) . ')' );
check( SAMPLE_MAKE === ( $report->camera['make'] ?? '' ) && SAMPLE_MODEL === ( $report->camera['camera'] ?? '' ), 'make and model read' );
$result = $processor->strip( $path );
check( '' === $result['error'] && ! $result['changed'] && md5_file( $path ) === $hash, 'file without location stays byte-identical' );
check( array() === glob( "{$dir}/.*.tmp" ), 'no copy made' );

failing_case( 'mebx with location key', mov_movie( '', array( mov_video_trak(), mov_trak( 'meta', array( mov_mebx( array( 'com.apple.quicktime.location.ISO6709' ) ) ) ) ) ), 'location_track' );
failing_case( 'mebx with location key and static location', mov_movie( mov_box( 'udta', $xyz ), array( mov_video_trak(), mov_trak( 'meta', array( mov_mebx( array( 'com.apple.quicktime.location.ISO6709' ) ) ) ) ) ), 'location_track' );
failing_case( 'GoPro gpmd track', mov_movie( '', array( mov_video_trak(), mov_trak( 'meta', array( mov_entry( 'gpmd' ) ) ) ) ), 'location_track' );
failing_case( 'camm track', mov_movie( '', array( mov_video_trak(), mov_trak( 'camm', array( mov_entry( 'camm' ) ) ) ) ), 'location_track' );
failing_case( 'Sony rtmd track', mov_movie( '', array( mov_video_trak(), mov_trak( 'meta', array( mov_entry( 'rtmd' ) ) ) ) ), 'location_track' );
failing_case( 'unknown metadata track', mov_movie( '', array( mov_video_trak(), mov_trak( 'meta', array( mov_entry( 'mett', "\0application/x-unknown\0" ) ) ) ) ), 'unknown_track' );

// ---------------------------------------------------------------------------
// Damaged files.
// ---------------------------------------------------------------------------

$good = mov_movie( mov_box( 'udta', $xyz ) );
failing_case( 'truncated in moov', substr( $good, 0, (int) ( strpos( $good, 'udta' ) + 10 ) ), 'parse_error' );
$wrong = $good;
$moov  = strpos( $wrong, 'moov' ) - 4;
$wrong = substr_replace( $wrong, pack( 'N', unpack( 'N', $wrong, $moov )[1] + 4096 ), $moov, 4 );
failing_case( 'box larger than the file', $wrong, 'parse_error' );
$inner = $good;
$udta  = strpos( $inner, 'udta' ) - 4;
$inner = substr_replace( $inner, pack( 'N', unpack( 'N', $inner, $udta )[1] + 64 ), $udta, 4 );
failing_case( 'child box larger than its parent', $inner, 'parse_error' );
$bad_xyz = $good;
$xyz_at  = strpos( $bad_xyz, "\xA9xyz" ) + 4;
$bad_xyz = substr_replace( $bad_xyz, pack( 'n', 999 ), $xyz_at, 2 );
failing_case( 'text length beyond its box', $bad_xyz, 'parse_error' );
failing_case( 'no moov', mov_ftyp() . mov_mdat(), 'parse_error' );
failing_case( 'box size below its header', mov_ftyp() . pack( 'N', 4 ) . 'moov' . str_repeat( "\0", 32 ), 'parse_error' );

// ---------------------------------------------------------------------------
// Limits (depth, number of boxes, size of the metadata read).
// ---------------------------------------------------------------------------

section( 'Limits' );
$scan = Movie::scan( new StringReader( $good ), 0, strlen( $good ), 'movie', array( 'depth' => 2 ) );
check( in_array( 'limit_exceeded', $scan['report']->errors, true ), 'depth limit: limit_exceeded' );
$scan = Movie::scan( new StringReader( $good ), 0, strlen( $good ), 'movie', array( 'boxes' => 5 ) );
check( in_array( 'limit_exceeded', $scan['report']->errors, true ), 'box limit: limit_exceeded' );
$scan = Movie::scan( new StringReader( $good ), 0, strlen( $good ), 'movie', array( 'block' => 8 ) );
check( in_array( 'limit_exceeded', $scan['report']->errors, true ), 'block size limit: limit_exceeded' );
$scan = Movie::scan( new StringReader( $good ), 0, strlen( $good ), 'movie', array( 'total' => 16 ) );
check( in_array( 'limit_exceeded', $scan['report']->errors, true ), 'total read limit: limit_exceeded' );
$scan = Movie::scan( new StringReader( $good ), 0, strlen( $good ), 'movie' );
check( array() === $scan['report']->errors && $scan['report']->gps_found, 'default limits: no error' );
$many = mov_movie( str_repeat( mov_box( 'free', '' ), 300000 ) );
$path = "{$dir}/many-boxes.mp4";
file_put_contents( $path, $many );
$report = $processor->inspect( $path );
check( in_array( 'limit_exceeded', $report->errors, true ), '300000 boxes in moov: limit_exceeded (' . implode( ',', $report->errors ) . ')' );
$huge_xmp = mov_movie( mov_uuid_xmp( str_repeat( ' ', 17 * 1024 * 1024 ) ) );
$path     = "{$dir}/huge-xmp.mp4";
file_put_contents( $path, $huge_xmp );
$report = $processor->inspect( $path );
check( in_array( 'limit_exceeded', $report->errors, true ), '17 MiB XMP box: limit_exceeded' );
unset( $many, $huge_xmp );

// ---------------------------------------------------------------------------
// Writing.
// ---------------------------------------------------------------------------

section( 'Corrupt temporary file (checks before replacing)' );
$checks = array(
	'truncated' => static function ( string $temp ): void {
		$h = fopen( $temp, 'r+b' );
		ftruncate( $h, (int) ( filesize( $temp ) / 2 ) );
		fclose( $h );
	},
	'byte outside the values changed' => static function ( string $temp ): void {
		$h = fopen( $temp, 'r+b' );
		fseek( $h, filesize( $temp ) - 10 );
		fwrite( $h, 'X' );
		fclose( $h );
	},
	'value written back' => static function ( string $temp ) use ( $iso ): void {
		$bytes = (string) file_get_contents( $temp );
		$at    = strpos( $bytes, "\xA9xyz" ) + 8;
		$h     = fopen( $temp, 'r+b' );
		fseek( $h, $at );
		fwrite( $h, $iso );
		fclose( $h );
	},
);
foreach ( $checks as $label => $corrupt ) {
	$path = "{$dir}/corrupt.mp4";
	file_put_contents( $path, $good );
	$hash   = md5_file( $path );
	$result = ( new FileProcessor( $corrupt ) )->strip( $path );
	check( '' !== $result['error'] && ! $result['changed'], "{$label}: failure reported (" . $result['error'] . ')' );
	check( md5_file( $path ) === $hash, "{$label}: original untouched" );
	check( array() === glob( "{$dir}/.*.tmp" ), "{$label}: no temporary file left" );
}

section( 'Read-only folder' );
$ro = "{$dir}/readonly";
mkdir( $ro );
file_put_contents( "{$ro}/clip.mp4", $good );
chmod( $ro, 0555 );
if ( is_writable( $ro ) ) {
	skip( 'folder stays writable (running as root?)' );
} else {
	$result = $processor->strip( "{$ro}/clip.mp4" );
	check( 'write_failed' === $result['error'] && ! $result['changed'], 'write_failed (' . $result['error'] . ')' );
	check( (string) file_get_contents( "{$ro}/clip.mp4" ) === $good, 'original untouched' );
}
chmod( $ro, 0755 );

// ---------------------------------------------------------------------------
// Large video (sparse file) with a small memory_limit.
// ---------------------------------------------------------------------------

section( 'Large video (sparse file, memory_limit 32M)' );
foreach ( array( 'moov-first', 'moov-last' ) as $layout ) {
	$cmd = escapeshellarg( PHP_BINARY ) . ' -d memory_limit=32M ' . escapeshellarg( __DIR__ . '/video-large-test.php' ) . ' ' . escapeshellarg( $dir ) . ' ' . $layout . ' 400 2>&1';
	$out = (string) shell_exec( 'HEJ_TESTS_SEED=' . test_seed() . ' ' . $cmd );
	$res = json_decode( trim( (string) strrchr( "\n" . trim( $out ), "\n" ) ), true );
	if ( ! is_array( $res ) ) {
		fail( "{$layout}: child process failed: " . substr( $out, 0, 500 ) );
		continue;
	}
	if ( ! empty( $res['skip'] ) ) {
		skip( "{$layout}: " . $res['skip'] );
		continue;
	}
	check( true === $res['found'], "{$layout}: location found in " . $res['size_mb'] . ' MB' );
	check( '' === $res['error'] && true === $res['changed'], "{$layout}: strip without error (" . $res['error'] . ')' );
	check( true === $res['clean'], "{$layout}: no location after strip" );
	check( true === $res['same_size'], "{$layout}: same file size" );
	check( true === $res['tail_same'], "{$layout}: data after the values unchanged" );
	fwrite( STDOUT, sprintf( "  info %s: peak memory %.1f MB, %.1f s\n", $layout, $res['peak'] / 1048576, $res['seconds'] ) );
	$GLOBALS['large_peak'][ $layout ] = $res['peak'];
}

remove_dir( $dir );

test_finish();
