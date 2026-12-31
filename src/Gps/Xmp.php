<?php
/**
 * Reads and removes location data in an XMP packet.
 *
 * Location properties are every property whose local name starts with "GPS"
 * (e.g. exif:GPSLatitude) and the place names of Photoshop and IPTC Core/
 * Extension (photoshop:City/State/Country, Iptc4xmpCore:Location/CountryCode,
 * Iptc4xmpExt:LocationCreated/LocationShown and their fields). Removal
 * replaces the whole property (attribute or element) by spaces of the same
 * byte length: the XML stays well-formed and the length of the packet, its
 * segment or chunk does not change.
 *
 * Packets in UTF-16 or UTF-32 (with or without byte order mark) are
 * decoded for reading. Removal blanks every character of a property with as
 * many spaces as it has code units, so the byte length stays exactly the
 * same; if that is not possible (invalid code units), it fails with the
 * reason code xmp_encoding.
 *
 * Plain PHP without WordPress functions, so it can be tested on its own.
 *
 * @package hej-microblog
 * @since   0.3.0
 * @since   1.0.0-rc.1 Reads and strips packets in UTF-16 and UTF-32.
 */

declare(strict_types=1);

namespace HejChris\HejMicroblog\Gps;

use DateTimeImmutable;
use DateTimeZone;
use Exception;
use RuntimeException;

defined( 'ABSPATH' ) || exit;

/**
 * XMP parser.
 *
 * @since 0.3.0
 */
final class Xmp {

	/**
	 * Namespace of Photoshop properties.
	 *
	 * @since 0.3.0
	 * @var string
	 */
	private const string NS_PHOTOSHOP = 'http://ns.adobe.com/photoshop/1.0/';

	/**
	 * Namespace of IPTC Core properties.
	 *
	 * @since 0.3.0
	 * @var string
	 */
	private const string NS_IPTC_CORE = 'http://iptc.org/std/Iptc4xmpCore/1.0/xmlns/';

	/**
	 * Namespace of IPTC Extension properties.
	 *
	 * @since 0.3.0
	 * @var string
	 */
	private const string NS_IPTC_EXT = 'http://iptc.org/std/Iptc4xmpExt/2008-02-29/';

	/**
	 * Usual prefixes, used if a namespace is not declared in the packet.
	 *
	 * @since 0.3.0
	 * @var array<string, string>
	 */
	private const array DEFAULT_PREFIXES = array(
		self::NS_PHOTOSHOP => 'photoshop',
		self::NS_IPTC_CORE => 'Iptc4xmpCore',
		self::NS_IPTC_EXT  => 'Iptc4xmpExt',
	);

	/**
	 * Place properties per namespace. Containers first: they include their fields.
	 *
	 * @since 0.3.0
	 * @var array<string, string[]>
	 */
	private const array PLACE_PROPERTIES = array(
		self::NS_IPTC_EXT  => array( 'LocationCreated', 'LocationShown', 'City', 'ProvinceState', 'CountryName', 'CountryCode', 'Sublocation', 'WorldRegion' ),
		self::NS_PHOTOSHOP => array( 'City', 'State', 'Country' ),
		self::NS_IPTC_CORE => array( 'Location', 'CountryCode' ),
	);

	/**
	 * Fields of the place, each with the properties to read in order of preference.
	 *
	 * @since 0.3.0
	 * @var array<string, array<int, array{0: string, 1: string}>>
	 */
	private const array PLACE_FIELDS = array(
		'city'         => array( array( self::NS_IPTC_EXT, 'City' ), array( self::NS_PHOTOSHOP, 'City' ) ),
		'region'       => array( array( self::NS_IPTC_EXT, 'ProvinceState' ), array( self::NS_PHOTOSHOP, 'State' ) ),
		'country'      => array( array( self::NS_IPTC_EXT, 'CountryName' ), array( self::NS_PHOTOSHOP, 'Country' ) ),
		'country_code' => array( array( self::NS_IPTC_EXT, 'CountryCode' ), array( self::NS_IPTC_CORE, 'CountryCode' ) ),
		'sublocation'  => array( array( self::NS_IPTC_EXT, 'Sublocation' ), array( self::NS_IPTC_CORE, 'Location' ) ),
	);

	/**
	 * Reads the location data.
	 *
	 * @since 0.3.0
	 * @since 1.0.0-rc.1 Decodes UTF-16 and UTF-32; error xmp_encoding if that fails.
	 *
	 * @param string $xml XMP packet (may be a fragment, e.g. of extended XMP).
	 * @return array{gps_found: bool, place_found: bool, gps: array<string, float|string>, place: array<string, string>, error?: string}
	 */
	public static function read( string $xml ): array {
		list( $encoding, $bom ) = self::encoding( $xml );

		if ( '' !== $encoding ) {
			$decoded = self::decode( substr( $xml, $bom ), $encoding );

			if ( null === $decoded ) {
				return array(
					'gps_found'   => false,
					'place_found' => false,
					'gps'         => array(),
					'place'       => array(),
					'error'       => 'xmp_encoding',
				);
			}

			$xml = self::utf8( $decoded );
		}

		$gps_names   = self::gps_pattern();
		$place_names = self::place_pattern( $xml );

		$gps_found   = 1 === preg_match( '/[<\s]' . $gps_names . '[\s=>\/]/', $xml );
		$place_found = '' !== $place_names && 1 === preg_match( '/[<\s](?:' . $place_names . ')[\s=>\/]/', $xml );

		$gps = array();

		if ( $gps_found ) {
			$gps = self::decode_gps( $xml );
		}

		$place = array();

		if ( $place_found ) {
			foreach ( self::PLACE_FIELDS as $field => $candidates ) {
				foreach ( $candidates as list( $ns, $local ) ) {
					foreach ( self::prefixes( $xml, $ns ) as $prefix ) {
						$value = self::value( $xml, $prefix . ':' . $local );

						if ( '' !== $value ) {
							$place[ $field ] = $value;
							continue 3;
						}
					}
				}
			}
		}

		return array(
			'gps_found'   => $gps_found,
			'place_found' => $place_found,
			'gps'         => $gps,
			'place'       => $place,
		);
	}

	/**
	 * Removes all location properties; the result has the same byte length.
	 *
	 * @since 0.3.0
	 * @since 1.0.0-rc.1 Also UTF-16 and UTF-32 packets.
	 *
	 * @param string $xml XMP packet.
	 * @return string
	 * @throws RuntimeException With the reason code xmp_encoding if the packet cannot be changed exactly.
	 */
	public static function strip( string $xml ): string {
		list( $encoding, $bom ) = self::encoding( $xml );

		if ( '' === $encoding ) {
			return self::blank( $xml )[0];
		}

		$body  = substr( $xml, $bom );
		$chars = self::decode( $body, $encoding );

		if ( null === $chars || self::encode( $chars, $encoding ) !== $body ) {
			throw new RuntimeException( 'xmp_encoding' );
		}

		// Byte offset in UTF-8 of every character, to map the ranges back.
		$utf8    = '';
		$offsets = array();
		foreach ( $chars as $index => $char ) {
			$offsets[ strlen( $utf8 ) ] = $index;
			$utf8                      .= self::utf8( array( $char ) );
		}

		$ranges = self::blank( $utf8 )[1];

		if ( array() === $ranges ) {
			return $xml;
		}

		foreach ( $ranges as list( $start, $length ) ) {
			if ( ! isset( $offsets[ $start ] ) || ( $start + $length < strlen( $utf8 ) && ! isset( $offsets[ $start + $length ] ) ) ) {
				throw new RuntimeException( 'xmp_encoding' );
			}

			$first = $offsets[ $start ];
			$last  = $start + $length < strlen( $utf8 ) ? $offsets[ $start + $length ] : count( $chars );

			for ( $i = $first; $i < $last; $i++ ) {
				// A character outside the BMP has two UTF-16 code units: two spaces keep the length.
				$chars[ $i ] = ( 'UTF-16' === substr( $encoding, 0, 6 ) && $chars[ $i ] > 0xFFFF ) ? -2 : 0x20;
			}
		}

		$expanded = array();
		foreach ( $chars as $char ) {
			if ( -2 === $char ) {
				$expanded[] = 0x20;
				$expanded[] = 0x20;
			} else {
				$expanded[] = $char;
			}
		}

		$new = substr( $xml, 0, $bom ) . self::encode( $expanded, $encoding );

		if ( strlen( $new ) !== strlen( $xml ) ) {
			throw new RuntimeException( 'xmp_encoding' );
		}

		return $new;
	}

	/**
	 * Blanks all location properties of a UTF-8 packet.
	 *
	 * @since 1.0.0-rc.1
	 *
	 * @param string $xml XMP packet in UTF-8.
	 * @return array{0: string, 1: array<int, array{0: int, 1: int}>} New packet, blanked ranges (offset, length).
	 */
	private static function blank( string $xml ): array {
		$names = self::gps_pattern();
		$place = self::place_pattern( $xml );

		if ( '' !== $place ) {
			$names = '(?:' . $place . ')|' . $names;
		}

		$ranges = array();
		$blank  = static function ( array $m ) use ( &$ranges ): string {
			$ranges[] = array( (int) $m[0][1], strlen( $m[0][0] ) );
			return str_repeat( ' ', strlen( $m[0][0] ) );
		};

		// Elements (containers first, so their fields go with them), then empty elements, then attributes.
		$xml = (string) preg_replace_callback( '/<(' . $names . ')(?:\s[^>]*?)?(?:\/>|>.*?<\/\1\s*>)/s', $blank, $xml, -1, $count, PREG_OFFSET_CAPTURE );
		$xml = (string) preg_replace_callback( '/\s(?:' . $names . ')\s*=\s*(?:"[^"]*"|\'[^\']*\')/', $blank, $xml, -1, $count, PREG_OFFSET_CAPTURE );

		return array( $xml, $ranges );
	}

	/**
	 * Detects a UTF-16 or UTF-32 packet by its byte order mark or its zero bytes.
	 *
	 * @since 1.0.0-rc.1
	 *
	 * @param string $xml Packet.
	 * @return array{0: string, 1: int} Encoding ('' for UTF-8), length of the byte order mark.
	 */
	private static function encoding( string $xml ): array {
		$boms = array(
			"\0\0\xFE\xFF" => 'UTF-32BE',
			"\xFF\xFE\0\0" => 'UTF-32LE',
			"\xFE\xFF"     => 'UTF-16BE',
			"\xFF\xFE"     => 'UTF-16LE',
		);

		foreach ( $boms as $bom => $encoding ) {
			if ( str_starts_with( $xml, $bom ) ) {
				return array( $encoding, strlen( $bom ) );
			}
		}

		// Without a mark: an XMP packet starts with "<" (or white space) in its encoding.
		$head = substr( $xml, 0, 4 );

		if ( 4 > strlen( $head ) || ! str_contains( $head, "\0" ) ) {
			return array( '', 0 );
		}

		return match ( true ) {
			"\0\0\0" === substr( $head, 0, 3 )                   => array( 'UTF-32BE', 0 ),
			"\0\0\0" === substr( $head, 1, 3 )                   => array( 'UTF-32LE', 0 ),
			"\0" === $head[0] && "\0" !== $head[1]                => array( 'UTF-16BE', 0 ),
			"\0" !== $head[0] && "\0" === $head[1]                => array( 'UTF-16LE', 0 ),
			default                                              => array( '', 0 ),
		};
	}

	/**
	 * Decodes UTF-16 or UTF-32 into code points.
	 *
	 * @since 1.0.0-rc.1
	 *
	 * @param string $bytes    Data without byte order mark.
	 * @param string $encoding UTF-16BE, UTF-16LE, UTF-32BE or UTF-32LE.
	 * @return int[]|null Null if the data is not valid in that encoding.
	 */
	private static function decode( string $bytes, string $encoding ): ?array {
		$wide  = str_starts_with( $encoding, 'UTF-32' );
		$width = $wide ? 4 : 2;

		if ( 0 !== strlen( $bytes ) % $width ) {
			return null;
		}

		$format = str_ends_with( $encoding, 'BE' ) ? ( $wide ? 'N*' : 'n*' ) : ( $wide ? 'V*' : 'v*' );
		$units  = '' === $bytes ? array() : array_values( (array) unpack( $format, $bytes ) );
		$chars  = array();
		$count  = count( $units );

		for ( $i = 0; $i < $count; $i++ ) {
			$unit = (int) $units[ $i ];

			if ( $wide ) {
				if ( $unit > 0x10FFFF || ( $unit >= 0xD800 && $unit <= 0xDFFF ) ) {
					return null;
				}
				$chars[] = $unit;
				continue;
			}

			if ( $unit >= 0xD800 && $unit <= 0xDBFF ) {
				$low = (int) ( $units[ $i + 1 ] ?? 0 );
				if ( $low < 0xDC00 || $low > 0xDFFF ) {
					return null;
				}
				$chars[] = 0x10000 + ( ( $unit - 0xD800 ) << 10 ) + ( $low - 0xDC00 );
				++$i;
			} elseif ( $unit >= 0xDC00 && $unit <= 0xDFFF ) {
				return null;
			} else {
				$chars[] = $unit;
			}
		}

		return $chars;
	}

	/**
	 * Encodes code points as UTF-16 or UTF-32.
	 *
	 * @since 1.0.0-rc.1
	 *
	 * @param int[]  $chars    Code points.
	 * @param string $encoding Encoding.
	 * @return string
	 */
	private static function encode( array $chars, string $encoding ): string {
		$wide   = str_starts_with( $encoding, 'UTF-32' );
		$format = str_ends_with( $encoding, 'BE' ) ? ( $wide ? 'N' : 'n' ) : ( $wide ? 'V' : 'v' );
		$out    = '';

		foreach ( $chars as $char ) {
			if ( ! $wide && $char > 0xFFFF ) {
				$char -= 0x10000;
				$out  .= pack( $format, 0xD800 + ( $char >> 10 ) ) . pack( $format, 0xDC00 + ( $char & 0x3FF ) );
			} else {
				$out .= pack( $format, $char );
			}
		}

		return $out;
	}

	/**
	 * Encodes code points as UTF-8.
	 *
	 * @since 1.0.0-rc.1
	 *
	 * @param int[] $chars Code points.
	 * @return string
	 */
	private static function utf8( array $chars ): string {
		$out = '';

		foreach ( $chars as $char ) {
			if ( $char < 0x80 ) {
				$out .= chr( $char );
			} elseif ( $char < 0x800 ) {
				$out .= chr( 0xC0 | ( $char >> 6 ) ) . chr( 0x80 | ( $char & 0x3F ) );
			} elseif ( $char < 0x10000 ) {
				$out .= chr( 0xE0 | ( $char >> 12 ) ) . chr( 0x80 | ( ( $char >> 6 ) & 0x3F ) ) . chr( 0x80 | ( $char & 0x3F ) );
			} else {
				$out .= chr( 0xF0 | ( $char >> 18 ) ) . chr( 0x80 | ( ( $char >> 12 ) & 0x3F ) ) . chr( 0x80 | ( ( $char >> 6 ) & 0x3F ) ) . chr( 0x80 | ( $char & 0x3F ) );
			}
		}

		return $out;
	}

	/**
	 * Pattern for qualified names of GPS properties (any prefix).
	 *
	 * @since 0.3.0
	 *
	 * @return string
	 */
	private static function gps_pattern(): string {
		return '[A-Za-z_][\w.\-]*:GPS[\w.\-]*';
	}

	/**
	 * Pattern for qualified names of place properties, with the prefixes of the packet.
	 *
	 * @since 0.3.0
	 *
	 * @param string $xml XMP packet.
	 * @return string Alternation without delimiters, '' if none.
	 */
	private static function place_pattern( string $xml ): string {
		$names = array();

		foreach ( self::PLACE_PROPERTIES as $ns => $locals ) {
			foreach ( self::prefixes( $xml, $ns ) as $prefix ) {
				foreach ( $locals as $local ) {
					$names[] = preg_quote( $prefix . ':' . $local, '/' );
				}
			}
		}

		return implode( '|', $names );
	}

	/**
	 * Returns the prefixes the packet declares for a namespace.
	 *
	 * @since 0.3.0
	 *
	 * @param string $xml XMP packet.
	 * @param string $ns  Namespace URI.
	 * @return string[] Declared prefixes, otherwise the usual prefix.
	 */
	private static function prefixes( string $xml, string $ns ): array {
		$prefixes = array();

		if ( preg_match_all( '/xmlns:([A-Za-z_][\w.\-]*)\s*=\s*["\']' . preg_quote( $ns, '/' ) . '["\']/', $xml, $matches ) ) {
			$prefixes = $matches[1];
		}

		if ( isset( self::DEFAULT_PREFIXES[ $ns ] ) ) {
			$prefixes[] = self::DEFAULT_PREFIXES[ $ns ];
		}

		return array_values( array_unique( $prefixes ) );
	}

	/**
	 * Reads the text value of a property (attribute or element).
	 *
	 * @since 0.3.0
	 *
	 * @param string $xml   XMP packet.
	 * @param string $qname Qualified name.
	 * @return string Plain text, '' if missing.
	 */
	private static function value( string $xml, string $qname ): string {
		$name = preg_quote( $qname, '/' );

		if ( preg_match( '/\s' . $name . '\s*=\s*(?:"([^"]*)"|\'([^\']*)\')/', $xml, $m ) ) {
			$value = '' !== $m[1] ? $m[1] : ( $m[2] ?? '' );
		} elseif ( preg_match( '/<' . $name . '(?:\s[^>]*?)?>(.*?)<\/' . $name . '\s*>/s', $xml, $m ) ) {
			// Alternatives (rdf:Alt/rdf:li): the first text wins.
			$inner = $m[1];
			if ( preg_match( '/<rdf:li[^>]*>(.*?)<\/rdf:li>/s', $inner, $li ) ) {
				$inner = $li[1];
			}
			$value = (string) preg_replace( '/<[^>]*>/', ' ', $inner );
		} else {
			return '';
		}

		$value = html_entity_decode( $value, ENT_QUOTES | ENT_XML1, 'UTF-8' );
		$value = trim( (string) preg_replace( '/\s+/u', ' ', $value ) );

		return 1 === preg_match( '//u', $value ) ? $value : '';
	}

	/**
	 * Decodes the GPS properties of the exif namespace.
	 *
	 * @since 0.3.0
	 *
	 * @param string $xml XMP packet.
	 * @return array<string, float|string>
	 */
	private static function decode_gps( string $xml ): array {
		$gps = array();
		$get = static function ( string $local ) use ( $xml ): string {
			if ( preg_match( '/[<\s]([A-Za-z_][\w.\-]*):' . $local . '[\s=>]/', $xml, $m ) ) {
				return self::value( $xml, $m[1] . ':' . $local );
			}
			return '';
		};

		$lat = self::coordinate( $get( 'GPSLatitude' ) );
		if ( null !== $lat ) {
			$gps['latitude'] = $lat;
		}

		$lng = self::coordinate( $get( 'GPSLongitude' ) );
		if ( null !== $lng ) {
			$gps['longitude'] = $lng;
		}

		$alt = self::rational( $get( 'GPSAltitude' ) );
		if ( null !== $alt ) {
			$gps['altitude'] = round( '1' === $get( 'GPSAltitudeRef' ) ? -$alt : $alt, 2 );
		}

		$direction = self::rational( $get( 'GPSImgDirection' ) );
		if ( null !== $direction ) {
			$gps['direction'] = round( $direction, 2 );
			$ref              = strtoupper( $get( 'GPSImgDirectionRef' ) );
			if ( 'T' === $ref || 'M' === $ref ) {
				$gps['direction_ref'] = $ref;
			}
		}

		$time = $get( 'GPSTimeStamp' );
		if ( '' !== $time ) {
			try {
				$date             = new DateTimeImmutable( $time, new DateTimeZone( 'UTC' ) );
				$gps['timestamp'] = $date->setTimezone( new DateTimeZone( 'UTC' ) )->format( 'Y-m-d\TH:i:s\Z' );
			} catch ( Exception $e ) {
				unset( $e );
			}
		}

		return $gps;
	}

	/**
	 * Parses an XMP GPS coordinate ("52,31.2N" or "52,31,12N").
	 *
	 * @since 0.3.0
	 *
	 * @param string $value Coordinate.
	 * @return float|null Decimal degrees.
	 */
	private static function coordinate( string $value ): ?float {
		if ( ! preg_match( '/^(\d+(?:\.\d+)?)(?:,(\d+(?:\.\d+)?))?(?:,(\d+(?:\.\d+)?))?\s*([NSEW])$/i', trim( $value ), $m ) ) {
			return null;
		}

		$decimal = (float) $m[1] + (float) ( '' !== $m[2] ? $m[2] : 0 ) / 60 + (float) ( '' !== $m[3] ? $m[3] : 0 ) / 3600;

		return round( in_array( strtoupper( $m[4] ), array( 'S', 'W' ), true ) ? -$decimal : $decimal, 7 );
	}

	/**
	 * Parses an XMP rational ("1234/100") or a decimal number.
	 *
	 * @since 0.3.0
	 *
	 * @param string $value Value.
	 * @return float|null
	 */
	private static function rational( string $value ): ?float {
		$value = trim( $value );

		if ( preg_match( '/^(-?\d+)\/(\d+)$/', $value, $m ) ) {
			return '0' === $m[2] ? null : (int) $m[1] / (int) $m[2];
		}

		return is_numeric( $value ) ? (float) $value : null;
	}
}
