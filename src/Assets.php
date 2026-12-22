<?php
/**
 * Paths, URLs and versions of the plugin assets.
 *
 * Script translations: WordPress looks up the JSON file in languages/ by the
 * MD5 of the script path relative to the plugin folder ("assets/js/…"), the
 * same path the .pot references.
 *
 * @package hej-microblog
 * @since   0.2.0
 * @since   1.0.0-beta.2 URLs come from plugins_url(); no lookup for a copy bundled inside a theme.
 */

declare(strict_types=1);

namespace HejChris\Microblog;

defined( 'ABSPATH' ) || exit;

/**
 * Asset helper.
 *
 * @since 0.2.0
 */
final class Assets {

	/**
	 * Returns the absolute path of a file in the plugin folder.
	 *
	 * @since 0.2.0
	 *
	 * @param string $relative Path relative to the plugin folder, e.g. "assets/js/editor.js".
	 * @return string
	 */
	public static function path( string $relative ): string {
		return HEJ_MICROBLOG_DIR . '/' . ltrim( $relative, '/' );
	}

	/**
	 * Returns the URL of a file in the plugin folder.
	 *
	 * @since 0.2.0
	 *
	 * @param string $relative Path relative to the plugin folder, e.g. "assets/js/editor.js".
	 * @return string
	 */
	public static function url( string $relative ): string {
		return plugins_url( ltrim( $relative, '/' ), HEJ_MICROBLOG_FILE );
	}

	/**
	 * Returns the version of an asset: its modification time, otherwise the plugin version.
	 *
	 * @since 0.2.0
	 *
	 * @param string $relative Path relative to the plugin folder.
	 * @return string
	 */
	public static function version( string $relative ): string {
		$mtime = @filemtime( self::path( $relative ) ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Missing file falls back to the version.

		return false === $mtime ? HEJ_MICROBLOG_VERSION : (string) $mtime;
	}
}
