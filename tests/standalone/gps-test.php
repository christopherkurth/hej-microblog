<?php
/**
 * Tests of the location data cleaner of HEJ Microblog (src/Gps).
 *
 * Standalone, without WordPress: php tests/standalone/gps-test.php
 * (composer test). The test images are generated at runtime in a temporary
 * folder and deleted afterwards; nothing is written into the plugin.
 *
 * All location, place and camera values are invented; the coordinates are
 * drawn anew on every run, so no real place is part of the test.
 *
 * Needs GD (JPEG, PNG, WebP). Uses exif_read_data() for a second, independent
 * check if available, and ImageMagick ("magick") for HEIC/AVIF if installed.
 *
 * @package hej-microblog
 * @since   1.0.0-rc.1
 */

declare(strict_types=1);

// phpcs:disable -- Test script outside of WordPress, never shipped (.distignore).

define( 'ABSPATH', __DIR__ . '/' );
define( 'HEJ_MICROBLOG_TEST_SRC', dirname( __DIR__, 2 ) . '/src/' );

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

use HejChris\Microblog\Gps\FileProcessor;
use HejChris\Microblog\Gps\Formats\Isobmff;

error_reporting( E_ALL );
set_error_handler(
	static function ( int $errno, string $message, string $file, int $line ): bool {
		// Deprecations and warnings of the plugin are test failures.
		if ( str_starts_with( $file, HEJ_MICROBLOG_TEST_SRC ) ) {
			fail( sprintf( 'PHP error %d in %s:%d: %s', $errno, basename( $file ), $line, $message ) );
		}
		return false;
	}
);

$GLOBALS['failures'] = 0;
$GLOBALS['passes']   = 0;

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
	fwrite( STDOUT, "\n{$title}\n" );
}

function skip( string $message ): void {
	fwrite( STDOUT, "  \033[33mSKIP\033[0m {$message}\n" );
}

// ---------------------------------------------------------------------------
// Invented test data.
// ---------------------------------------------------------------------------

/**
 * Random coordinates with four decimals, new on every run.
 *
 * @return array{0: float, 1: float} Latitude, longitude.
 */
function random_coordinates(): array {
	return array( random_int( -600000, 600000 ) / 10000, random_int( -1700000, 1700000 ) / 10000 );
}

/**
 * Coordinate as XMP writes it: "DDD,MM.mmmmK" (degrees, decimal minutes, reference).
 */
function xmp_coordinate( float $value, string $positive, string $negative ): string {
	$abs     = abs( $value );
	$degrees = (int) floor( $abs );
	return sprintf( '%d,%.4F%s', $degrees, ( $abs - $degrees ) * 60, $value < 0 ? $negative : $positive );
}

list( $GLOBALS['lat'], $GLOBALS['lng'] )                   = random_coordinates();
list( $GLOBALS['embedded_lat'], $GLOBALS['embedded_lng'] ) = random_coordinates();

const SAMPLE_CITY        = 'Example City';
const SAMPLE_REGION      = 'Example Region';
const SAMPLE_COUNTRY     = 'Exampleland';
const SAMPLE_SUBLOCATION = 'Old Quarter';
const SAMPLE_LOCATION    = 'Example Island';
const SAMPLE_MAKE        = 'Northlight';
const SAMPLE_MODEL       = 'Northlight NL-2';
const SAMPLE_LENS        = 'NL 6.8mm F1.8';
const SAMPLE_TITLE       = 'Sample title';

// ---------------------------------------------------------------------------
// Builders.
// ---------------------------------------------------------------------------

/**
 * TIFF builder: IFD0 → Exif IFD → GPS IFD, each followed by its values.
 *
 * @param bool  $le     Little endian.
 * @param array $ifd0   Entries [tag, type, count, bytes].
 * @param array $exif   Entries of the Exif IFD.
 * @param array $gps    Entries of the GPS IFD ([] = none).
 * @return string
 */
function tiff( bool $le, array $ifd0, array $exif, array $gps ): string {
	$u16 = static fn( int $v ): string => pack( $le ? 'v' : 'n', $v );
	$u32 = static fn( int $v ): string => pack( $le ? 'V' : 'N', $v );

	$size = static function ( array $entries ): int {
		$n = 2 + 12 * count( $entries ) + 4;
		foreach ( $entries as $e ) {
			if ( strlen( $e[3] ) > 4 ) {
				$n += strlen( $e[3] ) + ( strlen( $e[3] ) % 2 );
			}
		}
		return $n;
	};

	// Pointer entries (values are filled below, size is fixed).
	$ifd0[] = array( 0x8769, 4, 1, "\0\0\0\0" );
	if ( array() !== $gps ) {
		$ifd0[] = array( 0x8825, 4, 1, "\0\0\0\0" );
	}
	usort( $ifd0, static fn( $a, $b ) => $a[0] <=> $b[0] );

	$off_ifd0 = 8;
	$off_exif = $off_ifd0 + $size( $ifd0 );
	$off_gps  = $off_exif + $size( $exif );

	foreach ( $ifd0 as &$e ) {
		if ( 0x8769 === $e[0] ) {
			$e[3] = $u32( $off_exif );
		} elseif ( 0x8825 === $e[0] ) {
			$e[3] = $u32( $off_gps );
		}
	}
	unset( $e );

	$write = static function ( array $entries, int $offset ) use ( $u16, $u32 ): string {
		$table = $u16( count( $entries ) );
		$data  = '';
		$pos   = $offset + 2 + 12 * count( $entries ) + 4;
		foreach ( $entries as $e ) {
			$table .= $u16( $e[0] ) . $u16( $e[1] ) . $u32( $e[2] );
			if ( strlen( $e[3] ) > 4 ) {
				$table .= $u32( $pos + strlen( $data ) );
				$data  .= $e[3] . ( strlen( $e[3] ) % 2 ? "\0" : '' );
			} else {
				$table .= str_pad( $e[3], 4, "\0" );
			}
		}
		return $table . $u32( 0 ) . $data;
	};

	$header = ( $le ? 'II' : 'MM' ) . $u16( 42 ) . $u32( 8 );

	return $header . $write( $ifd0, $off_ifd0 ) . $write( $exif, $off_exif ) . ( array() !== $gps ? $write( $gps, $off_gps ) : '' );
}

function ascii( string $s ): array {
	return array( 2, strlen( $s ) + 1, $s . "\0" );
}

function rationals( bool $le, array $pairs ): string {
	$out = '';
	foreach ( $pairs as list( $n, $d ) ) {
		$out .= pack( $le ? 'VV' : 'NN', $n, $d );
	}
	return $out;
}

function sample_tiff( bool $le, bool $with_gps = true, ?float $lat = null, ?float $lng = null ): string {
	$lat ??= $GLOBALS['lat'];
	$lng ??= $GLOBALS['lng'];
	$short = static fn( int $v ): string => pack( $le ? 'v' : 'n', $v );
	$dms   = static function ( float $v ): array {
		$v = abs( $v );
		$d = (int) floor( $v );
		$m = (int) floor( ( $v - $d ) * 60 );
		$s = (int) round( ( ( $v - $d ) * 60 - $m ) * 60 * 100 );
		return array( array( $d, 1 ), array( $m, 1 ), array( $s, 100 ) );
	};

	$ifd0 = array(
		array_merge( array( 0x010F ), ascii( SAMPLE_MAKE ) ),
		array_merge( array( 0x0110 ), ascii( SAMPLE_MODEL ) ),
		array( 0x0112, 3, 1, $short( 6 ) ),
	);

	// Maker note with an absolute offset into the TIFF block (as some phones write it): must stay valid.
	$maker = "Northlight\0\0\x01MM" . str_repeat( "\xAB", 40 );

	$exif = array(
		array( 0x829A, 5, 1, rationals( $le, array( array( 1, 120 ) ) ) ),
		array( 0x829D, 5, 1, rationals( $le, array( array( 178, 100 ) ) ) ),
		array( 0x8827, 3, 1, $short( 64 ) ),
		array_merge( array( 0x9003 ), ascii( '2001:02:03 14:30:00' ) ),
		array( 0x9204, 10, 1, rationals( $le, array( array( 1, 3 ) ) ) ),
		array( 0x920A, 5, 1, rationals( $le, array( array( 678, 100 ) ) ) ),
		array( 0x927C, 7, strlen( $maker ), $maker ),
		array( 0xA405, 3, 1, $short( 24 ) ),
		array_merge( array( 0xA433 ), ascii( SAMPLE_MAKE ) ),
		array_merge( array( 0xA434 ), ascii( SAMPLE_LENS ) ),
	);

	$gps = array();
	if ( $with_gps ) {
		$gps = array(
			array( 0x0000, 1, 4, "\x02\x02\x00\x00" ),
			array_merge( array( 0x0001 ), ascii( $lat < 0 ? 'S' : 'N' ) ),
			array( 0x0002, 5, 3, rationals( $le, $dms( $lat ) ) ),
			array_merge( array( 0x0003 ), ascii( $lng < 0 ? 'W' : 'E' ) ),
			array( 0x0004, 5, 3, rationals( $le, $dms( $lng ) ) ),
			array( 0x0005, 1, 1, "\x00" ),
			array( 0x0006, 5, 1, rationals( $le, array( array( 3456, 100 ) ) ) ),
			array( 0x0007, 5, 3, rationals( $le, array( array( 13, 1 ), array( 30, 1 ), array( 0, 1 ) ) ) ),
			array_merge( array( 0x0010 ), ascii( 'T' ) ),
			array( 0x0011, 5, 1, rationals( $le, array( array( 27050, 100 ) ) ) ),
			array_merge( array( 0x001D ), ascii( '2001:02:03' ) ),
		);
	}

	return tiff( $le, $ifd0, $exif, $gps );
}

function xmp_packet( bool $with_location = true ): string {
	$location = $with_location ? ' exif:GPSLatitude="' . xmp_coordinate( $GLOBALS['lat'], 'N', 'S' ) . '" exif:GPSLongitude="' . xmp_coordinate( $GLOBALS['lng'], 'E', 'W' ) . '" exif:GPSAltitudeRef="0" photoshop:City="' . SAMPLE_CITY . '" photoshop:Country="' . SAMPLE_COUNTRY . '"' : '';
	// ZZ / ZZZ: user-assigned ISO 3166 codes, no real country.
	$elements = $with_location ? '
   <exif:GPSAltitude>3456/100</exif:GPSAltitude>
   <exif:GPSTimeStamp>2001-02-03T13:30:00Z</exif:GPSTimeStamp>
   <Iptc4xmpCore:Location>' . SAMPLE_LOCATION . '</Iptc4xmpCore:Location>
   <Iptc4xmpExt:LocationCreated>
    <rdf:Bag>
     <rdf:li rdf:parseType="Resource">
      <Iptc4xmpExt:City>' . SAMPLE_CITY . '</Iptc4xmpExt:City>
      <Iptc4xmpExt:ProvinceState>' . SAMPLE_REGION . '</Iptc4xmpExt:ProvinceState>
      <Iptc4xmpExt:CountryCode>ZZ</Iptc4xmpExt:CountryCode>
      <Iptc4xmpExt:Sublocation>' . SAMPLE_SUBLOCATION . '</Iptc4xmpExt:Sublocation>
     </rdf:li>
    </rdf:Bag>
   </Iptc4xmpExt:LocationCreated>' : '';

	return '<?xpacket begin="' . "\xEF\xBB\xBF" . '" id="W5M0MpCehiHzreSzNTczkc9d"?>
<x:xmpmeta xmlns:x="adobe:ns:meta/">
 <rdf:RDF xmlns:rdf="http://www.w3.org/1999/02/22-rdf-syntax-ns#">
  <rdf:Description rdf:about=""
    xmlns:xmp="http://ns.adobe.com/xap/1.0/"
    xmlns:exif="http://ns.adobe.com/exif/1.0/"
    xmlns:photoshop="http://ns.adobe.com/photoshop/1.0/"
    xmlns:Iptc4xmpCore="http://iptc.org/std/Iptc4xmpCore/1.0/xmlns/"
    xmlns:Iptc4xmpExt="http://iptc.org/std/Iptc4xmpExt/2008-02-29/"
    xmlns:dc="http://purl.org/dc/elements/1.1/"
    xmp:CreatorTool="HEJ test"' . $location . '>' . $elements . '
   <dc:title><rdf:Alt><rdf:li xml:lang="x-default">' . SAMPLE_TITLE . '</rdf:li></rdf:Alt></dc:title>
  </rdf:Description>
 </rdf:RDF>
</x:xmpmeta>
' . str_repeat( ' ', 200 ) . '
<?xpacket end="w"?>';
}

function iptc_iim(): string {
	$ds = static fn( int $rec, int $num, string $value ): string => "\x1C" . chr( $rec ) . chr( $num ) . pack( 'n', strlen( $value ) ) . $value;
	return $ds( 1, 90, "\x1B%G" ) . $ds( 2, 5, SAMPLE_TITLE ) . $ds( 2, 90, SAMPLE_CITY ) . $ds( 2, 92, SAMPLE_SUBLOCATION ) . $ds( 2, 95, SAMPLE_REGION ) . $ds( 2, 100, 'ZZZ' ) . $ds( 2, 101, SAMPLE_COUNTRY );
}

function photoshop_resources( string $iim ): string {
	$res = static function ( int $id, string $data ): string {
		return '8BIM' . pack( 'n', $id ) . "\0\0" . pack( 'N', strlen( $data ) ) . $data . ( strlen( $data ) % 2 ? "\0" : '' );
	};
	return $res( 0x0404, $iim ) . $res( 0x0425, md5( $iim, true ) );
}

function segment( int $marker, string $payload ): string {
	return "\xFF" . chr( $marker ) . pack( 'n', strlen( $payload ) + 2 ) . $payload;
}

function gd_image( int $w = 96, int $h = 64 ) {
	mt_srand( 42 );
	$im = imagecreatetruecolor( $w, $h );
	for ( $y = 0; $y < $h; $y++ ) {
		for ( $x = 0; $x < $w; $x++ ) {
			imagesetpixel( $im, $x, $y, imagecolorallocate( $im, mt_rand( 0, 255 ), ( $x * 3 ) % 256, ( $y * 4 ) % 256 ) );
		}
	}
	return $im;
}

function gd_jpeg(): string {
	ob_start();
	imagejpeg( gd_image(), null, 90 );
	return (string) ob_get_clean();
}

/**
 * JPEG with EXIF (GPS), XMP (GPS + places), IPTC (places), ICC and an embedded second image with GPS.
 */
function sample_jpeg( bool $le = true, array $extra_segments = array() ): string {
	$base = gd_jpeg();
	$head = segment( 0xE1, "Exif\0\0" . sample_tiff( $le ) )
		. segment( 0xE1, "http://ns.adobe.com/xap/1.0/\0" . xmp_packet() )
		. segment( 0xED, "Photoshop 3.0\0" . photoshop_resources( iptc_iim() ) )
		. segment( 0xE2, "ICC_PROFILE\0\x01\x01" . str_repeat( "\x11", 64 ) )
		. implode( '', $extra_segments );

	$main      = "\xFF\xD8" . $head . substr( $base, 2 );
	$embedded  = "\xFF\xD8" . segment( 0xE1, "Exif\0\0" . sample_tiff( ! $le, true, $GLOBALS['embedded_lat'], $GLOBALS['embedded_lng'] ) ) . substr( $base, 2 );

	return $main . $embedded;
}

/**
 * Offsets of all bytes inside APP1/APP13 payloads of every JPEG stream in the file.
 */
function metadata_ranges( string $bytes ): array {
	$ranges = array();
	$pos    = 0;
	while ( false !== ( $soi = strpos( $bytes, "\xFF\xD8\xFF", $pos ) ) ) {
		$p = $soi + 2;
		while ( $p + 4 <= strlen( $bytes ) && "\xFF" === $bytes[ $p ] ) {
			$m = ord( $bytes[ $p + 1 ] );
			if ( 0xDA === $m || 0xD9 === $m ) {
				break;
			}
			$len = unpack( 'n', $bytes, $p + 2 )[1];
			if ( 0xE1 === $m || 0xED === $m ) {
				$ranges[] = array( $p + 4, $p + 2 + $len );
			}
			$p += 2 + $len;
		}
		$pos = $p + 1;
	}
	return $ranges;
}

function diff_outside( string $a, string $b, array $ranges ): int {
	$outside = 0;
	$len     = min( strlen( $a ), strlen( $b ) );
	for ( $i = 0; $i < $len; $i++ ) {
		if ( $a[ $i ] === $b[ $i ] ) {
			continue;
		}
		$inside = false;
		foreach ( $ranges as list( $s, $e ) ) {
			if ( $i >= $s && $i < $e ) {
				$inside = true;
				break;
			}
		}
		if ( ! $inside ) {
			++$outside;
		}
	}
	return $outside;
}

function pixels_equal( string $a, string $b ): bool {
	$ia = imagecreatefromstring( $a );
	$ib = imagecreatefromstring( $b );
	if ( false === $ia || false === $ib || imagesx( $ia ) !== imagesx( $ib ) || imagesy( $ia ) !== imagesy( $ib ) ) {
		return false;
	}
	for ( $y = 0; $y < imagesy( $ia ); $y++ ) {
		for ( $x = 0; $x < imagesx( $ia ); $x++ ) {
			if ( imagecolorat( $ia, $x, $y ) !== imagecolorat( $ib, $x, $y ) ) {
				return false;
			}
		}
	}
	return true;
}

function exif_of( string $path ): array {
	if ( ! function_exists( 'exif_read_data' ) ) {
		return array();
	}
	$data = @exif_read_data( $path, null, true );
	return is_array( $data ) ? $data : array();
}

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

$dir = sys_get_temp_dir() . '/hej-micro-gps-test-' . bin2hex( random_bytes( 4 ) );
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
check( '' === \HejChris\Microblog\Gps\Formats\Png::validate( (string) file_get_contents( $path ) ), 'chunk CRCs valid' );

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

// Clean up.
foreach ( array_merge( glob( "{$dir}/*" ), glob( "{$dir}/.*.tmp" ) ) as $file ) {
	unlink( $file );
}
rmdir( $dir );

fwrite( STDOUT, sprintf( "\n%d passed, %d failed\n", $GLOBALS['passes'], $GLOBALS['failures'] ) );
exit( $GLOBALS['failures'] > 0 ? 1 : 0 );
