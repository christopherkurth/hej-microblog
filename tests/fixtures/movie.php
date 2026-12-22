<?php
/**
 * Builders for test containers: MP4/MOV (ISOBMFF/QuickTime) boxes, small
 * HEIF/AVIF still images, motion photos. Everything is built at runtime; no
 * binary test file is part of the repository.
 *
 * Shared by tests/standalone/ and the Playground tests in tests/wordpress/
 * (mounted as /fixtures there). Plain functions with the prefix mov_.
 *
 * @package hej-microblog
 * @since   1.0.0-rc.1
 */

declare(strict_types=1);

// phpcs:disable -- Test fixture, never shipped (.distignore).

/** UUID of an XMP box. */
const MOV_XMP_UUID = "\xBE\x7A\xCF\xCB\x97\xA9\x42\xE8\x9C\x71\x99\x94\x91\xE3\xAF\xAC";

function mov_box( string $type, string $payload ): string {
	return pack( 'N', 8 + strlen( $payload ) ) . $type . $payload;
}

/** Box with a 64-bit size field. */
function mov_box64( string $type, string $payload ): string {
	$size = 16 + strlen( $payload );
	return pack( 'N', 1 ) . $type . pack( 'NN', intdiv( $size, 4294967296 ), $size % 4294967296 ) . $payload;
}

function mov_full( string $type, string $payload, int $version = 0, int $flags = 0 ): string {
	return mov_box( $type, chr( $version ) . substr( pack( 'N', $flags ), 1 ) . $payload );
}

function mov_ftyp( string $major = 'isom', array $compatible = array( 'isom', 'iso2', 'avc1', 'mp41' ) ): string {
	return mov_box( 'ftyp', $major . pack( 'N', 512 ) . implode( '', $compatible ) );
}

function mov_mvhd(): string {
	return mov_full( 'mvhd', pack( 'NNNN', 0, 0, 600, 1200 ) . pack( 'N', 0x00010000 ) . pack( 'n', 0x0100 ) . str_repeat( "\0", 10 ) . pack( 'N9', 0x00010000, 0, 0, 0, 0x00010000, 0, 0, 0, 0x40000000 ) . str_repeat( "\0", 24 ) . pack( 'N', 2 ) );
}

function mov_hdlr( string $handler, string $name = '' ): string {
	return mov_full( 'hdlr', "\0\0\0\0" . $handler . str_repeat( "\0", 12 ) . $name . "\0" );
}

/** Sample entry: 6 reserved bytes, data reference index, then the rest. */
function mov_entry( string $type, string $rest = '' ): string {
	return mov_box( $type, str_repeat( "\0", 6 ) . pack( 'n', 1 ) . $rest );
}

function mov_stsd( string ...$entries ): string {
	return mov_full( 'stsd', pack( 'N', count( $entries ) ) . implode( '', $entries ) );
}

/** Timed metadata sample entry of Apple (mebx) with the given key names. */
function mov_mebx( array $keys ): string {
	$table = '';
	foreach ( array_values( $keys ) as $i => $key ) {
		$table .= mov_box( pack( 'N', $i + 1 ), mov_box( 'keyd', 'mdta' . $key ) . mov_box( 'dtyp', pack( 'N', 0 ) . pack( 'N', 1 ) ) );
	}
	return mov_entry( 'mebx', mov_box( 'keys', $table ) );
}

/**
 * A track with handler and sample entries, optional user data and meta.
 */
function mov_trak( string $handler, array $entries, string $extra = '' ): string {
	$stbl = mov_box( 'stbl', mov_stsd( ...$entries ) . mov_full( 'stts', pack( 'N', 0 ) ) . mov_full( 'stsc', pack( 'N', 0 ) ) . mov_full( 'stsz', pack( 'NN', 0, 0 ) ) . mov_full( 'stco', pack( 'N', 0 ) ) );
	$minf = mov_box( 'minf', mov_hdlr( 'alis' ) . mov_box( 'dinf', mov_full( 'dref', pack( 'N', 1 ) . mov_full( 'alis', '', 0, 1 ) ) ) . $stbl );
	$mdia = mov_box( 'mdia', mov_full( 'mdhd', pack( 'NNNN', 0, 0, 600, 1200 ) . pack( 'nn', 0x55C4, 0 ) ) . mov_hdlr( $handler, 'Core Media' ) . $minf );
	return mov_box( 'trak', mov_full( 'tkhd', pack( 'NNNNN', 0, 0, 1, 0, 1200 ) . str_repeat( "\0", 60 ), 0, 3 ) . $mdia . $extra );
}

function mov_video_trak( string $extra = '' ): string {
	return mov_trak( 'vide', array( mov_entry( 'avc1', str_repeat( "\0", 70 ) ) ), $extra );
}

function mov_sound_trak(): string {
	return mov_trak( 'soun', array( mov_entry( 'mp4a', str_repeat( "\0", 20 ) ) ) );
}

/** ISO 6709 string as Apple and Android write it. */
function mov_iso6709( float $lat, float $lng, ?float $alt = null ): string {
	return sprintf( '%+08.4f%+09.4f', $lat, $lng ) . ( null === $alt ? '' : sprintf( '%+.3f', $alt ) ) . '/';
}

/** QuickTime user data text item (©xyz, ©mak …): length, language, text. */
function mov_qt_text( string $type, string $text ): string {
	return mov_box( $type, pack( 'nn', strlen( $text ), 0x15C7 ) . $text );
}

function mov_fixed( float $value ): string {
	$int = (int) round( $value * 65536 );
	return pack( 'N', $int < 0 ? $int + 4294967296 : $int );
}

/** 3GPP location box. */
function mov_loci( float $lat, float $lng, string $name ): string {
	return mov_full( 'loci', pack( 'n', 0x15C7 ) . $name . "\0" . "\0" . mov_fixed( $lng ) . mov_fixed( $lat ) . mov_fixed( 12.5 ) . "Earth\0" . "Test note\0" );
}

/** Metadata data atom: type indicator (1 UTF-8, 2 UTF-16, 23 float32, 13 JPEG …), locale 0. */
function mov_data( int $type, string $value ): string {
	return mov_box( 'data', pack( 'NN', $type, 0 ) . $value );
}

/**
 * QuickTime metadata with keys and ilst (handler mdta).
 *
 * @param array<int, array{0: string, 1: int, 2: string}> $items Key, data type, value.
 * @param bool $iso Whether meta is a full box (ISO) or not (QuickTime).
 */
function mov_keys_meta( array $items, bool $iso = false ): string {
	$keys = '';
	$ilst = '';
	foreach ( array_values( $items ) as $i => $item ) {
		$keys .= pack( 'N', 8 + strlen( $item[0] ) ) . 'mdta' . $item[0];
		$ilst .= mov_box( pack( 'N', $i + 1 ), mov_data( $item[1], $item[2] ) );
	}
	$body = mov_hdlr( 'mdta' ) . mov_full( 'keys', pack( 'N', count( $items ) ) . $keys ) . mov_box( 'ilst', $ilst );
	return $iso ? mov_full( 'meta', $body ) : mov_box( 'meta', $body );
}

/**
 * iTunes-style metadata (handler mdir) with ilst items by type, e.g. ©xyz or covr.
 *
 * @param array<int, array{0: string, 1: int, 2: string}> $items Item type, data type, value.
 */
function mov_mdir_meta( array $items ): string {
	$ilst = '';
	foreach ( $items as $item ) {
		$ilst .= mov_box( $item[0], mov_data( $item[1], $item[2] ) );
	}
	return mov_full( 'meta', mov_hdlr( 'mdir' ) . mov_box( 'ilst', $ilst ) );
}

function mov_uuid_xmp( string $xmp ): string {
	return mov_box( 'uuid', MOV_XMP_UUID . $xmp );
}

function mov_xmp( float $lat, float $lng, string $city = 'Example City' ): string {
	$coord = static function ( float $value, string $pos, string $neg ): string {
		$abs = abs( $value );
		$deg = (int) floor( $abs );
		return sprintf( '%d,%.4F%s', $deg, ( $abs - $deg ) * 60, $value < 0 ? $neg : $pos );
	};
	return '<?xpacket begin="' . "\xEF\xBB\xBF" . '" id="W5M0MpCehiHzreSzNTczkc9d"?>'
		. '<x:xmpmeta xmlns:x="adobe:ns:meta/"><rdf:RDF xmlns:rdf="http://www.w3.org/1999/02/22-rdf-syntax-ns#">'
		. '<rdf:Description rdf:about="" xmlns:exif="http://ns.adobe.com/exif/1.0/" xmlns:photoshop="http://ns.adobe.com/photoshop/1.0/" xmlns:xmp="http://ns.adobe.com/xap/1.0/"'
		. ' xmp:CreatorTool="HEJ test" exif:GPSLatitude="' . $coord( $lat, 'N', 'S' ) . '" exif:GPSLongitude="' . $coord( $lng, 'E', 'W' ) . '" photoshop:City="' . $city . '"/>'
		. '</rdf:RDF></x:xmpmeta>' . str_repeat( ' ', 64 ) . '<?xpacket end="w"?>';
}

/** Media data with a recognizable pattern (never contains "ftyp"). */
function mov_mdat( int $length = 2048, bool $wide = false ): string {
	$data = substr( str_repeat( "\x00\x00\x00\x10\x65\x88\x84\x00", (int) ceil( $length / 8 ) ), 0, $length );
	return mov_box( 'mdat', $data );
}

/**
 * A complete movie: ftyp, moov (mvhd, tracks, movie level extras), mdat.
 *
 * @param string $moov_extra Boxes appended inside moov (udta, meta …).
 * @param array  $tracks     Track boxes (default: video and sound).
 * @param bool   $moov_last  Whether moov follows mdat.
 * @param string $ftyp       ftyp box ('' for a legacy QuickTime file without it).
 * @param string $tail       Top-level boxes after everything else.
 */
function mov_movie( string $moov_extra = '', ?array $tracks = null, bool $moov_last = false, ?string $ftyp = null, string $tail = '', ?string $mdat = null ): string {
	$tracks ??= array( mov_video_trak(), mov_sound_trak() );
	$moov    = mov_box( 'moov', mov_mvhd() . implode( '', $tracks ) . $moov_extra );
	$mdat  ??= mov_mdat();
	$ftyp  ??= mov_ftyp();
	return $moov_last ? $ftyp . mov_box( 'wide', '' ) . $mdat . $moov . $tail : $ftyp . $moov . mov_box( 'free', str_repeat( "\0", 16 ) ) . $mdat . $tail;
}

/** Text metadata sample entry (mett): content encoding and MIME type, both zero-terminated. */
function mov_mett( string $mime, string $encoding = '' ): string {
	return mov_entry( 'mett', $encoding . "\0" . $mime . "\0" );
}

/**
 * A track whose samples lie in one chunk at an absolute offset (stsz, stsc, stco).
 *
 * @param int[] $sizes Sample sizes.
 */
function mov_sample_trak( string $handler, array $entries, array $sizes, int $offset ): string {
	$stsz = mov_full( 'stsz', pack( 'NN', 0, count( $sizes ) ) . ( array() === $sizes ? '' : pack( 'N*', ...$sizes ) ) );
	$stsc = mov_full( 'stsc', pack( 'N', 1 ) . pack( 'NNN', 1, count( $sizes ), 1 ) );
	$stco = mov_full( 'stco', pack( 'N', 1 ) . pack( 'N', $offset ) );
	$stbl = mov_box( 'stbl', mov_stsd( ...$entries ) . mov_full( 'stts', pack( 'N', 0 ) ) . $stsc . $stsz . $stco );
	$minf = mov_box( 'minf', mov_hdlr( 'alis' ) . mov_box( 'dinf', mov_full( 'dref', pack( 'N', 1 ) . mov_full( 'alis', '', 0, 1 ) ) ) . $stbl );
	$mdia = mov_box( 'mdia', mov_full( 'mdhd', pack( 'NNNN', 0, 0, 600, 1200 ) . pack( 'nn', 0x55C4, 0 ) ) . mov_hdlr( $handler, 'Core Media' ) . $minf );
	return mov_box( 'trak', mov_full( 'tkhd', pack( 'NNNNN', 0, 0, 3, 0, 1200 ) . str_repeat( "\0", 60 ), 0, 3 ) . $mdia );
}

/**
 * A movie with a metadata track whose one sample sits in a second mdat at the end.
 *
 * The chunk offset is absolute, so the movie is built twice: once to learn where
 * the sample lands, once with that offset (same length).
 *
 * @param string[] $entries Sample entries of the metadata track.
 * @param string   $sample  Sample bytes.
 */
function mov_movie_with_sample( array $entries, string $sample, string $moov_extra = '' ): string {
	$build = static function ( int $offset ) use ( $entries, $sample, $moov_extra ): string {
		$tracks = array( mov_video_trak(), mov_sound_trak(), mov_sample_trak( 'meta', $entries, array( strlen( $sample ) ), $offset ) );
		return mov_movie( $moov_extra, $tracks, false, null, mov_box( 'mdat', $sample ) );
	};
	$draft = $build( 0 );
	return $build( strlen( $draft ) - strlen( $sample ) );
}

/** MPEG-4 descriptor (ISO/IEC 14496-1 7.2.2): tag, expandable size (1 or 4 bytes), payload. */
function mp_descr( int $tag, string $payload, bool $long = false ): string {
	$size = strlen( $payload );
	if ( $long ) {
		$head = chr( 0x80 | ( ( $size >> 21 ) & 0x7F ) ) . chr( 0x80 | ( ( $size >> 14 ) & 0x7F ) ) . chr( 0x80 | ( ( $size >> 7 ) & 0x7F ) ) . chr( $size & 0x7F );
	} else {
		$head = chr( $size );
	}
	return chr( $tag ) . $head . $payload;
}

/** Frame score descriptor (0xC3): float32 score, int64 presentation timestamp in µs. */
function mp_frame_score( float $score, int $timestamp, bool $long = false ): string {
	return mp_descr( 0xC3, pack( 'G', $score ) . pack( 'J', $timestamp ), $long );
}

/**
 * The one sample of a Motion Photo metadata track ("application/motionphoto-image-meta"),
 * as specified at https://developer.android.com/media/platform/motion-photo-format.
 */
function mp_metadata_sample( int $frames = 2, bool $long = false ): string {
	$track = pack( 'N', $frames );
	for ( $i = 0; $i < $frames; $i++ ) {
		$track .= mp_frame_score( 0.25 * ( $i % 4 ), 33333 * $i, $long );
	}
	$score = mp_descr( 0xC1, pack( 'N', 1 ) . mp_frame_score( 0.5, 1500000, $long ) . mp_descr( 0xC2, $track, $long ), $long );
	$flags = mp_descr( 0xC4, mp_descr( 0xC5, "\x80", $long ) . mp_descr( 0xC5, "\x00", $long ), $long );
	return mp_descr( 0xC0, $score . $flags, $long );
}

/** Fragment: moof with mfhd and a traf, optional extras in moof and traf. */
function mov_moof( string $traf_extra = '', string $moof_extra = '' ): string {
	return mov_box( 'moof', mov_full( 'mfhd', pack( 'N', 1 ) ) . mov_box( 'traf', mov_full( 'tfhd', pack( 'N', 1 ), 0, 0x020000 ) . $traf_extra ) . $moof_extra );
}

// ---------------------------------------------------------------------------
// HEIF / AVIF still images (structure only, no decodable image data).
// ---------------------------------------------------------------------------

/**
 * Small HEIF container: ftyp, meta (hdlr pict, pitm, iinf with an image item
 * and an Exif item, iloc pointing into mdat), mdat; optional extra top-level boxes.
 *
 * @param string $tiff  TIFF block of the Exif item.
 * @param string $brand Major brand (heic, avif …).
 * @param string $after Top-level boxes after mdat (mpvd, moov, appended movie).
 */
function mov_heif( string $tiff, string $brand = 'heic', string $after = '', ?array $compatible = null ): string {
	$compatible ??= array( 'mif1', $brand, 'miaf' );
	$ftyp         = mov_box( 'ftyp', $brand . pack( 'N', 0 ) . implode( '', $compatible ) );
	$image        = str_repeat( "\x5A", 64 );
	$exif         = pack( 'N', 6 ) . "Exif\0\0" . $tiff;
	$infe         = static fn( int $id, string $type ): string => mov_full( 'infe', pack( 'nn', $id, 0 ) . $type . "\0", 2 );
	$iinf         = mov_full( 'iinf', pack( 'n', 2 ) . $infe( 1, 'hvc1' ) . $infe( 2, 'Exif' ) );
	$pitm         = mov_full( 'pitm', pack( 'n', 1 ) );
	$build        = static function ( int $mdat_body ) use ( $image, $exif ): string {
		// Version 0: offset size 4, length size 4, base offset size 0.
		return mov_full( 'iloc', chr( 0x44 ) . chr( 0x00 ) . pack( 'n', 2 )
			. pack( 'nn', 1, 0 ) . pack( 'n', 1 ) . pack( 'NN', $mdat_body, strlen( $image ) )
			. pack( 'nn', 2, 0 ) . pack( 'n', 1 ) . pack( 'NN', $mdat_body + strlen( $image ), strlen( $exif ) ) );
	};
	$meta_len  = strlen( mov_full( 'meta', mov_hdlr( 'pict' ) . $pitm . $build( 0 ) . $iinf ) );
	$mdat_body = strlen( $ftyp ) + $meta_len + 8;
	$meta      = mov_full( 'meta', mov_hdlr( 'pict' ) . $pitm . $build( $mdat_body ) . $iinf );
	return $ftyp . $meta . mov_box( 'mdat', $image . $exif ) . $after;
}
