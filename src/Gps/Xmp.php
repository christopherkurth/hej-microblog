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
 * Plain PHP without WordPress functions, so it can be tested on its own.
 *
 * @package hej-microblog
 * @since   0.3.0
 */

declare(strict_types=1);

namespace HejChris\Microblog\Gps;

use DateTimeImmutable;
use DateTimeZone;
use Exception;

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
	 *
	 * @param string $xml XMP packet (may be a fragment, e.g. of extended XMP).
	 * @return array{gps_found: bool, place_found: bool, gps: array<string, float|string>, place: array<string, string>}
	 */
	public static function read( string $xml ): array {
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
	 *
	 * @param string $xml XMP packet.
	 * @return string
	 */
	public static function strip( string $xml ): string {
		$names = self::gps_pattern();
		$place = self::place_pattern( $xml );

		if ( '' !== $place ) {
			$names = '(?:' . $place . ')|' . $names;
		}

		$blank = static fn( array $m ): string => str_repeat( ' ', strlen( $m[0] ) );

		// Elements (containers first, so their fields go with them), then empty elements, then attributes.
		$xml = (string) preg_replace_callback( '/<(' . $names . ')(?:\s[^>]*?)?(?:\/>|>.*?<\/\1\s*>)/s', $blank, $xml );
		$xml = (string) preg_replace_callback( '/\s(?:' . $names . ')\s*=\s*(?:"[^"]*"|\'[^\']*\')/', $blank, $xml );

		return $xml;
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
