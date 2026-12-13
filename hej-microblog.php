<?php
/**
 * Plugin Name:       HEJ Microblog
 * Description:       Microblog posts without titles: a post type with timestamp permalinks, post format archives and feeds.
 * Version:           1.0.0-beta.1
 * Requires at least: 6.7
 * Requires PHP:      8.3
 * Tested up to:      7.2
 * Author:            Christopher Kurth
 * Author URI:        https://christopherkurth.com/?utm_source=wordpress&utm_medium=plugin&utm_campaign=hej-microblog
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       hej-microblog
 * Domain Path:       /languages
 * Update URI:        https://github.com/christopherkurth/hej-microblog
 * GitHub Plugin URI: https://github.com/christopherkurth/hej-microblog
 * Primary Branch:    main
 * Release Asset:     true
 *
 * Bootstrap: defines the constants, registers the autoloader and boots the plugin.
 * Works as a regular plugin and as a copy bundled inside a theme.
 *
 * This file must not declare functions or classes: PHP declares top-level
 * functions at compile time, even behind the early return below. If the plugin
 * and a bundled copy both exist, only the copy loaded first may declare anything.
 *
 * @package hej-microblog
 * @since   0.1.0
 * @since   1.0.0-beta.1 Update headers for Git Updater (first public release).
 */

declare(strict_types=1);

defined( 'ABSPATH' ) || exit;

// Double-load guard: a plugin loads before the theme, so the plugin copy wins.
if ( defined( 'HEJ_MICROBLOG_VERSION' ) ) {
	return;
}

define( 'HEJ_MICROBLOG_VERSION', (string) get_file_data( __FILE__, array( 'Version' => 'Version' ) )['Version'] );
define( 'HEJ_MICROBLOG_FILE', __FILE__ );
define( 'HEJ_MICROBLOG_DIR', __DIR__ );

require_once HEJ_MICROBLOG_DIR . '/includes/autoload.php';
require_once HEJ_MICROBLOG_DIR . '/includes/functions.php';

// Only fire when this file is an active plugin; harmless inside a theme.
register_activation_hook( __FILE__, array( \HejChris\Microblog\Lifecycle::class, 'activate' ) );
register_deactivation_hook( __FILE__, array( \HejChris\Microblog\Lifecycle::class, 'deactivate' ) );

\HejChris\Microblog\Plugin::boot();
