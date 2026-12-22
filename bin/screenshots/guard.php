<?php
/**
 * Guard for the screenshot Playground (must-use plugin).
 *
 * The blueprint (bin/screenshots/blueprint.json) copies it to wp-content/mu-plugins/ of the throwaway Playground.
 * Nothing leaves the machine and nothing loads while a screenshot is taken: no mail, no HTTP to
 * other hosts (update checks, dashboard news, oEmbed), no pings.
 *
 * Acts only under SQLite (the Playground), so it is harmless anywhere else.
 *
 * @package hej-microblog
 */

declare(strict_types=1);

defined( 'ABSPATH' ) || exit;

if ( ! defined( 'SQLITE_DB_DROPIN_VERSION' ) && ! ( defined( 'DB_ENGINE' ) && 'sqlite' === DB_ENGINE ) ) {
	return;
}

add_filter( 'pre_wp_mail', '__return_false', PHP_INT_MAX );

// HTTP only to this machine (loopback requests of WordPress itself); everything else fails at once.
add_filter(
	'pre_http_request',
	static function ( $response, $args, $url ) {
		$host = is_string( $url ) ? (string) wp_parse_url( $url, PHP_URL_HOST ) : '';

		if ( in_array( $host, array( 'localhost', '127.0.0.1' ), true ) ) {
			return $response;
		}

		return new WP_Error( 'hej_microblog_screenshots_guard', 'External requests are blocked in the screenshot Playground.' );
	},
	PHP_INT_MAX,
	3
);

remove_action( 'do_pings', 'do_all_pings' );
add_filter( 'xmlrpc_enabled', '__return_false' );
add_filter( 'pre_option_blog_public', '__return_zero' );

// No update checks or nags: they would only add notices and requests.
add_filter( 'pre_site_transient_update_core', '__return_null' );
add_filter( 'pre_site_transient_update_plugins', '__return_null' );
add_filter( 'pre_site_transient_update_themes', '__return_null' );
remove_action( 'admin_init', '_maybe_update_core' );
remove_action( 'admin_init', '_maybe_update_plugins' );
remove_action( 'admin_init', '_maybe_update_themes' );
