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
 * fine (so is a proven motion photo metadata track, see the class). Subtitle
 * tracks (e.g. of drones) are not evaluated. Plain PHP without WordPress
 * functions, so it can be tested on its own.
 *
 * @package hej-microblog
 * @since   1.0.0-rc.1
 */

declare(strict_types=1);

namespace HejChris\HejMicroblog\Gps\Formats;

use HejChris\HejMicroblog\Gps\Reader;
use HejChris\HejMicroblog\Gps\Report;
use HejChris\HejMicroblog\Gps\Xmp;
use RuntimeException;

defined( 'ABSPATH' ) || exit;

/**
 * Video parser.
 *
 * The metadata track of a Google motion photo is fine once its samples have
 * been read and proven free of location data (MOTION_PHOTO_META). A
 * compressed movie header (moov/cmov) cannot be checked without unpacking it
 * and fails with compressed_movie.
 *
 * Last line of defence: once all rules ran, every udta and meta box (all
 * levels) is searched for text in ISO 6709 form (ASCII and UTF-16) with the
 * replacements applied. Text that is left fails with residual_location, so a
 * value no rule recognized (an ilst item without its key, a comment) never
 * passes as clean. Image data in these boxes is left out; the search reads in
 * chunks and has its own byte limit.
 *
 * The guard against direct access must stay within the first 50 lines of the
 * file (Plugin Check looks no further), so details live here, not in the
 * file header.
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
	 * MIME types of text metadata (mett) tracks that are fine once their samples are proven free of location data.
	 *
	 * Google's motion photos carry an optional metadata track with "application/motionphoto-image-meta"
	 * (https://developer.android.com/media/platform/motion-photo-format, "Video Metadata Track with Machine
	 * Intelligence Scoring"); its one sample is a MotionPhotoMetadataDescriptor with frame scores,
	 * presentation timestamps and stabilization flags, nothing else. Older Pixel phones wrote
	 * "application/microvideo-image-meta-stream" for the same track of their "MicroVideo" format, which is
	 * not published: it is accepted only if its samples have exactly the same structure, otherwise it
	 * stays unknown_track. Every other mett type stays unknown_track.
	 *
	 * @since 1.0.0-rc.1
	 * @var string[]
	 */
	private const array MOTION_PHOTO_META = array( 'application/motionphoto-image-meta', 'application/microvideo-image-meta-stream' );

	/**
	 * Most samples and bytes of a motion photo metadata track that are read (the format has one small sample).
	 *
	 * @since 1.0.0-rc.1
	 * @var array{samples: int, bytes: int}
	 */
	private const array MOTION_PHOTO_LIMITS = array(
		'samples' => 16,
		'bytes'   => 65536,
	);

	/**
	 * Chunk size and overlap of the search for ISO 6709 text (the overlap is longer than any match).
	 *
	 * @since 1.0.0-rc.1
	 * @var array{chunk: int, overlap: int}
	 */
	private const array SEARCH = array(
		'chunk'   => 1048576,
		'overlap' => 512,
	);

	/**
	 * Data types of data atoms that hold images (JPEG, PNG, BMP): left out of the search for ISO 6709 text.
	 *
	 * @since 1.0.0-rc.1
	 * @var int[]
	 */
	private const array IMAGE_TYPES = array( 13, 14, 27 );

	/**
	 * Default limits: nesting depth, number of boxes, bytes of one metadata box, bytes read in total,
	 * bytes read by the search for ISO 6709 text.
	 *
	 * @since 1.0.0-rc.1
	 * @var array{depth: int, boxes: int, block: int, total: int, search: int}
	 */
	private const array LIMITS = array(
		'depth'  => 12,
		'boxes'  => 200000,
		'block'  => 16777216,
		'total'  => 67108864,
		'search' => 67108864,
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
	 * @var array{depth: int, boxes: int, block: int, total: int, search: int}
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
	 * Start and end of the movie in the data (chunk offsets of tracks count from the start).
	 *
	 * @since 1.0.0-rc.1
	 * @var array{start: int, end: int}
	 */
	private array $range = array(
		'start' => 0,
		'end'   => 0,
	);

	/**
	 * Ranges [start, end) of every udta and meta box, for the search for ISO 6709 text.
	 *
	 * @since 1.0.0-rc.1
	 * @var array<int, array{0: int, 1: int}>
	 */
	private array $regions = array();

	/**
	 * Ranges [start, end) of image data inside those boxes, left out of the search.
	 *
	 * @since 1.0.0-rc.1
	 * @var array<int, array{0: int, 1: int}>
	 */
	private array $images = array();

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
		$movie        = new self( $reader, $limits );
		$movie->range = array(
			'start' => $start,
			'end'   => $end,
		);

		try {
			$movie->top( $start, $end, $mode );
			$movie->search_residue();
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
				// A track or track fragment out of place (a broken parent box) still carries metadata that readers show.
				case 'trak':
					$this->track( $box, 1 );
					break;
				case 'traf':
					$this->container( $box, 1, 'traf' );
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
			} elseif ( 'moov' === $kind && 'cmov' === $type ) {
				// A zlib-compressed movie header (old QuickTime) hides all of its metadata; unpacking it is out of scope.
				$this->report->add_error( 'compressed_movie' );
			} elseif ( 'trak' === $type ) {
				// Tracks belong in moov and track fragments in moof; elsewhere they are read all the same.
				$this->track( $child, $depth + 1 );
			} elseif ( 'traf' === $type ) {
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
		$stbl    = null;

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
					$tables  = array_values( array_filter( $this->children( $mdia['body'], $mdia['end'], $depth + 2 ), static fn( array $box ): bool => 'stbl' === $box['type'] ) );
					$entries = array();
					foreach ( $tables as $table ) {
						$entries = array_merge( $entries, $this->sample_entries( $table, $depth + 3 ) );
					}
					// Samples are located through one sample table; more than one cannot be resolved for sure.
					$stbl = 1 === count( $tables ) ? $tables[0] : null;
				}
			}
		}

		$this->classify_track( $handler, $entries, $stbl );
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
	 * Lists the sample entries of a track (stbl/stsd), with the keys of mebx entries and the MIME type of mett entries.
	 *
	 * @since 1.0.0-rc.1
	 *
	 * @param array<string, int|string> $stbl  stbl box.
	 * @param int                       $depth Depth of its children.
	 * @return array<int, array{type: string, keys: string[], encoding: string, mime: string}>
	 * @throws RuntimeException On a structural problem or a limit.
	 */
	private function sample_entries( array $stbl, int $depth ): array {
		$entries = array();

		foreach ( $this->children( (int) $stbl['body'], (int) $stbl['end'], $depth ) as $stsd ) {
			if ( 'stsd' !== $stsd['type'] ) {
				continue;
			}

			if ( $stsd['end'] - $stsd['body'] < 8 ) {
				throw new RuntimeException( 'parse_error' );
			}

			foreach ( $this->children( $stsd['body'] + 8, $stsd['end'], $depth + 1 ) as $entry ) {
				$keys = array();
				$text = array( '', '' );

				// mebx: 8 bytes of the sample entry, then a keys box with one box per key (keyd: namespace, name).
				if ( 'mebx' === $entry['type'] && $entry['end'] - $entry['body'] > 8 ) {
					foreach ( $this->children( $entry['body'] + 8, $entry['end'], $depth + 2 ) as $table ) {
						if ( 'keys' !== $table['type'] ) {
							continue;
						}
						foreach ( $this->children( $table['body'], $table['end'], $depth + 3 ) as $key ) {
							foreach ( $this->children( $key['body'], $key['end'], $depth + 4 ) as $keyd ) {
								if ( 'keyd' === $keyd['type'] && $keyd['end'] - $keyd['body'] > 4 ) {
									$keys[] = $this->payload( $keyd['body'] + 4, $keyd['end'] - $keyd['body'] - 4 );
								}
							}
						}
					}
				}

				// mett (ISO/IEC 14496-12, TextMetaDataSampleEntry): 8 bytes of the sample entry, then content_encoding and mime_format, each ending with a zero byte.
				if ( 'mett' === $entry['type'] && $entry['end'] - $entry['body'] > 8 ) {
					$parts = explode( "\0", $this->payload( $entry['body'] + 8, min( 512, $entry['end'] - $entry['body'] - 8 ) ), 3 );
					$text  = 3 === count( $parts ) ? array( $parts[0], $parts[1] ) : array( '', '' );
				}

				$entries[] = array(
					'type'     => $entry['type'],
					'keys'     => $keys,
					'encoding' => $text[0],
					'mime'     => $text[1],
				);
			}
		}

		return $entries;
	}

	/**
	 * Records the problems of a timed metadata track.
	 *
	 * @since 1.0.0-rc.1
	 *
	 * @param string                                                                          $handler Handler type.
	 * @param array<int, array{type: string, keys: string[], encoding: string, mime: string}> $entries Sample entries.
	 * @param array<string, int|string>|null                                                  $stbl    stbl box of the track.
	 * @return void
	 * @throws RuntimeException On a structural problem or a limit.
	 */
	private function classify_track( string $handler, array $entries, ?array $stbl ): void {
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

		$verify = false;

		foreach ( $entries as $entry ) {
			// Only plain text (no content encoding such as gzip) can be proven free of location data.
			if ( 'mett' === $entry['type'] && '' === $entry['encoding'] && in_array( $entry['mime'], self::MOTION_PHOTO_META, true ) ) {
				$verify = true;
				continue;
			}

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

		if ( array() === $entries || ( $verify && ! $this->motion_photo_samples_clean( $stbl ) ) ) {
			$this->report->add_error( 'unknown_track' );
		}
	}

	/**
	 * Whether every sample of a motion photo metadata track is a MotionPhotoMetadataDescriptor and nothing else.
	 *
	 * The descriptor holds only a model version, frame scores (float), presentation timestamps (integer)
	 * and stabilization flags. A sample is accepted only if it parses completely into exactly these
	 * fields with their fixed sizes, so no byte is left for anything else, such as a location.
	 *
	 * @since 1.0.0-rc.1
	 *
	 * @param array<string, int|string>|null $stbl stbl box of the track.
	 * @return bool False if a sample cannot be found, read or parsed.
	 * @throws RuntimeException On a structural problem or a limit.
	 */
	private function motion_photo_samples_clean( ?array $stbl ): bool {
		$samples = null === $stbl ? null : $this->samples( $stbl );

		if ( null === $samples || array() === $samples ) {
			return false;
		}

		foreach ( $samples as $sample ) {
			// Chunk offsets count from the start of the movie, which is not the start of the data in a motion photo.
			$start = $this->range['start'] + $sample[0];

			if ( $start + $sample[1] > $this->range['end'] ) {
				return false;
			}

			if ( ! self::is_motion_photo_descriptor( $this->payload( $start, $sample[1] ) ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Offsets (relative to the movie) and sizes of the samples of a track, from stsz, stsc and stco/co64.
	 *
	 * Only for small tracks: more samples or bytes than MOTION_PHOTO_LIMITS give null.
	 *
	 * @since 1.0.0-rc.1
	 *
	 * @param array<string, int|string> $stbl stbl box.
	 * @return array<int, array{0: int, 1: int}>|null Null if the tables are missing, inconsistent or too large.
	 * @throws RuntimeException On a structural problem or a limit.
	 */
	private function samples( array $stbl ): ?array {
		$tables = array();

		foreach ( $this->children( (int) $stbl['body'], (int) $stbl['end'], 1 ) as $child ) {
			if ( in_array( $child['type'], array( 'stsz', 'stsc', 'stco', 'co64' ), true ) && ! isset( $tables[ $child['type'] ] ) ) {
				$tables[ $child['type'] ] = $this->payload( $child['body'], min( 4096, $child['end'] - $child['body'] ) );
			}
		}

		$max   = self::MOTION_PHOTO_LIMITS['samples'];
		$stsz  = $tables['stsz'] ?? '';
		$stsc  = $tables['stsc'] ?? '';
		$co64  = ! isset( $tables['stco'] ) && isset( $tables['co64'] );
		$stco  = $tables['stco'] ?? ( $tables['co64'] ?? '' );
		$width = $co64 ? 8 : 4;

		if ( strlen( $stsz ) < 12 || strlen( $stsc ) < 8 || strlen( $stco ) < 8 ) {
			return null;
		}

		$fixed = (int) unpack( 'N', $stsz, 4 )[1];
		$count = (int) unpack( 'N', $stsz, 8 )[1];

		if ( $count > $max || ( 0 === $fixed && strlen( $stsz ) < 12 + 4 * $count ) ) {
			return null;
		}

		$sizes = array();
		for ( $i = 0; $i < $count; $i++ ) {
			$sizes[] = 0 === $fixed ? (int) unpack( 'N', $stsz, 12 + 4 * $i )[1] : $fixed;
		}

		if ( array_sum( $sizes ) > self::MOTION_PHOTO_LIMITS['bytes'] ) {
			return null;
		}

		$chunk_count = (int) unpack( 'N', $stco, 4 )[1];
		$run_count   = (int) unpack( 'N', $stsc, 4 )[1];

		if ( $chunk_count > $max || $run_count > $max || strlen( $stco ) < 8 + $width * $chunk_count || strlen( $stsc ) < 8 + 12 * $run_count ) {
			return null;
		}

		$runs = array();
		for ( $i = 0; $i < $run_count; $i++ ) {
			$runs[] = array( (int) unpack( 'N', $stsc, 8 + 12 * $i )[1], (int) unpack( 'N', $stsc, 12 + 12 * $i )[1] );
		}

		// Samples fill the chunks in order; the last run whose first chunk is not after a chunk gives its number of samples.
		$samples = array();
		$next    = 0;

		for ( $chunk = 0; $chunk < $chunk_count; $chunk++ ) {
			$offset    = $co64 ? (int) unpack( 'J', $stco, 8 + 8 * $chunk )[1] : (int) unpack( 'N', $stco, 8 + 4 * $chunk )[1];
			$per_chunk = 0;

			foreach ( $runs as $run ) {
				$per_chunk = $run[0] <= $chunk + 1 ? $run[1] : $per_chunk;
			}

			for ( $i = 0; $i < $per_chunk && $next < $count; $i++ ) {
				if ( $offset < 0 ) {
					return null;
				}
				$samples[] = array( $offset, $sizes[ $next ] );
				$offset   += $sizes[ $next ];
				++$next;
			}
		}

		return $next === $count ? $samples : null;
	}

	/**
	 * Whether data is exactly one MotionPhotoMetadataDescriptor (tag 0xC0) of Google's motion photo format.
	 *
	 * Structure (ISO/IEC 14496-1 descriptors, tags of the user private range): C0 holds C1 (score) and
	 * C4 (flags), each at most once; C1 is a 32-bit model version, one C3 and one C2; C2 is a 32-bit count
	 * and that many C3; C3 is a 32-bit float and a 64-bit timestamp (12 bytes); C4 holds up to two C5 of
	 * one byte each.
	 *
	 * @since 1.0.0-rc.1
	 *
	 * @param string $data Sample.
	 * @return bool
	 */
	public static function is_motion_photo_descriptor( string $data ): bool {
		$pos  = 0;
		$root = self::descriptor( $data, $pos, strlen( $data ), 0xC0 );

		if ( null === $root || strlen( $data ) !== $pos ) {
			return false;
		}

		$pos  = $root[0];
		$seen = array();

		while ( $pos < $root[1] ) {
			$tag = ord( $data[ $pos ] );

			if ( isset( $seen[ $tag ] ) || ( 0xC1 !== $tag && 0xC4 !== $tag ) ) {
				return false;
			}

			$seen[ $tag ] = true;
			$body         = self::descriptor( $data, $pos, $root[1], $tag );

			if ( null === $body || ! ( 0xC1 === $tag ? self::is_score_descriptor( $data, $body ) : self::is_flags_descriptor( $data, $body ) ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Whether a C1 body is a model version, one frame score and one track score.
	 *
	 * @since 1.0.0-rc.1
	 *
	 * @param string                $data Sample.
	 * @param array{0: int, 1: int} $body Start and end of the body.
	 * @return bool
	 */
	private static function is_score_descriptor( string $data, array $body ): bool {
		$pos   = $body[0] + 4;
		$frame = $pos <= $body[1] ? self::descriptor( $data, $pos, $body[1], 0xC3 ) : null;

		if ( null === $frame || 12 !== $frame[1] - $frame[0] ) {
			return false;
		}

		$track = self::descriptor( $data, $pos, $body[1], 0xC2 );

		if ( null === $track || $pos !== $body[1] || $track[1] - $track[0] < 4 ) {
			return false;
		}

		$count = (int) unpack( 'N', $data, $track[0] )[1];
		$pos   = $track[0] + 4;

		// Each frame needs 14 bytes at least: a count beyond the body is malformed, and the loop stays short.
		if ( $count > intdiv( $track[1] - $pos, 14 ) ) {
			return false;
		}

		for ( $i = 0; $i < $count; $i++ ) {
			$frame = self::descriptor( $data, $pos, $track[1], 0xC3 );

			if ( null === $frame || 12 !== $frame[1] - $frame[0] ) {
				return false;
			}
		}

		return $pos === $track[1];
	}

	/**
	 * Whether a C4 body is up to two track flags of one byte each.
	 *
	 * @since 1.0.0-rc.1
	 *
	 * @param string                $data Sample.
	 * @param array{0: int, 1: int} $body Start and end of the body.
	 * @return bool
	 */
	private static function is_flags_descriptor( string $data, array $body ): bool {
		$pos = $body[0];

		for ( $i = 0; $i < 2 && $pos < $body[1]; $i++ ) {
			$flag = self::descriptor( $data, $pos, $body[1], 0xC5 );

			if ( null === $flag || 1 !== $flag[1] - $flag[0] ) {
				return false;
			}
		}

		return $pos === $body[1];
	}

	/**
	 * Reads the header of a descriptor with an expected tag and moves behind it.
	 *
	 * @since 1.0.0-rc.1
	 *
	 * @param string $data Data.
	 * @param int    $pos  Start of the descriptor; on success the end of it.
	 * @param int    $end  End of the enclosing range.
	 * @param int    $tag  Expected tag.
	 * @return array{0: int, 1: int}|null Start and end of the body, null if malformed.
	 */
	private static function descriptor( string $data, int &$pos, int $end, int $tag ): ?array {
		if ( $pos >= $end || ord( $data[ $pos ] ) !== $tag ) {
			return null;
		}

		$size = 0;
		$at   = $pos + 1;

		// Expandable size: up to four bytes of seven bits, the high bit announces another byte.
		for ( $i = 0; $i < 4; $i++ ) {
			if ( $at >= $end ) {
				return null;
			}

			$byte = ord( $data[ $at++ ] );
			$size = ( $size << 7 ) | ( $byte & 0x7F );

			if ( 0 === ( $byte & 0x80 ) ) {
				if ( $at + $size > $end ) {
					return null;
				}

				$pos = $at + $size;

				return array( $at, $at + $size );
			}
		}

		return null;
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

		if ( 'udta' === $box['type'] || 'meta' === $box['type'] ) {
			$this->regions[] = array( (int) $box['start'], (int) $box['end'] );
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

			if ( in_array( $type, self::IMAGE_TYPES, true ) ) {
				$this->images[] = array( $start, $start + $length );
			}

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
	 * Every part may come with or without a fraction, the altitude is optional.
	 *
	 * @since 1.0.0-rc.1
	 *
	 * @param string $text Text.
	 * @return array<string, float> latitude, longitude, altitude; empty if not parseable.
	 */
	public static function iso6709( string $text ): array {
		// PREG_UNMATCHED_AS_NULL: without it, preg_match() drops trailing groups that did not match
		// ("+12-045/" has no longitude fraction and no altitude), and every optional group is null here.
		if ( ! preg_match( '/^\s*([+-])(\d+)(\.\d+)?([+-])(\d+)(\.\d+)?(?:([+-]\d+(?:\.\d+)?))?/', $text, $m, PREG_UNMATCHED_AS_NULL ) ) {
			return array();
		}

		$lat = self::iso_part( (string) $m[2], (string) $m[3], 2 );
		$lng = self::iso_part( (string) $m[5], (string) $m[6], 3 );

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
	 * Searches every udta and meta box for ISO 6709 text that is left once the replacements are applied.
	 *
	 * The rules above clean what they recognize; this search does not trust them. It reads the boxes in
	 * chunks (overlapping, so no text is cut), without image data, within its own byte limit, and records
	 * residual_location for any text left.
	 *
	 * @since 1.0.0-rc.1
	 *
	 * @return void
	 * @throws RuntimeException On a limit or a range outside of the data.
	 */
	private function search_residue(): void {
		$read = 0;

		foreach ( self::without( self::merged( $this->regions ), self::merged( $this->images ) ) as $segment ) {
			$chunk = self::SEARCH['chunk'];

			for ( $pos = $segment[0]; $pos < $segment[1]; $pos += $chunk ) {
				$from  = max( $segment[0], $pos - self::SEARCH['overlap'] );
				$to    = min( $segment[1], $pos + $chunk );
				$read += $to - $from;

				if ( $read > $this->limits['search'] ) {
					throw new RuntimeException( 'limit_exceeded' );
				}

				if ( self::contains_iso6709( $this->patched( $this->reader->read( $from, $to - $from ), $from ) ) ) {
					$this->report->add_error( 'residual_location' );
					return;
				}
			}
		}
	}

	/**
	 * Applies the replacements that overlap a range to its bytes.
	 *
	 * @since 1.0.0-rc.1
	 *
	 * @param string $bytes Bytes of the range.
	 * @param int    $start Start of the range.
	 * @return string
	 */
	private function patched( string $bytes, int $start ): string {
		$end = $start + strlen( $bytes );

		foreach ( $this->patches as $offset => $patch ) {
			$length = strlen( $patch );

			if ( $offset >= $end || $offset + $length <= $start ) {
				continue;
			}

			$skip  = max( 0, $start - $offset );
			$at    = max( 0, $offset - $start );
			$part  = substr( $patch, $skip, min( $length - $skip, strlen( $bytes ) - $at ) );
			$bytes = substr_replace( $bytes, $part, $at, strlen( $part ) );
		}

		return $bytes;
	}

	/**
	 * Merges overlapping and nested ranges.
	 *
	 * @since 1.0.0-rc.1
	 *
	 * @param array<int, array{0: int, 1: int}> $ranges Ranges [start, end).
	 * @return array<int, array{0: int, 1: int}> Sorted, without overlaps.
	 */
	private static function merged( array $ranges ): array {
		usort( $ranges, static fn( array $a, array $b ): int => $a[0] <=> $b[0] );

		$merged = array();

		foreach ( $ranges as $range ) {
			$last = count( $merged ) - 1;

			if ( $last >= 0 && $range[0] <= $merged[ $last ][1] ) {
				$merged[ $last ][1] = max( $merged[ $last ][1], $range[1] );
			} else {
				$merged[] = $range;
			}
		}

		return $merged;
	}

	/**
	 * Removes ranges from ranges (both sorted and without overlaps).
	 *
	 * @since 1.0.0-rc.1
	 *
	 * @param array<int, array{0: int, 1: int}> $ranges  Ranges to keep.
	 * @param array<int, array{0: int, 1: int}> $removed Ranges to leave out.
	 * @return array<int, array{0: int, 1: int}>
	 */
	private static function without( array $ranges, array $removed ): array {
		$result = array();

		foreach ( $ranges as $range ) {
			$start = $range[0];

			foreach ( $removed as $gap ) {
				if ( $gap[1] <= $start || $gap[0] >= $range[1] ) {
					continue;
				}

				if ( $gap[0] > $start ) {
					$result[] = array( $start, $gap[0] );
				}

				$start = max( $start, $gap[1] );
			}

			if ( $start < $range[1] ) {
				$result[] = array( $start, $range[1] );
			}
		}

		return $result;
	}

	/**
	 * Whether bytes contain a point in ISO 6709 form, as ASCII/UTF-8 or UTF-16 (either byte order).
	 *
	 * A match needs a latitude of 2, 4 or 6 digits and a longitude of 3, 5 or 7 digits, each with a
	 * sign, and either a fraction in both parts ("+12.3456-045.6789") or the closing slash of ISO 6709
	 * ("+1230-04530/"). Dates, times, versions and phone numbers do not have this form.
	 *
	 * @since 1.0.0-rc.1
	 *
	 * @param string $bytes Bytes.
	 * @return bool
	 */
	public static function contains_iso6709( string $bytes ): bool {
		static $patterns = null;

		if ( null === $patterns ) {
			$patterns = array();

			// One pattern per encoding: an ASCII character, or that character with a zero byte before (BE) or after (LE) it.
			foreach ( array( '%s', '\x00%s', '%s\x00' ) as $unit ) {
				$c        = static fn( string $chars ): string => '(?:' . sprintf( $unit, $chars ) . ')';
				$sign     = $c( '[+-]' );
				$digit    = $c( '\d' );
				$fraction = '(?:' . $c( '\.' ) . $digit . '{1,15})';
				$lat      = $sign . '(?:' . $digit . '{6}|' . $digit . '{4}|' . $digit . '{2})';
				$lng      = $sign . '(?:' . $digit . '{7}|' . $digit . '{5}|' . $digit . '{3})';
				$altitude = '(?:' . $sign . $digit . '{1,10}' . $fraction . '?)';

				$patterns[] = '/(?<!' . $c( '[\d.]' ) . ')' . $lat . '(?:' . $fraction . $lng . $fraction . '|' . $fraction . '?' . $lng . $fraction . '?' . $altitude . '?' . $c( '\/' ) . ')/';
			}
		}

		foreach ( $patterns as $pattern ) {
			if ( 1 === preg_match( $pattern, $bytes ) ) {
				return true;
			}
		}

		return false;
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
