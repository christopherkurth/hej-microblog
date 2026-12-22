<?php
/**
 * Videos in ISOBMFF/QuickTime containers (MP4, MOV, M4V, 3GP): location data
 * in the movie metadata.
 *
 * Reads through a Reader, so a video is never loaded as a whole: only box
 * headers and the payload of metadata boxes are read, media data (mdat) is
 * skipped. moov may come before or after mdat, sizes may be 64-bit or 0
 * (up to the end). Depth, number of boxes and the bytes read are limited;
 * beyond a limit the scan fails with limit_exceeded.
 *
 * Location data is looked for in
 * - udta of the movie, of every track and of movie fragments (moof/traf):
 *   ©xyz (ISO 6709 text) and loci (3GPP),
 * - meta with keys/ilst (QuickTime "mdta") on the same levels: every key
 *   whose name clearly names a location (com.apple.quicktime.location.*,
 *   names with "location", "gps", "latitude" …),
 * - ilst items of type ©xyz (iTunes style meta in udta),
 * - XMP in uuid boxes and in udta/XMP_,
 * - cover images (covr) with EXIF/XMP: cleaned like a photo, in place.
 * meta exists as ISO full box and in the QuickTime layout without version
 * and flags; both are read.
 *
 * Removal never moves a box and never changes a size or an offset: every
 * value is overwritten in place with the same length. Text gets spaces in
 * its encoding; binary values get zero bytes and the data type 0 (so no
 * reader shows 0° as a place); a loci box gets zero bytes and becomes a
 * free box of the same size. Blank and zeroed values count as "no
 * location" when the file is read again. Timed metadata tracks cannot be cleaned in place. Tracks with a running
 * location (gpmd, camm, rtmd, mebx with a location key) fail with
 * location_track, metadata tracks of an unknown kind with unknown_track;
 * mebx without a location key (iPhone: orientation, faces, Live Photo) is
 * fine. Subtitle tracks (e.g. of drones) are not evaluated. Plain PHP
 * without WordPress functions, so it can be tested on its own.
 *
 * @package hej-microblog
 * @since   1.0.0-rc.1
 */

declare(strict_types=1);

namespace HejChris\Microblog\Gps\Formats;

use HejChris\Microblog\Gps\Reader;
use HejChris\Microblog\Gps\Report;
use HejChris\Microblog\Gps\Xmp;
use RuntimeException;

defined( 'ABSPATH' ) || exit;

/**
 * Video parser.
 *
 * @since 1.0.0-rc.1
 */
final class Movie {

	/**
	 * Brands of video files (major or compatible). 3GPP brands are matched by prefix.
	 *
	 * @since 1.0.0-rc.1
	 * @var string[]
	 */
	public const array BRANDS = array( 'isom', 'iso2', 'iso3', 'iso4', 'iso5', 'iso6', 'iso7', 'iso8', 'iso9', 'mp41', 'mp42', 'mp71', 'avc1', 'hvc1', 'M4V ', 'M4VH', 'M4VP', 'qt  ', 'mmp4', 'MSNV', 'XAVC', 'dash', 'f4v ', 'CAEP', 'caqv' );

	/**
	 * Top-level box types a QuickTime file without ftyp may start with.
	 *
	 * @since 1.0.0-rc.1
	 * @var string[]
	 */
	public const array LEGACY_FIRST = array( 'moov', 'mdat', 'wide', 'free', 'skip', 'pnot' );

	/**
	 * Sample entries of timed metadata with a running location.
	 *
	 * GoPro (gpmd), camera motion metadata (camm), Sony real-time metadata (rtmd).
	 *
	 * @since 1.0.0-rc.1
	 * @var string[]
	 */
	private const array LOCATION_ENTRIES = array( 'gpmd', 'camm', 'rtmd' );

	/**
	 * Default limits: nesting depth, number of boxes, bytes of one metadata box, bytes read in total.
	 *
	 * @since 1.0.0-rc.1
	 * @var array{depth: int, boxes: int, block: int, total: int}
	 */
	private const array LIMITS = array(
		'depth' => 12,
		'boxes' => 200000,
		'block' => 16777216,
		'total' => 67108864,
	);

	/**
	 * Data.
	 *
	 * @since 1.0.0-rc.1
	 * @var Reader
	 */
	private Reader $reader;

	/**
	 * Result.
	 *
	 * @since 1.0.0-rc.1
	 * @var Report
	 */
	private Report $report;

	/**
	 * Replacements: offset => new bytes of the same length.
	 *
	 * @since 1.0.0-rc.1
	 * @var array<int, string>
	 */
	private array $patches = array();

	/**
	 * Limits of this scan.
	 *
	 * @since 1.0.0-rc.1
	 * @var array{depth: int, boxes: int, block: int, total: int}
	 */
	private array $limits;

	/**
	 * Boxes seen.
	 *
	 * @since 1.0.0-rc.1
	 * @var int
	 */
	private int $boxes = 0;

	/**
	 * Payload bytes read.
	 *
	 * @since 1.0.0-rc.1
	 * @var int
	 */
	private int $read = 0;

	/**
	 * Constructor.
	 *
	 * @since 1.0.0-rc.1
	 *
	 * @param Reader             $reader Data.
	 * @param array<string, int> $limits Limits that differ from the defaults (tests).
	 */
	private function __construct( Reader $reader, array $limits ) {
		$this->reader         = $reader;
		$this->report         = new Report();
		$this->report->format = 'video';
		$this->limits         = array_merge( self::LIMITS, array_intersect_key( $limits, self::LIMITS ) );
	}

	/**
	 * Whether a brand belongs to a video file.
	 *
	 * @since 1.0.0-rc.1
	 *
	 * @param string $brand Four characters.
	 * @return bool
	 */
	public static function is_video_brand( string $brand ): bool {
		return in_array( $brand, self::BRANDS, true ) || 1 === preg_match( '/^3g(?:p|2|e|g|s|r)[0-9a-z]$/', $brand );
	}

	/**
	 * Reads the brands of an ftyp box at an offset.
	 *
	 * @since 1.0.0-rc.1
	 *
	 * @param string $bytes  Data (at least the ftyp box).
	 * @param int    $offset Start of the box.
	 * @return string[] Major and compatible brands, empty if there is no well-formed ftyp box.
	 */
	public static function brands( string $bytes, int $offset = 0 ): array {
		if ( 'ftyp' !== substr( $bytes, $offset + 4, 4 ) || strlen( $bytes ) < $offset + 16 ) {
			return array();
		}

		$size = (int) unpack( 'N', $bytes, $offset )[1];

		if ( $size < 16 || $size > 4096 || 0 !== $size % 4 ) {
			return array();
		}

		$brands = array( substr( $bytes, $offset + 8, 4 ) );
		$end    = min( strlen( $bytes ), $offset + $size );

		for ( $pos = $offset + 16; $pos + 4 <= $end; $pos += 4 ) {
			$brands[] = substr( $bytes, $pos, 4 );
		}

		foreach ( $brands as $brand ) {
			if ( "\0\0\0\0" !== $brand && 1 !== preg_match( '/^[\x20-\x7E]{4}$/', $brand ) ) {
				return array();
			}
		}

		return $brands;
	}

	/**
	 * Whether data starts like a QuickTime file without ftyp.
	 *
	 * @since 1.0.0-rc.1
	 *
	 * @param string $head First bytes.
	 * @return bool
	 */
	public static function is_legacy( string $head ): bool {
		if ( strlen( $head ) < 8 || ! in_array( substr( $head, 4, 4 ), self::LEGACY_FIRST, true ) ) {
			return false;
		}

		$size = (int) unpack( 'N', $head )[1];

		return 1 === $size || $size >= 8;
	}

	/**
	 * Scans a range for location data.
	 *
	 * Modes: movie (a video file or a video embedded in a photo: moov
	 * required), sequence (a HEIF image sequence: only moov and moof, the
	 * still image parser handles the rest).
	 *
	 * @since 1.0.0-rc.1
	 *
	 * @param Reader             $reader Data.
	 * @param int                $start  Start of the movie.
	 * @param int                $end    End of the movie.
	 * @param string             $mode   movie or sequence.
	 * @param array<string, int> $limits Limits that differ from the defaults (tests).
	 * @return array{report: Report, patches: array<int, string>}
	 */
	public static function scan( Reader $reader, int $start, int $end, string $mode = 'movie', array $limits = array() ): array {
		$movie = new self( $reader, $limits );

		try {
			$movie->top( $start, $end, $mode );
		} catch ( RuntimeException $e ) {
			$code = in_array( $e->getMessage(), array( 'limit_exceeded', 'unreadable' ), true ) ? $e->getMessage() : 'parse_error';
			$movie->report->add_error( $code );
			$movie->patches = array();
		}

		ksort( $movie->patches );

		return array(
			'report'  => $movie->report,
			'patches' => $movie->patches,
		);
	}

	/**
	 * Checks the box structure of a movie.
	 *
	 * @since 1.0.0-rc.1
	 *
	 * @param Reader $reader Data.
	 * @param int    $start  Start.
	 * @param int    $end    End, null for the end of the data.
	 * @return string '' if valid, otherwise validation_failed.
	 */
	public static function validate( Reader $reader, int $start = 0, ?int $end = null ): string {
		$scan = self::scan( $reader, $start, $end ?? $reader->size() );

		return array_intersect( $scan['report']->errors, array( 'parse_error', 'limit_exceeded', 'unreadable' ) ) ? 'validation_failed' : '';
	}

	/**
	 * Walks the top-level boxes.
	 *
	 * @since 1.0.0-rc.1
	 *
	 * @param int    $start Start.
	 * @param int    $end   End.
	 * @param string $mode  movie or sequence.
	 * @return void
	 * @throws RuntimeException On a structural problem or a limit.
	 */
	private function top( int $start, int $end, string $mode ): void {
		$boxes = $this->children( $start, $end, 0 );
		$moov  = false;

		if ( 'movie' === $mode ) {
			$first = $boxes[0]['type'] ?? '';
			if ( 'ftyp' !== $first && ! in_array( $first, self::LEGACY_FIRST, true ) ) {
				throw new RuntimeException( 'parse_error' );
			}
		}

		foreach ( $boxes as $box ) {
			switch ( $box['type'] ) {
				case 'moov':
					$moov = true;
					$this->container( $box, 1, 'moov' );
					break;
				case 'moof':
					$this->container( $box, 1, 'moof' );
					break;
				case 'meta':
				case 'udta':
				case 'uuid':
					if ( 'movie' === $mode ) {
						$this->metadata( $box, 1 );
					}
					break;
			}
		}

		if ( ! $moov && 'movie' === $mode ) {
			throw new RuntimeException( 'parse_error' );
		}
	}

	/**
	 * Walks moov, trak, moof or traf.
	 *
	 * @since 1.0.0-rc.1
	 *
	 * @param array<string, int|string> $box   Box.
	 * @param int                       $depth Depth of its children.
	 * @param string                    $kind  moov, trak, moof or traf.
	 * @return void
	 * @throws RuntimeException On a structural problem or a limit.
	 */
	private function container( array $box, int $depth, string $kind ): void {
		foreach ( $this->children( (int) $box['body'], (int) $box['end'], $depth ) as $child ) {
			$type = $child['type'];

			if ( in_array( $type, array( 'meta', 'udta', 'uuid' ), true ) ) {
				$this->metadata( $child, $depth + 1 );
			} elseif ( 'moov' === $kind && 'trak' === $type ) {
				$this->track( $child, $depth + 1 );
			} elseif ( 'moof' === $kind && 'traf' === $type ) {
				$this->container( $child, $depth + 1, 'traf' );
			}
		}
	}

	/**
	 * Walks a track: its metadata and the kind of its samples.
	 *
	 * @since 1.0.0-rc.1
	 *
	 * @param array<string, int|string> $box   trak box.
	 * @param int                       $depth Depth of its children.
	 * @return void
	 * @throws RuntimeException On a structural problem or a limit.
	 */
	private function track( array $box, int $depth ): void {
		$handler = '';
		$entries = array();

		foreach ( $this->children( (int) $box['body'], (int) $box['end'], $depth ) as $child ) {
			if ( in_array( $child['type'], array( 'meta', 'udta', 'uuid' ), true ) ) {
				$this->metadata( $child, $depth + 1 );
				continue;
			}

			if ( 'mdia' !== $child['type'] ) {
				continue;
			}

			foreach ( $this->children( $child['body'], $child['end'], $depth + 1 ) as $mdia ) {
				if ( 'hdlr' === $mdia['type'] ) {
					$handler = $this->handler( $mdia );
				} elseif ( 'minf' === $mdia['type'] ) {
					$entries = $this->sample_entries( $mdia, $depth + 2 );
				}
			}
		}

		$this->classify_track( $handler, $entries );
	}

	/**
	 * Reads the handler type of a hdlr box.
	 *
	 * @since 1.0.0-rc.1
	 *
	 * @param array<string, int|string> $box hdlr box.
	 * @return string
	 * @throws RuntimeException If too short.
	 */
	private function handler( array $box ): string {
		if ( (int) $box['end'] - (int) $box['body'] < 12 ) {
			throw new RuntimeException( 'parse_error' );
		}

		return $this->payload( (int) $box['body'] + 8, 4 );
	}

	/**
	 * Lists the sample entries of a track (minf/stbl/stsd), with the keys of mebx entries.
	 *
	 * @since 1.0.0-rc.1
	 *
	 * @param array<string, int|string> $minf  minf box.
	 * @param int                       $depth Depth of its children.
	 * @return array<int, array{type: string, keys: string[]}>
	 * @throws RuntimeException On a structural problem or a limit.
	 */
	private function sample_entries( array $minf, int $depth ): array {
		$entries = array();

		foreach ( $this->children( (int) $minf['body'], (int) $minf['end'], $depth ) as $stbl ) {
			if ( 'stbl' !== $stbl['type'] ) {
				continue;
			}

			foreach ( $this->children( $stbl['body'], $stbl['end'], $depth + 1 ) as $stsd ) {
				if ( 'stsd' !== $stsd['type'] ) {
					continue;
				}

				if ( $stsd['end'] - $stsd['body'] < 8 ) {
					throw new RuntimeException( 'parse_error' );
				}

				foreach ( $this->children( $stsd['body'] + 8, $stsd['end'], $depth + 2 ) as $entry ) {
					$keys = array();

					// mebx: 8 bytes of the sample entry, then a keys box with one box per key (keyd: namespace, name).
					if ( 'mebx' === $entry['type'] && $entry['end'] - $entry['body'] > 8 ) {
						foreach ( $this->children( $entry['body'] + 8, $entry['end'], $depth + 3 ) as $table ) {
							if ( 'keys' !== $table['type'] ) {
								continue;
							}
							foreach ( $this->children( $table['body'], $table['end'], $depth + 4 ) as $key ) {
								foreach ( $this->children( $key['body'], $key['end'], $depth + 5 ) as $keyd ) {
									if ( 'keyd' === $keyd['type'] && $keyd['end'] - $keyd['body'] > 4 ) {
										$keys[] = $this->payload( $keyd['body'] + 4, $keyd['end'] - $keyd['body'] - 4 );
									}
								}
							}
						}
					}

					$entries[] = array(
						'type' => $entry['type'],
						'keys' => $keys,
					);
				}
			}
		}

		return $entries;
	}

	/**
	 * Records the problems of a timed metadata track.
	 *
	 * @since 1.0.0-rc.1
	 *
	 * @param string                                          $handler Handler type.
	 * @param array<int, array{type: string, keys: string[]}> $entries Sample entries.
	 * @return void
	 */
	private function classify_track( string $handler, array $entries ): void {
		if ( 'camm' === $handler ) {
			$this->report->add_error( 'location_track' );
			return;
		}

		foreach ( $entries as $entry ) {
			if ( in_array( $entry['type'], self::LOCATION_ENTRIES, true ) ) {
				$this->report->add_error( 'location_track' );
				return;
			}
		}

		// Only the handler meta carries timed metadata; media, subtitles and time codes do not.
		if ( 'meta' !== $handler ) {
			return;
		}

		foreach ( $entries as $entry ) {
			if ( 'mebx' !== $entry['type'] ) {
				$this->report->add_error( 'unknown_track' );
				continue;
			}

			foreach ( $entry['keys'] as $key ) {
				if ( self::is_location_key( $key ) ) {
					$this->report->add_error( 'location_track' );
					return;
				}
			}
		}

		if ( array() === $entries ) {
			$this->report->add_error( 'unknown_track' );
		}
	}

	/**
	 * Handles meta, udta and uuid boxes.
	 *
	 * @since 1.0.0-rc.1
	 *
	 * @param array<string, int|string> $box   Box.
	 * @param int                       $depth Depth of its children.
	 * @return void
	 * @throws RuntimeException On a structural problem or a limit.
	 */
	private function metadata( array $box, int $depth ): void {
		if ( $depth > $this->limits['depth'] ) {
			throw new RuntimeException( 'limit_exceeded' );
		}

		switch ( $box['type'] ) {
			case 'udta':
				$this->user_data( $box, $depth );
				break;
			case 'meta':
				$this->meta( $box, $depth );
				break;
			case 'uuid':
				if ( (int) $box['end'] - (int) $box['body'] >= 16 && Isobmff::XMP_UUID === $this->payload( (int) $box['body'], 16 ) ) {
					$this->xmp( (int) $box['body'] + 16, (int) $box['end'] );
				}
				break;
		}
	}

	/**
	 * Handles the children of udta.
	 *
	 * @since 1.0.0-rc.1
	 *
	 * @param array<string, int|string> $box   udta box.
	 * @param int                       $depth Depth of its children.
	 * @return void
	 * @throws RuntimeException On a structural problem or a limit.
	 */
	private function user_data( array $box, int $depth ): void {
		foreach ( $this->children( (int) $box['body'], (int) $box['end'], $depth, true ) as $child ) {
			switch ( $child['type'] ) {
				case "\xA9xyz":
					$this->text_item( $child, true );
					break;
				case "\xA9mak":
					$this->camera( 'make', $this->text_item( $child, false ) );
					break;
				case "\xA9mod":
					$this->camera( 'camera', $this->text_item( $child, false ) );
					break;
				case 'loci':
					$this->loci( $child );
					break;
				case 'XMP_':
					$this->xmp( $child['body'], $child['end'] );
					break;
				case 'meta':
				case 'uuid':
					$this->metadata( $child, $depth + 1 );
					break;
			}
		}
	}

	/**
	 * Reads (and for ©xyz blanks) a QuickTime user data text item.
	 *
	 * The item holds one or more strings, each with a 16-bit length and a
	 * language code. Some writers store an ilst style data atom instead.
	 *
	 * @since 1.0.0-rc.1
	 *
	 * @param array<string, int|string> $box      Item.
	 * @param bool                      $location Whether it holds a location (©xyz).
	 * @return string First text.
	 * @throws RuntimeException On a structural problem or a limit.
	 */
	private function text_item( array $box, bool $location ): string {
		$start  = (int) $box['body'];
		$length = (int) $box['end'] - $start;

		if ( $length >= 16 && 'data' === $this->payload( $start + 4, 4 ) ) {
			return $this->data_atoms( $box, $location ? "\xA9xyz" : '' );
		}

		$body  = $this->payload( $start, $length );
		$pos   = 0;
		$first = '';

		while ( $pos + 4 <= $length ) {
			$size = (int) unpack( 'n', $body, $pos )[1];

			if ( $pos + 4 + $size > $length ) {
				throw new RuntimeException( 'parse_error' );
			}

			$text  = substr( $body, $pos + 4, $size );
			$first = '' === $first ? $text : $first;

			if ( $location && ! self::neutral( $text ) ) {
				$this->found_coordinates( $text );
				$this->patch( $start + $pos + 4, str_repeat( ' ', $size ) );
			}

			$pos += 4 + $size;
		}

		if ( $pos < $length && '' !== trim( substr( $body, $pos ), "\0" ) ) {
			throw new RuntimeException( 'parse_error' );
		}

		return $first;
	}

	/**
	 * Reads and zeroes a 3GPP location box.
	 *
	 * @since 1.0.0-rc.1
	 *
	 * @param array<string, int|string> $box loci box (full box).
	 * @return void
	 * @throws RuntimeException On a structural problem or a limit.
	 */
	private function loci( array $box ): void {
		$start  = (int) $box['body'] + 4;
		$length = (int) $box['end'] - $start;

		if ( $length < 0 ) {
			throw new RuntimeException( 'parse_error' );
		}

		$body = $this->payload( $start, $length );

		if ( '' === trim( $body, "\0" ) ) {
			return;
		}

		$this->report->merge(
			array(
				'gps_found' => true,
				'gps'       => self::loci_values( $body ),
				'place'     => self::loci_place( $body ),
			),
			'quicktime'
		);
		// Zero coordinates would read as a real place (0°, 0°): the box becomes free space of the same size.
		$this->patch( (int) $box['start'] + 4, 'free' );
		$this->patch( $start, str_repeat( "\0", $length ) );
	}

	/**
	 * Coordinates of a loci payload (after version and flags).
	 *
	 * @since 1.0.0-rc.1
	 *
	 * @param string $body Payload.
	 * @return array<string, float>
	 */
	private static function loci_values( string $body ): array {
		$name_end = self::string_end( $body, 2 );

		// Name, its terminator, one byte role, then longitude, latitude, altitude (16.16 fixed point).
		if ( null === $name_end || $name_end + 2 + 12 > strlen( $body ) ) {
			return array();
		}

		$fixed = static function ( int $pos ) use ( $body ): float {
			$value = (int) unpack( 'N', $body, $pos )[1];
			return ( $value >= 2147483648 ? $value - 4294967296 : $value ) / 65536;
		};

		$pos = $name_end + 2;
		$lng = $fixed( $pos );
		$lat = $fixed( $pos + 4 );
		$alt = $fixed( $pos + 8 );

		if ( abs( $lat ) > 90 || abs( $lng ) > 180 ) {
			return array();
		}

		return array(
			'latitude'  => round( $lat, 7 ),
			'longitude' => round( $lng, 7 ),
			'altitude'  => round( $alt, 2 ),
		);
	}

	/**
	 * Place name of a loci payload.
	 *
	 * @since 1.0.0-rc.1
	 *
	 * @param string $body Payload.
	 * @return array<string, string>
	 */
	private static function loci_place( string $body ): array {
		$end  = self::string_end( $body, 2 );
		$name = null === $end ? '' : trim( substr( $body, 2, $end - 2 ) );

		return '' !== $name && 1 === preg_match( '//u', $name ) ? array( 'sublocation' => $name ) : array();
	}

	/**
	 * End of a string that is terminated by a zero byte (UTF-8) or a zero code unit (UTF-16 with BOM).
	 *
	 * @since 1.0.0-rc.1
	 *
	 * @param string $body  Data.
	 * @param int    $start Start of the string.
	 * @return int|null Offset of the terminator; for UTF-16 the offset of its last byte.
	 */
	private static function string_end( string $body, int $start ): ?int {
		$length = strlen( $body );

		if ( "\xFE\xFF" === substr( $body, $start, 2 ) ) {
			for ( $pos = $start + 2; $pos + 1 < $length; $pos += 2 ) {
				if ( "\0\0" === substr( $body, $pos, 2 ) ) {
					return $pos + 1;
				}
			}
			return null;
		}

		$end = strpos( $body, "\0", $start );

		return false === $end ? null : $end;
	}

	/**
	 * Handles a meta box: keys/ilst (mdta) or ilst items by type (mdir), XMP in xml.
	 *
	 * @since 1.0.0-rc.1
	 *
	 * @param array<string, int|string> $box   meta box.
	 * @param int                       $depth Depth of its children.
	 * @return void
	 * @throws RuntimeException On a structural problem or a limit.
	 */
	private function meta( array $box, int $depth ): void {
		$first = Boxes::meta_children_start( $this->reader, $box );
		$keys  = array();
		$ilst  = null;

		foreach ( $this->children( $first, (int) $box['end'], $depth ) as $child ) {
			switch ( $child['type'] ) {
				case 'keys':
					$keys = $this->keys( $child );
					break;
				case 'ilst':
					$ilst = $child;
					break;
				case 'uuid':
					$this->metadata( $child, $depth + 1 );
					break;
				case 'xml ':
					if ( $child['end'] - $child['body'] > 4 ) {
						$head = $this->payload( $child['body'] + 4, min( 256, $child['end'] - $child['body'] - 4 ) );
						if ( str_contains( $head, 'xmpmeta' ) || str_contains( $head, '<?xpacket' ) || str_contains( $head, 'rdf:RDF' ) ) {
							$this->xmp( $child['body'] + 4, $child['end'] );
						}
					}
					break;
			}
		}

		if ( null === $ilst ) {
			return;
		}

		foreach ( $this->children( $ilst['body'], $ilst['end'], $depth + 1 ) as $item ) {
			$name = $item['type'];

			if ( array() !== $keys ) {
				$index = (int) unpack( 'N', $item['type'] )[1];
				$name  = $keys[ $index ] ?? $item['type'];
			}

			if ( '----' === $item['type'] ) {
				$name = $this->freeform_name( $item, $depth + 2 );
			}

			$this->data_atoms( $item, $name, $depth + 2 );
		}
	}

	/**
	 * Reads the key names of a keys box (1-based).
	 *
	 * @since 1.0.0-rc.1
	 *
	 * @param array<string, int|string> $box keys box (full box).
	 * @return array<int, string>
	 * @throws RuntimeException On a structural problem or a limit.
	 */
	private function keys( array $box ): array {
		$length = (int) $box['end'] - (int) $box['body'];

		if ( $length < 8 ) {
			throw new RuntimeException( 'parse_error' );
		}

		$body  = $this->payload( (int) $box['body'], $length );
		$count = (int) unpack( 'N', $body, 4 )[1];
		$pos   = 8;
		$keys  = array();

		for ( $i = 1; $i <= $count; $i++ ) {
			if ( $pos + 8 > $length ) {
				throw new RuntimeException( 'parse_error' );
			}

			$size = (int) unpack( 'N', $body, $pos )[1];

			if ( $size < 8 || $pos + $size > $length ) {
				throw new RuntimeException( 'parse_error' );
			}

			$keys[ $i ] = substr( $body, $pos + 8, $size - 8 );
			$pos       += $size;
		}

		return $keys;
	}

	/**
	 * Name of an iTunes freeform item (----): "mean.name".
	 *
	 * @since 1.0.0-rc.1
	 *
	 * @param array<string, int|string> $item  Item.
	 * @param int                       $depth Depth of its children.
	 * @return string
	 * @throws RuntimeException On a structural problem or a limit.
	 */
	private function freeform_name( array $item, int $depth ): string {
		$parts = array();

		foreach ( $this->children( (int) $item['body'], (int) $item['end'], $depth ) as $child ) {
			if ( ( 'mean' === $child['type'] || 'name' === $child['type'] ) && $child['end'] - $child['body'] > 4 ) {
				$parts[] = $this->payload( $child['body'] + 4, $child['end'] - $child['body'] - 4 );
			}
		}

		return implode( '.', $parts );
	}

	/**
	 * Handles the data atoms of an ilst item.
	 *
	 * @since 1.0.0-rc.1
	 *
	 * @param array<string, int|string> $item  Item.
	 * @param string                    $name  Key name or item type.
	 * @param int                       $depth Depth of its children.
	 * @return string First text value ('' if none).
	 * @throws RuntimeException On a structural problem or a limit.
	 */
	private function data_atoms( array $item, string $name, int $depth = 0 ): string {
		$location = "\xA9xyz" === $name || self::is_location_key( $name );
		$first    = '';

		foreach ( $this->children( (int) $item['body'], (int) $item['end'], $depth ) as $data ) {
			if ( 'data' !== $data['type'] ) {
				continue;
			}

			$length = $data['end'] - $data['body'] - 8;

			if ( $length < 0 ) {
				throw new RuntimeException( 'parse_error' );
			}

			$type  = (int) unpack( 'N', $this->payload( $data['body'], 4 ) )[1] & 0xFFFFFF;
			$start = $data['body'] + 8;

			if ( 'covr' === $name && in_array( $type, array( 13, 14 ), true ) ) {
				$this->cover( $start, $length );
				continue;
			}

			if ( ! $location && ! in_array( $name, array( 'com.apple.quicktime.make', 'com.apple.quicktime.model', "\xA9mak", "\xA9mod" ), true ) ) {
				continue;
			}

			$value = $this->payload( $start, $length );
			$text  = self::text_value( $type, $value );

			if ( ! $location ) {
				$this->camera( in_array( $name, array( 'com.apple.quicktime.make', "\xA9mak" ), true ) ? 'make' : 'camera', $text );
				continue;
			}

			$first = '' === $first ? (string) $text : $first;

			if ( self::neutral( $value ) ) {
				continue;
			}

			if ( null !== $text && ( "\xA9xyz" === $name || str_ends_with( strtolower( $name ), 'iso6709' ) ) ) {
				$this->found_coordinates( $text );
			} elseif ( null !== $text && str_ends_with( strtolower( $name ), 'location.name' ) ) {
				$this->report->merge(
					array(
						'place_found' => true,
						'place'       => 1 === preg_match( '//u', $text ) ? array( 'sublocation' => trim( $text ) ) : array(),
					),
					'quicktime'
				);
			} else {
				$this->report->merge( array( 'gps_found' => true ), 'quicktime' );
			}

			// A zeroed number would read as 0°: binary values lose their type as well.
			if ( null === $text ) {
				$this->patch( $data['body'], "\0\0\0\0" );
			}

			$this->patch( $start, self::blank_value( $type, $length ) );
		}

		return $first;
	}

	/**
	 * Text of a data atom value, null if the type is not text.
	 *
	 * @since 1.0.0-rc.1
	 *
	 * @param int    $type  Well-known type (1, 4 UTF-8; 2, 5 UTF-16).
	 * @param string $value Value.
	 * @return string|null
	 */
	private static function text_value( int $type, string $value ): ?string {
		if ( 1 === $type || 4 === $type ) {
			return $value;
		}

		if ( 2 === $type || 5 === $type ) {
			$text = '';
			foreach ( str_split( $value, 2 ) as $unit ) {
				// Coordinates and names of interest are ASCII; other characters are dropped.
				$text .= ( 2 === strlen( $unit ) && "\0" === $unit[0] ) ? $unit[1] : '';
			}
			return $text;
		}

		return null;
	}

	/**
	 * Neutral replacement of a data atom value of the same length.
	 *
	 * @since 1.0.0-rc.1
	 *
	 * @param int $type   Well-known type.
	 * @param int $length Length.
	 * @return string Spaces in the encoding of a text type, zero bytes otherwise.
	 */
	private static function blank_value( int $type, int $length ): string {
		if ( 1 === $type || 4 === $type ) {
			return str_repeat( ' ', $length );
		}

		if ( ( 2 === $type || 5 === $type ) && 0 === $length % 2 ) {
			return str_repeat( "\0 ", intdiv( $length, 2 ) );
		}

		return str_repeat( "\0", $length );
	}

	/**
	 * Checks an embedded cover image (JPEG or PNG) like a photo and cleans it in place.
	 *
	 * @since 1.0.0-rc.1
	 *
	 * @param int $start  Start of the image.
	 * @param int $length Length.
	 * @return void
	 * @throws RuntimeException On a structural problem or a limit.
	 */
	private function cover( int $start, int $length ): void {
		$image  = $this->payload( $start, $length );
		$format = str_starts_with( $image, "\xFF\xD8\xFF" ) ? 'jpeg' : ( str_starts_with( $image, Png::SIGNATURE ) ? 'png' : '' );

		if ( '' === $format ) {
			return;
		}

		$class  = 'jpeg' === $format ? Jpeg::class : Png::class;
		$report = $class::inspect( $image );

		foreach ( $report->errors as $code ) {
			$this->report->add_error( $code );
		}

		if ( ! $report->has_location() ) {
			return;
		}

		$this->report->merge_location( $report );

		$stripped = $class::strip( $image );

		// PNG rebuilds chunks: a cover of another length cannot be replaced in place.
		if ( strlen( $stripped ) !== $length ) {
			throw new RuntimeException( 'length_changed' );
		}

		$this->patch( $start, $stripped );
	}

	/**
	 * Reads and strips an XMP packet.
	 *
	 * @since 1.0.0-rc.1
	 *
	 * @param int $start Start.
	 * @param int $end   End.
	 * @return void
	 * @throws RuntimeException On a structural problem or a limit.
	 */
	private function xmp( int $start, int $end ): void {
		$xml    = $this->payload( $start, $end - $start );
		$values = Xmp::read( $xml );

		if ( isset( $values['error'] ) ) {
			$this->report->add_error( $values['error'] );
		}

		$this->report->merge( $values, 'xmp' );

		if ( ! $values['gps_found'] && ! $values['place_found'] ) {
			return;
		}

		$stripped = Xmp::strip( $xml );

		if ( strlen( $stripped ) !== strlen( $xml ) ) {
			throw new RuntimeException( 'length_changed' );
		}

		$this->patch( $start, $stripped );
	}

	/**
	 * Records a location text (ISO 6709) as GPS data.
	 *
	 * @since 1.0.0-rc.1
	 *
	 * @param string $text Text.
	 * @return void
	 */
	private function found_coordinates( string $text ): void {
		$this->report->merge(
			array(
				'gps_found' => true,
				'gps'       => self::iso6709( $text ),
			),
			'quicktime'
		);
	}

	/**
	 * Records a camera field (first value wins).
	 *
	 * @since 1.0.0-rc.1
	 *
	 * @param string      $field make or camera.
	 * @param string|null $value Value.
	 * @return void
	 */
	private function camera( string $field, ?string $value ): void {
		$value = trim( (string) $value, "\0 " );

		if ( '' !== $value && 1 === preg_match( '//u', $value ) ) {
			$this->report->merge( array( 'camera' => array( $field => $value ) ), 'camera' );
		}
	}

	/**
	 * Parses an ISO 6709 point: "+52.5200+013.4050+034.567/" (also DDMM and DDMMSS).
	 *
	 * @since 1.0.0-rc.1
	 *
	 * @param string $text Text.
	 * @return array<string, float> latitude, longitude, altitude; empty if not parseable.
	 */
	public static function iso6709( string $text ): array {
		if ( ! preg_match( '/^\s*([+-])(\d+)(\.\d+)?([+-])(\d+)(\.\d+)?(?:([+-]\d+(?:\.\d+)?))?/', $text, $m ) ) {
			return array();
		}

		$lat = self::iso_part( $m[2], $m[3], 2 );
		$lng = self::iso_part( $m[5], $m[6], 3 );

		if ( null === $lat || null === $lng ) {
			return array();
		}

		$lat = '-' === $m[1] ? -$lat : $lat;
		$lng = '-' === $m[4] ? -$lng : $lng;

		if ( abs( $lat ) > 90 || abs( $lng ) > 180 ) {
			return array();
		}

		$gps = array(
			'latitude'  => round( $lat, 7 ),
			'longitude' => round( $lng, 7 ),
		);

		if ( isset( $m[7] ) ) {
			$gps['altitude'] = round( (float) $m[7], 2 );
		}

		return $gps;
	}

	/**
	 * Decimal degrees of an ISO 6709 part (D, DM or DMS by the number of digits).
	 *
	 * @since 1.0.0-rc.1
	 *
	 * @param string $digits   Integer digits.
	 * @param string $fraction Fraction with the dot ('' if none).
	 * @param int    $width    Digits of the degrees (2 latitude, 3 longitude).
	 * @return float|null
	 */
	private static function iso_part( string $digits, string $fraction, int $width ): ?float {
		$length = strlen( $digits );

		if ( $length === $width ) {
			return (float) ( $digits . $fraction );
		}

		if ( $length === $width + 2 ) {
			return (int) substr( $digits, 0, $width ) + (float) ( substr( $digits, $width ) . $fraction ) / 60;
		}

		if ( $length === $width + 4 ) {
			return (int) substr( $digits, 0, $width ) + (int) substr( $digits, $width, 2 ) / 60 + (float) ( substr( $digits, $width + 2 ) . $fraction ) / 3600;
		}

		return null;
	}

	/**
	 * Whether a metadata key clearly names a location.
	 *
	 * @since 1.0.0-rc.1
	 *
	 * @param string $key Key name (e.g. com.apple.quicktime.location.ISO6709).
	 * @return bool
	 */
	public static function is_location_key( string $key ): bool {
		$key = strtolower( $key );

		if ( str_starts_with( $key, 'com.apple.quicktime.location.' ) || "\xA9xyz" === $key ) {
			return true;
		}

		return 1 === preg_match( '/(?:^|[.\-_:\/ ])(?:location|gps|geolocation|geotag|latitude|longitude|iso6709|coordinates)(?:$|[.\-_:\/ ])/', $key );
	}

	/**
	 * Whether a value is empty or neutralized (only zero bytes and white space).
	 *
	 * @since 1.0.0-rc.1
	 *
	 * @param string $value Value.
	 * @return bool
	 */
	private static function neutral( string $value ): bool {
		return '' === trim( $value, "\0 \t\r\n" );
	}

	/**
	 * Lists the child boxes of a range within the limits.
	 *
	 * @since 1.0.0-rc.1
	 *
	 * @param int  $start      Start.
	 * @param int  $end        End.
	 * @param int  $depth      Depth of the children.
	 * @param bool $terminator Whether trailing zero bytes are allowed (udta).
	 * @return array<int, array{type: string, start: int, body: int, end: int}>
	 * @throws RuntimeException On a structural problem or a limit.
	 */
	private function children( int $start, int $end, int $depth, bool $terminator = false ): array {
		if ( $depth > $this->limits['depth'] ) {
			throw new RuntimeException( 'limit_exceeded' );
		}

		return Boxes::parse(
			$this->reader,
			$start,
			$end,
			function (): void {
				if ( ++$this->boxes > $this->limits['boxes'] ) {
					throw new RuntimeException( 'limit_exceeded' );
				}
			},
			$terminator
		);
	}

	/**
	 * Reads the payload of a metadata box within the limits.
	 *
	 * @since 1.0.0-rc.1
	 *
	 * @param int $offset Start.
	 * @param int $length Length.
	 * @return string
	 * @throws RuntimeException On a limit or a range outside of the data.
	 */
	private function payload( int $offset, int $length ): string {
		$this->read += $length;

		if ( $length > $this->limits['block'] || $this->read > $this->limits['total'] ) {
			throw new RuntimeException( 'limit_exceeded' );
		}

		return $this->reader->read( $offset, $length );
	}

	/**
	 * Records a replacement.
	 *
	 * @since 1.0.0-rc.1
	 *
	 * @param int    $offset Start.
	 * @param string $bytes  New bytes.
	 * @return void
	 */
	private function patch( int $offset, string $bytes ): void {
		$this->patches[ $offset ] = $bytes;
	}
}
