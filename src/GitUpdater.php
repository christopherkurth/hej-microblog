<?php
/**
 * Compatibility with Git Updater.
 *
 * Two filters, both only for this plugin and only if it lives in the plugins
 * folder (never for a copy bundled inside a theme):
 *
 * - gu_override_dot_org: the plugin header sets an Update URI, so WordPress
 *   never takes updates from wordpress.org. Git Updater, however, leaves a
 *   plugin to wordpress.org as soon as a plugin with the same slug exists
 *   there. The filter keeps the updates with Git Updater.
 * - gu_dev_release_asset: Git Updater only installs release assets of tags
 *   without a suffix. Tags like 1.0.0-beta.1 or 1.0.0-rc.1 are "dev releases"
 *   and only used with this filter. It is on while the installed version is a
 *   pre-release (filter hej_micro/prerelease_updates), so a beta follows the
 *   next betas, release candidates and the stable release; a stable install
 *   only gets stable releases. Git Updater always picks the higher version.
 *
 * @package hej-microblog
 * @since   1.0.0-beta.1
 *
 * @link https://github.com/afragen/git-updater/issues/1205
 */

declare(strict_types=1);

namespace HejChris\Microblog;

defined( 'ABSPATH' ) || exit;

/**
 * Git Updater integration.
 *
 * @since 1.0.0-beta.1
 */
final class GitUpdater {

	/**
	 * Name of the public repository (= Git Updater slug of the plugin).
	 *
	 * @since 1.0.0-beta.1
	 * @var string
	 */
	private const REPOSITORY = 'hej-microblog';

	/**
	 * Registers the Git Updater filters.
	 *
	 * @since 1.0.0-beta.1
	 */
	public static function register(): void {
		add_filter( 'gu_override_dot_org', array( self::class, 'override_dot_org' ) );
		add_filter( 'gu_dev_release_asset', array( self::class, 'dev_release_asset' ), 10, 2 );
	}

	/**
	 * Keeps updates of this plugin with Git Updater even if the slug exists on wordpress.org.
	 *
	 * @since 1.0.0-beta.1
	 *
	 * @param mixed $overrides Plugin basenames (folder/file.php) Git Updater handles itself.
	 * @return mixed
	 */
	public static function override_dot_org( $overrides ) {
		if ( ! is_array( $overrides ) || ! self::is_plugin() ) {
			return $overrides;
		}

		$overrides[] = plugin_basename( HEJ_MICROBLOG_FILE );

		return $overrides;
	}

	/**
	 * Lets Git Updater use pre-release assets (alpha, beta, RC) for this plugin.
	 *
	 * @since 1.0.0-beta.1
	 *
	 * @param mixed $enabled Whether Git Updater may use dev release assets.
	 * @param mixed $type    Git Updater repository object.
	 * @return mixed
	 */
	public static function dev_release_asset( $enabled, $type = null ) {
		if ( ! is_object( $type ) || ! self::is_plugin() || ! self::is_this_plugin( $type ) ) {
			return $enabled;
		}

		/**
		 * Filters whether this plugin receives pre-releases through Git Updater.
		 *
		 * @since 1.0.0-beta.1
		 *
		 * @param bool   $prerelease Default: true while the installed version is a pre-release.
		 * @param string $version    Installed version.
		 */
		return (bool) apply_filters(
			'hej_micro/prerelease_updates',
			self::is_prerelease( HEJ_MICROBLOG_VERSION ),
			HEJ_MICROBLOG_VERSION
		);
	}

	/**
	 * Whether a version has a pre-release suffix (SemVer X.Y.Z-<suffix>).
	 *
	 * @since 1.0.0-beta.1
	 *
	 * @param string $version Version.
	 * @return bool
	 */
	public static function is_prerelease( string $version ): bool {
		return 1 === preg_match( '/^\d+\.\d+\.\d+-[0-9A-Za-z.-]+$/', $version );
	}

	/**
	 * Whether the Git Updater object describes this plugin.
	 *
	 * @since 1.0.0-beta.1
	 *
	 * @param object $type Git Updater repository object.
	 * @return bool
	 */
	private static function is_this_plugin( object $type ): bool {
		if ( isset( $type->file ) && is_string( $type->file ) ) {
			return plugin_basename( HEJ_MICROBLOG_FILE ) === $type->file;
		}

		return isset( $type->slug ) && self::REPOSITORY === $type->slug;
	}

	/**
	 * Whether this file lives in the plugins folder (not as a copy in a theme).
	 *
	 * @since 1.0.0-beta.1
	 *
	 * @return bool
	 */
	private static function is_plugin(): bool {
		$file    = wp_normalize_path( HEJ_MICROBLOG_FILE );
		$plugins = trailingslashit( wp_normalize_path( WP_PLUGIN_DIR ) );

		return str_starts_with( $file, $plugins );
	}
}
