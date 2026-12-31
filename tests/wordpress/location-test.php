<?php
/**
 * Tests of HEJ Microblog together with the real HEJ Location 1.0.4.
 *
 * Runs only in the throwaway WordPress Playground of tests/wordpress/run.sh
 * (pass "hej-location"), once per stage, because both plugins decide on init:
 *
 * - enabled:  micro posts are enabled in the settings of HEJ Location. It
 *             manages the location; HEJ Microblog shows and writes nothing.
 * - disabled: HEJ Location is active, but not for micro posts. HEJ Microblog
 *             manages the location, except for "Location from photo" on posts
 *             whose location was set with HEJ Location.
 *
 * HEJ Location saves only for enabled post types, so the stage "enabled" runs
 * first and leaves the posts with its locations for the stage "disabled".
 *
 * Places and coordinates are invented.
 *
 * @package hej-microblog
 * @since   1.0.0-rc.1
 */

// No strict_types: wp eval-file runs this file through eval().

// phpcs:disable -- Test script, never shipped (.distignore).

use HejChris\HejLocation\Location\{ Location, Name_Origin, Precision, Repository, Source };
use HejChris\HejMicroblog\Editor\Editor;
use HejChris\HejMicroblog\Location\{ GeoMeta, HejLocation, LocationUi };
use HejChris\HejMicroblog\Output\PostData;

if ( ! defined( 'HEJMICROBLOG_TESTS_PLAYGROUND' ) || ! ( defined( 'SQLITE_DB_DROPIN_VERSION' ) || ( defined( 'DB_ENGINE' ) && 'sqlite' === DB_ENGINE ) ) ) {
	fwrite( STDERR, "The location tests run only in the WordPress Playground of tests/wordpress/run.sh (composer test:playground).\n" );
	exit( 1 );
}

$stage = defined( 'HEJMICROBLOG_TEST_STAGE' ) ? HEJMICROBLOG_TEST_STAGE : '';
if ( ! in_array( $stage, array( 'enabled', 'disabled' ), true ) || ! class_exists( Repository::class ) ) {
	WP_CLI::error( 'Needs HEJ Location and the stage enabled or disabled.' );
}

$passes   = 0;
$failures = 0;
$same     = static function ( $expected, $actual, string $message ) use ( &$passes, &$failures ): void {
	if ( $expected === $actual ) {
		++$passes;
		return;
	}
	++$failures;
	WP_CLI::warning( 'FAIL: ' . $message . "\n  expected " . var_export( $expected, true ) . ', got ' . var_export( $actual, true ) );
};
$rest     = static function ( string $method, string $route, array $params = array() ): WP_REST_Response {
	$request = new WP_REST_Request( $method, $route );
	foreach ( $params as $key => $value ) {
		$request->set_param( $key, $value );
	}
	return rest_do_request( $request );
};
$micro    = static fn( string $content ): WP_Post => get_post( wp_insert_post( array( 'post_type' => 'hejmicroblog', 'post_status' => 'publish', 'post_content' => $content ) ) );
// Every row, not only the first one.
$geo      = static function ( int $post_id ): array {
	wp_cache_delete( $post_id, 'post_meta' );
	return array_combine( GeoMeta::KEYS, array_map( static fn( string $key ): array => (array) get_metadata_raw( 'post', $post_id, $key, false ), GeoMeta::KEYS ) );
};
$config   = static function ( WP_Post $post ): array {
	$GLOBALS['post'] = $post;
	return Editor::script_config()['location'];
};

const HML_LAT = 41.234567;
const HML_LNG = 12.765432;

$repository = new Repository();
$locate     = static fn( int $post_id, bool $is_public ) => $repository->save( $post_id, new Location( HML_LAT, HML_LNG, 'Example Town', 'PT', Precision::LOCALITY, Name_Origin::MANUAL, Source::DEVICE, $is_public ) );

$image = wp_insert_attachment( array( 'post_title' => 'location test', 'post_mime_type' => 'image/jpeg', 'post_status' => 'inherit' ) );
update_post_meta( $image, '_hejmicroblog_gps', array( 'latitude' => 10.111111, 'longitude' => 20.222222, 'timestamp' => '2026-01-02T03:04:05Z', 'place' => array( 'city' => 'Photo Town' ) ) );
update_post_meta( $image, '_hejmicroblog_gps_status', 'removed' );
$content = '<!-- wp:image {"id":' . $image . '} --><figure class="wp-block-image"><img src="https://example.org/a.jpg" alt="" class="wp-image-' . $image . '"/></figure><!-- /wp:image -->';

WP_CLI::log( sprintf( 'HEJ Location tests – stage %s', $stage ) );

/*
 * GPS data of photos: in both stages, through the filter and through the code of HEJ Location.
 */
$same( array( 'lat' => 10.111111, 'lng' => 20.222222, 'captured_at' => strtotime( '2026-01-02T03:04:05Z' ) ), apply_filters( 'hejlocation_attachment_gps', null, $image ), 'hejlocation_attachment_gps: stored data' );
$same( array( 'lat' => 1.0 ), apply_filters( 'hejlocation_attachment_gps', array( 'lat' => 1.0 ), $image ), 'hejlocation_attachment_gps: an earlier answer stays' );
$same( false, has_filter( 'hej_location_' . 'attachment_gps' ), 'Old filter name not used' );

/*
 * Contradicting rows and a password: no output, whoever manages the location.
 */
if ( 'enabled' === $stage ) {
	$rows   = $micro( 'Rows' );
	$locked = $micro( 'Locked' );
	$old    = $micro( $content );
	$locate( $rows->ID, true );
	$locate( $locked->ID, true );
	$locate( $old->ID, false );
	update_option( 'hml_posts', array( $rows->ID, $locked->ID, $old->ID, $image ) );
} else {
	list( $rows, $locked, $old ) = array_map( 'get_post', get_option( 'hml_posts' ) );
	$old_image                   = (int) get_option( 'hml_posts' )[3];
	delete_metadata( 'post', $rows->ID, 'geo_public', '0' );
}
$same( true, HejLocation::has_location( $rows->ID ) && HejLocation::has_location( $old->ID ), 'Posts with a location of HEJ Location' );
$same( 'Example Town', PostData::location( $rows )['text'] ?? null, 'Public location of HEJ Location is shown' );
$same( array( round( HML_LAT, 2 ), round( HML_LNG, 2 ) ), array( PostData::location( $rows )['latitude'] ?? null, PostData::location( $rows )['longitude'] ?? null ), 'Public location at the output precision' );
$GLOBALS['wpdb']->insert( $GLOBALS['wpdb']->postmeta, array( 'post_id' => $rows->ID, 'meta_key' => 'geo_public', 'meta_value' => '0' ) );
wp_cache_delete( $rows->ID, 'post_meta' );
$same( null, PostData::location( $rows ), 'Contradicting geo_public rows: no output' );
wp_update_post( array( 'ID' => $locked->ID, 'post_password' => 'example' ) );
$same( null, PostData::location( get_post( $locked->ID ) ), 'Password required: no output' );
add_filter( 'hejmicroblog_details_context', static fn() => 'single' );
foreach ( array( $rows->ID, $locked->ID ) as $id ) {
	$GLOBALS['post'] = get_post( $id );
	setup_postdata( $GLOBALS['post'] );
	$same( '', trim( do_blocks( '<!-- wp:hej-microblog/location /-->' ) ), 'Location block empty' );
	$same( '', \HejChris\HejMicroblog\Bricks\DynamicTags::value( 'hejmicroblog_location', $GLOBALS['post'] ), 'Bricks tag empty' );
}

if ( 'enabled' === $stage ) {
	WP_CLI::log( '— HEJ Location manages micro posts' );
	$post = $micro( $content );

	$same( true, HejLocation::is_responsible(), 'HEJ Location is responsible' );
	$same( false, LocationUi::enabled( $post ), 'Panel off' );
	add_filter( 'hejmicroblog_location_ui', '__return_true', PHP_INT_MAX );
	$same( false, LocationUi::enabled( $post ), 'The filter cannot switch the panel on' );
	$same( false, LocationUi::enabled( null ), 'The filter cannot switch the panel on (unknown post)' );
	$same( false, $config( $post )['ui'], 'Editor configuration: panel off' );

	$before   = $geo( $post->ID );
	$response = $rest( 'POST', '/hej-microblog/v1/posts/' . $post->ID . '/location-from-image', array( 'attachment_id' => $image ) );
	$same( 409, $response->get_status(), 'location-from-image: 409' );
	$same( 'hejmicroblog_location_managed_elsewhere', $response->as_error()->get_error_code(), 'location-from-image: error code' );
	$same( $before, $geo( $post->ID ), 'location-from-image: nothing written' );
	$same( false, metadata_exists( 'post', $post->ID, 'geo_latitude' ), 'location-from-image: no coordinates' );

	$registered = array_merge( get_registered_meta_keys( 'post', '' ), get_registered_meta_keys( 'post', 'hejmicroblog' ) );
	foreach ( GeoMeta::KEYS as $key ) {
		$same( true, isset( $registered[ $key ] ), $key . ' registered' );
		$same( false, $registered[ $key ]['show_in_rest'] ?? null, $key . ' without REST access' );
	}
	$same( false, GeoMeta::rest_available(), 'Geodata fields not available in the REST API' );

	// The gap: the editor sends every meta field it knows with a change of any of them.
	$locate( $post->ID, true );
	$locate( $post->ID, false );
	$before = $geo( $post->ID );
	$same( array( '0' ), $before['geo_public'], 'Location private' );
	$meta = $rest( 'GET', '/wp/v2/hejmicroblog/' . $post->ID, array( 'context' => 'edit' ) )->get_data()['meta'] ?? array();
	$same( array(), array_values( array_intersect( GeoMeta::KEYS, array_keys( $meta ) ) ), 'The editor gets no Geodata fields' );
	$response = $rest(
		'POST',
		'/wp/v2/hejmicroblog/' . $post->ID,
		array( 'meta' => array( '_hejmicroblog_robots' => 'index', 'geo_public' => 1, 'geo_latitude' => (string) HML_LAT, 'geo_longitude' => (string) HML_LNG, 'geo_address' => 'Other' ) )
	);
	$same( 200, $response->get_status(), 'REST update with outdated Geodata fields: 200' );
	$same( 'index', get_post_meta( $post->ID, '_hejmicroblog_robots', true ), 'REST update: the other field is saved' );
	$same( $before, $geo( $post->ID ), 'REST update: location private and unchanged' );
	$same( null, PostData::location( $post ), 'REST update: no output' );
} else {
	WP_CLI::log( '— HEJ Location active, micro posts not enabled' );
	$post = $micro( $content );

	$same( false, HejLocation::is_responsible(), 'HEJ Location is not responsible' );
	$same( true, LocationUi::enabled( $post ), 'Own panel on' );
	$same( array( true, true, '' ), array( $config( $post )['ui'], $config( $post )['meta'], $config( $post )['photoRefusal'] ), 'Editor configuration: panel and photo' );
	$response = $rest( 'POST', '/hej-microblog/v1/posts/' . $post->ID . '/location-from-image', array( 'attachment_id' => $image ) );
	$same( 200, $response->get_status(), 'location-from-image: 200' );
	$same( array( array( '10.111111' ), array( '0' ) ), array( $geo( $post->ID )['geo_latitude'], $geo( $post->ID )['geo_public'] ), 'location-from-image: written, private' );

	$before = $geo( $old->ID );
	$same( array( '0' ), $before['geo_public'], 'Location of HEJ Location: private' );
	$same( true, LocationUi::enabled( $old ), 'Location of HEJ Location: panel stays' );
	$same( true, '' !== $config( $old )['photoRefusal'], 'Location of HEJ Location: the panel explains why there is no photo button' );
	$response = $rest( 'POST', '/hej-microblog/v1/posts/' . $old->ID . '/location-from-image', array( 'attachment_id' => $old_image ) );
	$same( 409, $response->get_status(), 'Location of HEJ Location: 409' );
	$same( 'hejmicroblog_location_set_by_hej_location', $response->as_error()->get_error_code(), 'Location of HEJ Location: error code' );
	$same( $before, $geo( $old->ID ), 'Location of HEJ Location: nothing written' );

	$route = '/wp/v2/hejmicroblog/' . $old->ID;
	$same( 200, $rest( 'POST', $route, array( 'meta' => array( 'geo_public' => 1 ) ) )->get_status(), 'Show publicly: 200' );
	$same( array_merge( $before, array( 'geo_public' => array( '1' ) ) ), $geo( $old->ID ), 'Show publicly: only geo_public changes' );
	$same( 200, $rest( 'POST', $route, array( 'meta' => array_fill_keys( GeoMeta::KEYS, null ) ) )->get_status(), 'Remove location: 200' );
	$same( array_fill_keys( GeoMeta::KEYS, array() ), $geo( $old->ID ), 'Remove location: all fields gone' );
}

/*
 * Reported only: camera data and display title of protected posts.
 */
update_post_meta( $image, '_wp_attachment_metadata', array( 'width' => 10, 'height' => 10, 'image_meta' => array( 'make' => 'NORTHLIGHT', 'camera' => 'NL-X200' ) ) );
$protected = $micro( '<!-- wp:paragraph --><p>Secret words</p><!-- /wp:paragraph -->' . $content );
wp_update_post( array( 'ID' => $protected->ID, 'post_password' => 'example' ) );
update_post_meta( $protected->ID, '_hejmicroblog_show_exif', 'show' );
// The REST requests above let an editor see protected posts for the rest of the process.
remove_all_filters( 'post_password_required' );
$GLOBALS['post'] = get_post( $protected->ID );
setup_postdata( $GLOBALS['post'] );
WP_CLI::log( 'Note, protected post: camera data block ' . ( '' === trim( do_blocks( '<!-- wp:hej-microblog/camera-data /-->' ) ) ? 'empty' : 'SHOWN' )
	. ', {hejmicroblog_camera} ' . ( '' === \HejChris\HejMicroblog\Bricks\DynamicTags::value( 'hejmicroblog_camera', $GLOBALS['post'] ) ? 'empty' : 'SHOWN' )
	. ', camera line in the content ' . ( str_contains( (string) apply_filters( 'the_content', get_the_content() ), 'NL-X200' ) ? 'SHOWN' : 'empty' )
	. ', display title ' . ( str_contains( hejmicroblog_get_fallback_title( $GLOBALS['post'] ), 'Secret' ) ? 'from the CONTENT' : 'neutral' ) );

if ( $failures > 0 ) {
	WP_CLI::error( sprintf( '%d of %d checks failed.', $failures, $failures + $passes ) );
}
WP_CLI::success( sprintf( 'All %d checks passed (HEJ Location, %s).', $passes, $stage ) );
