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

use HejChris\HejMicroblog\Gps\FileProcessor;
use HejChris\HejMicroblog\Gps\FileReader;
use HejChris\HejMicroblog\Gps\Formats\Movie;
use HejChris\HejMicroblog\Gps\StringReader;

test_start( 'Location data of videos' );

list( $GLOBALS['lat'], $GLOBALS['lng'] )                   = random_coordinates();
list( $GLOBALS['embedded_lat'], $GLOBALS['embedded_lng'] ) = random_coordinates();
$lat = $GLOBALS['lat'];
$lng = $GLOBALS['lng'];

$dir = sys_get_temp_dir() . '/hej-microblog-video-test-' . bin2hex( random_bytes( 4 ) );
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

section( 'ftyp without a known brand' );
$pana = mov_movie( mov_box( 'udta', $xyz ), null, true, mov_ftyp( 'pana', array( 'pana' ) ) );
check( '' === FileProcessor::detect( $pana ), 'brand pana alone is not detected as a video' );
$path = "{$dir}/unknown-brand.mp4";
file_put_contents( $path, $pana );
$report = $processor->inspect( $path );
check( 'video' === $report->format && $report->has_location() && array() === $report->errors, 'with moov: checked as a video (' . $report->format . ', ' . implode( ',', $report->errors ) . ')' );
check( FileProcessor::inspect_bytes( $pana )->has_location(), 'with moov: inspect_bytes() agrees' );
$result = $processor->strip( $path );
check( '' === $result['error'] && $result['changed'] && ! $processor->inspect( $path )->has_location(), 'with moov: cleaned (' . $result['error'] . ')' );
foreach ( array(
	'no moov'              => mov_ftyp( 'pana', array( 'pana' ) ) . mov_mdat() . mov_box( 'udta', $xyz ),
	'broken box after it'  => mov_ftyp( 'pana', array( 'pana' ) ) . pack( 'N', 4 ) . 'moov' . str_repeat( "\0", 64 ),
	'pure audio (M4A)'     => mov_ftyp( 'M4A ', array( 'M4A ' ) ) . mov_mdat(),
	'unknown format'       => "\0\0\0\x08abcd" . str_repeat( 'x', 64 ),
) as $label => $bytes ) {
	$path = "{$dir}/unsupported.bin";
	file_put_contents( $path, $bytes );
	$hash   = md5_file( $path );
	$report = $processor->inspect( $path );
	check( array( 'unsupported_format' ) === $report->errors && ! $report->has_location(), "{$label}: unsupported_format (" . implode( ',', $report->errors ) . ')' );
	$result = $processor->strip( $path );
	check( 'unsupported_format' === $result['error'] && ! $result['changed'] && md5_file( $path ) === $hash, "{$label}: strip fails, original untouched (" . $result['error'] . ')' );
}

// ---------------------------------------------------------------------------
// ISO 6709 text: with and without fraction and altitude, D, DM and DMS.
// ---------------------------------------------------------------------------

section( 'ISO 6709 forms' );
$forms = array(
	// Text of the latitude part, of the longitude part, and their values.
	'D'       => array( '+12', '-045', 12.0, -45.0 ),
	'D.d'     => array( '+12.5', '-045.25', 12.5, -45.25 ),
	'DM'      => array( '+1230', '-04530', 12.5, -45.5 ),
	'DM.m'    => array( '+1230.6', '-04530.3', 12 + 30.6 / 60, -( 45 + 30.3 / 60 ) ),
	'DMS'     => array( '+123036', '-0453018', 12 + 30 / 60 + 36 / 3600, -( 45 + 30 / 60 + 18 / 3600 ) ),
	'DMS.s'   => array( '-123036.5', '+0453018.25', -( 12 + 30 / 60 + 36.5 / 3600 ), 45 + 30 / 60 + 18.25 / 3600 ),
);
$altitudes = array( '' => null, '+034.5' => 34.5, '-12' => -12.0 );
foreach ( $forms as $lat_form => $lat_part ) {
	foreach ( $forms as $lng_form => $lng_part ) {
		foreach ( $altitudes as $alt_text => $alt ) {
			$text = $lat_part[0] . $lng_part[1] . $alt_text . '/';
			try {
				$gps = Movie::iso6709( $text );
			} catch ( \Throwable $e ) {
				fail( "{$text}: " . get_class( $e ) . ': ' . $e->getMessage() );
				continue;
			}
			$ok = abs( ( $gps['latitude'] ?? 999 ) - $lat_part[2] ) < 0.000001 && abs( ( $gps['longitude'] ?? 999 ) - $lng_part[3] ) < 0.000001;
			$ok = $ok && ( null === $alt ? ! isset( $gps['altitude'] ) : abs( ( $gps['altitude'] ?? 999 ) - $alt ) < 0.001 );
			check( $ok, "{$lat_form} {$lng_form} altitude '{$alt_text}': {$text} decoded" );
		}
	}
}
foreach ( array( '+123-045/' => 'three latitude digits', '+12-04/' => 'two longitude digits', 'Example' => 'no coordinates' ) as $text => $label ) {
	try {
		check( array() === Movie::iso6709( $text ), "{$label}: not parseable" );
	} catch ( \Throwable $e ) {
		fail( "{$label}: " . get_class( $e ) . ': ' . $e->getMessage() );
	}
}

foreach ( array( '+12-045/', '+12.5-045/', '+1234-04530/' ) as $text ) {
	section( "ISO 6709 without longitude fraction and altitude in a video: {$text}" );
	$path = "{$dir}/short-iso.mp4";
	file_put_contents( $path, mov_movie( mov_box( 'udta', mov_qt_text( "\xA9xyz", $text ) ) ) );
	try {
		$report = $processor->inspect( $path );
		check( $report->has_location() && array() === $report->errors, 'inspect finds the location (' . implode( ',', $report->errors ) . ')' );
		$result = $processor->strip( $path );
		check( '' === $result['error'] && $result['changed'], 'strip cleans it (' . $result['error'] . ')' );
		check( ! str_contains( (string) file_get_contents( $path ), $text ), 'text gone' );
	} catch ( \Throwable $e ) {
		fail( 'exception: ' . get_class( $e ) . ': ' . $e->getMessage() );
	}
}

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

video_case( 'track fragment outside of moof', mov_movie() . mov_box( 'traf', mov_full( 'tfhd', pack( 'N', 1 ), 0, 0x020000 ) . mov_box( 'udta', $xyz ) ), array( $iso ) );
video_case( 'track outside of moov', mov_movie() . mov_video_trak( mov_box( 'udta', $xyz ) ), array( $iso ) );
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
// Motion Photo metadata track (mett, application/motionphoto-image-meta).
// ---------------------------------------------------------------------------

/**
 * A video that must stay clean (no location, no error) and byte-identical.
 */
function clean_case( string $name, string $bytes ): void {
	global $dir, $processor;

	section( "Video clean: {$name}" );
	$path = "{$dir}/clean-" . preg_replace( '/[^a-z0-9]+/', '-', strtolower( $name ) ) . '.mp4';
	file_put_contents( $path, $bytes );
	$hash   = md5_file( $path );
	$report = $processor->inspect( $path );
	check( 'video' === $report->format, "format video ({$report->format})" );
	check( ! $report->has_location() && array() === $report->errors, 'no location, no error (' . implode( ',', $report->errors ) . ')' );
	$result = $processor->strip( $path );
	check( '' === $result['error'] && ! $result['changed'] && md5_file( $path ) === $hash, 'stays byte-identical (' . $result['error'] . ')' );
	check( array() === glob( "{$dir}/.*.tmp" ), 'no temporary file left' );
}

clean_case( 'motion photo metadata track', mov_movie_with_sample( array( mov_mett( 'application/motionphoto-image-meta' ) ), mp_metadata_sample() ) );
clean_case( 'motion photo metadata track, 4-byte sizes, no frames', mov_movie_with_sample( array( mov_mett( 'application/motionphoto-image-meta' ) ), mp_metadata_sample( 0, true ) ) );
clean_case( 'older microvideo metadata track', mov_movie_with_sample( array( mov_mett( 'application/microvideo-image-meta-stream' ) ), mp_metadata_sample( 3 ) ) );

$mp_meta = array( mov_mett( 'application/motionphoto-image-meta' ) );
$sample  = mp_metadata_sample();
failing_case( 'motion photo track with text in its sample', mov_movie_with_sample( $mp_meta, $sample . mov_iso6709( $lat, $lng ) ), 'unknown_track' );
failing_case( 'motion photo track with an unknown descriptor', mov_movie_with_sample( $mp_meta, mp_descr( 0xC0, mp_descr( 0xC7, mov_iso6709( $lat, $lng ) ) ) ), 'unknown_track' );
failing_case( 'motion photo track with a wrong field size', mov_movie_with_sample( $mp_meta, mp_descr( 0xC0, mp_descr( 0xC4, mp_descr( 0xC5, mov_iso6709( $lat, $lng ) ) ) ) ), 'unknown_track' );
failing_case( 'motion photo track with an empty sample table', mov_movie( '', array( mov_video_trak(), mov_trak( 'meta', $mp_meta ) ) ), 'unknown_track' );
failing_case( 'motion photo track with a sample beyond the file', mov_movie( '', array( mov_video_trak(), mov_sample_trak( 'meta', $mp_meta, array( 64 ), 1 << 30 ) ) ), 'unknown_track' );
failing_case( 'motion photo MIME type with another encoding', mov_movie_with_sample( array( mov_mett( 'application/motionphoto-image-meta', 'gzip' ) ), $sample ), 'unknown_track' );
failing_case( 'other mett MIME type with a valid sample', mov_movie_with_sample( array( mov_mett( 'application/x-motionphoto-image-meta' ) ), $sample ), 'unknown_track' );
failing_case( 'motion photo and unknown entry in one track', mov_movie_with_sample( array( mov_mett( 'application/motionphoto-image-meta' ), mov_mett( 'text/plain' ) ), $sample ), 'unknown_track' );

// ---------------------------------------------------------------------------
// Compressed movie header (moov/cmov).
// ---------------------------------------------------------------------------

$cmov = mov_box( 'cmov', mov_box( 'dcom', 'zlib' ) . mov_box( 'cmvd', pack( 'N', 4096 ) . gzcompress( str_repeat( 'x', 4096 ) ) ) );
failing_case( 'compressed movie header', mov_ftyp( 'qt  ', array( 'qt  ' ) ) . mov_box( 'moov', $cmov ) . mov_mdat(), 'compressed_movie' );
failing_case( 'compressed movie header next to a location', mov_movie( mov_box( 'udta', $xyz ) . $cmov ), 'compressed_movie' );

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

// ---------------------------------------------------------------------------
// Unexpected errors (Throwable) while checking or cleaning.
// ---------------------------------------------------------------------------

/**
 * Stream wrapper whose reads beyond the first bytes throw an Error, like a bug deep in a parser.
 */
final class Hej_Throwing_Stream {
	public static string $data = '';
	public $context;
	private int $pos = 0;

	public function stream_open( string $path, string $mode, int $options, ?string &$opened ): bool {
		$this->pos = 0;
		return str_contains( $mode, 'r' );
	}

	public function stream_read( int $count ): string {
		if ( $this->pos >= FileProcessor::HEAD ) {
			throw new \Error( 'Simulated bug' );
		}
		// Never past HEAD in one read, so PHP's read buffer cannot hide the later reads.
		$chunk      = substr( self::$data, $this->pos, min( $count, FileProcessor::HEAD - $this->pos ) );
		$this->pos += strlen( $chunk );
		return $chunk;
	}

	public function stream_eof(): bool {
		return $this->pos >= strlen( self::$data );
	}

	public function stream_seek( int $offset, int $whence ): bool {
		$this->pos = SEEK_SET === $whence ? $offset : ( SEEK_CUR === $whence ? $this->pos + $offset : strlen( self::$data ) + $offset );
		return true;
	}

	public function stream_tell(): int {
		return $this->pos;
	}

	public function stream_stat(): array {
		return array( 'size' => strlen( self::$data ), 'mode' => 0100644 );
	}

	public function url_stat( string $path, int $flags ): array {
		return $this->stream_stat();
	}
}

section( 'Unexpected errors' );
stream_wrapper_register( 'hejthrow', Hej_Throwing_Stream::class );
Hej_Throwing_Stream::$data = $good;
try {
	$report = $processor->inspect( 'hejthrow://clip.mp4' );
	check( in_array( 'unexpected_error', $report->errors, true ) && ! $report->has_location(), 'inspect: unexpected_error (' . implode( ',', $report->errors ) . ')' );
	$result = $processor->strip( 'hejthrow://clip.mp4' );
	check( 'unexpected_error' === $result['error'] && ! $result['changed'], 'strip: unexpected_error (' . $result['error'] . ')' );
} catch ( \Throwable $e ) {
	fail( 'exception escaped: ' . get_class( $e ) . ': ' . $e->getMessage() );
}
stream_wrapper_unregister( 'hejthrow' );

$thrower = static function (): void {
	throw new \TypeError( 'Simulated bug' );
};
foreach ( array( 'video' => array( $good, 'mp4' ), 'photo' => array( sample_jpeg(), 'jpg' ) ) as $label => $case ) {
	$path = "{$dir}/throwing.{$case[1]}";
	file_put_contents( $path, $case[0] );
	$hash = md5_file( $path );
	try {
		$result = ( new FileProcessor( $thrower ) )->strip( $path );
		check( 'unexpected_error' === $result['error'] && ! $result['changed'], "{$label}: error while writing gives unexpected_error (" . $result['error'] . ')' );
	} catch ( \Throwable $e ) {
		fail( "{$label}: exception escaped: " . get_class( $e ) . ': ' . $e->getMessage() );
	}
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
// Coordinates left in udta or meta that no rule recognizes (ISO 6709 text).
// ---------------------------------------------------------------------------

$iso_plain = mov_iso6709( $lat, $lng );
$keys_body = static function ( array $keys, array $items ): string {
	$table = '';
	foreach ( $keys as $key ) {
		$table .= pack( 'N', 8 + strlen( $key ) ) . 'mdta' . $key;
	}
	$ilst = '';
	foreach ( $items as $index => $item ) {
		$ilst .= mov_box( pack( 'N', $index ), mov_data( $item[0], $item[1] ) );
	}
	return mov_box( 'meta', mov_hdlr( 'mdta' ) . mov_full( 'keys', pack( 'N', count( $keys ) ) . $table ) . mov_box( 'ilst', $ilst ) );
};
failing_case(
	'ilst item pointing to no key',
	mov_movie( $keys_body( array( 'com.apple.quicktime.make' ), array( 1 => array( 1, SAMPLE_MAKE ), 7 => array( 1, $iso_plain ) ) ) ),
	'residual_location'
);
failing_case( 'ISO 6709 text in a comment', mov_movie( mov_box( 'udta', mov_qt_text( "\xA9cmt", 'Taken at ' . $iso_plain ) ) ), 'residual_location' );
failing_case( 'ISO 6709 text in an unknown key, UTF-16BE', mov_movie( '', array( mov_video_trak( $keys_body( array( 'com.example.note' ), array( 1 => array( 2, mb_convert_encoding( $iso_plain, 'UTF-16BE', 'UTF-8' ) ) ) ) ), mov_sound_trak() ) ), 'residual_location' );
failing_case( 'ISO 6709 text in an unknown udta box, UTF-16LE', mov_movie( mov_box( 'udta', mov_box( 'abcd', "\xFF\xFE" . mb_convert_encoding( 'pos ' . $iso_plain, 'UTF-16LE', 'UTF-8' ) ) ) ), 'residual_location' );
failing_case( 'ISO 6709 text without fraction, ended by a slash', mov_movie( mov_box( 'udta', mov_qt_text( "\xA9cmt", '+1230-04530/' ) ) ), 'residual_location' );
failing_case( 'ISO 6709 text in a fragment', mov_movie() . mov_moof( mov_box( 'udta', mov_qt_text( "\xA9cmt", $iso_plain ) ) ) . mov_mdat( 256 ), 'residual_location' );
failing_case( 'ISO 6709 text in udta of a track meta', mov_movie( '', array( mov_video_trak( mov_box( 'udta', mov_box( 'meta', "\0\0\0\0" . mov_hdlr( 'mdir' ) . mov_box( 'free', $iso_plain ) ) ) ), mov_sound_trak() ) ), 'residual_location' );
// The text crosses the boundary between two chunks of the search.
$pad = 1048576 - 5 - 28;
failing_case( 'ISO 6709 text across a chunk boundary', mov_movie( mov_box( 'udta', mov_box( 'free', str_repeat( "\0", $pad ) ) . mov_qt_text( "\xA9cmt", $iso_plain ) ) ), 'residual_location' );
$jpeg_com = "\xFF\xD8" . segment( 0xFE, 'Note ' . $iso_plain ) . substr( gd_jpeg(), 2 );
clean_case( 'dates, versions and numbers that are no coordinates', mov_movie( mov_box( 'udta', mov_qt_text( "\xA9day", '2001-02-03T14:30:00+0100' ) . mov_qt_text( "\xA9cmt", 'Version 1.2.3-045 build +12-045, call +49-30-1234567, offset -12.5+130, score +1.5-2.25' ) . $make ) . mov_keys_meta( array( $apple[2], $apple[3], $apple[4] ) ) ) );
clean_case( 'ISO 6709 text inside cover image data', mov_movie( mov_box( 'udta', mov_mdir_meta( array( array( 'covr', 13, $jpeg_com ) ) ) ) ) );
clean_case( 'ISO 6709 text in media data', mov_movie( '', null, false, null, '', mov_box( 'mdat', str_repeat( "\x42", 512 ) . $iso_plain . str_repeat( "\x42", 512 ) ) ) );
clean_case( 'ISO 6709 text in a top-level free box', mov_movie( '', null, false, null, mov_box( 'free', $iso_plain ) ) );

// ---------------------------------------------------------------------------
// Random changes of the metadata (repeat with HEJ_TESTS_SEED).
// ---------------------------------------------------------------------------

section( 'Random changes of the metadata' );

/**
 * Every form of the planted coordinates a reader could find: the ISO text and its latitude, in ASCII and UTF-16.
 */
function planted_needles( string $iso ): array {
	$needles = array();
	foreach ( array( $iso, substr( $iso, 0, 8 ) ) as $text ) {
		$needles[] = $text;
		$needles[] = mb_convert_encoding( $text, 'UTF-16BE', 'UTF-8' );
		$needles[] = mb_convert_encoding( $text, 'UTF-16LE', 'UTF-8' );
	}
	return $needles;
}

/**
 * Ranges of every udta and meta box, found by a simple walker of its own (not the plugin's parser).
 *
 * Tolerant: a level whose boxes do not add up is left at the first bad box.
 */
function metadata_regions( string $bytes, int $start = 0, ?int $end = null, int $depth = 0 ): array {
	$end   ??= strlen( $bytes );
	$found   = array();
	$pos     = $start;
	while ( $depth < 16 && $pos + 8 <= $end ) {
		$size = unpack( 'N', $bytes, $pos )[1];
		$type = substr( $bytes, $pos + 4, 4 );
		$body = $pos + 8;
		if ( 1 === $size && $pos + 16 <= $end ) {
			$size = unpack( 'J', $bytes, $pos + 8 )[1];
			$body = $pos + 16;
		} elseif ( 0 === $size ) {
			$size = $end - $pos;
		}
		if ( $size < $body - $pos || $pos + $size > $end ) {
			break;
		}
		$box_end = $pos + $size;
		if ( 'udta' === $type || 'meta' === $type ) {
			$found[] = array( $pos, $box_end );
		}
		if ( in_array( $type, array( 'moov', 'trak', 'moof', 'traf', 'udta' ), true ) ) {
			$found = array_merge( $found, metadata_regions( $bytes, $body, $box_end, $depth + 1 ) );
		} elseif ( 'meta' === $type ) {
			// ISO layout (version and flags) or QuickTime layout.
			$found = array_merge( $found, metadata_regions( $bytes, $body, $box_end, $depth + 1 ), metadata_regions( $bytes, $body + 4, $box_end, $depth + 1 ) );
		}
		$pos = $box_end;
	}
	return $found;
}

$utf16 = mb_convert_encoding( $iso_plain, 'UTF-16BE', 'UTF-8' );
$bases = array(
	'udta xyz'        => mov_movie( mov_box( 'udta', mov_qt_text( "\xA9xyz", $iso_plain ) . $make ) ),
	'keys ilst'       => mov_movie( mov_keys_meta( array( array( 'com.apple.quicktime.make', 1, SAMPLE_MAKE ), array( 'com.apple.quicktime.location.ISO6709', 1, $iso_plain ), array( 'com.apple.quicktime.model', 1, SAMPLE_MODEL ) ) ), $iphone_tracks, false, mov_ftyp( 'qt  ', array( 'qt  ' ) ) ),
	'keys ilst UTF16' => mov_movie( '', array( mov_video_trak( mov_keys_meta( array( array( 'com.apple.quicktime.location.ISO6709', 2, $utf16 ) ), true ) ), mov_sound_trak() ) ),
	'mdir xyz'        => mov_movie( mov_box( 'udta', mov_mdir_meta( array( array( "\xA9xyz", 1, $iso_plain ) ) ) ) ),
	'data atom xyz'   => mov_movie( mov_box( 'udta', mov_box( "\xA9xyz", mov_data( 1, $iso_plain ) ) ) ),
	'fragment'        => mov_movie( mov_box( 'mvex', mov_full( 'trex', pack( 'NNNNN', 1, 1, 0, 0, 0 ) ) ) ) . mov_moof( mov_box( 'udta', mov_qt_text( "\xA9xyz", $iso_plain ) ) ) . mov_mdat( 256 ),
);
$needles    = planted_needles( $iso_plain );
$rounds     = 400;
$violations = 0;
$failed     = 0;
$crashes    = 0;
$lengths    = 0;
$names      = array_keys( $bases );
for ( $round = 0; $round < $rounds; $round++ ) {
	$name  = $names[ test_int( 0, count( $names ) - 1 ) ];
	$bytes = $bases[ $name ];
	// Change bytes of moov and moof (box headers more often), never the planted text itself.
	$protected = value_ranges( $bytes, array( $iso_plain, $utf16 ) );
	$heads     = array();
	foreach ( array( 'udta', 'meta', 'keys', 'ilst', 'data', 'mdta', "\xA9xyz", 'trak', 'moof', 'traf', 'hdlr' ) as $type ) {
		foreach ( value_ranges( $bytes, array( $type ) ) as $range ) {
			$heads[] = $range[0] - 4;
		}
	}
	$first = strpos( $bytes, 'moov' ) - 4;
	$last  = strlen( $bytes ) - 1;
	for ( $n = test_int( 1, 4 ); $n > 0; $n-- ) {
		$pos = 0 === test_int( 0, 1 ) && array() !== $heads ? $heads[ test_int( 0, count( $heads ) - 1 ) ] + test_int( 0, 11 ) : test_int( $first, $last );
		$hit = false;
		foreach ( $protected as $range ) {
			$hit = $hit || ( $pos >= $range[0] && $pos < $range[1] );
		}
		if ( $hit || $pos < $first || $pos > $last ) {
			continue;
		}
		$bytes[ $pos ] = chr( 0 === test_int( 0, 2 ) ? ord( $bytes[ $pos ] ) ^ ( 1 << test_int( 0, 7 ) ) : test_int( 0, 255 ) );
	}

	$path = "{$dir}/random.mp4";
	file_put_contents( $path, $bytes );
	try {
		$report = $processor->inspect( $path );
		$result = $processor->strip( $path );
	} catch ( \Throwable $e ) {
		++$crashes;
		fail( "round {$round} ({$name}): " . get_class( $e ) . ': ' . $e->getMessage() );
		continue;
	}
	clearstatcache();
	if ( filesize( $path ) !== strlen( $bytes ) ) {
		++$lengths;
	}
	if ( array() !== glob( "{$dir}/.*.tmp" ) ) {
		fail( "round {$round} ({$name}): temporary file left" );
	}
	if ( '' !== $result['error'] ) {
		++$failed;
		continue;
	}
	$after = (string) file_get_contents( $path );
	foreach ( metadata_regions( $after ) as $region ) {
		$text = substr( $after, $region[0], $region[1] - $region[0] );
		foreach ( $needles as $needle ) {
			if ( str_contains( $text, $needle ) ) {
				++$violations;
				fail( "round {$round} ({$name}): coordinates left in udta or meta without a failed status" );
				break 2;
			}
		}
	}
}
check( 0 === $crashes, "{$rounds} rounds: no exception" );
check( 0 === $lengths, "{$rounds} rounds: same file length" );
check( 0 === $violations, "{$rounds} rounds: no readable coordinates without a failed status" );
fwrite( STDOUT, sprintf( "  info %d of %d changed files failed safely\n", $failed, $rounds ) );

// ---------------------------------------------------------------------------
// Large video (sparse file) with a small memory_limit.
// ---------------------------------------------------------------------------

section( 'Large video (sparse file, memory_limit 32M)' );
foreach ( array( 'moov-first', 'moov-last', 'unknown-brand', 'unknown-no-moov', 'unknown-format' ) as $layout ) {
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
	if ( in_array( $layout, array( 'unknown-no-moov', 'unknown-format' ), true ) ) {
		check( 'unsupported_format' === $res['errors'] && false === $res['found'], "{$layout}: unsupported_format in " . $res['size_mb'] . ' MB (' . $res['errors'] . ')' );
		check( 'unsupported_format' === $res['error'] && false === $res['changed'], "{$layout}: strip fails (" . $res['error'] . ')' );
		check( true === $res['same_size'] && true === $res['tail_same'], "{$layout}: file untouched" );
		fwrite( STDOUT, sprintf( "  info %s: peak memory %.1f MB, %.1f s\n", $layout, $res['peak'] / 1048576, $res['seconds'] ) );
		continue;
	}
	check( 'video' === $res['format'], "{$layout}: checked as a video ({$res['format']})" );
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
