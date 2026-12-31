<?php
/**
 * Text domain hej-microblog.
 *
 * WordPress loads the translations itself, just in time and again after a
 * locale switch: a language pack in wp-content/languages/plugins/ first,
 * otherwise the bundled files in languages/ (plugin header "Domain Path",
 * read since WordPress 6.8). Scripts name that folder in
 * wp_set_script_translations().
 *
 * @package hej-microblog
 * @since   0.1.0
 * @since   1.0.0-rc.1 Only the name of the text domain; no load_plugin_textdomain().
 */

declare(strict_types=1);

namespace HejChris\HejMicroblog;

defined( 'ABSPATH' ) || exit;

/**
 * Text domain.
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
}
