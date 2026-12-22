<?php
/**
 * Guard for the test Playground of tests/wordpress/run.sh (must-use plugin).
 *
 * The blueprints copy it to wp-content/mu-plugins/ of the throwaway site: no mail, no HTTP to
 * other hosts, no pings, no update checks. Unlike the screenshot guard it leaves blog_public
 * alone: the robots checks need a public site, and run-blueprint starts no server that anyone
 * could reach.
 *
 * Acts only under SQLite (the Playground), so it is harmless anywhere else.
 *
 * @package hej-microblog
 * @since   1.0.0-rc.1
 */

declare(strict_types=1);

// phpcs:disable -- Test helper, never shipped (.distignore).

defined( 'ABSPATH' ) || exit;

if ( ! defined( 'SQLITE_DB_DROPIN_VERSION' ) && ! ( defined( 'DB_ENGINE' ) && 'sqlite' === DB_ENGINE ) ) {
	return;
}

add_filter( 'pre_wp_mail', '__return_false', PHP_INT_MAX );

// HTTP only to this machine; everything else fails at once.
add_filter(
	'pre_http_request',
	static function ( $response, $args, $url ) {
		$host = is_string( $url ) ? (string) wp_parse_url( $url, PHP_URL_HOST ) : '';

		if ( in_array( $host, array( 'localhost', '127.0.0.1' ), true ) ) {
			return $response;
		}

		return new WP_Error( 'hej_microblog_tests_guard', 'External requests are blocked in the test Playground.' );
	},
	PHP_INT_MAX,
	3
);

remove_action( 'do_pings', 'do_all_pings' );
add_filter( 'xmlrpc_enabled', '__return_false' );

add_filter( 'pre_site_transient_update_core', '__return_null' );
add_filter( 'pre_site_transient_update_plugins', '__return_null' );
add_filter( 'pre_site_transient_update_themes', '__return_null' );
