<?php
/**
 * Detects which plugin renders the robots meta tag and other SEO tags.
 *
 * - "seopress": SEOPress is active and its feature "Titles & Metas" is on.
 *   SEOPress renders the robots tag itself (wp_head, priority 1); the
 *   indexing of micro posts is passed to it (SeoPress).
 * - "other": another SEO plugin is active (Yoast SEO, Rank Math, All in One
 *   SEO, The SEO Framework). The plugin then renders no robots tag and does
 *   not touch it.
 * - "core": no SEO plugin; the robots tag comes from wp_robots (Robots).
 *
 * Detection only reads constants and the SEOPress option seopress_toggle,
 * so it works at any time (SEOPress loads its title functions only on
 * wp_head).
 *
 * @package hej-microblog
 * @since   0.5.0
 */

declare(strict_types=1);

namespace HejChris\Microblog\Seo;

defined( 'ABSPATH' ) || exit;

/**
 * SEO plugin detection.
 *
 * @since 0.5.0
 */
final class Integration {

	/**
	 * Mode: SEOPress renders the robots tag.
	 *
	 * @since 0.5.0
	 * @var string
	 */
	public const string SEOPRESS = 'seopress';

	/**
	 * Mode: another SEO plugin; nothing is touched.
	 *
	 * @since 0.5.0
	 * @var string
	 */
	public const string OTHER = 'other';

	/**
	 * Mode: no SEO plugin, wp_robots.
	 *
	 * @since 0.5.0
	 * @var string
	 */
	public const string CORE = 'core';

	/**
	 * Constants of other SEO plugins.
	 *
	 * @since 0.5.0
	 * @var string[]
	 */
	private const array OTHER_PLUGINS = array( 'WPSEO_VERSION', 'RANK_MATH_VERSION', 'AIOSEO_VERSION', 'THE_SEO_FRAMEWORK_VERSION' );

	/**
	 * Returns the current mode.
	 *
	 * @since 0.5.0
	 *
	 * @return string self::SEOPRESS, self::OTHER or self::CORE.
	 */
	public static function mode(): string {
		if ( self::seopress_feature( 'titles' ) ) {
			$mode = self::SEOPRESS;
		} else {
			$mode = self::CORE;

			foreach ( self::OTHER_PLUGINS as $constant ) {
				if ( defined( $constant ) ) {
					$mode = self::OTHER;
					break;
				}
			}
		}

		/**
		 * Filters which plugin renders the robots tag of micro posts.
		 *
		 * @since 0.5.0
		 * @since 1.0.0-beta.2 Renamed to the prefix hej_microblog_ (old name in CHANGELOG.md).
		 *
		 * @param string $mode 'seopress', 'other' or 'core'.
		 */
		$filtered = apply_filters( 'hej_microblog_seo_mode', $mode );

		return in_array( $filtered, array( self::SEOPRESS, self::OTHER, self::CORE ), true ) ? $filtered : $mode;
	}

	/**
	 * Whether SEOPress is active.
	 *
	 * @since 0.5.0
	 *
	 * @return bool
	 */
	public static function seopress_active(): bool {
		return defined( 'SEOPRESS_VERSION' );
	}

	/**
	 * Whether a feature of SEOPress is on (SEOPress → Dashboard).
	 *
	 * @since 0.5.0
	 *
	 * @param string $feature Feature key, e.g. titles, social or xml-sitemap.
	 * @return bool
	 */
	public static function seopress_feature( string $feature ): bool {
		if ( ! self::seopress_active() ) {
			return false;
		}

		$toggles = get_option( 'seopress_toggle' );

		return is_array( $toggles ) && isset( $toggles[ 'toggle-' . $feature ] ) && '1' === (string) $toggles[ 'toggle-' . $feature ];
	}
}
