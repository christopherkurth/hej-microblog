<?php
/**
 * Paths, URLs and versions of the module assets.
 *
 * The URL is derived from HEJ_MICROBLOG_DIR, so it works the same as a plugin
 * and as a copy bundled inside a theme: a folder below WP_CONTENT_DIR maps to
 * content_url(), a plugin folder outside of it to WP_PLUGIN_URL.
 *
 * Script translations: WordPress looks up the JSON file by the MD5 of the
 * script path relative to the plugin or theme. Inside a theme that path would
 * start with the module folder (e.g. "modules/hej-microblog/assets/…"), while
 * the .pot of the module references "assets/…". The filter below always
 * returns the path relative to the module folder.
 *
 * @package hej-microblog
 * @since   0.2.0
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
	 * Cached base URL of the module folder (with trailing slash), '' if unknown.
	 *
	 * @since 0.2.0
	 * @var string|null
	 */
	private static ?string $base_url = null;

	/**
	 * Registers the hooks.
	 *
	 * @since 0.2.0
	 *
	 * @return void
	 */
	public static function register(): void {
		add_filter( 'load_script_textdomain_relative_path', array( self::class, 'filter_script_relative_path' ), 10, 2 );
	}

	/**
	 * Returns the absolute path of a file in the module folder.
	 *
	 * @since 0.2.0
	 *
	 * @param string $relative Path relative to the module folder, e.g. "assets/js/editor.js".
	 * @return string
	 */
	public static function path( string $relative ): string {
		return HEJ_MICROBLOG_DIR . '/' . ltrim( $relative, '/' );
	}

	/**
	 * Returns the URL of a file in the module folder.
	 *
	 * @since 0.2.0
	 *
	 * @param string $relative Path relative to the module folder, e.g. "assets/js/editor.js".
	 * @return string URL, '' if the module folder has no public URL.
	 */
	public static function url( string $relative ): string {
		$base = self::base_url();

		return '' === $base ? '' : $base . ltrim( $relative, '/' );
	}

	/**
	 * Returns the version of an asset: its modification time, otherwise the plugin version.
	 *
	 * @since 0.2.0
	 *
	 * @param string $relative Path relative to the module folder.
	 * @return string
	 */
	public static function version( string $relative ): string {
		$mtime = @filemtime( self::path( $relative ) ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Missing file falls back to the version.

		return false === $mtime ? HEJ_MICROBLOG_VERSION : (string) $mtime;
	}

	/**
	 * Makes the path of module scripts relative to the module folder.
	 *
	 * @since 0.2.0
	 *
	 * @param mixed $relative Relative path determined by WordPress, or false.
	 * @param mixed $src      Script URL.
	 * @return mixed
	 */
	public static function filter_script_relative_path( $relative, $src ) {
		$base = self::base_url();

		if ( '' === $base || ! is_string( $src ) ) {
			return $relative;
		}

		$base_path = (string) wp_parse_url( $base, PHP_URL_PATH );
		$src_path  = (string) wp_parse_url( $src, PHP_URL_PATH );

		if ( '' === $base_path || ! str_starts_with( $src_path, $base_path ) ) {
			return $relative;
		}

		return ltrim( substr( $src_path, strlen( $base_path ) ), '/' );
	}

	/**
	 * Returns the base URL of the module folder.
	 *
	 * @since 0.2.0
	 *
	 * @return string URL with trailing slash, '' if unknown.
	 */
	private static function base_url(): string {
		if ( null !== self::$base_url ) {
			return self::$base_url;
		}

		$dir   = self::normalize( HEJ_MICROBLOG_DIR );
		$roots = array( array( WP_CONTENT_DIR, content_url() ) );

		if ( defined( 'WP_PLUGIN_DIR' ) && defined( 'WP_PLUGIN_URL' ) ) {
			$roots[] = array( WP_PLUGIN_DIR, WP_PLUGIN_URL );
		}

		self::$base_url = '';

		foreach ( $roots as list( $root_dir, $root_url ) ) {
			$root = self::normalize( (string) $root_dir );

			if ( '' !== $root && str_starts_with( $dir . '/', $root . '/' ) ) {
				self::$base_url = trailingslashit( untrailingslashit( (string) $root_url ) . substr( $dir, strlen( $root ) ) );
				break;
			}
		}

		return self::$base_url;
	}

	/**
	 * Normalizes a directory path (resolved symlinks, forward slashes, no trailing slash).
	 *
	 * @since 0.2.0
	 *
	 * @param string $path Directory path.
	 * @return string
	 */
	private static function normalize( string $path ): string {
		$real = realpath( $path );

		return untrailingslashit( wp_normalize_path( false === $real ? $path : $real ) );
	}
}
