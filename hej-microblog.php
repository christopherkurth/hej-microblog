<?php
/**
 * Plugin Name:       HEJ Microblog
 * Plugin URI:        https://github.com/christopherkurth/hej-microblog
 * Description:       Microblog posts without titles: a post type with timestamp permalinks, post format archives and feeds.
 * Version:           1.0.0-beta.2
 * Requires at least: 6.8
 * Requires PHP:      8.3
 * Author:            Christopher Kurth
 * Author URI:        https://christopherkurth.com
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       hej-microblog
 * Domain Path:       /languages
 *
 * Bootstrap: defines the constants, registers the autoloader and boots the plugin.
 *
 * @package hej-microblog
 * @since   0.1.0
 * @since   1.0.0-beta.2 Standalone plugin: no copy bundled inside a theme, no Git Updater headers.
 */

declare(strict_types=1);

// Refuse direct requests to this file; it only makes sense inside WordPress.
defined( 'ABSPATH' ) || exit;

define( 'HEJMICROBLOG_VERSION', '1.0.0-beta.2' );
define( 'HEJMICROBLOG_FILE', __FILE__ );
define( 'HEJMICROBLOG_DIR', __DIR__ );

require_once HEJMICROBLOG_DIR . '/includes/autoload.php';
require_once HEJMICROBLOG_DIR . '/includes/functions.php';

register_activation_hook( __FILE__, array( \HejChris\HejMicroblog\Lifecycle::class, 'activate' ) );
register_deactivation_hook( __FILE__, array( \HejChris\HejMicroblog\Lifecycle::class, 'deactivate' ) );

\HejChris\HejMicroblog\Plugin::boot();
