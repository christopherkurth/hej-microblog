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
 *   Slim SEO belongs here, too: it uses wp_robots itself (priority 10), so the
 *   indexing of this plugin (priority 20) applies. Only its sitemap differs.
 *
 * Detection only reads constants and the SEOPress option seopress_toggle,
 * so it works at any time (SEOPress loads its title functions only on
 * wp_head).
 *
 * @package hej-microblog
 * @since   0.5.0
 */

declare(strict_types=1);

namespace HejChris\HejMicroblog\Seo;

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
	 * Constants of other SEO plugins and their names (proper names, not translated).
	 *
	 * Never add Slim SEO (SLIM_SEO_VER): it leaves the robots tag to wp_robots.
	 * In the mode "other", micro posts set to noindex would become indexable.
	 *
	 * @since 0.5.0
	 * @since 1.0.0-rc.1 Constant => name.
	 * @var array<string, string>
	 */
	private const array OTHER_PLUGINS = array(
		'WPSEO_VERSION'             => 'Yoast SEO',
		'RANK_MATH_VERSION'         => 'Rank Math',
		'AIOSEO_VERSION'            => 'All in One SEO',
		'THE_SEO_FRAMEWORK_VERSION' => 'The SEO Framework',
	);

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
			$mode = array() !== self::other_plugins() ? self::OTHER : self::CORE;
		}

		/**
		 * Filters which plugin renders the robots tag of micro posts.
		 *
		 * @since 0.5.0
		 *
		 * @param string $mode 'seopress', 'other' or 'core'.
		 */
		$filtered = apply_filters( 'hejmicroblog_seo_mode', $mode );

		return in_array( $filtered, array( self::SEOPRESS, self::OTHER, self::CORE ), true ) ? $filtered : $mode;
	}

	/**
	 * Returns the names of the other active SEO plugins.
	 *
	 * Independent of mode(): empty if only the filter hejmicroblog_seo_mode sets
	 * "other", and not empty next to SEOPress if both are active.
	 *
	 * @since 1.0.0-rc.1
	 *
	 * @return string[] Names, e.g. "Yoast SEO"; without SEOPress and Slim SEO.
	 */
	public static function other_plugins(): array {
		return array_values( array_filter( self::OTHER_PLUGINS, 'defined', ARRAY_FILTER_USE_KEY ) );
	}

	/**
	 * Whether Slim SEO is active.
	 *
	 * @since 1.0.0-rc.1
	 *
	 * @return bool
	 */
	public static function slim_seo_active(): bool {
		return defined( 'SLIM_SEO_VER' );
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
