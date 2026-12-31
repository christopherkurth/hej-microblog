<?php
/**
 * Loads the text domain hej-microblog.
 *
 * The bundled translations live in languages/ (<domain>-<locale>.mo, plus
 * JSON files for the scripts). load_plugin_textdomain() only registers that
 * folder; WordPress loads the domain just in time and again after a locale
 * switch. A language pack in wp-content/languages/plugins/ takes precedence.
 *
 * @package hej-microblog
 * @since   0.1.0
 * @since   1.0.0-beta.2 Uses load_plugin_textdomain(); no explicit path for a copy bundled inside a theme.
 */

declare(strict_types=1);

namespace HejChris\HejMicroblog;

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
	 * @since 0.1.0
	 * @since 1.0.0-beta.2 No longer hooks into change_locale: just-in-time loading handles locale switches.
	 *
	 * @return void
	 */
	public static function register(): void {
		add_action( 'after_setup_theme', array( self::class, 'load' ) );
	}

	/**
	 * Registers the languages/ folder of the plugin for the text domain.
	 *
	 * @since 0.1.0
	 * @since 1.0.0-beta.2 No parameter; the locale is resolved by WordPress.
	 *
	 * @return void
	 */
	public static function load(): void {
		load_plugin_textdomain( self::DOMAIN, false, dirname( plugin_basename( HEJMICROBLOG_FILE ) ) . '/languages' );
	}
}
