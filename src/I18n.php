<?php
/**
 * Loads the text domain hej-microblog.
 *
 * The translation files live in languages/ as <domain>-<locale>.mo (plus the
 * .l10n.php that WordPress prefers automatically). The domain is loaded with
 * load_textdomain() and an explicit path, so it works the same as a plugin and
 * as a copy bundled inside a theme.
 *
 * @package hej-microblog
 * @since   0.1.0
 */

declare(strict_types=1);

namespace HejChris\Microblog;

defined( 'ABSPATH' ) || exit;

/**
 * Text domain loader.
 *
 * @since 0.1.0
 */
final class I18n {

	/**
	 * Text domain of the plugin.
	 *
	 * @since 0.1.0
	 * @var string
	 */
	public const string DOMAIN = 'hej-microblog';

	/**
	 * Registers the hooks.
	 *
	 * Also runs on change_locale: just-in-time loading does not reload domains
	 * that were loaded with an explicit path.
	 *
	 * @since 0.1.0
	 *
	 * @return void
	 */
	public static function register(): void {
		add_action( 'after_setup_theme', array( self::class, 'load' ) );
		add_action( 'change_locale', array( self::class, 'load' ) );
	}

	/**
	 * Loads the text domain for a locale.
	 *
	 * @since 0.1.0
	 *
	 * @param mixed $locale Optional. Locale to load. Default determine_locale().
	 * @return void
	 */
	public static function load( $locale = '' ): void {
		$locale = is_string( $locale ) && '' !== $locale ? $locale : determine_locale();

		unload_textdomain( self::DOMAIN, true );
		load_textdomain( self::DOMAIN, HEJ_MICROBLOG_DIR . '/languages/' . self::DOMAIN . '-' . $locale . '.mo', $locale );
	}
}
