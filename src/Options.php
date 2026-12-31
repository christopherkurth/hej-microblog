<?php
/**
 * Option names, defaults and getters.
 *
 * All options are stored per site (no network options). Every option name
 * starts with hejmicroblog_, uninstall.php removes them by this prefix.
 *
 * @package hej-microblog
 * @since   0.1.0
 * @since   0.2.0 Added the option hejmicroblog_show_exif.
 * @since   0.4.0 Added the option hejmicroblog_details_in_lists.
 * @since   0.5.0 Added the options hejmicroblog_in_main_feed, hejmicroblog_robots, hejmicroblog_robots_archive and hejmicroblog_social_image.
 * @since   0.6.0 Added the option hejmicroblog_hold_federation_on_gps_failure.
 */

declare(strict_types=1);

namespace HejChris\HejMicroblog;

defined( 'ABSPATH' ) || exit;

/**
 * Central place for the options of the plugin.
 *
 * @since 0.1.0
 */
final class Options {

	/**
	 * URL base of the microblog (Settings → Permalinks).
	 *
	 * @since 0.1.0
	 * @var string
	 */
	public const string SLUG = 'hejmicroblog_slug';

	/**
	 * Default URL base.
	 *
	 * @since 0.1.0
	 * @var string
	 */
	public const string DEFAULT_SLUG = 'micro';

	/**
	 * Whether uninstalling also deletes all micro posts (Settings → Microblog).
	 *
	 * @since 0.1.0
	 * @var string
	 */
	public const string DELETE_DATA = 'hejmicroblog_delete_data_on_uninstall';

	/**
	 * Whether camera data (EXIF) is shown by default (Settings → Microblog).
	 *
	 * @since 0.2.0
	 * @var string
	 */
	public const string SHOW_EXIF = 'hejmicroblog_show_exif';

	/**
	 * Whether camera data and location are shown in lists and archives (Settings → Microblog).
	 *
	 * @since 0.4.0
	 * @var string
	 */
	public const string DETAILS_IN_LISTS = 'hejmicroblog_details_in_lists';

	/**
	 * Whether micro posts are included in the main feed (Settings → Microblog).
	 *
	 * @since 0.5.0
	 * @var string
	 */
	public const string IN_MAIN_FEED = 'hejmicroblog_in_main_feed';

	/**
	 * Indexing defaults per post format (Settings → Microblog): format slug
	 * ("standard" for posts without a format) => "index" or "noindex".
	 *
	 * @since 0.5.0
	 * @var string
	 */
	public const string ROBOTS = 'hejmicroblog_robots';

	/**
	 * Indexing of the microblog archive and the format archives: "index" or "noindex".
	 *
	 * @since 0.5.0
	 * @var string
	 */
	public const string ROBOTS_ARCHIVE = 'hejmicroblog_robots_archive';

	/**
	 * Indexing value: may be indexed.
	 *
	 * @since 0.5.0
	 * @var string
	 */
	public const string INDEX = 'index';

	/**
	 * Indexing value: noindex (always rendered as "noindex, follow").
	 *
	 * @since 0.5.0
	 * @var string
	 */
	public const string NOINDEX = 'noindex';

	/**
	 * Source of the social image of micro posts (og:image, twitter:image).
	 *
	 * @since 0.5.0
	 * @var string
	 */
	public const string SOCIAL_IMAGE = 'hejmicroblog_social_image';

	/**
	 * Social image: first image of the post, Image Socialiser for posts without an image (default).
	 *
	 * @since 0.5.0
	 * @var string
	 */
	public const string SOCIAL_FIRST_IMAGE_THEN_PLUGIN = 'first_image_then_plugin';

	/**
	 * Social image: first image of the post, otherwise the value of SEOPress.
	 *
	 * @since 0.5.0
	 * @var string
	 */
	public const string SOCIAL_FIRST_IMAGE = 'first_image';

	/**
	 * Social image: Image Socialiser for all micro posts.
	 *
	 * @since 0.5.0
	 * @var string
	 */
	public const string SOCIAL_PLUGIN = 'plugin';

	/**
	 * Whether federation (ActivityPub) of a micro post waits until the
	 * location data is removed from all its images (Settings → Microblog).
	 *
	 * @since 0.6.0
	 * @var string
	 */
	public const string HOLD_FEDERATION = 'hejmicroblog_hold_federation_on_gps_failure';

	/**
	 * Plugin version and slug of the last rewrite flush ("<version>|<slug>").
	 *
	 * @since 0.1.0
	 * @var string
	 */
	public const string REWRITE_STATE = 'hejmicroblog_rewrite_state';

	/**
	 * Returns the URL base of the microblog.
	 *
	 * @since 0.1.0
	 *
	 * @return string Sanitized slug, never empty.
	 */
	public static function get_slug(): string {
		return self::sanitize_slug( get_option( self::SLUG, self::DEFAULT_SLUG ) );
	}

	/**
	 * Sanitizes a URL base; falls back to the default if nothing is left.
	 *
	 * @since 0.1.0
	 *
	 * @param mixed $value Raw value.
	 * @return string Sanitized slug, never empty.
	 */
	public static function sanitize_slug( $value ): string {
		$slug = is_string( $value ) ? sanitize_title( $value ) : '';

		return '' !== $slug ? $slug : self::DEFAULT_SLUG;
	}

	/**
	 * Whether uninstalling deletes all micro posts.
	 *
	 * @since 0.1.0
	 *
	 * @return bool
	 */
	public static function delete_data_on_uninstall(): bool {
		return (bool) get_option( self::DELETE_DATA, false );
	}

	/**
	 * Whether camera data (EXIF) is shown by default.
	 *
	 * Micro posts can override this with the meta _hejmicroblog_show_exif.
	 *
	 * @since 0.2.0
	 *
	 * @return bool
	 */
	public static function show_exif_default(): bool {
		return (bool) get_option( self::SHOW_EXIF, false );
	}

	/**
	 * Whether camera data and location are also shown in lists and archives.
	 *
	 * Off by default: they are shown on the page of the micro post only.
	 *
	 * @since 0.4.0
	 *
	 * @return bool
	 */
	public static function details_in_lists(): bool {
		return (bool) get_option( self::DETAILS_IN_LISTS, false );
	}

	/**
	 * Whether micro posts are included in the main feed.
	 *
	 * Off by default. The feeds of the microblog (/micro/feed/ and
	 * /micro/<format>/feed/) always exist.
	 *
	 * @since 0.5.0
	 *
	 * @return bool
	 */
	public static function in_main_feed(): bool {
		return (bool) get_option( self::IN_MAIN_FEED, false );
	}

	/**
	 * Returns the indexing defaults per format.
	 *
	 * @since 0.5.0
	 *
	 * @return array<string, string> Format slug => "index" or "noindex"; formats
	 *                               without a value are "noindex".
	 */
	public static function robots(): array {
		return self::sanitize_robots( get_option( self::ROBOTS, array() ) );
	}

	/**
	 * Sanitizes the indexing defaults per format.
	 *
	 * Keeps only known format slugs ("standard" and the core formats) and the
	 * values "index" and "noindex".
	 *
	 * @since 0.5.0
	 *
	 * @param mixed $value Raw value.
	 * @return array<string, string>
	 */
	public static function sanitize_robots( $value ): array {
		$clean = array();

		if ( ! is_array( $value ) ) {
			return $clean;
		}

		$known = array_merge( array( 'standard' ), PostType::formats() );

		foreach ( $value as $format => $robots ) {
			$format = sanitize_key( (string) $format );

			if ( in_array( $format, $known, true ) ) {
				$clean[ $format ] = self::sanitize_robots_value( $robots, self::NOINDEX );
			}
		}

		return $clean;
	}

	/**
	 * Returns the indexing of the microblog archives.
	 *
	 * @since 0.5.0
	 *
	 * @return string "index" (default) or "noindex".
	 */
	public static function robots_archive(): string {
		return self::sanitize_robots_value( get_option( self::ROBOTS_ARCHIVE, self::INDEX ), self::INDEX );
	}

	/**
	 * Sanitizes the indexing of the archives.
	 *
	 * @since 0.5.0
	 *
	 * @param mixed $value Raw value.
	 * @return string
	 */
	public static function sanitize_robots_archive( $value ): string {
		return self::sanitize_robots_value( $value, self::INDEX );
	}

	/**
	 * Sanitizes an indexing value.
	 *
	 * @since 0.5.0
	 *
	 * @param mixed  $value    Raw value.
	 * @param string $fallback Value for anything else.
	 * @return string "index" or "noindex".
	 */
	public static function sanitize_robots_value( $value, string $fallback ): string {
		return self::INDEX === $value || self::NOINDEX === $value ? $value : $fallback;
	}

	/**
	 * Returns the source of the social image of micro posts.
	 *
	 * @since 0.5.0
	 *
	 * @return string One of the SOCIAL_* values (default: first_image_then_plugin).
	 */
	public static function social_image(): string {
		return self::sanitize_social_image( get_option( self::SOCIAL_IMAGE, self::SOCIAL_FIRST_IMAGE_THEN_PLUGIN ) );
	}

	/**
	 * Sanitizes the source of the social image.
	 *
	 * @since 0.5.0
	 *
	 * @param mixed $value Raw value.
	 * @return string
	 */
	public static function sanitize_social_image( $value ): string {
		$known = array( self::SOCIAL_FIRST_IMAGE_THEN_PLUGIN, self::SOCIAL_FIRST_IMAGE, self::SOCIAL_PLUGIN );

		return in_array( $value, $known, true ) ? $value : self::SOCIAL_FIRST_IMAGE_THEN_PLUGIN;
	}

	/**
	 * Whether federation waits until all images of a micro post are clean.
	 *
	 * On by default.
	 *
	 * @since 0.6.0
	 *
	 * @return bool
	 */
	public static function hold_federation(): bool {
		return (bool) get_option( self::HOLD_FEDERATION, true );
	}
}
