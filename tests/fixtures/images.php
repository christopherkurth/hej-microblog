<?php
/**
 * Builders for test images: TIFF (EXIF with GPS), XMP, IPTC, JPEG with an
 * embedded second image, and helpers to compare files. All values are
 * invented; the coordinates come from $GLOBALS['lat'] / ['lng'] (and
 * ['embedded_lat'] / ['embedded_lng']), which the test script draws from
 * its seed.
 *
 * @package hej-microblog
 * @since   1.0.0-rc.1
 */

declare(strict_types=1);

// phpcs:disable -- Test fixture, never shipped (.distignore).

/**
 * Coordinate as XMP writes it: "DDD,MM.mmmmK" (degrees, decimal minutes, reference).
 */
function xmp_coordinate( float $value, string $positive, string $negative ): string {
	$abs     = abs( $value );
	$degrees = (int) floor( $abs );
	return sprintf( '%d,%.4F%s', $degrees, ( $abs - $degrees ) * 60, $value < 0 ? $negative : $positive );
}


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
