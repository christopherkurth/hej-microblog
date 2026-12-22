<?php
/**
 * WP-CLI bootstrap for the FSE part of render-test.php.
 *
 * Switches the theme to a block theme for this process only (filters
 * stylesheet/template, nothing is stored):
 *
 *   wp --require=tests/wordpress/fse-bootstrap.php eval-file tests/wordpress/render-test.php
 *
 * The constant HEJ_MICROBLOG_TEST_THEME selects the block theme (default
 * twentytwentyfive). tests/wordpress/run.sh loads this file in every pass.
 *
 * @package hej-microblog
 * @since   1.0.0-rc.1
 */

declare(strict_types=1);

// phpcs:disable -- Test bootstrap, never shipped (.distignore).

if ( ! class_exists( 'WP_CLI' ) ) {
	return;
}

// Read when the hooks run: --exec may define the constant after this file.
$hmr_theme = static fn(): string => defined( 'HEJ_MICROBLOG_TEST_THEME' ) ? (string) HEJ_MICROBLOG_TEST_THEME : 'twentytwentyfive';

WP_CLI::add_wp_hook( 'stylesheet', $hmr_theme, 99 );
WP_CLI::add_wp_hook( 'template', $hmr_theme, 99 );
