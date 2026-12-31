<?php
/**
 * WordPress Geodata fields of micro posts.
 *
 * The fields geo_latitude, geo_longitude and geo_address (strings) and
 * geo_public (0 or 1) follow the Geodata convention of WordPress
 * (https://codex.wordpress.org/Geodata). They are registered for micro
 * posts only if no other plugin (e.g. a location plugin) registered them
 * already, for micro posts or for all post types.
 *
 * HEJ Location registers them without REST access (init, priority 25) and
 * must come first: the block editor sends all meta fields it knows with every
 * change of one of them, and would write an outdated geo_public = 1 back
 * after HEJ Location made the location private.
 *
 * In the REST API they exist only in the "edit" context: editors see and
 * change them, public responses never contain them. The output of the
 * location (blocks, Bricks, ActivityPub) depends on geo_public.
 *
 * @package hej-microblog
 * @since   0.6.0
 */

declare(strict_types=1);

namespace HejChris\HejMicroblog\Location;

use HejChris\HejMicroblog\PostMeta;
use HejChris\HejMicroblog\PostType;

defined( 'ABSPATH' ) || exit;

/**
 * Registers and sanitizes the Geodata fields.
 *
 * @since 0.6.0
 */
final class GeoMeta {

	/**
	 * Meta key: latitude (decimal degrees).
	 *
	 * @since 0.6.0
	 * @var string
	 */
	public const string LATITUDE = 'geo_latitude';

	/**
	 * Meta key: longitude (decimal degrees).
	 *
	 * @since 0.6.0
	 * @var string
	 */
	public const string LONGITUDE = 'geo_longitude';

	/**
	 * Meta key: address or place name.
	 *
	 * @since 0.6.0
	 * @var string
	 */
	public const string ADDRESS = 'geo_address';

	/**
	 * Meta key: whether the location is public (1) or private (0).
	 *
	 * @since 0.6.0
	 * @var string
	 */
	public const string PUBLIC = 'geo_public';

	/**
	 * All keys.
	 *
	 * @since 0.6.0
	 * @var string[]
	 */
	public const array KEYS = array( self::LATITUDE, self::LONGITUDE, self::ADDRESS, self::PUBLIC );

	/**
	 * Decimal places of stored coordinates (about 0.1 m).
	 *
	 * @since 0.6.0
	 * @var int
	 */
	private const int PRECISION = 6;

	/**
	 * Registers the hooks.
	 *
	 * @since 0.6.0
	 * @since 1.0.0-rc.1 Priority 30 instead of 20, after HEJ Location (25).
	 *
	 * @return void
	 */
	public static function register(): void {
		// After HEJ Location (25) and everyone who registers the fields earlier on init.
		add_action( 'init', array( self::class, 'register_meta' ), 30 );
	}

	/**
	 * Registers the fields that no other plugin registered.
	 *
	 * @since 0.6.0
	 *
	 * @return void
	 */
	public static function register_meta(): void {
		foreach ( self::KEYS as $key ) {
			if ( self::registered_elsewhere( $key ) ) {
				continue;
			}

			$is_public = self::PUBLIC === $key;

			register_post_meta(
				PostType::NAME,
				$key,
				array(
					'type'              => $is_public ? 'integer' : 'string',
					'description'       => self::description( $key ),
					'single'            => true,
					'default'           => $is_public ? 0 : '',
					'sanitize_callback' => $is_public ? array( self::class, 'sanitize_public' ) : array( self::class, 'sanitize_' . substr( $key, 4 ) ),
					'auth_callback'     => array( PostMeta::class, 'can_edit' ),
					'show_in_rest'      => array(
						'schema' => $is_public
							? array(
								'type'    => 'integer',
								'enum'    => array( 0, 1 ),
								'context' => array( 'edit' ),
							)
							: array(
								'type'    => 'string',
								'context' => array( 'edit' ),
							),
					),
				)
			);
		}
	}

	/**
	 * Whether a key is registered by someone else (for micro posts or all post types).
	 *
	 * @since 0.6.0
	 *
	 * @param string $key Meta key.
	 * @return bool
	 */
	private static function registered_elsewhere( string $key ): bool {
		return registered_meta_key_exists( 'post', $key, PostType::NAME ) || registered_meta_key_exists( 'post', $key, '' );
	}

	/**
	 * Whether all fields can be read and written through the REST API of micro posts.
	 *
	 * False if another plugin registered one of them without REST access:
	 * the editor then shows no location management.
	 *
	 * @since 0.6.0
	 *
	 * @return bool
	 */
	public static function rest_available(): bool {
		$registered = array_merge( get_registered_meta_keys( 'post', '' ), get_registered_meta_keys( 'post', PostType::NAME ) );

		foreach ( self::KEYS as $key ) {
			if ( empty( $registered[ $key ]['show_in_rest'] ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Description of a field.
	 *
	 * @since 0.6.0
	 *
	 * @param string $key Meta key.
	 * @return string
	 */
	private static function description( string $key ): string {
		return match ( $key ) {
			self::LATITUDE  => __( 'Latitude of the location (decimal degrees).', 'hej-microblog' ),
			self::LONGITUDE => __( 'Longitude of the location (decimal degrees).', 'hej-microblog' ),
			self::ADDRESS   => __( 'Address or name of the location.', 'hej-microblog' ),
			default         => __( 'Whether the location is shown publicly (1) or not (0).', 'hej-microblog' ),
		};
	}

	/**
	 * Sanitizes a latitude.
	 *
	 * @since 0.6.0
	 *
	 * @param mixed $value Raw value.
	 * @return string Decimal degrees, '' if invalid.
	 */
	public static function sanitize_latitude( $value ): string {
		return self::sanitize_coordinate( $value, 90 );
	}

	/**
	 * Sanitizes a longitude.
	 *
	 * @since 0.6.0
	 *
	 * @param mixed $value Raw value.
	 * @return string Decimal degrees, '' if invalid.
	 */
	public static function sanitize_longitude( $value ): string {
		return self::sanitize_coordinate( $value, 180 );
	}

	/**
	 * Sanitizes an address.
	 *
	 * @since 0.6.0
	 *
	 * @param mixed $value Raw value.
	 * @return string
	 */
	public static function sanitize_address( $value ): string {
		return is_scalar( $value ) ? trim( sanitize_text_field( (string) $value ) ) : '';
	}

	/**
	 * Sanitizes the public flag.
	 *
	 * @since 0.6.0
	 *
	 * @param mixed $value Raw value.
	 * @return int 1 or 0.
	 */
	public static function sanitize_public( $value ): int {
		return filter_var( $value, FILTER_VALIDATE_BOOLEAN ) ? 1 : 0;
	}

	/**
	 * Formats a coordinate for storage.
	 *
	 * @since 0.6.0
	 *
	 * @param float $value Decimal degrees.
	 * @return string E.g. "50.927054", without trailing zeros.
	 */
	public static function format_coordinate( float $value ): string {
		$text = rtrim( rtrim( number_format( $value, self::PRECISION, '.', '' ), '0' ), '.' );

		return '-0' === $text ? '0' : $text;
	}

	/**
	 * Sanitizes a coordinate.
	 *
	 * @since 0.6.0
	 *
	 * @param mixed $value Raw value.
	 * @param int   $limit Largest absolute value.
	 * @return string
	 */
	private static function sanitize_coordinate( $value, int $limit ): string {
		if ( is_string( $value ) ) {
			$value = str_replace( ',', '.', trim( $value ) );
		}

		if ( ! is_numeric( $value ) || abs( (float) $value ) > $limit ) {
			return '';
		}

		return self::format_coordinate( (float) $value );
	}
}
