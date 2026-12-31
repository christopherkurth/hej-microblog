<?php
/**
 * Tests of the location data cleaner of HEJ Microblog (src/Gps).
 *
 * Standalone, without WordPress: php tests/standalone/gps-test.php
 * (composer test). The test images are generated at runtime in a temporary
 * folder and deleted afterwards; nothing is written into the plugin.
 *
 * All location, place and camera values are invented; the coordinates are
 * drawn from a seed that is printed at the start (HEJ_TESTS_SEED repeats a
 * run), so no real place is part of the test. Builders: tests/fixtures/.
 *
 * Needs GD (JPEG, PNG, WebP). Uses exif_read_data() for a second, independent
 * check if available, and ImageMagick ("magick") for HEIC/AVIF if installed.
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
use HejChris\HejMicroblog\Gps\Formats\Isobmff;

list( $GLOBALS['lat'], $GLOBALS['lng'] )                   = random_coordinates();
list( $GLOBALS['embedded_lat'], $GLOBALS['embedded_lng'] ) = random_coordinates();

// ---------------------------------------------------------------------------
// --write-samples=<dir>: only write sample images for manual tests.
// ---------------------------------------------------------------------------

foreach ( array_slice( $argv, 1 ) as $arg ) {
	if ( ! str_starts_with( $arg, '--write-samples=' ) ) {
		continue;
	}

	$target = substr( $arg, strlen( '--write-samples=' ) );
	if ( ! is_dir( $target ) && ! mkdir( $target, 0777, true ) ) {
		fwrite( STDERR, "Cannot create {$target}\n" );
		exit( 1 );
	}

	// Large enough for "-scaled" (over 2560 px).
	ob_start();
	imagejpeg( gd_image( 3000, 2000 ), null, 85 );
	$big = (string) ob_get_clean();
	file_put_contents(
		"{$target}/hej-gps-sample.jpg",
		"\xFF\xD8" . segment( 0xE1, "Exif\0\0" . sample_tiff( true ) ) . segment( 0xE1, "http://ns.adobe.com/xap/1.0/\0" . xmp_packet() ) . segment( 0xED, "Photoshop 3.0\0" . photoshop_resources( iptc_iim() ) ) . substr( $big, 2 )
	);
	file_put_contents( "{$target}/hej-gps-sample-small.jpg", sample_jpeg() );

	$magick = trim( (string) shell_exec( 'command -v magick 2>/dev/null' ) );
	if ( '' !== $magick ) {
		exec( escapeshellarg( $magick ) . ' ' . escapeshellarg( "{$target}/hej-gps-sample.jpg" ) . ' -quality 80 ' . escapeshellarg( "{$target}/hej-gps-sample.heic" ) . ' 2>&1' );
	}

	fwrite( STDOUT, "Samples written to {$target}\n" );
	exit( 0 );
}

// ---------------------------------------------------------------------------
// Tests.
// ---------------------------------------------------------------------------

test_start( 'Location data of images' );

$dir = sys_get_temp_dir() . '/hej-microblog-gps-test-' . bin2hex( random_bytes( 4 ) );
mkdir( $dir );
$processor = new FileProcessor();

foreach ( array( 'little endian' => true, 'big endian' => false ) as $label => $le ) {
	section( "JPEG ({$label} EXIF, XMP, IPTC, embedded image)" );

	$path     = "{$dir}/photo-" . ( $le ? 'le' : 'be' ) . '.jpg';
	$original = sample_jpeg( $le );
	file_put_contents( $path, $original );

	$before = $processor->inspect( $path );
	check( 'jpeg' === $before->format, 'format jpeg' );
	check( $before->gps_found, 'GPS found before' );
	check( $before->place_found, 'place names found before' );
	check( abs( ( $before->gps['latitude'] ?? 999 ) - $GLOBALS['lat'] ) < 0.0001, 'latitude decoded (' . ( $before->gps['latitude'] ?? '-' ) . ')' );
	check( abs( ( $before->gps['longitude'] ?? 999 ) - $GLOBALS['lng'] ) < 0.0001, 'longitude decoded' );
	check( 34.56 === ( $before->gps['altitude'] ?? null ), 'altitude decoded' );
	check( 270.5 === ( $before->gps['direction'] ?? null ) && 'T' === ( $before->gps['direction_ref'] ?? '' ), 'direction decoded' );
	check( '2001-02-03T13:30:00Z' === ( $before->gps['timestamp'] ?? '' ), 'GPS timestamp decoded' );
	check( SAMPLE_CITY === ( $before->place['city'] ?? '' ), 'city read' );
	check( 'ZZ' === ( $before->place['country_code'] ?? '' ), 'country code read (XMP before IPTC)' );
	check( SAMPLE_SUBLOCATION === ( $before->place['sublocation'] ?? '' ), 'sublocation read' );
	check( SAMPLE_COUNTRY === ( $before->place['country'] ?? '' ), 'country read' );
	check( SAMPLE_MAKE === ( $before->camera['make'] ?? '' ) && SAMPLE_MODEL === ( $before->camera['camera'] ?? '' ), 'make and model read' );
	check( str_starts_with( $before->camera['lens_model'] ?? '', SAMPLE_LENS ), 'lens model read' );
	check( '0.33' === ( $before->camera['exposure_bias'] ?? '' ) && '24' === ( $before->camera['focal_length_35mm'] ?? '' ), 'exposure bias and 35 mm focal length read' );
	check( array( 'exif', 'xmp', 'iptc' ) === array_values( array_intersect( array( 'exif', 'xmp', 'iptc' ), $before->sources ) ), 'sources exif, xmp, iptc' );

	$exif_before = exif_of( $path );

	$result = $processor->strip( $path );
	check( '' === $result['error'], 'strip without error (' . $result['error'] . ')' );
	check( $result['changed'], 'file changed' );

	$stripped = (string) file_get_contents( $path );
	$after    = $processor->inspect( $path );

	check( ! $after->has_location(), 'no location data after strip' );
	check( strlen( $stripped ) === strlen( $original ), 'same file size' );
	check( 0 === diff_outside( $original, $stripped, metadata_ranges( $original ) ), 'only APP1/APP13 payloads changed' );
	check( pixels_equal( $original, $stripped ), 'decoded pixels identical' );
	check( $before->camera === $after->camera, 'camera data identical (own parser)' );
	check( ! str_contains( $stripped, 'GPSLatitude' ) && ! str_contains( $stripped, SAMPLE_CITY ) && ! str_contains( $stripped, SAMPLE_REGION ) && ! str_contains( $stripped, SAMPLE_LOCATION ), 'no GPS/place strings left in the file' );
	check( str_contains( $stripped, 'xmp:CreatorTool="HEJ test"' ) && str_contains( $stripped, SAMPLE_TITLE ), 'other XMP and IPTC values kept' );
	check( str_contains( $stripped, str_repeat( "\x11", 64 ) ), 'ICC segment kept' );

	$xml_start = strpos( $stripped, '<x:xmpmeta' );
	$xml_end   = strpos( $stripped, '</x:xmpmeta>' ) + strlen( '</x:xmpmeta>' );
	$dom       = new DOMDocument();
	check( false !== $xml_start && @$dom->loadXML( substr( $stripped, $xml_start, $xml_end - $xml_start ) ), 'XMP still well-formed' );

	// IPTC digest updated.
	if ( preg_match( '/8BIM\x04\x04\0\0(.{4})/s', $stripped, $m, PREG_OFFSET_CAPTURE ) ) {
		$iim_len = unpack( 'N', $m[1][0] )[1];
		$iim     = substr( $stripped, $m[1][1] + 4, $iim_len );
		$digest  = strpos( $stripped, "8BIM\x04\x25\0\0" );
		check( false !== $digest && md5( $iim, true ) === substr( $stripped, $digest + 12, 16 ), 'IPTC digest matches new IPTC data' );
	} else {
		fail( 'IPTC resource not found' );
	}

	if ( function_exists( 'exif_read_data' ) ) {
		$exif_after = exif_of( $path );
		check( isset( $exif_before['GPS'] ) && ! isset( $exif_after['GPS'] ), 'exif_read_data: GPS section gone' );
		check( 6 === ( $exif_after['IFD0']['Orientation'] ?? null ), 'exif_read_data: orientation 6 kept' );
		check( SAMPLE_MAKE === ( $exif_after['IFD0']['Make'] ?? '' ) && SAMPLE_MODEL === ( $exif_after['IFD0']['Model'] ?? '' ), 'exif_read_data: make and model kept' );
		check( ( $exif_before['EXIF']['MakerNote'] ?? 'x' ) === ( $exif_after['EXIF']['MakerNote'] ?? 'y' ), 'exif_read_data: maker note unchanged' );
		check( ( $exif_before['EXIF']['UndefinedTag:0xA434'] ?? $exif_before['EXIF']['LensModel'] ?? 'x' ) === ( $exif_after['EXIF']['UndefinedTag:0xA434'] ?? $exif_after['EXIF']['LensModel'] ?? 'y' ), 'exif_read_data: lens model kept' );
	} else {
		skip( 'exif extension missing: no independent check' );
	}

	$again = $processor->strip( $path );
	check( ! $again['changed'] && '' === $again['error'], 'second run changes nothing' );
}

section( 'JPEG without location data' );
$path = "{$dir}/plain.jpg";
file_put_contents( $path, "\xFF\xD8" . segment( 0xE1, "Exif\0\0" . sample_tiff( true, false ) ) . substr( gd_jpeg(), 2 ) );
$hash   = md5_file( $path );
$result = $processor->strip( $path );
check( ! $result['before']->has_location() && ! $result['changed'] && '' === $result['error'], 'nothing found, nothing changed' );
check( md5_file( $path ) === $hash, 'file untouched' );

section( 'Extended XMP with GPS' );
$path    = "{$dir}/extended.jpg";
$ext_xml = '<rdf:Description xmlns:exif="http://ns.adobe.com/exif/1.0/" exif:GPSLatitude="10,0N"/>';
$ext     = segment( 0xE1, "http://ns.adobe.com/xmp/extension/\0" . str_repeat( 'A', 32 ) . pack( 'NN', strlen( $ext_xml ), 0 ) . $ext_xml );
file_put_contents( $path, sample_jpeg( true, array( $ext ) ) );
$hash   = md5_file( $path );
$result = $processor->strip( $path );
check( 'extended_xmp' === $result['error'], 'extended XMP is reported (' . $result['error'] . ')' );
check( md5_file( $path ) === $hash, 'file untouched' );

section( 'Corrupt temporary file (readability check before replacing)' );
$path      = "{$dir}/corrupt.jpg";
file_put_contents( $path, sample_jpeg() );
$hash      = md5_file( $path );
$truncate  = new FileProcessor(
	static function ( string $temp ): void {
		$bytes = (string) file_get_contents( $temp );
		file_put_contents( $temp, substr( $bytes, 0, (int) ( strlen( $bytes ) / 2 ) ) );
	}
);
$result = $truncate->strip( $path );
check( '' !== $result['error'] && ! $result['changed'], 'failure reported (' . $result['error'] . ')' );
check( md5_file( $path ) === $hash, 'original untouched' );
check( array() === glob( "{$dir}/.*.tmp" ), 'no temporary file left' );

section( 'WebP (VP8X with EXIF and XMP chunks)' );
if ( function_exists( 'imagewebp' ) ) {
	ob_start();
	imagewebp( gd_image(), null, 80 );
	$simple = (string) ob_get_clean();
	$vp8    = substr( $simple, 12 ); // VP8/VP8L chunk.
	$chunk  = static fn( string $type, string $data ): string => $type . pack( 'V', strlen( $data ) ) . $data . ( strlen( $data ) % 2 ? "\0" : '' );
	$body   = 'WEBP' . $chunk( 'VP8X', chr( 0x08 | 0x04 ) . "\0\0\0" . substr( pack( 'V', 95 ), 0, 3 ) . substr( pack( 'V', 63 ), 0, 3 ) ) . $vp8 . $chunk( 'EXIF', sample_tiff( true ) ) . $chunk( 'XMP ', xmp_packet() );
	$webp   = 'RIFF' . pack( 'V', strlen( $body ) ) . $body;
	$path   = "{$dir}/photo.webp";
	file_put_contents( $path, $webp );

	$before = $processor->inspect( $path );
	check( 'webp' === $before->format && $before->gps_found && $before->place_found, 'GPS and places found' );
	$result = $processor->strip( $path );
	check( '' === $result['error'] && $result['changed'], 'strip without error (' . $result['error'] . ')' );
	$after = (string) file_get_contents( $path );
	check( ! $processor->inspect( $path )->has_location() && strlen( $after ) === strlen( $webp ), 'no location, same size' );
	check( pixels_equal( $webp, $after ), 'decoded pixels identical' );
} else {
	skip( 'GD without WebP' );
}

section( 'PNG (eXIf, iTXt XMP, compressed iTXt)' );
ob_start();
imagepng( gd_image() );
$png      = (string) ob_get_clean();
$pchunk   = static fn( string $type, string $data ): string => pack( 'N', strlen( $data ) ) . $type . $data . pack( 'N', crc32( $type . $data ) );
$ihdr_end = 8 + 25;
$png_meta = substr( $png, 0, $ihdr_end )
	. $pchunk( 'eXIf', sample_tiff( false ) )
	. $pchunk( 'iTXt', "XML:com.adobe.xmp\0\0\0\0\0" . xmp_packet() )
	. $pchunk( 'iTXt', "XML:com.adobe.xmp\0\x01\0\0\0" . gzcompress( xmp_packet() ) )
	. substr( $png, $ihdr_end );
$path = "{$dir}/photo.png";
file_put_contents( $path, $png_meta );
$before = $processor->inspect( $path );
check( 'png' === $before->format && $before->gps_found && $before->place_found, 'GPS and places found' );
$result = $processor->strip( $path );
check( '' === $result['error'] && $result['changed'], 'strip without error (' . $result['error'] . ')' );
check( ! $processor->inspect( $path )->has_location(), 'no location after strip' );
check( pixels_equal( $png_meta, (string) file_get_contents( $path ) ), 'decoded pixels identical' );
check( '' === \HejChris\HejMicroblog\Gps\Formats\Png::validate( (string) file_get_contents( $path ) ), 'chunk CRCs valid' );

section( 'HEIC and AVIF (via ImageMagick)' );
$magick = trim( (string) shell_exec( 'command -v magick 2>/dev/null' ) );
if ( '' === $magick ) {
	skip( 'magick not installed' );
} else {
	$source = "{$dir}/source.jpg";
	file_put_contents( $source, sample_jpeg() );

	foreach ( array( 'heic', 'avif' ) as $ext ) {
		$path = "{$dir}/photo.{$ext}";
		exec( escapeshellarg( $magick ) . ' ' . escapeshellarg( $source ) . ' -quality 80 ' . escapeshellarg( $path ) . ' 2>&1', $out, $code );
		if ( 0 !== $code || ! is_file( $path ) ) {
			skip( "magick cannot write {$ext}" );
			continue;
		}

		$original = (string) file_get_contents( $path );
		$before   = $processor->inspect( $path );
		check( 'isobmff' === $before->format, "{$ext}: format isobmff" );
		check( $before->gps_found, "{$ext}: GPS found (sources: " . implode( ',', $before->sources ) . ')' );
		check( abs( ( $before->gps['latitude'] ?? 999 ) - $GLOBALS['lat'] ) < 0.0001, "{$ext}: latitude decoded" );
		check( SAMPLE_MAKE === ( $before->camera['make'] ?? '' ), "{$ext}: camera data read without Imagick/exif" );

		$result = $processor->strip( $path );
		check( '' === $result['error'] && $result['changed'], "{$ext}: strip without error (" . $result['error'] . ')' );
		$stripped = (string) file_get_contents( $path );
		check( ! $processor->inspect( $path )->has_location(), "{$ext}: no location after strip" );
		check( strlen( $stripped ) === strlen( $original ), "{$ext}: same file size" );
		check( '' === Isobmff::validate( $stripped ), "{$ext}: box structure valid" );
		check( ( $before->camera['orientation'] ?? '' ) === ( $processor->inspect( $path )->camera['orientation'] ?? '' ), "{$ext}: orientation kept" );

		// Decode both to raw RGB (without metadata) and compare.
		file_put_contents( "{$dir}/orig.{$ext}", $original );
		$raw   = static fn( string $file ): string => (string) shell_exec( escapeshellarg( $magick ) . ' ' . escapeshellarg( $file ) . ' -strip -depth 8 rgb:- 2>/dev/null' );
		$raw_a = $raw( "{$dir}/orig.{$ext}" );
		$raw_b = $raw( $path );
		check( '' !== $raw_a && $raw_a === $raw_b, "{$ext}: decoded pixels identical (" . strlen( $raw_a ) . ' bytes RGB)' );
	}
}

// ---------------------------------------------------------------------------
// XMP in UTF-16 (and UTF-32).
// ---------------------------------------------------------------------------

$encodings = array(
	'UTF-16LE with BOM'    => array( 'UTF-16LE', "\xFF\xFE" ),
	'UTF-16BE with BOM'    => array( 'UTF-16BE', "\xFE\xFF" ),
	'UTF-16LE without BOM' => array( 'UTF-16LE', '' ),
	'UTF-16BE without BOM' => array( 'UTF-16BE', '' ),
	'UTF-32BE with BOM'    => array( 'UTF-32BE', "\0\0\xFE\xFF" ),
);
foreach ( $encodings as $label => list( $encoding, $bom ) ) {
	section( "XMP {$label} in JPEG" );
	// A place name outside the BMP (surrogate pair in UTF-16) must be blanked exactly.
	$xmp    = str_replace( SAMPLE_CITY, SAMPLE_CITY . " \u{1F3D4}\u{00E9}", xmp_packet() );
	$packet = $bom . mb_convert_encoding( $xmp, $encoding, 'UTF-8' );
	$jpeg   = "\xFF\xD8" . segment( 0xE1, "Exif\0\0" . sample_tiff( true, false ) ) . segment( 0xE1, "http://ns.adobe.com/xap/1.0/\0" . $packet ) . substr( gd_jpeg(), 2 );
	$path   = "{$dir}/utf16.jpg";
	file_put_contents( $path, $jpeg );

	$before = $processor->inspect( $path );
	check( $before->gps_found && $before->place_found, 'GPS and places found' );
	check( abs( ( $before->gps['latitude'] ?? 999 ) - $GLOBALS['lat'] ) < 0.0001, 'latitude decoded' );
	check( str_starts_with( $before->place['city'] ?? '', SAMPLE_CITY ), 'city read' );
	$result = $processor->strip( $path );
	check( '' === $result['error'] && $result['changed'], 'strip without error (' . $result['error'] . ')' );
	$after = (string) file_get_contents( $path );
	check( strlen( $after ) === strlen( $jpeg ), 'same file size' );
	check( ! $processor->inspect( $path )->has_location(), 'no location after strip' );
	$start = strpos( $after, "http://ns.adobe.com/xap/1.0/\0" ) + 29;
	$utf8  = mb_convert_encoding( substr( $after, $start + strlen( $bom ), strlen( $packet ) - strlen( $bom ) ), 'UTF-8', $encoding );
	check( str_contains( $utf8, 'xmp:CreatorTool="HEJ test"' ) && str_contains( $utf8, SAMPLE_TITLE ) && ! str_contains( $utf8, SAMPLE_CITY ), 'still valid ' . $encoding . ', other values kept' );
	check( substr( $after, $start, strlen( $bom ) ) === $bom, 'byte order mark kept' );
}

section( 'XMP UTF-16 with an invalid code unit' );
$packet = "\xFF\xFE" . mb_convert_encoding( xmp_packet(), 'UTF-16LE', 'UTF-8' );
$packet = substr_replace( $packet, "\x00\xD8", 40, 2 ); // Lone high surrogate.
$path   = "{$dir}/utf16-bad.jpg";
file_put_contents( $path, "\xFF\xD8" . segment( 0xE1, "http://ns.adobe.com/xap/1.0/\0" . $packet ) . substr( gd_jpeg(), 2 ) );
$hash   = md5_file( $path );
$result = $processor->strip( $path );
check( 'xmp_encoding' === $result['error'], 'xmp_encoding (' . $result['error'] . ')' );
check( md5_file( $path ) === $hash, 'original untouched' );

// ---------------------------------------------------------------------------
// HEIC and AVIF built in PHP (no ImageMagick needed).
// ---------------------------------------------------------------------------

foreach ( array( 'heic', 'avif' ) as $brand ) {
	section( strtoupper( $brand ) . ' container built in PHP' );
	$heif = mov_heif( sample_tiff( false ), $brand );
	$path = "{$dir}/built.{$brand}";
	file_put_contents( $path, $heif );
	$before = $processor->inspect( $path );
	check( 'isobmff' === $before->format && $before->gps_found && array() === $before->errors, 'GPS found (' . implode( ',', $before->errors ) . ')' );
	check( abs( ( $before->gps['latitude'] ?? 999 ) - $GLOBALS['lat'] ) < 0.0001, 'latitude decoded' );
	check( SAMPLE_MAKE === ( $before->camera['make'] ?? '' ), 'camera data read' );
	$result = $processor->strip( $path );
	check( '' === $result['error'] && $result['changed'], 'strip without error (' . $result['error'] . ')' );
	$after = (string) file_get_contents( $path );
	check( strlen( $after ) === strlen( $heif ) && '' === Isobmff::validate( $after ), 'same size, box structure valid' );
	check( ! $processor->inspect( $path )->has_location(), 'no location after strip' );
	check( substr( $heif, 0, strpos( $heif, 'mdat' ) ) === substr( $after, 0, strpos( $after, 'mdat' ) ), 'boxes before mdat unchanged' );
	check( str_contains( $after, str_repeat( "\x5A", 64 ) ), 'image item untouched' );

	$plain = mov_heif( sample_tiff( false, false ), $brand );
	file_put_contents( $path, $plain );
	$result = $processor->strip( $path );
	check( ! $result['changed'] && '' === $result['error'] && (string) file_get_contents( $path ) === $plain, 'without location: byte-identical' );
}

// ---------------------------------------------------------------------------
// Motion photos.
// ---------------------------------------------------------------------------

/**
 * Cleans a motion photo and checks still image and video.
 */
function motion_case( string $name, string $bytes, string $ext = 'jpg' ): void {
	global $dir, $processor;

	section( "Motion photo: {$name}" );
	$path = "{$dir}/motion." . $ext;
	file_put_contents( $path, $bytes );
	$iso    = mov_iso6709( $GLOBALS['motion_lat'], $GLOBALS['motion_lng'] );
	$before = $processor->inspect( $path );
	check( $before->has_location() && array() === $before->errors, 'location found, no error (' . implode( ',', $before->errors ) . ')' );
	check( in_array( 'quicktime', $before->sources, true ), 'video source found (' . implode( ',', $before->sources ) . ')' );
	$result = $processor->strip( $path );
	check( '' === $result['error'] && $result['changed'], 'strip without error (' . $result['error'] . ')' );
	$after = (string) file_get_contents( $path );
	check( strlen( $after ) === strlen( $bytes ), 'same file size' );
	check( ! str_contains( $after, $iso ), 'video location value gone' );
	check( ! $processor->inspect( $path )->has_location() && array() === $processor->inspect( $path )->errors, 'no location after strip' );
	$ranges = array_merge( metadata_ranges( $bytes ), value_ranges_of( $bytes, array( $iso ) ) );
	if ( 'jpg' !== $ext ) {
		$ranges = value_ranges_of( $bytes, array( $iso ) );
		// The Exif item in mdat (iinf names the item type "Exif" before).
		$exif   = strpos( $bytes, "Exif\0\0", (int) strpos( $bytes, 'mdat' ) );
		$ranges[] = array( $exif, $exif + 6 + strlen( sample_tiff( false ) ) );
	}
	check( 0 === diff_outside( $bytes, $after, $ranges ), 'only metadata values changed' );
	if ( 'jpg' === $ext ) {
		check( pixels_equal( $bytes, $after ), 'still image pixels identical' );
	}
}

function value_ranges_of( string $bytes, array $values ): array {
	$ranges = array();
	foreach ( $values as $value ) {
		$pos = 0;
		while ( false !== ( $found = strpos( $bytes, $value, $pos ) ) ) {
			$ranges[] = array( $found, $found + strlen( $value ) );
			$pos      = $found + 1;
		}
	}
	return $ranges;
}

list( $GLOBALS['motion_lat'], $GLOBALS['motion_lng'] ) = random_coordinates();
$motion_xyz   = mov_box( 'udta', mov_qt_text( "\xA9xyz", mov_iso6709( $GLOBALS['motion_lat'], $GLOBALS['motion_lng'] ) ) );
$motion_video = mov_movie( $motion_xyz, null, false, mov_ftyp( 'mp42', array( 'isom', 'mp42' ) ) );
$photo        = sample_jpeg();

motion_case( 'JPEG with appended MP4 (after the MPF image)', $photo . $motion_video );
motion_case( 'JPEG, vendor trailer, MP4', $photo . 'MotionPhoto_Data' . $motion_video . 'SEFH' . str_repeat( "\0", 12 ) . 'SEFT' );
motion_case( 'JPEG with MP4 and XMP hint', "\xFF\xD8" . segment( 0xE1, "http://ns.adobe.com/xap/1.0/\0" . str_replace( 'xmp:CreatorTool="HEJ test"', 'xmp:CreatorTool="HEJ test" xmlns:GCamera="http://ns.google.com/photos/1.0/camera/" GCamera:MotionPhoto="1"', xmp_packet( false ) ) ) . substr( gd_jpeg(), 2 ) . $motion_video );

// A JPEG start inside the video data must not hide the video from the search.
$fake_jpeg  = "\xFF\xD8\xFF\xE1" . pack( 'n', 8 ) . "Exif\0\0" . "\xFF\xDA" . pack( 'n', 4 ) . "\0\0" . str_repeat( "\x11", 4000 );
$trick      = mov_ftyp( 'mp42', array( 'isom', 'mp42' ) ) . mov_box( 'mdat', $fake_jpeg ) . mov_box( 'moov', mov_mvhd() . mov_video_trak() . $motion_xyz );
motion_case( 'JPEG start bytes inside the video', $photo . $trick );

section( 'Motion photo: random "ftyp" after the image' );
$path = "{$dir}/random-ftyp.jpg";
file_put_contents( $path, sample_jpeg() . "\x12\x34\x56\x78ftyp\x01\x02garbage" . str_repeat( "\0", 40 ) );
$report = $processor->inspect( $path );
check( array() === $report->errors, 'implausible ftyp ignored (' . implode( ',', $report->errors ) . ')' );

foreach ( array(
	'XMP declares a video, none found' => "\xFF\xD8" . segment( 0xE1, "http://ns.adobe.com/xap/1.0/\0" . str_replace( 'xmp:CreatorTool="HEJ test"', 'xmp:CreatorTool="HEJ test" xmlns:GCamera="http://ns.google.com/photos/1.0/camera/" GCamera:MicroVideo="1"', xmp_packet( false ) ) ) . substr( gd_jpeg(), 2 ),
	'plausible ftyp, broken video'     => sample_jpeg() . mov_ftyp( 'mp42', array( 'isom', 'mp42' ) ) . mov_box( 'free', '' ) . "\xFF\xFF\xFF\xFFjunk",
	'video truncated in moov'          => sample_jpeg() . substr( $motion_video, 0, (int) strpos( $motion_video, 'udta' ) + 6 ),
	'vendor marker without video'      => sample_jpeg() . 'MotionPhoto_Data' . str_repeat( "\0", 64 ),
) as $label => $bytes ) {
	section( "Motion photo fails: {$label}" );
	$path = "{$dir}/motion-fail.jpg";
	file_put_contents( $path, $bytes );
	$hash   = md5_file( $path );
	$result = $processor->strip( $path );
	check( 'video_unreadable' === $result['error'], 'video_unreadable (' . $result['error'] . ')' );
	check( md5_file( $path ) === $hash, 'original untouched' );
}

$heif_video = mov_movie( $motion_xyz, null, false, mov_ftyp( 'mp42', array( 'isom', 'mp42' ) ) );
motion_case( 'HEIC with mpvd', mov_heif( sample_tiff( false ), 'heic', mov_box( 'mpvd', $heif_video ) ), 'heic' );
motion_case( 'HEIC with appended MP4', mov_heif( sample_tiff( false ), 'heic', $heif_video ), 'heic' );
motion_case( 'HEIF sequence with moov', mov_heif( sample_tiff( false ), 'msf1', mov_box( 'moov', mov_mvhd() . mov_video_trak() . $motion_xyz ), array( 'msf1', 'mif1', 'heic', 'iso8' ) ), 'heic' );

section( 'Motion photo fails: HEIC with unreadable mpvd' );
$path = "{$dir}/mpvd-bad.heic";
file_put_contents( $path, mov_heif( sample_tiff( false ), 'heic', mov_box( 'mpvd', 'not a video at all, no boxes here' ) ) );
$result = $processor->strip( $path );
check( 'video_unreadable' === $result['error'], 'video_unreadable (' . $result['error'] . ')' );

section( 'Motion photo without location in the video' );
$clean = sample_jpeg( true ) . mov_movie();
$path  = "{$dir}/motion-clean-video.jpg";
file_put_contents( $path, $clean );
$result = $processor->strip( $path );
check( '' === $result['error'] && ! $processor->inspect( $path )->has_location(), 'photo cleaned, video without location accepted' );
check( str_contains( (string) file_get_contents( $path ), mov_movie() ), 'video bytes unchanged' );

// Clean up.
remove_dir( $dir );

test_finish();
