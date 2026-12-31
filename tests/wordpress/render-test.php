<?php
/**
 * Render tests of HEJ Microblog with WordPress: output (camera data, location,
 * gallery slider, blocks, requests, empty paragraphs, format selectors, block
 * templates, Bricks), feeds, robots, SEOPress, the social image with Image
 * Socialiser, sitemaps, location from photo, ActivityPub, the admin list and
 * comments.
 *
 * Runs only in the throwaway WordPress Playground of tests/wordpress/run.sh
 * (composer test:playground), never on a site with real data: without the
 * constant HEJMICROBLOG_TESTS_PLAYGROUND and the SQLite database of the
 * Playground it refuses to start.
 *
 * Creates micro posts and attachments without files (known image_meta),
 * renders them and deletes everything again (also on failure). The active
 * theme decides the part: with a block theme (fse-bootstrap.php switches to
 * Twenty Twenty-Five for this process only) the template selection and the
 * FSE markup are checked, with Bricks the condition and the dynamic tags.
 * Slider, camera data, location and blocks are checked in both. Checks of
 * plugins that are not active (SEOPress, ActivityPub, Image Socialiser,
 * Bricks) are skipped and say so.
 *
 * Manual: the Bricks checks and those against the real Image Socialiser.
 * Bricks is a commercial theme and Image Socialiser is not distributed
 * through WordPress.org, so the blueprints cannot install them. To run these
 * checks, add them to a Playground pass by hand (mount and activate them in
 * a copy of a blueprint); never run this file on a site with real data.
 *
 * Places, coordinates, cameras and names are invented; the coordinates are
 * drawn anew on every run.
 *
 * @package hej-microblog
 * @since   1.0.0-rc.1
 */

// No strict_types: wp eval-file runs this file through eval().

// phpcs:disable -- Test script, never shipped (.distignore).

use HejChris\HejMicroblog\Bricks\Conditions;
use HejChris\HejMicroblog\Display;
use HejChris\HejMicroblog\Output\ContentFilters;
use HejChris\HejMicroblog\Media\AttachmentGps;
use HejChris\HejMicroblog\Output\CameraData;
use HejChris\HejMicroblog\Output\PostData;
use HejChris\HejMicroblog\PostType;

if ( ! defined( 'WP_CLI' ) || ! defined( 'HEJMICROBLOG_VERSION' ) ) {
	fwrite( STDERR, "Run with WP-CLI (wp eval-file) with HEJ Microblog active.\n" );
	exit( 1 );
}

// The tests write posts, users, comments and options: never on a real site.
if ( ! defined( 'HEJMICROBLOG_TESTS_PLAYGROUND' ) || ! ( defined( 'SQLITE_DB_DROPIN_VERSION' ) || ( defined( 'DB_ENGINE' ) && 'sqlite' === DB_ENGINE ) ) ) {
	fwrite( STDERR, "The render tests run only in the WordPress Playground of tests/wordpress/run.sh (composer test:playground).\n" );
	exit( 1 );
}

$GLOBALS['hmr_failures'] = 0;
$GLOBALS['hmr_passes']   = 0;
$GLOBALS['hmr_cleanup']  = array();

// Details context of the checks: 'single' (like the page of the post, default
// for the output checks), 'list', or null for the real context of the request.
$GLOBALS['hmr_context'] = Display::CONTEXT_SINGLE;
add_filter( 'hejmicroblog_details_context', static fn( $context ) => $GLOBALS['hmr_context'] ?? $context, 100 );

function hmr_check( bool $condition, string $message, string $detail = '' ): void {
	if ( $condition ) {
		++$GLOBALS['hmr_passes'];
		return;
	}
	++$GLOBALS['hmr_failures'];
	WP_CLI::warning( 'FAIL: ' . $message . ( '' === $detail ? '' : "\n  " . substr( $detail, 0, 1500 ) ) );
}

function hmr_same( $expected, $actual, string $message ): void {
	hmr_check( $expected === $actual, $message, 'expected ' . var_export( $expected, true ) . ', got ' . var_export( $actual, true ) );
}

function hmr_contains( string $needle, string $haystack, string $message ): void {
	hmr_check( str_contains( $haystack, $needle ), $message, 'missing ' . $needle . ' in: ' . $haystack );
}

function hmr_not_contains( string $needle, string $haystack, string $message ): void {
	hmr_check( ! str_contains( $haystack, $needle ), $message, 'unexpected ' . $needle . ' in: ' . $haystack );
}

function hmr_section( string $title ): void {
	WP_CLI::log( '— ' . $title );
}

// Never touch real uploads: the GPS removal is not part of these tests.
remove_action( 'add_attachment', array( AttachmentGps::class, 'on_add_attachment' ), 1 );
remove_filter( 'wp_generate_attachment_metadata', array( AttachmentGps::class, 'on_generate_metadata' ), 1 );
remove_action( 'save_post_hejmicroblog', array( AttachmentGps::class, 'on_save_micro' ), 5 );
kses_remove_filters();

register_shutdown_function(
	static function (): void {
		foreach ( array_reverse( $GLOBALS['hmr_cleanup'] ) as $id ) {
			if ( 'attachment' === get_post_type( $id ) ) {
				wp_delete_attachment( $id, true );
			} else {
				wp_delete_post( $id, true );
			}
		}
	}
);

function hmr_attachment( string $name, array $meta, int $width, int $height ): int {
	$id = wp_insert_attachment(
		array(
			'post_title'     => 'hej-microblog render test ' . $name,
			'post_mime_type' => 'image/jpeg',
			'post_status'    => 'inherit',
		)
	);
	$GLOBALS['hmr_cleanup'][] = $id;

	$metadata = array( 'image_meta' => $meta );
	if ( $width > 0 ) {
		$metadata['width']  = $width;
		$metadata['height'] = $height;
	}
	wp_update_attachment_metadata( $id, $metadata );

	return $id;
}

function hmr_post( string $content, string $format = '', array $meta = array(), string $type = 'hejmicroblog' ): WP_Post {
	$id = wp_insert_post(
		array(
			'post_type'    => $type,
			'post_status'  => 'publish',
			'post_title'   => 'hejmicroblog' === $type ? '' : 'Render test',
			'post_content' => $content,
			'meta_input'   => $meta,
		)
	);
	$GLOBALS['hmr_cleanup'][] = $id;

	if ( '' !== $format ) {
		set_post_format( $id, $format );
	}

	return get_post( $id );
}

function hmr_image( int $id, string $caption = '', string $size = '' ): string {
	$caption = '' === $caption ? '' : '<figcaption class="wp-element-caption">' . $caption . '</figcaption>';
	$size    = '' === $size ? '' : ' ' . $size;

	return '<!-- wp:image {"id":' . $id . ',"sizeSlug":"large","linkDestination":"none"} -->' . "\n"
		. '<figure class="wp-block-image size-large"><img src="https://example.org/' . $id . '.jpg" alt="" class="wp-image-' . $id . '"' . $size . '/>' . $caption . '</figure>' . "\n"
		. '<!-- /wp:image -->';
}

function hmr_gallery( array $images, string $caption = '', bool $margin = false ): string {
	$attrs   = $margin ? ',"style":{"spacing":{"margin":{"top":"0"}}}' : '';
	$style   = $margin ? ' style="margin-top:0"' : '';
	$caption = '' === $caption ? '' : '<figcaption class="blocks-gallery-caption wp-element-caption">' . $caption . '</figcaption>';

	return '<!-- wp:gallery {"linkTo":"none"' . $attrs . '} -->' . "\n"
		. '<figure class="wp-block-gallery has-nested-images columns-default is-cropped"' . $style . '>' . implode( "\n\n", $images ) . $caption . '</figure>' . "\n"
		. '<!-- /wp:gallery -->';
}

function hmr_render( WP_Post $post, string $markup = '' ): string {
	global $wp_query;

	$previous_post = $GLOBALS['post'] ?? null;
	$GLOBALS['post'] = $post;
	setup_postdata( $post );
	if ( $wp_query instanceof WP_Query ) {
		$wp_query->in_the_loop = true;
	}

	$html = '' === $markup ? apply_filters( 'the_content', $post->post_content ) : do_blocks( $markup );

	$GLOBALS['post'] = $previous_post;
	if ( $previous_post instanceof WP_Post ) {
		setup_postdata( $previous_post );
	}

	return (string) $html;
}

/**
 * Simulates a frontend request (parse_request + main query) for a path below home.
 */
function hmr_request( string $path ): void {
	global $wp;

	$home                   = (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH );
	$_SERVER['REQUEST_URI'] = rtrim( $home, '/' ) . '/' . ltrim( $path, '/' );
	unset( $_SERVER['PATH_INFO'] );

	// The global instance knows the public query vars of the taxonomies (post_format).
	$wp->parse_request();
	$wp->query_posts();
	$wp->register_globals();
}

// Deterministic numbers and texts.
$site_locale = determine_locale();
switch_to_locale( 'en_US' );

/*
 * Invented places and coordinates, drawn from the seed of run.sh (/output/seed,
 * HEJ_TESTS_SEED), so a failed run can be repeated.
 */
$hmr_seed   = is_readable( '/output/seed' ) ? (int) trim( (string) file_get_contents( '/output/seed' ) ) : 0;
$hmr_seed   = $hmr_seed > 0 ? $hmr_seed : random_int( 1, 2147483647 );
$hmr_random = new \Random\Randomizer( new \Random\Engine\Mt19937( $hmr_seed ) );
$hmr_int    = static fn( int $min, int $max ): int => $hmr_random->getInt( $min, $max );
WP_CLI::log( sprintf( 'Render tests – seed %d', $hmr_seed ) );
$hmr_place = 'Example Town';
// Two or three decimals, the last one not 0: stored and output values stay comparable as strings.
$hmr_lat         = sprintf( '%d.%d%d', $hmr_int( 1, 60 ), $hmr_int( 0, 9 ), $hmr_int( 1, 9 ) );
$hmr_lng         = sprintf( '%d.%02d%d', $hmr_int( 1, 170 ), $hmr_int( 0, 99 ), $hmr_int( 1, 9 ) );
$hmr_coordinates = sprintf( '%.4F, %.4F', (float) $hmr_lat, (float) $hmr_lng );
// Location read from a photo: seven decimals, stored with six (the seventh rounds down).
$hmr_gps_lat     = sprintf( '%d.%05d%d', $hmr_int( 10, 59 ), $hmr_int( 0, 99999 ), $hmr_int( 1, 9 ) );
$hmr_gps_lng     = sprintf( '%d.%05d%d', $hmr_int( 10, 170 ), $hmr_int( 0, 99999 ), $hmr_int( 1, 9 ) );
$hmr_gps_raw_lat = $hmr_gps_lat . $hmr_int( 1, 4 );
$hmr_gps_raw_lng = $hmr_gps_lng . $hmr_int( 1, 4 );
// Two decimals, as a truncated or rounded leak would show them.
$hmr_short       = static fn( string $value ): string => substr( $value, 0, (int) strpos( $value, '.' ) + 3 );
$hmr_gps_place   = array( 'city' => 'Example Town', 'region' => 'Example Region', 'country' => 'Exampleland', 'country_code' => 'ZZ' );
$hmr_gps_address = 'Example Town, Example Region, Exampleland';

/*
 * Fixtures.
 */
$cam_fixed   = hmr_attachment(
	'fixed',
	array( 'make' => 'NORTHLIGHT', 'camera' => 'NL-X200', 'focal_length' => '23', 'focal_length_35mm' => '35', 'aperture' => '2.8', 'shutter_speed' => '0.004', 'iso' => '400' ),
	3000,
	2000
);
$cam_phone = hmr_attachment(
	'phone',
	array( 'make' => 'Pocketlens', 'camera' => 'Pocketlens P15', 'lens_make' => 'Pocketlens', 'lens_model' => 'Pocketlens P15 back camera 6.765mm f/1.78', 'focal_length' => '6.7649998656528', 'focal_length_35mm' => '24', 'aperture' => '1.78', 'shutter_speed' => '0.0082644628099174', 'iso' => '50' ),
	4032,
	3024
);
$cam_lens  = hmr_attachment(
	'lens',
	array( 'make' => 'Lumora', 'camera' => 'Lumora R7', 'lens_model' => 'LR 24-105mm F4', 'focal_length' => '50', 'aperture' => '4', 'shutter_speed' => '2', 'iso' => '100' ),
	1500,
	2000
);
$cam_corp  = hmr_attachment( 'corp', array( 'make' => 'KESTREL CORPORATION', 'camera' => 'KESTREL Z 6', 'focal_length' => '35' ), 6048, 4024 );
$plain  = hmr_attachment( 'plain', array(), 0, 0 );
$tall   = hmr_attachment( 'tall', array(), 0, 0 );

$gallery_post = hmr_post(
	'<!-- wp:paragraph --><p>Gallery test</p><!-- /wp:paragraph -->' . "\n\n"
	. hmr_gallery( array( hmr_image( $cam_fixed, 'Caption A' ), hmr_image( $cam_lens, 'Caption B' ), hmr_image( $cam_phone ) ), 'Gallery caption', true ),
	'gallery',
	array( '_hejmicroblog_show_exif' => 'show' )
);
$hidden_post   = hmr_post( hmr_image( $cam_fixed, 'Hidden caption' ), 'image', array( '_hejmicroblog_show_exif' => 'hide' ) );
$default_post  = hmr_post( hmr_image( $cam_phone ), 'image' );
$portrait_post = hmr_post( hmr_gallery( array( hmr_image( $cam_lens ), hmr_image( $cam_fixed ) ) ), 'gallery' );
$fallback_post = hmr_post( hmr_gallery( array( hmr_image( $plain ), hmr_image( $cam_fixed ) ) ), 'gallery' );
$attr_post     = hmr_post( hmr_gallery( array( hmr_image( $tall, '', 'width="900" height="1600"' ), hmr_image( $cam_fixed ) ) ), 'gallery' );
$single_post   = hmr_post( hmr_gallery( array( hmr_image( $cam_fixed ) ) ), 'gallery' );
$location_post = hmr_post( '<!-- wp:paragraph --><p>Cats &amp; dogs <b>at</b> the river</p><!-- /wp:paragraph -->', 'status', array( 'geo_public' => '1', 'geo_address' => $hmr_place, 'geo_latitude' => $hmr_lat, 'geo_longitude' => $hmr_lng ) );
$coords_post   = hmr_post( 'Coordinates', 'status', array( 'geo_public' => '1', 'geo_latitude' => $hmr_lat, 'geo_longitude' => $hmr_lng ) );
$private_post  = hmr_post( 'Private', 'status', array( 'geo_public' => '0', 'geo_address' => 'Secret' ) );
$unset_post    = hmr_post( 'Unset', 'status', array( 'geo_address' => 'Unset place' ) );
$para_post     = hmr_post(
	'<!-- wp:paragraph --><p></p><!-- /wp:paragraph -->' . "\n\n"
	. '<!-- wp:paragraph --><p class="has-text-align-center"> &nbsp; <br> &#160;</p><!-- /wp:paragraph -->' . "\n\n"
	. '<!-- wp:paragraph --><p>Kept text</p><!-- /wp:paragraph -->' . "\n\n"
	. '<!-- wp:paragraph --><p><img src="https://example.org/inline.png" alt=""/></p><!-- /wp:paragraph -->',
	'image'
);
$standard_post = hmr_post( '<!-- wp:paragraph --><p>Standard text</p><!-- /wp:paragraph -->' );
$regular_para  = hmr_post( '<!-- wp:paragraph --><p></p><!-- /wp:paragraph -->', '', array(), 'post' );
$regular_post  = hmr_post( hmr_gallery( array( hmr_image( $cam_fixed ), hmr_image( $cam_lens ) ) ), '', array(), 'post' );

/*
 * Camera data formatting.
 */
hmr_section( 'Camera data' );
hmr_same( 'Northlight NL-X200 · 23 mm · f/2.8 · 1/250 s · ISO 400', CameraData::line( $cam_fixed ), 'Fixed lens line (make in capitals, focal length without equivalent)' );
hmr_same( 'Pocketlens P15 · 6.8 mm (24 mm equiv.) · f/1.8 · 1/121 s · ISO 50', CameraData::line( $cam_phone ), 'Phone line (lens left out, 35 mm equivalent for small sensors)' );
hmr_same( 'Lumora R7 · LR 24-105mm F4 · 50 mm · f/4 · 2 s · ISO 100', CameraData::line( $cam_lens ), 'Interchangeable lens line (make not repeated, lens shown, whole seconds)' );
hmr_same( 'Kestrel Z 6 · 35 mm', CameraData::line( $cam_corp ), 'Company line (company suffix removed, make once, missing parts left out)' );
hmr_same( '', CameraData::line( $plain ), 'No camera data, empty line' );
hmr_same( 'Lumora R7', CameraData::group( $cam_lens, 'body' ), 'Group body' );
hmr_same( 'LR 24-105mm F4', CameraData::group( $cam_lens, 'lens' ), 'Group lens' );
hmr_same( '50 mm · f/4 · 2 s · ISO 100', CameraData::group( $cam_lens, 'exposure' ), 'Group exposure' );

$drop_iso  = static function ( array $parts ): array {
	unset( $parts['iso'] );
	return $parts;
};
$separator = static fn(): string => ' | ';
add_filter( 'hejmicroblog_camera_data_parts', $drop_iso );
add_filter( 'hejmicroblog_camera_data_separator', $separator );
CameraData::flush();
hmr_same( 'Northlight NL-X200 | 23 mm | f/2.8 | 1/250 s', CameraData::line( $cam_fixed ), 'Filters camera_data_parts and camera_data_separator' );
remove_filter( 'hejmicroblog_camera_data_parts', $drop_iso );
remove_filter( 'hejmicroblog_camera_data_separator', $separator );
CameraData::flush();

hmr_same( 'Northlight NL-X200 · 23 mm · f/2.8 · 1/250 s · ISO 400', PostData::camera( $gallery_post ), 'Post camera data: first image with camera data (shown)' );
hmr_same( '', PostData::camera( $hidden_post ), 'Post camera data hidden (meta hide)' );
hmr_same( '', PostData::camera( $default_post ), 'Post camera data hidden by default (option off)' );
add_filter( 'pre_option_hejmicroblog_show_exif', '__return_true' );
hmr_contains( 'Pocketlens P15', PostData::camera( $default_post ), 'Post camera data shown when the option is on' );
remove_filter( 'pre_option_hejmicroblog_show_exif', '__return_true' );
hmr_same( '', hejmicroblog_get_camera_data( $cam_fixed, $hidden_post ), 'hejmicroblog_get_camera_data() respects the post' );
hmr_contains( 'NL-X200', hejmicroblog_get_camera_data( $cam_fixed ), 'hejmicroblog_get_camera_data() without a post' );

/*
 * Location.
 */
hmr_section( 'Location' );
$location = hejmicroblog_get_location( $location_post );
hmr_same( $hmr_place, $location['text'] ?? null, 'Public location with address' );
hmr_same( (float) $hmr_lat, $location['latitude'] ?? null, 'Latitude' );
$location = hejmicroblog_get_location( $coords_post );
hmr_same( $hmr_coordinates, $location['text'] ?? null, 'Public location without address: coordinates' );
hmr_same( null, hejmicroblog_get_location( $private_post ), 'geo_public 0: private' );
hmr_same( null, hejmicroblog_get_location( $unset_post ), 'geo_public missing: private' );
hmr_same( null, hejmicroblog_get_location( $regular_post ), 'No micro post: null' );

// geo_public: every row must be 1, and there must be one.
foreach ( array( array( '1', '0' ), array( '0', '1' ), array( '1', '' ), array( '1', 'true' ), array( 'true' ), array( '1 ' ) ) as $hmr_rows ) {
	$rows_post = hmr_post( 'Rows', 'status', array( 'geo_address' => 'Contradicting place' ) );
	foreach ( $hmr_rows as $hmr_row ) {
		$GLOBALS['wpdb']->insert( $GLOBALS['wpdb']->postmeta, array( 'post_id' => $rows_post->ID, 'meta_key' => 'geo_public', 'meta_value' => $hmr_row ) );
	}
	wp_cache_delete( $rows_post->ID, 'post_meta' );
	hmr_same( null, hejmicroblog_get_location( $rows_post ), 'geo_public rows ' . wp_json_encode( $hmr_rows ) . ': private' );
}
$rows_post = hmr_post( 'Rows', 'status', array( 'geo_address' => $hmr_place, 'geo_public' => '1' ) );
add_post_meta( $rows_post->ID, 'geo_public', '1' );
hmr_same( $hmr_place, hejmicroblog_get_location( $rows_post )['text'] ?? null, 'geo_public rows 1 and 1: public' );

// Password: no location until it was entered, whatever the filters say.
$password_post = hmr_post( 'Protected', 'status', array( 'geo_address' => $hmr_place, 'geo_public' => '1', 'geo_latitude' => $hmr_lat, 'geo_longitude' => $hmr_lng ) );
wp_update_post( array( 'ID' => $password_post->ID, 'post_password' => 'example' ) );
$password_post = get_post( $password_post->ID );
add_filter( 'hejmicroblog_location_public', '__return_true' );
hmr_same( null, hejmicroblog_get_location( $password_post ), 'Password required: no location, also with the filter' );
hmr_same( '', trim( hmr_render( $password_post, '<!-- wp:hej-microblog/location /-->' ) ), 'Password required: location block empty' );
hmr_same( '', \HejChris\HejMicroblog\Bricks\DynamicTags::value( 'hejmicroblog_location', $password_post ), 'Password required: {hejmicroblog_location} empty' );
remove_filter( 'hejmicroblog_location_public', '__return_true' );
add_filter( 'post_password_required', '__return_false' );
hmr_same( $hmr_place, hejmicroblog_get_location( $password_post )['text'] ?? null, 'Password entered: location' );
remove_filter( 'post_password_required', '__return_false' );

/*
 * Images in content: camera line, u-photo.
 */
hmr_section( 'Images in content' );
$html = hmr_render( $hidden_post );
hmr_not_contains( 'hej-microblog-camera', $html, 'Camera line hidden (meta hide)' );
hmr_contains( 'u-photo', $html, 'u-photo on the image' );
hmr_contains( 'Hidden caption', $html, 'Caption kept' );

add_filter( 'pre_option_hejmicroblog_show_exif', '__return_true' );
$html = hmr_render( $default_post );
hmr_contains( '<p class="hej-microblog-camera">Pocketlens P15', $html, 'Camera line with the option on' );
add_filter( 'hejmicroblog_auto_camera_data', '__return_false' );
$html = hmr_render( $default_post );
hmr_not_contains( 'hej-microblog-camera', $html, 'Filter auto_camera_data false' );
remove_filter( 'hejmicroblog_auto_camera_data', '__return_false' );
remove_filter( 'pre_option_hejmicroblog_show_exif', '__return_true' );

/*
 * Gallery slider.
 */
hmr_section( 'Gallery slider' );
wp_dequeue_script( 'hejmicroblog-slider' );
$html = hmr_render( $gallery_post );
hmr_contains( 'role="region"', $html, 'Region' );
hmr_contains( 'aria-roledescription="carousel"', $html, 'Roledescription carousel' );
hmr_contains( 'aria-label="Gallery, 3 images"', $html, 'Region label' );
hmr_contains( 'data-hej-microblog-slider', $html, 'Data attribute' );
hmr_check( 1 === preg_match( '/<figure(?=[^>]*data-hej-microblog-slider)[^>]*\sclass="([^"]*)"/', $html, $m ) && str_contains( $m[1], 'hej-microblog-slider' ) && ! preg_match( '/(^|\s)wp-block-gallery(\s|$)/', $m[1] ) && ! str_contains( $m[1], 'has-nested-images' ) && ! str_contains( $m[1], 'columns-' ), 'Slider classes without the core gallery grid classes', $m[1] ?? $html );
hmr_contains( 'margin-top:0', $html, 'Existing inline style kept' );
hmr_contains( '--hej-microblog-slider-aspect-ratio:3 / 2', $html, 'Aspect ratio from the first image (3000×2000)' );
hmr_same( 3, substr_count( $html, 'class="wp-block-image size-large hej-microblog-slider__slide"' ), 'Three slides' );
preg_match_all( '/<figure[^>]*hej-microblog-slider__slide[^>]*>/', $html, $slides );
foreach ( array( '1 of 3', '2 of 3', '3 of 3' ) as $index => $label ) {
	$slide = $slides[0][ $index ] ?? '';
	hmr_check( str_contains( $slide, 'role="group"' ) && str_contains( $slide, 'aria-roledescription="slide"' ) && str_contains( $slide, 'aria-label="' . $label . '"' ), 'Slide ' . $label . ': group with roledescription and label', $slide );
}
preg_match_all( '/<img[^>]*>/', $html, $images );
hmr_same( 3, count( $images[0] ), 'Three images' );
hmr_contains( 'loading="eager"', $images[0][0] ?? '', 'First image eager' );
hmr_contains( 'loading="lazy"', $images[0][1] ?? '', 'Second image lazy' );
hmr_contains( 'loading="lazy"', $images[0][2] ?? '', 'Third image lazy' );
hmr_same( 3, substr_count( $html, '<p class="hej-microblog-camera">' ), 'Camera line per slide' );
hmr_check( 1 === preg_match( '#Caption A</figcaption><p class="hej-microblog-camera">Northlight NL-X200#', $html ), 'Camera line after the caption of the image', $html );
$track_end = strpos( $html, '</div><figcaption class="blocks-gallery-caption' );
hmr_check( false !== $track_end, 'Gallery caption after the track', $html );
hmr_check( false !== $track_end && strpos( $html, 'hej-microblog-slider__controls' ) > $track_end, 'Controls after the gallery caption' );
hmr_contains( '<div class="hej-microblog-slider__controls" hidden>', $html, 'Controls hidden without script' );
hmr_same( 3, substr_count( $html, 'class="hej-microblog-slider__dot"' ), 'Three dots' );
hmr_contains( 'aria-current="true"><span class="hej-microblog-visually-hidden">Show image 1</span>', $html, 'First dot current' );
hmr_contains( '<span class="hej-microblog-visually-hidden">Previous image</span>', $html, 'Previous button with text' );
hmr_contains( '<span class="hej-microblog-visually-hidden">Next image</span>', $html, 'Next button with text' );
hmr_contains( 'aria-live="polite"', $html, 'Live region' );
hmr_contains( 'data-template="Image %1$s of %2$s"', $html, 'Status template' );
hmr_contains( '1 / 3', $html, 'Counter' );
hmr_check( wp_script_is( 'hejmicroblog-slider', 'enqueued' ), 'Slider script enqueued while rendering' );
hmr_check( wp_style_is( 'hejmicroblog-frontend', 'enqueued' ), 'Stylesheet enqueued while rendering' );

hmr_contains( '--hej-microblog-slider-aspect-ratio:3 / 4', hmr_render( $portrait_post ), 'Portrait first image (1500×2000): 3 / 4' );
hmr_contains( '--hej-microblog-slider-aspect-ratio:4 / 3', hmr_render( $fallback_post ), 'No dimensions: fallback 4 / 3' );
hmr_contains( '--hej-microblog-slider-aspect-ratio:9 / 16', hmr_render( $attr_post ), 'Dimensions from the img attributes: 9 / 16' );

$ratio = static fn(): string => '4 / 5';
add_filter( 'hejmicroblog_gallery_slider_aspect_ratio', $ratio );
hmr_contains( '--hej-microblog-slider-aspect-ratio:4 / 5', hmr_render( $gallery_post ), 'Filter gallery_slider_aspect_ratio' );
remove_filter( 'hejmicroblog_gallery_slider_aspect_ratio', $ratio );
$no_ratio = static fn(): string => '';
add_filter( 'hejmicroblog_gallery_slider_aspect_ratio', $no_ratio );
hmr_not_contains( '--hej-microblog-slider-aspect-ratio', hmr_render( $gallery_post ), 'Filter gallery_slider_aspect_ratio empty: no inline value' );
remove_filter( 'hejmicroblog_gallery_slider_aspect_ratio', $no_ratio );
$bad_ratio = static fn(): string => '1/2;color:red';
add_filter( 'hejmicroblog_gallery_slider_aspect_ratio', $bad_ratio );
hmr_not_contains( 'color:red', hmr_render( $gallery_post ), 'Invalid ratio is rejected' );
remove_filter( 'hejmicroblog_gallery_slider_aspect_ratio', $bad_ratio );

add_filter( 'hejmicroblog_gallery_slider', '__return_false' );
$html = hmr_render( $gallery_post );
hmr_not_contains( 'hej-microblog-slider', $html, 'Filter gallery_slider false: no slider' );
hmr_contains( 'has-nested-images', $html, 'Filter gallery_slider false: core gallery kept' );
remove_filter( 'hejmicroblog_gallery_slider', '__return_false' );

hmr_not_contains( 'hej-microblog-slider', hmr_render( $single_post ), 'Gallery with one image stays a gallery' );
$html = hmr_render( $regular_post );
hmr_not_contains( 'hej-microblog-slider', $html, 'Regular post: no slider' );
hmr_not_contains( 'u-photo', $html, 'Regular post: no microformats' );

/*
 * Blocks.
 */
hmr_section( 'Blocks' );
$html = hmr_render( $gallery_post, '<!-- wp:hej-microblog/format /-->' );
hmr_contains( 'hej-microblog-format--gallery', $html, 'Format block class' );
hmr_contains( '<svg', $html, 'Format block icon' );
hmr_contains( '>Gallery</span>', $html, 'Format block label' );
hmr_contains( 'href="' . esc_url( hejmicroblog_get_format_url( 'gallery' ) ) . '"', $html, 'Format block link' );
hmr_contains( '/' . hejmicroblog_get_slug() . '/gallery/', hejmicroblog_get_format_url( 'gallery' ), 'Format archive URL' );
$html = hmr_render( $gallery_post, '<!-- wp:hej-microblog/format {"display":"icon","isLink":false} /-->' );
hmr_contains( 'hej-microblog-format__label hej-microblog-visually-hidden', $html, 'Format block icon only: label visually hidden' );
hmr_not_contains( '<a ', $html, 'Format block without link' );
hmr_same( '', hmr_render( $regular_post, '<!-- wp:hej-microblog/format /-->' ), 'Format block empty for other post types' );

hmr_contains( '<p class="hej-microblog-camera wp-block-hej-microblog-camera-data">Northlight NL-X200', hmr_render( $gallery_post, '<!-- wp:hej-microblog/camera-data /-->' ), 'Camera data block' );
hmr_same( '', trim( hmr_render( $hidden_post, '<!-- wp:hej-microblog/camera-data /-->' ) ), 'Camera data block empty when hidden' );

$html = hmr_render( $location_post, '<!-- wp:hej-microblog/location /-->' );
hmr_contains( '<span class="p-location h-geo"><span class="p-name">' . $hmr_place . '</span><data class="p-latitude" value="' . $hmr_lat . '"></data><data class="p-longitude" value="' . $hmr_lng . '"></data></span>', $html, 'Location block with microformats' );
hmr_contains( $hmr_coordinates, hmr_render( $location_post, '<!-- wp:hej-microblog/location {"display":"coordinates"} /-->' ), 'Location block coordinates' );
hmr_same( '', trim( hmr_render( $private_post, '<!-- wp:hej-microblog/location /-->' ) ), 'Location block empty when private' );

$html = hmr_render( $gallery_post, '<!-- wp:hej-microblog/format-nav /-->' );
hmr_contains( '<nav class="hej-microblog-format-nav wp-block-hej-microblog-format-nav" aria-label="Post formats">', $html, 'Format navigation' );
hmr_contains( 'hej-microblog-format-nav__item--all', $html, 'Format navigation item All' );
hmr_contains( 'hej-microblog-format-nav__item--gallery', $html, 'Format navigation item Gallery' );
$html = hmr_render( $gallery_post, '<!-- wp:hej-microblog/format-nav {"onlyWithPosts":true,"showAll":false,"showIcons":false} /-->' );
hmr_contains( 'hej-microblog-format-nav__item--gallery', $html, 'Only formats with posts: gallery' );
hmr_not_contains( 'hej-microblog-format-nav__item--chat', $html, 'Only formats with posts: no chat' );
hmr_not_contains( '<svg', $html, 'Format navigation without icons' );

/*
 * Requests: archive titles, query flags, templates.
 */
hmr_section( 'Requests' );
$slug       = hejmicroblog_get_slug();
$micro_name = get_post_type_object( 'hejmicroblog' )->labels->name;

hmr_request( $slug . '/image/' );
hmr_check( is_post_type_archive( 'hejmicroblog' ), '/' . $slug . '/image/ is a post type archive' );
hmr_check( is_tax( 'post_format' ), '/' . $slug . '/image/ is a post format query' );
hmr_same( 'hejmicroblog', get_query_var( 'post_type' ), '/' . $slug . '/image/ only queries micro posts' );
hmr_check( array() === array_filter( $GLOBALS['wp_query']->posts, static fn( $p ): bool => 'hejmicroblog' !== $p->post_type ), '/' . $slug . '/image/ lists no regular posts' );
hmr_same( 'Micro posts: Image', get_the_archive_title(), 'Archive title of the format archive' );
$html = do_blocks( '<!-- wp:hej-microblog/format-nav /-->' );
hmr_contains( 'hej-microblog-format-nav__item--image is-active"><a class="hej-microblog-format-nav__link" href="' . esc_url( hejmicroblog_get_format_url( 'image' ) ) . '" aria-current="page"', $html, 'Format navigation marks the current format' );

/*
 * Details (camera data, location) only on the page of the micro post.
 */
hmr_section( 'Details: single and lists' );
$GLOBALS['hmr_context'] = null;
add_filter( 'pre_option_hejmicroblog_show_exif', '__return_true' );

hmr_request( $slug . '/' );
hmr_same( 'list', Display::details_context( $default_post ), 'Archive: list context' );
$html = hmr_render( $default_post );
hmr_not_contains( 'hej-microblog-camera', $html, 'List: no camera line at images' );
hmr_contains( 'u-photo', $html, 'List: image kept' );
$html = hmr_render( $gallery_post );
hmr_contains( 'hej-microblog-slider', $html, 'List: gallery slider kept' );
hmr_not_contains( 'hej-microblog-camera', $html, 'List: no camera lines in the slider' );
hmr_contains( 'Caption A', $html, 'List: captions kept' );
hmr_same( '', trim( hmr_render( $gallery_post, '<!-- wp:hej-microblog/camera-data /-->' ) ), 'List: camera data block empty' );
hmr_same( '', trim( hmr_render( $location_post, '<!-- wp:hej-microblog/location /-->' ) ), 'List: location block empty' );
hmr_contains( 'hej-microblog-format--gallery', hmr_render( $gallery_post, '<!-- wp:hej-microblog/format /-->' ), 'List: format block kept' );
hmr_check( ! hejmicroblog_show_details( $gallery_post ), 'hejmicroblog_show_details() false in lists' );
hmr_same( 'Northlight NL-X200 · 23 mm · f/2.8 · 1/250 s · ISO 400', hejmicroblog_get_camera_data( $cam_fixed, $gallery_post ), 'Data function hejmicroblog_get_camera_data() ignores the context' );

$show_args = null;
$spy       = static function ( $show, $post, $context ) use ( &$show_args ) {
	$show_args = array( $show, $post->ID, $context );
	return $show;
};
add_filter( 'hejmicroblog_show_details', $spy, 10, 3 );
hejmicroblog_show_details( $default_post );
remove_filter( 'hejmicroblog_show_details', $spy, 10 );
hmr_same( array( false, $default_post->ID, 'list' ), $show_args, 'Filter show_details gets $show, $post, $context' );

add_filter( 'pre_option_hejmicroblog_details_in_lists', '__return_true' );
hmr_contains( '<p class="hej-microblog-camera">Pocketlens P15', hmr_render( $default_post ), 'List with the option: camera line' );
hmr_contains( $hmr_place, hmr_render( $location_post, '<!-- wp:hej-microblog/location /-->' ), 'List with the option: location block' );
hmr_check( hejmicroblog_show_details( $gallery_post ), 'hejmicroblog_show_details() true with the option' );
remove_filter( 'pre_option_hejmicroblog_details_in_lists', '__return_true' );

$home_path = (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH );
hmr_request( substr( (string) wp_parse_url( get_permalink( $default_post ), PHP_URL_PATH ), strlen( $home_path ) ) );
hmr_check( is_singular( 'hejmicroblog' ) && get_queried_object_id() === $default_post->ID, 'Single request of the image post' );
hmr_same( 'single', Display::details_context( $default_post ), 'Single: single context' );
hmr_contains( '<p class="hej-microblog-camera">Pocketlens P15', hmr_render( $default_post ), 'Single: camera line' );
hmr_same( 'list', Display::details_context( $location_post ), 'Other micro post on a single page: list' );
hmr_same( '', trim( hmr_render( $location_post, '<!-- wp:hej-microblog/location /-->' ) ), 'Other micro post on a single page: no location' );
add_filter( 'hejmicroblog_show_details', '__return_false' );
hmr_not_contains( 'hej-microblog-camera', hmr_render( $default_post ), 'Filter show_details false hides the camera line on the single page' );
remove_filter( 'hejmicroblog_show_details', '__return_false' );

remove_filter( 'pre_option_hejmicroblog_show_exif', '__return_true' );
$GLOBALS['hmr_context'] = Display::CONTEXT_SINGLE;

/*
 * Empty paragraphs.
 */
hmr_section( 'Empty paragraphs' );
$html = hmr_render( $para_post );
hmr_check( 0 === preg_match( '#<p\b[^>]*></p>#', $html ), 'Empty paragraph not rendered', $html );
hmr_not_contains( 'has-text-align-center', $html, 'Paragraph with only &nbsp;/<br> not rendered' );
hmr_contains( 'Kept text', $html, 'Paragraph with text kept' );
hmr_contains( 'inline.png', $html, 'Paragraph with an image kept' );
hmr_contains( '<p></p>', (string) get_post_field( 'post_content', $para_post->ID ), 'Stored content unchanged' );
hmr_check( 1 === preg_match( '#<p\b[^>]*></p>#', hmr_render( $regular_para ) ), 'Regular posts keep empty paragraphs' );
hmr_check( ContentFilters::is_empty_paragraph( "<p>\u{00A0}<br/></p>" ) && ! ContentFilters::is_empty_paragraph( '<p><span>x</span></p>' ), 'is_empty_paragraph(): NBSP character empty, text not' );

/*
 * Post format as selector.
 */
hmr_section( 'Format selectors' );
hmr_check( in_array( 'format-gallery', get_post_class( '', $gallery_post ), true ), 'post_class(): format-gallery' );
hmr_check( in_array( 'format-standard', get_post_class( '', $standard_post ), true ), 'post_class(): format-standard without format' );
hmr_check( 1 === preg_match( '/<figure(?=[^>]*data-hej-microblog-slider)[^>]*data-micro-format="gallery"/', hmr_render( $gallery_post ) ), 'Slider: data-micro-format' );
$entry = '<!-- wp:group {"tagName":"article","className":"h-entry hej-microblog-entry"} --><article class="wp-block-group h-entry hej-microblog-entry">x</article><!-- /wp:group -->';
$html  = hmr_render( $gallery_post, $entry );
hmr_check( 1 === preg_match( '/<article(?=[^>]*\bformat-gallery\b)[^>]*data-micro-format="gallery"/', $html ), 'Entry group: format-gallery and data-micro-format', $html );
hmr_contains( 'data-micro-format="standard"', hmr_render( $standard_post, $entry ), 'Entry group: standard' );
hmr_not_contains( 'data-micro-format', hmr_render( $gallery_post, '<!-- wp:group --><div class="wp-block-group">x</div><!-- /wp:group -->' ), 'Other groups unchanged' );

foreach ( array( 'single-format-gallery' => $gallery_post, 'single-format-standard' => $standard_post ) as $body_class => $body_post ) {
	hmr_request( substr( (string) wp_parse_url( get_permalink( $body_post ), PHP_URL_PATH ), strlen( $home_path ) ) );
	hmr_check( in_array( $body_class, get_body_class(), true ), 'body_class() on the single page: ' . $body_class, implode( ' ', get_body_class() ) );
}

hmr_request( $slug . '/' );
hmr_check( is_post_type_archive( 'hejmicroblog' ) && ! is_tax( 'post_format' ), '/' . $slug . '/ is the post type archive' );
hmr_same( $micro_name, get_the_archive_title(), 'Archive title of the microblog: name of the post type' );

$fse = wp_is_block_theme();

if ( $fse ) {
	hmr_section( 'FSE (' . get_stylesheet() . ')' );

	foreach ( array( $slug . '/' => 'archive-hejmicroblog', $slug . '/image/' => 'archive-hejmicroblog' ) as $path => $expected ) {
		hmr_request( $path );
		$GLOBALS['_wp_current_template_id'] = null;
		get_post_type_archive_template();
		$id = (string) $GLOBALS['_wp_current_template_id'];
		hmr_check( str_ends_with( $id, '//' . $expected ), '/' . $path . ' uses ' . $expected, $id );

		if ( $slug . '/image/' === $path ) {
			$template = get_block_template( $id );
			hmr_check( $template instanceof WP_Block_Template && 'plugin' === $template->source, 'Template comes from the plugin', $template instanceof WP_Block_Template ? $template->source : 'none' );
			$html = get_the_block_template_html();
			hmr_check( 1 === preg_match( '/class="[^"]*\bh-feed\b/', $html ), 'Archive template: h-feed' );
			hmr_check( 1 === preg_match( '/<h1[^>]*class="[^"]*\bp-name\b[^"]*"[^>]*>Micro posts: Image</', $html ), 'Archive template: archive title as p-name', $html );
			hmr_check( 1 === preg_match( '/class="[^"]*\bh-entry\b/', $html ), 'Archive template: h-entry' );
			hmr_check( 1 === preg_match( '/class="[^"]*\be-content\b/', $html ), 'Archive template: e-content' );
			hmr_contains( 'dt-published', $html, 'Archive template: dt-published' );
			hmr_contains( 'u-url', $html, 'Archive template: u-url' );
			hmr_contains( 'hej-microblog-format-nav', $html, 'Archive template: format navigation' );
			hmr_check( 1 === preg_match( '/<li[^>]*class="[^"]*\bformat-image\b/', $html ), 'Archive template: format-image from post_class()' );
			hmr_check( 1 === preg_match( '/<article[^>]*data-micro-format="image"/', $html ), 'Archive template: data-micro-format on the entry' );
		}
	}

	$GLOBALS['hmr_context'] = null;
	$home                   = (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH );
	hmr_request( substr( (string) wp_parse_url( get_permalink( $gallery_post ), PHP_URL_PATH ), strlen( $home ) ) );
	hmr_check( is_singular( 'hejmicroblog' ), 'Single request' );
	$GLOBALS['_wp_current_template_id'] = null;
	get_single_template();
	$id = (string) $GLOBALS['_wp_current_template_id'];
	hmr_check( str_ends_with( $id, '//single-hejmicroblog' ), 'Single micro post uses single-hejmicroblog', $id );
	the_post();
	$html = get_the_block_template_html();
	hmr_check( 1 === preg_match( '/<article[^>]*class="[^"]*\bh-entry\b/', $html ), 'Single template: article.h-entry', $html );
	hmr_contains( 'hej-microblog-slider', $html, 'Single template: gallery slider in the post content' );
	hmr_contains( 'hej-microblog-format--gallery', $html, 'Single template: format block' );
	hmr_check( 1 === preg_match( '/<article(?=[^>]*\bformat-gallery\b)[^>]*data-micro-format="gallery"/', $html ), 'Single template: format-gallery and data-micro-format on the article' );
	hmr_contains( 'hej-microblog-camera', $html, 'Single template: camera lines (single context)' );
	$GLOBALS['hmr_context'] = Display::CONTEXT_SINGLE;
} else {
	WP_CLI::log( '  (no block theme: FSE checks skipped, load tests/wordpress/fse-bootstrap.php with --require)' );
}

/*
 * Bricks.
 */
if ( defined( 'BRICKS_VERSION' ) && function_exists( 'bricks_render_dynamic_data' ) ) {
	hmr_section( 'Bricks ' . BRICKS_VERSION );
	wp_reset_query();

	$tag = static fn( string $content, WP_Post $post, string $context = 'text' ): string => (string) bricks_render_dynamic_data( $content, $post->ID, $context );

	hmr_same( 'gallery', $tag( '{hejmicroblog_format}', $gallery_post ), '{hejmicroblog_format}' );
	hmr_same( 'standard', $tag( '{hejmicroblog_format}', $standard_post ), '{hejmicroblog_format} standard without format' );
	hmr_same( 'Gallery', $tag( '{hejmicroblog_format_label}', $gallery_post ), '{hejmicroblog_format_label}' );
	hmr_contains( '<svg', $tag( '{hejmicroblog_format_icon}', $gallery_post ), '{hejmicroblog_format_icon} unescaped SVG' );
	hmr_same( hejmicroblog_get_format_url( 'gallery' ), $tag( '{hejmicroblog_format_url}', $gallery_post, 'link' ), '{hejmicroblog_format_url} in link context' );
	hmr_same( 'Cats &amp; dogs at the river', $tag( '{hejmicroblog_title}', $location_post ), '{hejmicroblog_title} escaped' );
	hmr_same( 'Northlight NL-X200 · 23 mm · f/2.8 · 1/250 s · ISO 400', $tag( '{hejmicroblog_camera}', $gallery_post ), '{hejmicroblog_camera}' );
	hmr_same( 'Northlight NL-X200', $tag( '{hejmicroblog_camera_body}', $gallery_post ), '{hejmicroblog_camera_body}' );
	hmr_same( '', $tag( '{hejmicroblog_camera_lens}', $gallery_post ), '{hejmicroblog_camera_lens} empty for a fixed lens' );
	hmr_same( '23 mm · f/2.8 · 1/250 s · ISO 400', $tag( '{hejmicroblog_camera_exposure}', $gallery_post ), '{hejmicroblog_camera_exposure}' );
	hmr_same( '', $tag( '{hejmicroblog_camera}', $hidden_post ), '{hejmicroblog_camera} hidden' );
	hmr_same( $hmr_place, $tag( '{hejmicroblog_location}', $location_post ), '{hejmicroblog_location}' );
	hmr_same( '', $tag( '{hejmicroblog_location}', $private_post ), '{hejmicroblog_location} private' );
	hmr_same( '', $tag( '{hejmicroblog_format}', $regular_post ), 'Tags empty for other post types' );
	hmr_same( 'Format: Gallery (gallery)', $tag( 'Format: {hejmicroblog_format_label} ({hejmicroblog_format})', $gallery_post ), 'Tags inside text' );

	$names = array_column( apply_filters( 'bricks/dynamic_tags_list', array() ), 'name' );
	hmr_check( in_array( '{hejmicroblog_camera_exposure}', $names, true ) && in_array( '{hejmicroblog_format_icon}', $names, true ), 'Tags listed in the builder' );

	$options = apply_filters( 'bricks/conditions/options', array() );
	hmr_check( in_array( Conditions::KEY, array_column( $options, 'key' ), true ), 'Condition listed' );

	$element = static fn( string $id, string $text, string $compare, string $value ): array => array(
		'id'       => $id,
		'name'     => 'text-basic',
		'parent'   => 0,
		'children' => array(),
		'settings' => array(
			'text'        => $text,
			'_conditions' => array(
				array(
					array(
						'id'      => $id . 'c',
						'key'     => Conditions::KEY,
						'compare' => $compare,
						'value'   => $value,
					),
				),
			),
		),
	);

	$GLOBALS['post'] = $gallery_post;
	setup_postdata( $gallery_post );
	$html = (string) \Bricks\Frontend::render_data(
		array(
			$element( 'hmrta1', 'IS-GALLERY {hejmicroblog_format_label}', '==', 'gallery' ),
			$element( 'hmrta2', 'IS-NOT-IMAGE', '!=', 'image' ),
			$element( 'hmrta3', 'IS-IMAGE', '==', 'image' ),
			$element( 'hmrta4', 'NOT-GALLERY', '!=', 'gallery' ),
		)
	);
	hmr_contains( 'IS-GALLERY Gallery', $html, 'Condition == gallery renders (with tag)' );
	hmr_contains( 'IS-NOT-IMAGE', $html, 'Condition != image renders' );
	hmr_not_contains( 'IS-IMAGE', $html, 'Condition == image hidden' );
	hmr_not_contains( 'NOT-GALLERY', $html, 'Condition != gallery hidden' );
	wp_reset_postdata();

	$loop = array(
		array(
			'id'       => 'hmrlp1',
			'name'     => 'block',
			'parent'   => 0,
			'children' => array( 'hmrlp2', 'hmrlp3' ),
			'settings' => array(
				'hasLoop' => true,
				'query'   => array(
					'objectType'     => 'post',
					'post_type'      => array( 'hejmicroblog' ),
					'post__in'       => array( $gallery_post->ID, $hidden_post->ID ),
					'orderby'        => 'post__in',
					'posts_per_page' => 2,
				),
			),
		),
		array(
			'id'       => 'hmrlp2',
			'name'     => 'text-basic',
			'parent'   => 'hmrlp1',
			'children' => array(),
			'settings' => array( 'text' => 'LOOP({hejmicroblog_format})' ),
		),
		$element( 'hmrlp3', 'ONLY-GALLERY({hejmicroblog_format_label})', '==', 'gallery' ),
	);
	$loop[2]['parent'] = 'hmrlp1';
	$html              = (string) \Bricks\Frontend::render_data( $loop );
	hmr_contains( 'LOOP(gallery)', $html, 'Query loop: first post' );
	hmr_contains( 'LOOP(image)', $html, 'Query loop: second post' );
	hmr_same( 1, substr_count( $html, 'ONLY-GALLERY(Gallery)' ), 'Query loop: condition per loop item' );

	// format-<slug> and data-micro-format on loop roots and Post Content.
	$root = static function ( string $id, string $html ): array {
		preg_match_all( '/<[a-z0-9]+\s[^>]*\bbrxe-' . $id . '\b[^>]*>/', $html, $tags );
		return $tags[0];
	};
	$has_format = static fn( string $tag, string $format ): bool => 1 === preg_match( '/\sclass="[^"]*\bformat-' . $format . '\b/', $tag ) && str_contains( $tag, 'data-micro-format="' . $format . '"' );
	$fa_loop    = static fn( string $id, array $ids, array $settings = array() ): array => array(
		array(
			'id'       => $id,
			'name'     => 'block',
			'parent'   => 0,
			'children' => array( $id . 'pc' ),
			'settings' => array_merge(
				array(
					'hasLoop' => true,
					'query'   => array(
						'objectType'     => 'post',
						'post_type'      => array( 'any' ),
						'post__in'       => $ids,
						'orderby'        => 'post__in',
						'posts_per_page' => count( $ids ),
					),
				),
				$settings
			),
		),
		array(
			'id'       => $id . 'pc',
			'name'     => 'post-content',
			'parent'   => $id,
			'children' => array(),
			'settings' => array(),
		),
	);

	$html  = (string) \Bricks\Frontend::render_data( $fa_loop( 'hmrfa1', array( $gallery_post->ID, $hidden_post->ID ) ) );
	$roots = $root( 'hmrfa1', $html );
	hmr_same( 2, count( $roots ), 'Format attributes: two loop items' );
	hmr_check( $has_format( $roots[0] ?? '', 'gallery' ), 'Format attributes: first loop item format-gallery and data-micro-format="gallery"', $roots[0] ?? $html );
	hmr_check( $has_format( $roots[1] ?? '', 'image' ), 'Format attributes: second loop item format-image and data-micro-format="image"', $roots[1] ?? $html );
	$contents = $root( 'hmrfa1pc', $html );
	hmr_check( $has_format( $contents[0] ?? '', 'gallery' ) && $has_format( $contents[1] ?? '', 'image' ), 'Format attributes: Post Content in the loop per item', implode( "\n", $contents ) );

	$html  = (string) \Bricks\Frontend::render_data(
		$fa_loop(
			'hmrfa2',
			array( $gallery_post->ID ),
			array(
				'_cssClasses' => 'my-entry',
				'_attributes' => array(
					array(
						'id'    => 'hmrfa2a',
						'name'  => 'data-micro-format',
						'value' => 'custom',
					),
				),
			)
		)
	);
	$roots = $root( 'hmrfa2', $html );
	hmr_check( 1 === preg_match( '/\sclass="[^"]*\bmy-entry\b[^"]*\bformat-gallery\b/', $roots[0] ?? '' ), 'Format attributes: existing classes kept, format class added', $roots[0] ?? $html );
	hmr_check( str_contains( $roots[0] ?? '', 'data-micro-format="custom"' ) && 1 === substr_count( $roots[0] ?? '', 'data-micro-format=' ), 'Format attributes: data-micro-format from the builder not replaced', $roots[0] ?? $html );

	$html = (string) \Bricks\Frontend::render_data( $fa_loop( 'hmrfa3', array( $regular_post->ID ) ) );
	hmr_not_contains( 'data-micro-format', $html, 'Format attributes: none for other post types' );
	hmr_check( array() !== $root( 'hmrfa3', $html ), 'Format attributes: regular post loop rendered', $html );

	$saved_page_data                                 = \Bricks\Database::$page_data;
	\Bricks\Database::$page_data['original_post_id'] = $gallery_post->ID;
	$GLOBALS['post']                                 = $gallery_post;
	setup_postdata( $gallery_post );
	$single = array(
		array(
			'id'       => 'hmrfa4',
			'name'     => 'post-content',
			'parent'   => 0,
			'children' => array(),
			'settings' => array(),
		),
	);
	$html   = (string) \Bricks\Frontend::render_data( $single );
	$roots  = $root( 'hmrfa4', $html );
	hmr_check( $has_format( $roots[0] ?? '', 'gallery' ), 'Format attributes: Post Content on the single page', $roots[0] ?? $html );
	add_filter( 'hejmicroblog_bricks_format_attributes', '__return_false' );
	$roots = $root( 'hmrfa4', (string) \Bricks\Frontend::render_data( $single ) );
	hmr_check( isset( $roots[0] ) && ! str_contains( $roots[0], 'data-micro-format' ) && ! str_contains( $roots[0], 'format-gallery' ), 'Filter bricks_format_attributes false: no attributes', $roots[0] ?? '' );
	remove_filter( 'hejmicroblog_bricks_format_attributes', '__return_false' );
	\Bricks\Database::$page_data = $saved_page_data;
	wp_reset_postdata();

	// Details in lists and in the builder preview.
	$GLOBALS['hmr_context'] = null;
	hmr_request( $slug . '/' );
	hmr_same( '', $tag( '{hejmicroblog_camera}', $gallery_post ), 'List: {hejmicroblog_camera} empty' );
	hmr_same( '', $tag( '{hejmicroblog_camera_exposure}', $gallery_post ), 'List: {hejmicroblog_camera_exposure} empty' );
	hmr_same( '', $tag( '{hejmicroblog_location}', $location_post ), 'List: {hejmicroblog_location} empty' );
	hmr_same( 'gallery', $tag( '{hejmicroblog_format}', $gallery_post ), 'List: {hejmicroblog_format} kept' );

	global $wp_query;
	$saved_page_data = \Bricks\Database::$page_data;
	$saved_type      = $wp_query->get( 'post_type' );
	$template        = hmr_post( '', '', array( BRICKS_DB_TEMPLATE_TYPE => 'single' ), BRICKS_DB_TEMPLATE_SLUG );
	$wp_query->set( 'post_type', BRICKS_DB_TEMPLATE_SLUG );
	\Bricks\Database::$page_data['original_post_id']   = $template->ID;
	\Bricks\Database::$page_data['preview_or_post_id'] = $gallery_post->ID;
	hmr_same( 'single', Display::details_context( $gallery_post ), 'Builder preview of a single template: single for the preview post' );
	hmr_same( 'Northlight NL-X200', $tag( '{hejmicroblog_camera_body}', $gallery_post ), 'Builder preview single: {hejmicroblog_camera_body}' );
	hmr_same( 'list', Display::details_context( $location_post ), 'Builder preview single: other posts (loops) are lists' );
	update_post_meta( $template->ID, BRICKS_DB_TEMPLATE_TYPE, 'archive' );
	hmr_same( 'list', Display::details_context( $gallery_post ), 'Builder preview of an archive template: list' );
	hmr_same( '', $tag( '{hejmicroblog_camera}', $gallery_post ), 'Builder preview archive: {hejmicroblog_camera} empty' );
	\Bricks\Database::$page_data['original_post_id']   = $gallery_post->ID;
	\Bricks\Database::$page_data['preview_or_post_id'] = $gallery_post->ID;
	hmr_same( 'single', Display::details_context( $gallery_post ), 'Micro post edited with Bricks: single' );
	\Bricks\Database::$page_data = $saved_page_data;
	$wp_query->set( 'post_type', $saved_type );
	wp_reset_query();
	$GLOBALS['hmr_context'] = Display::CONTEXT_SINGLE;
} elseif ( ! $fse ) {
	WP_CLI::log( '  (Bricks not active: Bricks checks skipped)' );
}

/*
 * Stage 5: feeds.
 */
hmr_section( 'Feeds' );
$GLOBALS['hmr_context'] = null;
add_filter( 'pre_option_hejmicroblog_show_exif', '__return_true' );

$feed_ids = static fn(): array => array_map( static fn( $p ): int => (int) $p->ID, $GLOBALS['wp_query']->posts );

add_filter( 'pre_option_hejmicroblog_in_main_feed', '__return_zero' );
hmr_request( 'feed/' );
hmr_check( is_feed() && ! is_archive(), '/feed/ is the main feed' );
hmr_check( ! in_array( 'hejmicroblog', (array) get_query_var( 'post_type' ), true ), 'Main feed off: no micro posts queried' );
hmr_check( array() === array_filter( $GLOBALS['wp_query']->posts, static fn( $p ): bool => 'hejmicroblog' === $p->post_type ), 'Main feed off: no micro posts listed' );
remove_filter( 'pre_option_hejmicroblog_in_main_feed', '__return_zero' );

add_filter( 'pre_option_hejmicroblog_in_main_feed', '__return_true' );
$many = static fn() => 500;
add_filter( 'pre_option_posts_per_rss', $many );
hmr_request( 'feed/' );
remove_filter( 'pre_option_posts_per_rss', $many );
hmr_same( array( 'post', 'hejmicroblog' ), get_query_var( 'post_type' ), 'Main feed on: posts and micro posts' );
$feed_types = array_unique( array_map( static fn( $p ): string => $p->post_type, $GLOBALS['wp_query']->posts ) );
hmr_check( in_array( 'hejmicroblog', $feed_types, true ) && in_array( 'post', $feed_types, true ), 'Main feed on: micro posts and posts listed', implode( ', ', $feed_types ) );
hmr_request( 'feed/atom/' );
hmr_same( array( 'post', 'hejmicroblog' ), get_query_var( 'post_type' ), 'Main feed on: also /feed/atom/' );
$category_feed = (string) wp_parse_url( get_category_feed_link( (int) get_option( 'default_category' ) ), PHP_URL_PATH );
hmr_request( substr( $category_feed, strlen( $home_path ) ) );
hmr_check( is_category() && is_feed(), 'Category feed request' );
hmr_check( ! in_array( 'hejmicroblog', (array) get_query_var( 'post_type' ), true ), 'Main feed on: category feed unchanged' );
hmr_request( 'comments/feed/' );
hmr_check( is_comment_feed() && ! in_array( 'hejmicroblog', (array) get_query_var( 'post_type' ), true ), 'Main feed on: comment feed unchanged' );
remove_filter( 'pre_option_hejmicroblog_in_main_feed', '__return_true' );

// All test posts share one second; without a high limit the order of equal dates decides what is listed.
add_filter( 'pre_option_posts_per_rss', $many );
hmr_request( $slug . '/feed/' );
hmr_check( is_feed() && is_post_type_archive( 'hejmicroblog' ) && in_array( $gallery_post->ID, $feed_ids(), true ), '/' . $slug . '/feed/ lists micro posts' );
hmr_request( $slug . '/gallery/feed/' );
hmr_check( is_feed() && in_array( $gallery_post->ID, $feed_ids(), true ) && ! in_array( $default_post->ID, $feed_ids(), true ), '/' . $slug . '/gallery/feed/ lists only gallery micro posts' );
remove_filter( 'pre_option_posts_per_rss', $many );

hmr_request( 'feed/' );
hmr_same( 'feed', Display::details_context( $gallery_post ), 'Feed: feed context' );
hmr_check( Display::is_syndication( 'feed' ) && ! Display::is_syndication( 'single' ), 'Feed is a syndication context' );
add_filter( 'pre_option_hejmicroblog_details_in_lists', '__return_true' );
hmr_check( ! hejmicroblog_show_details( $gallery_post ), 'Feed: no details, also with details in lists' );
remove_filter( 'pre_option_hejmicroblog_details_in_lists', '__return_true' );

$html = hmr_render( $gallery_post );
hmr_not_contains( 'hej-microblog-slider', $html, 'Feed: no slider markup' );
hmr_not_contains( '<button', $html, 'Feed: no controls' );
hmr_not_contains( 'hej-microblog-camera', $html, 'Feed: no camera line' );
hmr_not_contains( 'wp-block-gallery', $html, 'Feed: no gallery grid' );
hmr_same( 3, substr_count( $html, '<img' ), 'Feed: every image of the gallery' );
hmr_check( 1 === preg_match( '#<figure><img[^>]*>\s*<figcaption>Caption A</figcaption></figure>#', $html ), 'Feed: image with its caption as a plain figure', $html );
hmr_contains( '<p>Gallery caption</p>', $html, 'Feed: gallery caption as paragraph' );
hmr_not_contains( 'hej-microblog-camera', hmr_render( $default_post ), 'Feed: no camera line at images' );
hmr_check( 0 === preg_match( '#<p\b[^>]*></p>#', hmr_render( $para_post ) ), 'Feed: no empty paragraphs' );
hmr_contains( 'wp-block-gallery', hmr_render( $regular_post ), 'Feed: galleries of regular posts unchanged' );

$saved_excerpt = get_option( 'rss_use_excerpt' );
update_option( 'rss_use_excerpt', '1' );
$GLOBALS['post'] = $gallery_post;
setup_postdata( $gallery_post );
$GLOBALS['wp_query']->in_the_loop = true;
hmr_same( '0', get_option( 'rss_use_excerpt' ), 'Feed with "Excerpt": full content for micro posts' );
hmr_same( '', apply_filters( 'the_title_rss', get_the_title() ), 'Feed title of a micro post: empty' );
$feed_title = static fn( $title, $post ) => hejmicroblog_get_fallback_title( $post );
add_filter( 'hejmicroblog_feed_title', $feed_title, 10, 2 );
hmr_same( hejmicroblog_get_fallback_title( $gallery_post ), apply_filters( 'the_title_rss', get_the_title() ), 'Feed title with hejmicroblog_feed_title: fallback title' );
remove_filter( 'hejmicroblog_feed_title', $feed_title, 10 );
$GLOBALS['post'] = $regular_post;
setup_postdata( $regular_post );
hmr_same( '1', (string) get_option( 'rss_use_excerpt' ), 'Feed with "Excerpt": regular posts keep the excerpt' );
hmr_same( 'Render test', apply_filters( 'the_title_rss', get_the_title() ), 'Feed title of a regular post unchanged' );
$GLOBALS['wp_query']->in_the_loop = false;
update_option( 'rss_use_excerpt', $saved_excerpt );
wp_reset_postdata();

remove_filter( 'pre_option_hejmicroblog_show_exif', '__return_true' );

/*
 * Stage 5: indexing.
 */
hmr_section( 'Robots' );
$status_post   = $location_post;
$override_post = hmr_post( '<!-- wp:paragraph --><p>Index me</p><!-- /wp:paragraph -->', 'status', array( '_hejmicroblog_robots' => 'index' ) );
$noindex_post  = hmr_post( hmr_image( $cam_fixed ), 'image', array( '_hejmicroblog_robots' => 'noindex' ) );
$sp_post       = hmr_post( hmr_image( $cam_lens ), 'image', array( '_seopress_robots_index' => 'yes' ) );
$seopress      = defined( 'SEOPRESS_VERSION' );

add_filter( 'pre_option_hejmicroblog_robots', static fn( $pre ) => null === $GLOBALS['hmr_robots'] ? $pre : $GLOBALS['hmr_robots'] );
$GLOBALS['hmr_robots'] = null;
$archive_option = static fn() => 'noindex';

$GLOBALS['hmr_robots'] = array();
hmr_check( ! hejmicroblog_is_indexable( $default_post ) && ! hejmicroblog_is_indexable( $standard_post ), 'Default: every format noindex' );
hmr_check( hejmicroblog_is_indexable( $override_post ), 'Post override index wins over format noindex' );
$GLOBALS['hmr_robots'] = array( 'image' => 'index' );
hmr_check( hejmicroblog_is_indexable( $default_post ), 'Format image index' );
hmr_check( ! hejmicroblog_is_indexable( $status_post ), 'Format status stays noindex' );
hmr_check( ! hejmicroblog_is_indexable( $noindex_post ), 'Post override noindex wins over format index' );
hmr_check( $seopress ? ! hejmicroblog_is_indexable( $sp_post ) : hejmicroblog_is_indexable( $sp_post ), $seopress ? 'SEOPress checkbox noindex wins' : 'SEOPress meta ignored without SEOPress' );
hmr_check( ! hejmicroblog_is_indexable( $regular_post ), 'Regular posts: false' );
$GLOBALS['hmr_robots'] = array( 'standard' => 'index' );
hmr_check( hejmicroblog_is_indexable( $standard_post ) && ! hejmicroblog_is_indexable( $default_post ), 'Without format: own default' );
$indexable_spy = static fn( $indexable, $post ) => $post->ID === $default_post->ID ? true : $indexable;
add_filter( 'hejmicroblog_indexable', $indexable_spy, 10, 2 );
hmr_check( hejmicroblog_is_indexable( $default_post ), 'Filter hejmicroblog_indexable' );
remove_filter( 'hejmicroblog_indexable', $indexable_spy, 10 );

$robots_tag = static function (): string {
	ob_start();
	wp_robots();
	return (string) ob_get_clean();
};
$single_path = static fn( WP_Post $p ): string => substr( (string) wp_parse_url( get_permalink( $p ), PHP_URL_PATH ), strlen( $home_path ) );
$public      = '0' !== (string) get_option( 'blog_public' );

// Without an SEO plugin: wp_robots.
$force_core = static fn() => 'core';
add_filter( 'hejmicroblog_seo_mode', $force_core );
$GLOBALS['hmr_robots'] = array( 'image' => 'index' );
hmr_request( $single_path( $status_post ) );
$tag = $robots_tag();
hmr_contains( 'noindex', $tag, 'wp_robots: noindex for a noindex format' );
if ( $public ) {
	hmr_contains( "content='noindex, follow'", $tag, 'wp_robots: noindex, follow' );
}
hmr_not_contains( 'max-image-preview', $tag, 'wp_robots: no max-image-preview with noindex' );
hmr_request( $single_path( $default_post ) );
hmr_check( ! str_contains( $robots_tag(), 'noindex' ) || ! $public, 'wp_robots: index for an index format' );
hmr_request( $single_path( $noindex_post ) );
hmr_contains( 'noindex', $robots_tag(), 'wp_robots: post override noindex' );
hmr_request( $slug . '/' );
hmr_check( ! str_contains( $robots_tag(), 'noindex' ) || ! $public, 'wp_robots: archive index by default' );
add_filter( 'pre_option_hejmicroblog_robots_archive', $archive_option );
hmr_contains( 'noindex', $robots_tag(), 'wp_robots: archive noindex' );
hmr_request( $slug . '/image/' );
hmr_contains( 'noindex', $robots_tag(), 'wp_robots: format archive noindex' );
remove_filter( 'pre_option_hejmicroblog_robots_archive', $archive_option );
remove_filter( 'hejmicroblog_seo_mode', $force_core );

$force_other = static fn() => 'other';
add_filter( 'hejmicroblog_seo_mode', $force_other );
hmr_request( $single_path( $status_post ) );
hmr_check( ! str_contains( $robots_tag(), 'noindex' ) || ! $public, 'Other SEO plugin: no robots output' );
remove_filter( 'hejmicroblog_seo_mode', $force_other );

if ( $seopress && function_exists( 'seopress_load_titles_options' ) ) {
	hmr_section( 'SEOPress ' . SEOPRESS_VERSION . ': robots' );
	seopress_load_titles_options();
	if ( function_exists( 'seopress_load_social_options' ) ) {
		seopress_load_social_options();
	}

	hmr_request( $single_path( $status_post ) );
	hmr_same( 'seopress', \HejChris\HejMicroblog\Seo\Integration::mode(), 'SEOPress mode' );
	hmr_not_contains( 'noindex', $robots_tag(), 'SEOPress: no second robots tag from wp_robots' );
	hmr_same( 'noindex', seopress_titles_noindex_bypass(), 'SEOPress: noindex for a noindex format' );
	if ( function_exists( 'seopress_titles_advanced_robots_hook' ) ) {
		ob_start();
		seopress_titles_advanced_robots_hook();
		$tag = (string) ob_get_clean();
		hmr_check( str_contains( $tag, 'noindex' ) && str_contains( $tag, 'follow' ) && ! str_contains( $tag, 'nofollow' ), 'SEOPress: robots tag noindex, follow', $tag );
	}
	hmr_request( $single_path( $default_post ) );
	hmr_same( '', seopress_titles_noindex_bypass(), 'SEOPress: index for an index format' );
	hmr_request( $single_path( $override_post ) );
	hmr_same( '', seopress_titles_noindex_bypass(), 'SEOPress: post override index' );
	hmr_request( $single_path( $noindex_post ) );
	hmr_same( 'noindex', seopress_titles_noindex_bypass(), 'SEOPress: post override noindex' );
	hmr_request( $single_path( $sp_post ) );
	hmr_same( 'noindex', seopress_titles_noindex_bypass(), 'SEOPress: its checkbox noindex wins over format index' );
	hmr_request( $slug . '/' );
	hmr_same( '', seopress_titles_noindex_bypass(), 'SEOPress: archive index' );
	add_filter( 'pre_option_hejmicroblog_robots_archive', $archive_option );
	hmr_same( 'noindex', seopress_titles_noindex_bypass(), 'SEOPress: archive noindex' );
	remove_filter( 'pre_option_hejmicroblog_robots_archive', $archive_option );
	hmr_request( '' );
	hmr_same( (string) seopress_titles_noindex_bypass(), (string) apply_filters( 'seopress_titles_noindex_bypass', seopress_titles_noindex_bypass() ), 'SEOPress: other pages unchanged' );

	hmr_section( 'SEOPress ' . SEOPRESS_VERSION . ': title, description, images' );
	hmr_request( $single_path( $status_post ) );
	$title = (string) seopress_titles_the_title();
	hmr_contains( 'dogs at the river', html_entity_decode( $title ), 'SEOPress title: fallback title', $title );
	hmr_contains( get_bloginfo( 'name' ), html_entity_decode( $title ), 'SEOPress title: with site name' );
	$description = (string) seopress_titles_the_description_content();
	hmr_contains( 'Cats & dogs at the river', html_entity_decode( $description ), 'SEOPress description: text of the micro post', $description );
	hmr_not_contains( '<b>', $description, 'SEOPress description: without HTML' );

	update_post_meta( $status_post->ID, '_seopress_titles_title', 'Own SEO title' );
	update_post_meta( $status_post->ID, '_seopress_titles_desc', 'Own SEO description' );
	hmr_request( $single_path( $status_post ) );
	hmr_contains( 'Own SEO title', (string) seopress_titles_the_title(), 'SEOPress title of the post wins' );
	hmr_not_contains( 'dogs', (string) seopress_titles_the_title(), 'SEOPress title of the post: no fallback' );
	hmr_contains( 'Own SEO description', (string) seopress_titles_the_description_content(), 'SEOPress description of the post wins' );
	delete_post_meta( $status_post->ID, '_seopress_titles_title' );
	delete_post_meta( $status_post->ID, '_seopress_titles_desc' );

	$og_image = hmr_attachment( 'og', array(), 1200, 800 );
	update_post_meta( $og_image, '_wp_attached_file', '2026/12/hej-microblog-render-test-og.jpg' );
	update_post_meta( $og_image, '_wp_attachment_image_alt', 'Alt & text' );
	$og_post = hmr_post( '<!-- wp:paragraph --><p>Photo text</p><!-- /wp:paragraph -->' . "\n\n" . hmr_image( $og_image ), 'image' );
	$og_url  = wp_get_attachment_url( $og_image );

	// Setting "first_image": the checks below do not depend on Image Socialiser.
	$social_option = static fn() => $GLOBALS['hmr_social'];
	$GLOBALS['hmr_social'] = 'first_image';
	add_filter( 'pre_option_hejmicroblog_social_image', $social_option );

	hmr_request( $single_path( $og_post ) );
	$tags = (string) apply_filters( 'seopress_social_og_thumb', '<meta property="og:image" content="https://example.org/site-default.jpg">' );
	hmr_contains( '<meta property="og:image" content="' . esc_url( $og_url ) . '">', $tags, 'og:image: first image of the micro post' );
	hmr_contains( '<meta property="og:image:width" content="1200">', $tags, 'og:image:width' );
	hmr_contains( '<meta property="og:image:height" content="800">', $tags, 'og:image:height' );
	hmr_contains( '<meta property="og:image:alt" content="Alt &amp; text">', $tags, 'og:image:alt' );
	hmr_not_contains( 'site-default', $tags, 'og:image: replaces the site default' );
	$twitter = (string) apply_filters( 'seopress_social_twitter_card_thumb', '' );
	hmr_contains( '<meta name="twitter:image" content="' . esc_url( $og_url ) . '">', $twitter, 'twitter:image: first image' );
	hmr_contains( 'twitter:image:alt', $twitter, 'twitter:image:alt' );
	$url_mode = (string) apply_filters( 'seopress_social_og_thumb', 'https://example.org/site-default.jpg' );
	hmr_check( 1 === preg_match( '/content="([^"]+)"/', $url_mode, $match ) && esc_url( $og_url ) === $match[1], 'og:image in the SEOPress services (URL read back from content="…")' );
	update_post_meta( $og_post->ID, '_seopress_social_fb_img', 'https://example.org/own.jpg' );
	hmr_same( '<meta property="og:image" content="https://example.org/own.jpg">', apply_filters( 'seopress_social_og_thumb', '<meta property="og:image" content="https://example.org/own.jpg">' ), 'Own SEOPress image wins' );
	hmr_request( $single_path( $status_post ) );
	hmr_same( 'x', apply_filters( 'seopress_social_og_thumb', 'x' ), 'Micro post without image: SEOPress value stays' );
	hmr_request( $slug . '/' );
	hmr_same( 'x', apply_filters( 'seopress_social_og_thumb', 'x' ), 'Archives: SEOPress value stays' );

	/*
	 * Social image with a simulated Image Socialiser: an og/twitter filter like
	 * its SEOPress adapter (asks image_socialiser_resolved_image, no rendering).
	 */
	hmr_section( 'Social image: simulated Image Socialiser' );
	$real_adapter = null;
	if ( class_exists( 'happyhappy\ImageSocialiser\Seo\Seo_Handler' ) ) {
		$real_adapter = \happyhappy\ImageSocialiser\Seo\Seo_Handler::get_active_adapter();
		if ( is_object( $real_adapter ) && 'seopress' === $real_adapter->get_id() ) {
			remove_filter( 'seopress_social_og_thumb', array( $real_adapter, 'filter_og_thumb' ) );
			remove_filter( 'seopress_social_twitter_card_thumb', array( $real_adapter, 'filter_twitter_thumb' ) );
		} else {
			$real_adapter = null;
		}
	}

	$fake_url   = 'https://example.org/og-images/socialiser.png';
	$fake_image = array( 'url' => $fake_url, 'width' => 1200, 'height' => 630, 'type' => 'image/png' );
	$fake_tag   = static function ( string $network ) use ( $fake_image ) {
		return static function ( $value ) use ( $fake_image, $network ) {
			$image = apply_filters( 'image_socialiser_resolved_image', $fake_image, get_queried_object() );
			if ( ! is_array( $image ) ) {
				return $value;
			}
			return 'twitter' === $network
				? '<meta name="twitter:image" content="' . esc_url( $image['url'] ) . '">'
				: '<meta property="og:image" content="' . esc_url( $image['url'] ) . '">' . "\n" . '<meta property="og:image:width" content="1200">';
		};
	};
	$fake_og      = $fake_tag( 'og' );
	$fake_twitter = $fake_tag( 'twitter' );
	$available    = static fn() => $GLOBALS['hmr_is_available'];
	$GLOBALS['hmr_is_available'] = true;
	add_filter( 'hejmicroblog_image_socialiser_available', $available );

	$with_image = hmr_post( '<!-- wp:paragraph --><p>With image</p><!-- /wp:paragraph -->' . "\n\n" . hmr_image( $og_image ), 'image' );
	$no_image   = hmr_post( '<!-- wp:paragraph --><p>Only some words without any image here at all</p><!-- /wp:paragraph -->', 'status' );
	$og_count   = static fn( string $html ): int => substr_count( $html, 'property="og:image"' );
	$og_of      = static function ( WP_Post $post ): string {
		hmr_request( $GLOBALS['hmr_single_path']( $post ) );
		return (string) apply_filters( 'seopress_social_og_thumb', '<meta property="og:image" content="https://example.org/site-default.jpg">' );
	};
	$GLOBALS['hmr_single_path'] = $single_path;

	foreach ( array( 10, 1000 ) as $priority ) {
		add_filter( 'seopress_social_og_thumb', $fake_og, $priority );
		add_filter( 'seopress_social_twitter_card_thumb', $fake_twitter, $priority );
		$at = ' (Image Socialiser at ' . $priority . ')';

		$GLOBALS['hmr_social'] = 'first_image_then_plugin';
		$html = $og_of( $with_image );
		hmr_contains( esc_url( $og_url ), $html, 'first_image_then_plugin, with image: first image' . $at, $html );
		hmr_not_contains( $fake_url, $html, 'first_image_then_plugin, with image: no Image Socialiser' . $at );
		hmr_same( 1, $og_count( $html ), 'first_image_then_plugin, with image: one og:image' . $at );
		$html = $og_of( $no_image );
		hmr_contains( $fake_url, $html, 'first_image_then_plugin, without image: Image Socialiser' . $at, $html );
		hmr_same( 1, $og_count( $html ), 'first_image_then_plugin, without image: one og:image' . $at );

		$GLOBALS['hmr_social'] = 'first_image';
		$html = $og_of( $with_image );
		hmr_contains( esc_url( $og_url ), $html, 'first_image, with image: first image' . $at, $html );
		hmr_same( 1, $og_count( $html ), 'first_image, with image: one og:image' . $at );
		$html = $og_of( $no_image );
		hmr_contains( 'site-default', $html, 'first_image, without image: SEOPress value' . $at, $html );
		hmr_not_contains( $fake_url, $html, 'first_image, without image: no Image Socialiser' . $at );

		$GLOBALS['hmr_social'] = 'plugin';
		$html = $og_of( $with_image );
		hmr_contains( $fake_url, $html, 'plugin, with image: Image Socialiser' . $at, $html );
		hmr_not_contains( esc_url( $og_url ), $html, 'plugin, with image: first image not set' . $at );
		hmr_same( 1, $og_count( $html ), 'plugin, with image: one og:image' . $at );
		hmr_contains( $fake_url, (string) apply_filters( 'seopress_social_twitter_card_thumb', '' ), 'plugin: twitter:image from Image Socialiser' . $at );
		$html = $og_of( $no_image );
		hmr_contains( $fake_url, $html, 'plugin, without image: Image Socialiser' . $at, $html );

		remove_filter( 'seopress_social_og_thumb', $fake_og, $priority );
		remove_filter( 'seopress_social_twitter_card_thumb', $fake_twitter, $priority );
	}

	add_filter( 'seopress_social_og_thumb', $fake_og );
	add_filter( 'seopress_social_twitter_card_thumb', $fake_twitter );

	// The image set in the post in SEOPress always wins, also over Image Socialiser.
	$GLOBALS['hmr_social'] = 'plugin';
	update_post_meta( $with_image->ID, '_seopress_social_fb_img', 'https://example.org/own.jpg' );
	$html = $og_of( $with_image );
	hmr_same( '<meta property="og:image" content="https://example.org/site-default.jpg">', $html, 'plugin: SEOPress image of the post wins (og)' );
	delete_post_meta( $with_image->ID, '_seopress_social_fb_img' );
	update_post_meta( $with_image->ID, '_seopress_social_twitter_img', 'https://example.org/own-x.jpg' );
	hmr_request( $single_path( $with_image ) );
	hmr_same( '<meta name="twitter:image" content="https://example.org/own-x.jpg">', apply_filters( 'seopress_social_twitter_card_thumb', '<meta name="twitter:image" content="https://example.org/own-x.jpg">' ), 'plugin: SEOPress image of the post wins (twitter, restored after Image Socialiser)' );
	hmr_contains( $fake_url, (string) apply_filters( 'seopress_social_og_thumb', 'x' ), 'plugin: og:image still from Image Socialiser with only an own twitter image' );
	delete_post_meta( $with_image->ID, '_seopress_social_twitter_img' );

	// An image chosen in the post in Image Socialiser wins over the first image.
	$GLOBALS['hmr_social'] = 'first_image';
	update_post_meta( $with_image->ID, '_image_socialiser_override_id', $og_image );
	hmr_contains( $fake_url, $og_of( $with_image ), 'first_image: image chosen in Image Socialiser wins' );
	delete_post_meta( $with_image->ID, '_image_socialiser_override_id' );

	// Not available (inactive, not enabled for micro posts, not via SEOPress).
	$GLOBALS['hmr_is_available'] = false;
	$GLOBALS['hmr_social']       = 'plugin';
	hmr_contains( esc_url( $og_url ), $og_of( $with_image ), 'plugin without Image Socialiser: first image' );
	$GLOBALS['hmr_social'] = 'first_image_then_plugin';
	$html = $og_of( $no_image );
	hmr_contains( $fake_url, $html, 'Not available: Image Socialiser is left alone', $html );
	$GLOBALS['hmr_is_available'] = true;

	// Other posts and archives stay untouched.
	hmr_request( $slug . '/' );
	hmr_same( 'x', apply_filters( 'image_socialiser_resolved_image', 'x', $regular_post ), 'Regular posts: Image Socialiser untouched' );

	// Card text.
	hmr_same( \HejChris\HejMicroblog\FallbackTitle::get( $no_image ), apply_filters( 'image_socialiser_binding_text', '', 'title', $no_image, null ), 'Card text: empty title becomes the fallback title' );
	hmr_same( 'Own card title', apply_filters( 'image_socialiser_binding_text', 'Own card title', 'title', $no_image, null ), 'Card text: own title wins' );
	hmr_same( '', apply_filters( 'image_socialiser_binding_text', '', 'subtitle', $no_image, null ), 'Card text: other sources unchanged' );
	hmr_same( '', apply_filters( 'image_socialiser_binding_text', '', 'title', $regular_post, null ), 'Card text: regular posts unchanged' );

	remove_filter( 'seopress_social_og_thumb', $fake_og );
	remove_filter( 'seopress_social_twitter_card_thumb', $fake_twitter );
	remove_filter( 'hejmicroblog_image_socialiser_available', $available );

	if ( null !== $real_adapter ) {
		add_filter( 'seopress_social_og_thumb', array( $real_adapter, 'filter_og_thumb' ) );
		add_filter( 'seopress_social_twitter_card_thumb', array( $real_adapter, 'filter_twitter_thumb' ) );
	}

	/*
	 * Against the real Image Socialiser: its SEOPress adapter and resolver,
	 * with an image injected via image_socialiser_resolved_image (no rendering).
	 */
	if ( null !== $real_adapter && \HejChris\HejMicroblog\Seo\ImageSocialiser::available() ) {
		hmr_section( 'Image Socialiser ' . IMAGE_SOCIALISER_VERSION . ' (real plugin)' );
		$inject = static fn( $image, $post ) => $post instanceof WP_Post && PostType::NAME === $post->post_type ? $fake_image : $image;
		add_filter( 'image_socialiser_resolved_image', $inject, 5, 2 );
		$memo = new ReflectionProperty( \happyhappy\ImageSocialiser\Seo\Seo_Handler::class, 'resolved' );
		$real = static function ( WP_Post $post ) use ( $og_of, $memo ): string {
			$memo->setValue( null, array() );
			return $og_of( $post );
		};

		foreach ( array( 'first_image_then_plugin', 'first_image', 'plugin' ) as $mode ) {
			$GLOBALS['hmr_social'] = $mode;
			$html = $real( $with_image );
			$want = 'plugin' === $mode ? $fake_url : esc_url( $og_url );
			hmr_contains( $want, $html, $mode . ', with image (real plugin)', $html );
			hmr_same( 1, $og_count( $html ), $mode . ', with image: one og:image (real plugin)' );
			$html = $real( $no_image );
			$want = 'first_image' === $mode ? 'site-default' : $fake_url;
			hmr_contains( $want, $html, $mode . ', without image (real plugin)', $html );
			hmr_same( 1, $og_count( $html ), $mode . ', without image: one og:image (real plugin)' );
		}

		// Its own og:image on wp_head 99 (if SEOPress never called the filters).
		$GLOBALS['hmr_social'] = 'first_image';
		$memo->setValue( null, array() );
		hmr_request( $single_path( $with_image ) );
		ob_start();
		( new \happyhappy\ImageSocialiser\Seo\Seopress_Adapter() )->maybe_emit_fallback();
		hmr_not_contains( $fake_url, (string) ob_get_clean(), 'first_image: no og:image from the wp_head fallback of Image Socialiser' );

		hmr_same( \HejChris\HejMicroblog\FallbackTitle::get( $no_image ), ( new \happyhappy\ImageSocialiser\Template\Binding( $no_image ) )->get_text( 'title' ), 'Card text through the binding of Image Socialiser' );

		remove_filter( 'image_socialiser_resolved_image', $inject, 5 );
		$memo->setValue( null, array() );
	} elseif ( defined( 'IMAGE_SOCIALISER_VERSION' ) ) {
		WP_CLI::log( '  (Image Socialiser active, but not available for micro posts: real plugin checks skipped)' );
	} else {
		WP_CLI::log( '  (Image Socialiser not active: real plugin checks skipped)' );
	}

	remove_filter( 'pre_option_hejmicroblog_social_image', $social_option );
} else {
	WP_CLI::log( '  (SEOPress with "Titles & Metas" not active: SEOPress checks skipped)' );
}

hmr_same( 'Short text', \HejChris\HejMicroblog\Seo\Description::shorten( 'Short text', 160 ), 'Description: short text unchanged' );
$long = \HejChris\HejMicroblog\Seo\Description::shorten( str_repeat( 'Wörter und Sätze, ', 20 ), 160 );
hmr_check( mb_strlen( $long ) <= 160 && 1 === preg_match( '/ \p{L}+…$/u', $long ), 'Description: shortened at a word boundary with …', $long );

/*
 * Stage 5: card title field of Image Socialiser (_image_socialiser_title).
 */
hmr_section( 'Image Socialiser: card title field' );
$is_title   = static fn( WP_Post $p ): string => (string) get_post_meta( $p->ID, '_image_socialiser_title', true );
$our_title  = static fn( WP_Post $p ): string => (string) get_post_meta( $p->ID, '_hejmicroblog_is_title', true );
$set_text   = static function ( WP_Post $p, string $text ): WP_Post {
	wp_update_post( array( 'ID' => $p->ID, 'post_content' => '<!-- wp:paragraph --><p>' . $text . '</p><!-- /wp:paragraph -->' ) );
	return get_post( $p->ID );
};
$GLOBALS['hmr_sync'] = true;
$force_sync = static fn() => $GLOBALS['hmr_sync'];
add_filter( 'hejmicroblog_image_socialiser_sync_title', $force_sync );

$card = hmr_post( '<!-- wp:paragraph --><p>First card text of this micro post</p><!-- /wp:paragraph -->', 'status' );
hmr_same( 'First card text of this micro post', $is_title( $card ), 'Saving fills the card title with the fallback title' );
hmr_same( $is_title( $card ), $our_title( $card ), 'The written value is remembered' );

$card = $set_text( $card, 'Second card text after an edit' );
hmr_same( 'Second card text after an edit', $is_title( $card ), 'Changed text updates the card title' );

// Block editor: REST writes the old meta value back after save_post.
$card = $set_text( $card, 'Third card text from the editor' );
update_post_meta( $card->ID, '_image_socialiser_title', 'Second card text after an edit' );
\HejChris\HejMicroblog\Seo\ImageSocialiser::on_rest_insert( $card );
hmr_same( 'Third card text from the editor', $is_title( $card ), 'Stale value sent back by the editor is replaced' );

update_post_meta( $card->ID, '_image_socialiser_title', '' );
$card = $set_text( $card, 'Fourth card text after clearing' );
hmr_same( 'Fourth card text after clearing', $is_title( $card ), 'Emptied card title is filled again' );

update_post_meta( $card->ID, '_image_socialiser_title', 'Own card title' );
$card = $set_text( $card, 'Fifth card text with an own title' );
hmr_same( 'Own card title', $is_title( $card ), 'Own card title stays' );
hmr_same( 'Fourth card text after clearing', $our_title( $card ), 'Own card title: remembered value unchanged' );
$own_card = hmr_post( '<!-- wp:paragraph --><p>Created with an own title</p><!-- /wp:paragraph -->', 'status', array( '_image_socialiser_title' => 'Own from the start' ) );
hmr_same( 'Own from the start', $is_title( $own_card ), 'Own card title set on creation stays' );

$dry = $set_text( hmr_post( '<!-- wp:paragraph --><p>Dry run text</p><!-- /wp:paragraph -->', 'status' ), 'Dry run text changed' );
update_post_meta( $dry->ID, '_image_socialiser_title', 'Dry run text' );
hmr_same( 'written', \HejChris\HejMicroblog\Seo\ImageSocialiser::sync_title( $dry, true ), 'Dry run reports a change' );
hmr_same( 'Dry run text', $is_title( $dry ), 'Dry run writes nothing' );
hmr_same( 'written', \HejChris\HejMicroblog\Seo\ImageSocialiser::sync_title( $dry ), 'Sync (as in WP-CLI) writes' );
hmr_same( 'current', \HejChris\HejMicroblog\Seo\ImageSocialiser::sync_title( $dry ), 'Sync again: up to date' );
hmr_same( 'skipped', \HejChris\HejMicroblog\Seo\ImageSocialiser::sync_title( $regular_post ), 'Regular posts are skipped' );

// Filter switches it off.
$GLOBALS['hmr_sync'] = false;
$off = hmr_post( '<!-- wp:paragraph --><p>Sync switched off</p><!-- /wp:paragraph -->', 'status' );
hmr_same( '', $is_title( $off ), 'Filter off: card title stays empty' );
$card2 = $set_text( $dry, 'Text changed while sync is off' );
hmr_same( 'Dry run text changed', $is_title( $card2 ), 'Filter off: existing card title not updated' );
hmr_same( \HejChris\HejMicroblog\FallbackTitle::get( $off ), apply_filters( 'image_socialiser_binding_text', '', 'title', $off, null ), 'Filter off: card text falls back to the binding filter' );
remove_filter( 'hejmicroblog_image_socialiser_sync_title', $force_sync );

// Without Image Socialiser (or micro posts not enabled there): default off.
$no_micro = static fn( $types ) => array_values( array_diff( (array) $types, array( PostType::NAME ) ) );
add_filter( 'image_socialiser_supported_post_types', $no_micro );
hmr_check( ! \HejChris\HejMicroblog\Seo\ImageSocialiser::enabled_for_micro(), 'Without Image Socialiser for micro posts: not enabled' );
$without = hmr_post( '<!-- wp:paragraph --><p>Without Image Socialiser</p><!-- /wp:paragraph -->', 'status' );
hmr_same( '', $is_title( $without ), 'Without Image Socialiser: card title stays empty' );
remove_filter( 'image_socialiser_supported_post_types', $no_micro );

if ( \HejChris\HejMicroblog\Seo\ImageSocialiser::enabled_for_micro() ) {
	$real_card = hmr_post( '<!-- wp:paragraph --><p>Real plugin card text</p><!-- /wp:paragraph -->', 'status' );
	hmr_same( 'Real plugin card text', $is_title( $real_card ), 'Image Socialiser ' . IMAGE_SOCIALISER_VERSION . ': filled by default' );
	hmr_same( 'Real plugin card text', ( new \happyhappy\ImageSocialiser\Template\Binding( $real_card ) )->get_title(), 'Image Socialiser: unfiltered get_title() (hash, preview) sees the card title' );
} else {
	WP_CLI::log( '  (Image Socialiser not available for micro posts: default checks skipped)' );
}

/*
 * Stage 5: sitemaps.
 */
hmr_section( 'Sitemaps' );
$core_ids = static function (): array {
	$provider = new WP_Sitemaps_Posts();
	$ids      = array();
	foreach ( $provider->get_url_list( 1, 'hejmicroblog' ) as $entry ) {
		$ids[] = url_to_postid( $entry['loc'] );
	}
	return $ids;
};
$seopress_ids = static function (): array {
	$args = apply_filters(
		'seopress_sitemaps_single_query',
		array( 'posts_per_page' => 1000, 'post_type' => 'hejmicroblog', 'post_status' => 'publish', 'has_password' => false, 'fields' => 'ids' ),
		'hejmicroblog'
	);
	return array_map( 'intval', get_posts( $args ) );
};
$micro_types = static fn(): array => array_keys( (array) apply_filters( 'wp_sitemaps_post_types', array( 'hejmicroblog' => get_post_type_object( 'hejmicroblog' ), 'post' => get_post_type_object( 'post' ) ) ) );

$posts_by_id = static fn( array $ids ): array => array_values( array_intersect( array( $default_post->ID, $status_post->ID, $override_post->ID, $noindex_post->ID, $sp_post->ID, $standard_post->ID ), $ids ) );

foreach (
	array(
		'all noindex' => array( array(), array( $override_post->ID ) ),
		'image index' => array( array( 'image' => 'index' ), $seopress ? array( $default_post->ID, $override_post->ID ) : array( $default_post->ID, $override_post->ID, $sp_post->ID ) ),
		'all index'   => array( array_fill_keys( array_merge( array( 'standard' ), get_post_format_slugs() ), 'index' ), $seopress ? array( $default_post->ID, $status_post->ID, $override_post->ID, $standard_post->ID ) : array( $default_post->ID, $status_post->ID, $override_post->ID, $sp_post->ID, $standard_post->ID ) ),
	) as $label => $case
) {
	$GLOBALS['hmr_robots'] = $case[0];
	$expected              = $posts_by_id( $case[1] );
	$got_core              = $posts_by_id( $core_ids() );
	sort( $expected );
	sort( $got_core );
	hmr_same( $expected, $got_core, 'Core sitemap (' . $label . '): only indexable micro posts' );
	$got_seopress = $posts_by_id( $seopress_ids() );
	sort( $got_seopress );
	hmr_same( $expected, $got_seopress, 'SEOPress sitemap query (' . $label . '): only indexable micro posts' );
	hmr_check( in_array( 'hejmicroblog', $micro_types(), true ), 'Core sitemap (' . $label . '): post type listed' );
}

$GLOBALS['hmr_robots'] = array();
update_post_meta( $override_post->ID, '_hejmicroblog_robots', '' );
$others = get_posts( array( 'post_type' => 'hejmicroblog', 'post_status' => 'publish', 'fields' => 'ids', 'posts_per_page' => 1, 'meta_key' => '_hejmicroblog_robots', 'meta_value' => 'index' ) );
if ( array() === $others ) {
	hmr_check( ! in_array( 'hejmicroblog', $micro_types(), true ), 'Core sitemap: post type removed without indexable micro posts' );
	hmr_check( in_array( 'post', $micro_types(), true ), 'Core sitemap: other post types kept' );
	$GLOBALS['wp']->query_vars['seopress_cpt'] = 'hejmicroblog';
	$filtered = \HejChris\HejMicroblog\Seo\Sitemaps::filter_seopress_option( array( 'seopress_xml_sitemap_post_types_list' => array( 'hejmicroblog' => array( 'include' => '1' ), 'post' => array( 'include' => '1' ) ) ) );
	hmr_same( '0', $filtered['seopress_xml_sitemap_post_types_list']['hejmicroblog']['include'], 'SEOPress sitemap: post type removed without indexable micro posts' );
	hmr_same( '1', $filtered['seopress_xml_sitemap_post_types_list']['post']['include'], 'SEOPress sitemap: other post types kept' );
	unset( $GLOBALS['wp']->query_vars['seopress_cpt'] );
	$unchanged = \HejChris\HejMicroblog\Seo\Sitemaps::filter_seopress_option( array( 'seopress_xml_sitemap_post_types_list' => array( 'hejmicroblog' => array( 'include' => '1' ) ) ) );
	hmr_same( '1', $unchanged['seopress_xml_sitemap_post_types_list']['hejmicroblog']['include'], 'SEOPress option unchanged outside of sitemap requests' );
} else {
	WP_CLI::log( '  (micro posts with indexing "index" exist on this site: removal checks skipped)' );
}
update_post_meta( $override_post->ID, '_hejmicroblog_robots', 'index' );
hmr_check( in_array( 'hejmicroblog', $micro_types(), true ), 'Core sitemap: post type back with an indexable micro post' );

$GLOBALS['hmr_robots']  = null;
$GLOBALS['hmr_context'] = Display::CONTEXT_SINGLE;
hmr_request( '' );

/*
 * Stage 6: location from photo, Fediverse (ActivityPub), comments.
 * Runs as an administrator of the site (REST permissions, ActivityPub actor).
 */
restore_previous_locale();
switch_to_locale( 'en_US' );
$GLOBALS['hmr_context'] = Display::CONTEXT_SINGLE;
hmr_request( '' );

$hmr_admins = get_users( array( 'role' => 'administrator', 'number' => 1, 'fields' => 'ID' ) );
$hmr_admin  = (int) ( $hmr_admins[0] ?? 0 );
if ( 0 === $hmr_admin && is_multisite() ) {
	$hmr_super = get_user_by( 'login', (string) ( get_super_admins()[0] ?? '' ) );
	$hmr_admin = $hmr_super instanceof WP_User ? (int) $hmr_super->ID : 0;
}
wp_set_current_user( $hmr_admin );

$hmr_rest = static function ( string $method, string $route, array $params = array() ): WP_REST_Response {
	$request = new WP_REST_Request( $method, $route );
	foreach ( $params as $key => $value ) {
		$request->set_param( $key, $value );
	}
	return rest_do_request( $request );
};

$gps_image = hmr_attachment( 'gps', array( 'make' => 'NORTHLIGHT', 'camera' => 'NL-X200' ), 4000, 3000 );
update_post_meta( $gps_image, '_hejmicroblog_gps', array( 'latitude' => (float) $hmr_gps_raw_lat, 'longitude' => (float) $hmr_gps_raw_lng, 'place' => $hmr_gps_place, 'sources' => array( 'exif' ), 'read_at' => gmdate( 'c' ) ) );
update_post_meta( $gps_image, '_hejmicroblog_gps_status', 'removed' );
$foreign_image = hmr_attachment( 'foreign', array(), 4000, 3000 );
update_post_meta( $foreign_image, '_hejmicroblog_gps', array( 'latitude' => 1.5, 'longitude' => 2.5 ) );
$geo_post = hmr_post( hmr_image( $gps_image, 'At the river' ), 'image' );
$route    = '/hej-microblog/v1/posts/' . $geo_post->ID . '/location-from-image';

hmr_section( 'Location from photo: Geodata fields' );
foreach ( array( 'geo_latitude', 'geo_longitude', 'geo_address', 'geo_public' ) as $key ) {
	hmr_check( registered_meta_key_exists( 'post', $key, 'hejmicroblog' ) || registered_meta_key_exists( 'post', $key, '' ), 'Geodata field registered: ' . $key );
}
hmr_check( \HejChris\HejMicroblog\Location\GeoMeta::rest_available(), 'Geodata fields available in the REST API' );
hmr_same( $hmr_gps_lat, \HejChris\HejMicroblog\Location\GeoMeta::sanitize_latitude( str_replace( '.', ',', $hmr_gps_raw_lat ) ), 'Latitude sanitized (comma, 6 decimals)' );
hmr_same( '', \HejChris\HejMicroblog\Location\GeoMeta::sanitize_latitude( '91' ), 'Latitude out of range' );
hmr_same( 1, \HejChris\HejMicroblog\Location\GeoMeta::sanitize_public( 'true' ), 'geo_public true → 1' );
hmr_same( $hmr_gps_address, \HejChris\HejMicroblog\Location\FromImage::place_text( array( 'city' => 'Example Town', 'region' => 'Example Region', 'country' => 'Exampleland' ) ), 'Address from place' );
hmr_same( 'Sample City, Exampleland', \HejChris\HejMicroblog\Location\FromImage::place_text( array( 'city' => 'Sample City', 'region' => 'sample city', 'country' => 'Exampleland', 'sublocation' => 'Old Quarter' ) ), 'Address without missing and repeated parts' );

hmr_section( 'Location from photo: REST' );
$response = $hmr_rest( 'POST', $route, array( 'attachment_id' => $gps_image ) );
hmr_same( 200, $response->get_status(), 'Location from photo: 200 for the editor' );
$data = (array) $response->get_data();
hmr_same( $hmr_gps_lat, $data['latitude'] ?? null, 'Location from photo: latitude' );
hmr_same( $hmr_gps_lng, $data['longitude'] ?? null, 'Location from photo: longitude' );
hmr_same( $hmr_gps_address, $data['address'] ?? null, 'Location from photo: address from the place' );
hmr_same( 0, $data['public'] ?? null, 'Location from photo: private by default' );
hmr_same( '0', (string) get_post_meta( $geo_post->ID, 'geo_public', true ), 'geo_public stored as 0' );
hmr_same( null, PostData::location( get_post( $geo_post->ID ) ), 'Private location is not output' );

$response = $hmr_rest( 'POST', $route, array( 'attachment_id' => $foreign_image ) );
hmr_same( 400, $response->get_status(), 'Image of another post: 400' );
hmr_same( 'hejmicroblog_image_not_in_post', $response->as_error()->get_error_code(), 'Image of another post: error code' );
$response = $hmr_rest( 'POST', '/hej-microblog/v1/posts/' . $regular_post->ID . '/location-from-image', array( 'attachment_id' => $gps_image ) );
hmr_same( 404, $response->get_status(), 'Regular post: 404' );
$response = $hmr_rest( 'POST', $route, array( 'attachment_id' => $geo_post->ID ) );
hmr_same( 404, $response->get_status(), 'No attachment: 404' );

$address_filter = static fn( $address, $place ) => $place['city'] . ' (filtered)';
add_filter( 'hejmicroblog_location_address', $address_filter, 10, 2 );
$data = (array) $hmr_rest( 'POST', $route, array( 'attachment_id' => $gps_image ) )->get_data();
remove_filter( 'hejmicroblog_location_address', $address_filter, 10 );
hmr_same( 'Example Town (filtered)', $data['address'] ?? null, 'Filter hejmicroblog_location_address' );

$saved = 0;
$saved_action = static function () use ( &$saved ): void {
	++$saved;
};
add_action( 'hejmicroblog_location_from_image_saved', $saved_action );
foreach ( array( 'geo_latitude', 'geo_longitude', 'geo_address', 'geo_public' ) as $key ) {
	delete_post_meta( $geo_post->ID, $key );
}
add_filter( 'hejmicroblog_location_from_image', '__return_false' );
$response = $hmr_rest( 'POST', $route, array( 'attachment_id' => $gps_image ) );
remove_filter( 'hejmicroblog_location_from_image', '__return_false' );
hmr_same( 200, $response->get_status(), 'Filter hejmicroblog_location_from_image false: 200' );
hmr_same( '', (string) get_post_meta( $geo_post->ID, 'geo_latitude', true ), 'Filter hejmicroblog_location_from_image false: nothing written' );
hmr_same( 0, $saved, 'Filter hejmicroblog_location_from_image false: no saved action' );
$hmr_rest( 'POST', $route, array( 'attachment_id' => $gps_image ) );
hmr_same( 1, $saved, 'Action hejmicroblog_location_from_image_saved' );
remove_action( 'hejmicroblog_location_from_image_saved', $saved_action );

$edit = (array) $hmr_rest( 'GET', '/wp/v2/hejmicroblog/' . $geo_post->ID, array( 'context' => 'edit' ) )->get_data();
hmr_same( $hmr_gps_lat, $edit['meta']['geo_latitude'] ?? null, 'REST edit context: geo_latitude for editors' );

$hmr_author = wp_insert_user( array( 'user_login' => 'hmr_author_' . wp_generate_password( 6, false ), 'user_pass' => wp_generate_password(), 'role' => 'author', 'user_email' => 'hmr-' . wp_generate_password( 6, false ) . '@example.org' ) );
if ( ! is_wp_error( $hmr_author ) ) {
	wp_set_current_user( (int) $hmr_author );
	hmr_same( 403, $hmr_rest( 'POST', $route, array( 'attachment_id' => $gps_image ) )->get_status(), 'Author without rights on the post: 403' );
	wp_set_current_user( 0 );
	hmr_same( 401, $hmr_rest( 'POST', $route, array( 'attachment_id' => $gps_image ) )->get_status(), 'Logged out: 401' );
	$public = (array) $hmr_rest( 'GET', '/wp/v2/hejmicroblog/' . $geo_post->ID )->get_data();
	hmr_check( ! array_key_exists( 'geo_latitude', (array) ( $public['meta'] ?? array() ) ) && ! str_contains( (string) wp_json_encode( $public ), $hmr_short( $hmr_gps_lat ) ), 'Public REST response without Geodata fields', (string) wp_json_encode( $public['meta'] ?? null ) );
	hmr_check( 200 !== $hmr_rest( 'GET', '/hej-microblog/v1/images', array( 'ids' => (string) $gps_image ) )->get_status(), 'Image status not public' );
	wp_set_current_user( $hmr_admin );
	if ( is_multisite() ) {
		require_once ABSPATH . 'wp-admin/includes/ms.php';
		wpmu_delete_user( (int) $hmr_author );
	} else {
		require_once ABSPATH . 'wp-admin/includes/user.php';
		wp_delete_user( (int) $hmr_author );
	}
} else {
	hmr_check( false, 'Test author created', $hmr_author->get_error_message() );
}

hmr_section( 'Location from photo: sidebar data' );
$items = (array) $hmr_rest( 'GET', '/hej-microblog/v1/images', array( 'ids' => $gps_image . ',' . $cam_fixed ) )->get_data();
$item  = $items[0] ?? array();
hmr_same( true, $item['has_coordinates'] ?? null, 'Image status: has_coordinates' );
hmr_same( $hmr_gps_address, $item['place_label'] ?? null, 'Image status: place name for the selection' );
hmr_same( false, $items[1]['has_coordinates'] ?? null, 'Image status: image without location data' );
$json = (string) wp_json_encode( $items );
hmr_check( ! str_contains( $json, $hmr_short( $hmr_gps_lat ) ) && ! str_contains( $json, $hmr_short( $hmr_gps_lng ) ) && ! str_contains( $json, 'latitude' ), 'Image status: no coordinates', $json );

hmr_section( 'Alternative text' );
foreach (
	array(
		array( '', 'IMG_1234.jpg', 'IMG_1234', true ),
		array( 'img 1234', 'IMG_1234.jpg', 'IMG_1234', true ),
		array( 'IMG_1234', 'photo.jpg', '', true ),
		array( 'DSCF1234.JPG', '', '', true ),
		array( 'PXL_20240101_123456789', '', '', true ),
		array( 'IMG_1234-scaled', '', '', true ),
		array( 'Urlaub Foto', 'x.jpg', 'urlaub-foto', true ),
		array( 'Sonnenuntergang über dem Hafen', 'IMG_1234.jpg', 'IMG_1234', false ),
		array( 'Ein Baum', '', '', false ),
		array( 'Imagine dragons', '', '', false ),
	) as $case
) {
	hmr_same( $case[3], \HejChris\HejMicroblog\Media\AltText::needs_attention( $case[0], $case[1], $case[2] ), 'Alternative text "' . $case[0] . '"' );
}

/*
 * ActivityPub is optional: without the plugin, or while micro posts are not
 * selected in its settings, none of its filters may act.
 */
$ap_active      = \HejChris\HejMicroblog\Fediverse\ActivityPub::is_active();
$ap_had_support = post_type_supports( 'hejmicroblog', 'activitypub' );
$ap_support     = static function ( bool $on ): void {
	if ( $on ) {
		add_post_type_support( 'hejmicroblog', 'activitypub' );
	} else {
		remove_post_type_support( 'hejmicroblog', 'activitypub' );
	}
};
$federate = static function ( WP_Post $post ): string {
	do_action( 'activitypub_before_get_content', $post );
	$html = hmr_render( $post );
	return (string) apply_filters( 'activitypub_the_content', $html, $post );
};
$settings_section = static function (): array {
	global $wp_settings_sections, $wp_settings_fields;
	require_once ABSPATH . 'wp-admin/includes/template.php';
	unset( $wp_settings_sections['hmr-settings'], $wp_settings_fields['hmr-settings'] );
	\HejChris\HejMicroblog\Admin\FediverseSettings::add_section( \HejChris\HejMicroblog\Admin\SettingsPage::TAB_FEDIVERSE, 'hmr-settings', 'hmr-settings-group' );
	if ( ! isset( $wp_settings_sections['hmr-settings']['hejmicroblog_fediverse'] ) ) {
		return array();
	}
	ob_start();
	\HejChris\HejMicroblog\Admin\FediverseSettings::render_status();
	$status = (string) ob_get_clean();
	unset( $wp_settings_sections['hmr-settings'], $wp_settings_fields['hmr-settings'] );
	return array( 'status' => $status );
};

if ( defined( 'HEJMICROBLOG_TEST_ACTIVITYPUB' ) && 'off' === HEJMICROBLOG_TEST_ACTIVITYPUB ) {
	hmr_check( ! $ap_active, 'ActivityPub not loaded in this run' );
}
$ap_option = $ap_active ? (array) get_option( 'activitypub_support_post_types', array() ) : array();
hmr_same( in_array( 'hejmicroblog', $ap_option, true ), $ap_had_support, 'Support of micro posts only from the ActivityPub settings (no default support)' );

hmr_section( $ap_active ? 'ActivityPub ' . \HejChris\HejMicroblog\Fediverse\ActivityPub::version() . ': micro posts not selected' : 'Without ActivityPub' );
$ap_support( false );
\HejChris\HejMicroblog\Fediverse\Attachments::reset();
$unfederated_held = hmr_post( hmr_image( $gps_image ), 'image' );
update_post_meta( $gps_image, '_hejmicroblog_gps_status', 'failed' );
hmr_check( ! \HejChris\HejMicroblog\Fediverse\ActivityPub::supports_micro(), 'Not federated: supports_micro() false' );
$html = $federate( $gallery_post );
hmr_check( ! \HejChris\HejMicroblog\Fediverse\ActivityPub::in_content(), 'Not federated: no content window' );
hmr_contains( 'hej-microblog-slider', $html, 'Not federated: content unchanged (slider)' );
hmr_contains( 'hej-microblog-camera', $html, 'Not federated: content unchanged (camera data line)' );
add_filter( 'activitypub_is_activitypub_request', '__return_true' );
hmr_same( Display::CONTEXT_SINGLE, Display::details_context( $gallery_post ), 'Not federated: no federation context' );
remove_filter( 'activitypub_is_activitypub_request', '__return_true' );
hmr_same( 'Article', apply_filters( 'activitypub_post_object_type', 'Article', $gallery_post ), 'Not federated: object type unchanged' );
$template = "[ap_title type=\"html\"]\n\n[ap_content]";
hmr_same( $template, apply_filters( 'activitypub_object_content_template', $template, $gallery_post, 'Article' ), 'Not federated: content template unchanged' );
$place = array( 'type' => 'Place', 'latitude' => 1.0, 'longitude' => 2.0 );
hmr_same( $place, apply_filters( 'activitypub_post_location', $place, $unset_post, $unset_post->ID ), 'Not federated: location unchanged' );
$exif = array( array( '@type' => 'PropertyValue', 'name' => 'Model', 'value' => 'NL-X200' ) );
apply_filters( 'activitypub_transformer', null, $hidden_post, 'WP_Post' );
hmr_same( $exif, apply_filters( 'activitypub_image_exif', $exif, array(), $cam_fixed ), 'Not federated: EXIF unchanged' );
hmr_check( ! \HejChris\HejMicroblog\Fediverse\Attachments::dedupe_now( $gallery_post ), 'Not federated: images not removed' );
hmr_same( false, (bool) apply_filters( 'activitypub_is_post_disabled', false, $unfederated_held ), 'Not federated: nothing held back' );
hmr_same( false, hejmicroblog_is_federation_held( $unfederated_held ), 'Not federated: hejmicroblog_is_federation_held() false' );
$editor_config = \HejChris\HejMicroblog\Editor\Editor::script_config();
hmr_check( ! array_key_exists( 'activitypub', $editor_config ), 'Not federated: editor config without ActivityPub', (string) wp_json_encode( $editor_config['activitypub'] ?? null ) );
hmr_check( isset( $editor_config['altPatterns'] ), 'Not federated: alternative text check stays in the editor config' );
$section = $settings_section();
if ( $ap_active ) {
	hmr_check( array() !== $section, 'Settings: section Fediverse with ActivityPub' );
	hmr_contains( 'notice-info', $section['status'] ?? '', 'Settings: notice if micro posts are not selected' );
	hmr_contains( esc_url( \HejChris\HejMicroblog\Fediverse\ActivityPub::settings_url() ), $section['status'] ?? '', 'Settings: link to the ActivityPub settings' );
	hmr_check( \Activitypub\is_post_disabled( $unfederated_held ), 'ActivityPub itself skips micro posts that are not selected' );
} else {
	hmr_same( array(), $section, 'Settings: no section Fediverse without ActivityPub' );
}
update_post_meta( $gps_image, '_hejmicroblog_gps_status', 'removed' );

if ( $ap_active ) {
	hmr_section( 'Federation (micro posts selected, ActivityPub hooks simulated)' );
	$ap_support( true );
	\HejChris\HejMicroblog\Fediverse\Attachments::reset();
	hmr_check( \HejChris\HejMicroblog\Fediverse\ActivityPub::supports_micro(), 'Selected: supports_micro() true' );
	hmr_contains( 'Micro posts are federated.', $settings_section()['status'] ?? '', 'Settings: status if micro posts are selected' );
	$editor_config = \HejChris\HejMicroblog\Editor\Editor::script_config();
	hmr_same( true, $editor_config['activitypub']['supported'] ?? null, 'Selected: editor config with ActivityPub' );
	$own_single         = new WP_Block_Template();
	$own_single->slug   = 'single-hejmicroblog';
	$own_single->source = 'plugin';
	$own_single->plugin = 'hej-microblog';
	$theme_single         = new WP_Block_Template();
	$theme_single->slug   = 'single';
	$theme_single->source = 'theme';
	hmr_same( array( 'core/x' ), apply_filters( 'hooked_block_types', array( 'activitypub/reactions', 'core/x' ), 'after', 'core/post-content', $own_single ), 'Block hooks: reactions of ActivityPub removed from our single template' );
	hmr_same( array( 'activitypub/reactions' ), apply_filters( 'hooked_block_types', array( 'activitypub/reactions' ), 'after', 'core/post-content', $theme_single ), 'Block hooks: other templates unchanged' );
	\HejChris\HejMicroblog\Fediverse\Attachments::reset();
	$federate = static function ( WP_Post $post ): string {
		do_action( 'activitypub_before_get_content', $post );
		$html = hmr_render( $post );
		return (string) apply_filters( 'activitypub_the_content', $html, $post );
	};
	$max      = \HejChris\HejMicroblog\Fediverse\ActivityPub::max_attachments( $gallery_post->ID );
	$html     = $federate( $gallery_post );
	hmr_check( ! \HejChris\HejMicroblog\Fediverse\ActivityPub::in_content(), 'Federation: content window closed again' );
	do_action( 'activitypub_before_get_content', $gallery_post );
	apply_filters( 'activitypub_the_content', '', $regular_post );
	hmr_check( ! \HejChris\HejMicroblog\Fediverse\ActivityPub::in_content(), 'Federation: content window closed with another global post (wp_reset_postdata in ActivityPub)' );
	hmr_not_contains( 'hej-microblog-slider', $html, 'Federation: no slider' );
	hmr_not_contains( 'hej-microblog-camera', $html, 'Federation: no camera data line' );
	if ( $max >= 3 ) {
		hmr_check( 0 === preg_match( '/<img\b/', $html ), 'Federation: images of the attachments not in the content', $html );
		hmr_contains( '<p>Caption A</p>', $html, 'Federation: caption of an attached image kept' );
	}
	hmr_contains( 'Gallery caption', $html, 'Federation: gallery caption kept' );
	hmr_contains( 'Gallery test', $html, 'Federation: text kept' );
	hmr_check( 0 === preg_match( '#<p\b[^>]*></p>#', $federate( $para_post ) ), 'Federation: no empty paragraphs' );
	hmr_same( Display::CONTEXT_SINGLE, Display::details_context( $gallery_post ), 'Federation: context back to normal afterwards' );

	$five_post = hmr_post( hmr_gallery( array( hmr_image( $cam_fixed ), hmr_image( $cam_lens ), hmr_image( $cam_phone ), hmr_image( $cam_corp ), hmr_image( $plain ) ) ), 'gallery' );
	$html      = $federate( $five_post );
	hmr_same( max( 0, 5 - $max ), preg_match_all( '/<img\b/', $html ), 'Federation: images beyond the maximum (' . $max . ') stay in the content' );
	if ( $max < 5 ) {
		hmr_contains( 'wp-image-' . $plain, $html, 'Federation: last image of five stays' );
	}
	$standalone = $federate( $hidden_post );
	hmr_check( 0 === preg_match( '/<img\b/', $standalone ) && str_contains( $standalone, '<p>Hidden caption</p>' ), 'Federation: single image block replaced by its caption', $standalone );

	add_filter( 'activitypub_is_activitypub_request', '__return_true' );
	$context = Display::details_context( $gallery_post );
	$html    = hmr_render( $gallery_post );
	remove_filter( 'activitypub_is_activitypub_request', '__return_true' );
	hmr_same( Display::CONTEXT_FEDERATION, $context, 'Federation: context while ActivityPub transforms (also REST and cron)' );
	hmr_contains( 'wp-image-' . $cam_fixed, $html, 'Federation: images stay while ActivityPub collects the attachments' );
	hmr_not_contains( 'hej-microblog-slider', $html, 'Federation: no slider while collecting the attachments' );
	hmr_check( ! Display::show_details( $location_post, Display::CONTEXT_FEDERATION ), 'Federation: no details (location, camera data)' );
	hmr_check( Display::is_syndication( Display::CONTEXT_FEDERATION ), 'Federation is a syndication context' );

	hmr_same( 'Note', apply_filters( 'activitypub_post_object_type', 'Article', $gallery_post ), 'Object type of micro posts: Note' );
	hmr_same( 'Article', apply_filters( 'activitypub_post_object_type', 'Article', $regular_post ), 'Object type of regular posts unchanged' );
	hmr_same( "[ap_content]\n\n[ap_hashtags]", apply_filters( 'activitypub_object_content_template', "[ap_title type=\"html\"]\n\n[ap_content]\n\n[ap_hashtags]", $gallery_post, 'Note' ), 'Content template without title' );
	$place = array( 'type' => 'Place', 'latitude' => 1.0, 'longitude' => 2.0 );
	hmr_same( null, apply_filters( 'activitypub_post_location', $place, $unset_post, $unset_post->ID ), 'ActivityPub location: none without geo_public' );
	hmr_same( null, apply_filters( 'activitypub_post_location', $place, $private_post, $private_post->ID ), 'ActivityPub location: none with geo_public 0' );
	hmr_same( null, apply_filters( 'activitypub_post_location', $place, $password_post, $password_post->ID ), 'ActivityPub location: none while the post asks for a password' );
	hmr_same( array( 'type' => 'Place', 'latitude' => (float) $hmr_lat, 'longitude' => (float) $hmr_lng, 'name' => $hmr_place ), apply_filters( 'activitypub_post_location', $place, $location_post, $location_post->ID ), 'ActivityPub location: public Place' );
	hmr_same( $place, apply_filters( 'activitypub_post_location', $place, $regular_post, $regular_post->ID ), 'ActivityPub location of regular posts unchanged' );
	$exif = array( array( '@type' => 'PropertyValue', 'name' => 'Model', 'value' => 'NL-X200' ) );
	apply_filters( 'activitypub_transformer', null, $hidden_post, 'WP_Post' );
	hmr_same( array(), apply_filters( 'activitypub_image_exif', $exif, array(), $cam_fixed ), 'EXIF of attachments dropped if camera data is hidden' );
	apply_filters( 'activitypub_transformer', null, $gallery_post, 'WP_Post' );
	hmr_same( $exif, apply_filters( 'activitypub_image_exif', $exif, array(), $cam_fixed ), 'EXIF of attachments kept if camera data is shown' );
	apply_filters( 'activitypub_transformer', null, $regular_post, 'WP_Post' );

	hmr_section( 'Federation held back' );
	$held_post = hmr_post( hmr_image( $gps_image ), 'image' );
	$disabled  = static fn( WP_Post $post ): bool => (bool) apply_filters( 'activitypub_is_post_disabled', false, $post );
	hmr_same( false, $disabled( $held_post ), 'Clean image: federated' );
	update_post_meta( $gps_image, '_hejmicroblog_gps_status', 'failed' );
	hmr_same( true, $disabled( $held_post ), 'Image failed: held back' );
	hmr_same( true, hejmicroblog_is_federation_held( $held_post ), 'hejmicroblog_is_federation_held()' );
	update_post_meta( $gps_image, '_hejmicroblog_gps_status', 'pending' );
	hmr_same( true, $disabled( $held_post ), 'Image pending: held back' );
	add_filter( 'pre_option_hejmicroblog_hold_federation_on_gps_failure', '__return_zero' );
	hmr_same( false, $disabled( $held_post ), 'Option off: federated' );
	remove_filter( 'pre_option_hejmicroblog_hold_federation_on_gps_failure', '__return_zero' );
	hmr_same( true, (bool) apply_filters( 'activitypub_is_post_disabled', true, $regular_post ), 'Disabled posts stay disabled' );
	update_post_meta( $gps_image, '_hejmicroblog_gps_status', 'removed' );
	hmr_same( false, $disabled( $held_post ), 'Image cleaned: federated again' );

	if ( class_exists( '\Activitypub\Transformer\Factory' ) ) {
		hmr_section( 'ActivityPub ' . \HejChris\HejMicroblog\Fediverse\ActivityPub::version() . ' (transformer, nothing is sent)' );
		\HejChris\HejMicroblog\Fediverse\Attachments::reset();

		foreach ( array( $cam_fixed, $cam_lens, $cam_phone, $cam_corp, $plain, $gps_image ) as $id ) {
			update_post_meta( $id, '_wp_attached_file', 'hmr-test/' . $id . '.jpg' );
		}
		$alt_image = str_replace( 'alt=""', 'alt="A boat on the river"', hmr_image( $cam_lens, 'Boat' ) );
		$ap_post   = hmr_post(
			'<!-- wp:paragraph --><p>Federated text</p><!-- /wp:paragraph -->' . "\n\n"
			. '<!-- wp:paragraph --><p></p><!-- /wp:paragraph -->' . "\n\n"
			. hmr_gallery( array( hmr_image( $cam_fixed, 'Caption A' ), $alt_image, hmr_image( $cam_phone ), hmr_image( $cam_corp ), hmr_image( $plain ) ), 'Gallery caption' ),
			'gallery',
			array( '_hejmicroblog_show_exif' => 'show', 'geo_latitude' => $hmr_gps_lat, 'geo_longitude' => $hmr_gps_lng, 'geo_address' => $hmr_place )
		);
		// The test images have no location status; they count as clean here.
		add_filter( 'hejmicroblog_hold_federation', '__return_false' );

		$object = static function ( WP_Post $post ): array {
			$transformer = \Activitypub\Transformer\Factory::get_transformer( get_post( $post->ID ) );
			if ( ! $transformer || is_wp_error( $transformer ) ) {
				return array( 'error' => is_wp_error( $transformer ) ? $transformer->get_error_code() : 'none' );
			}
			return (array) $transformer->to_object()->to_array();
		};

		$ap = $object( $ap_post );
		hmr_same( 'Note', $ap['type'] ?? null, 'ActivityPub: type Note', );
		hmr_check( empty( $ap['name'] ), 'ActivityPub: no name', (string) wp_json_encode( $ap['name'] ?? null ) );
		$content = (string) ( $ap['content'] ?? '' );
		hmr_contains( 'Federated text', $content, 'ActivityPub: content' );
		hmr_not_contains( 'hej-microblog-slider', $content, 'ActivityPub: no slider in the content' );
		hmr_not_contains( 'NL-X200', $content, 'ActivityPub: no camera data line in the content' );
		hmr_check( 0 === preg_match( '#<p\b[^>]*>\s*</p>#', $content ), 'ActivityPub: no empty paragraphs', $content );
		$attachments = (array) ( $ap['attachment'] ?? array() );
		hmr_same( min( 5, $max ), count( $attachments ), 'ActivityPub: images as attachments, at most ' . $max );
		hmr_same( max( 0, 5 - $max ), preg_match_all( '/<img\b/', $content ), 'ActivityPub: only images beyond the maximum in the content' );
		$names = array_filter( array_map( static fn( $item ) => is_array( $item ) ? ( $item['name'] ?? '' ) : '', $attachments ) );
		hmr_check( in_array( 'A boat on the river', $names, true ), 'ActivityPub: alternative text as image description', (string) wp_json_encode( $attachments ) );
		hmr_check( ! isset( $ap['location'] ), 'ActivityPub: no location without geo_public', (string) wp_json_encode( $ap['location'] ?? null ) );

		update_post_meta( $ap_post->ID, 'geo_public', '1' );
		$ap = $object( $ap_post );
		hmr_same( 'Place', $ap['location']['type'] ?? null, 'ActivityPub: public location as Place' );
		hmr_same( $hmr_place, $ap['location']['name'] ?? null, 'ActivityPub: name of the Place' );
		hmr_same( (float) $hmr_gps_lat, $ap['location']['latitude'] ?? null, 'ActivityPub: latitude of the Place' );

		remove_filter( 'hejmicroblog_hold_federation', '__return_false' );
		$ap_held = hmr_post( hmr_image( $gps_image ), 'image' );
		update_post_meta( $gps_image, '_hejmicroblog_gps_status', 'failed' );
		hmr_check( isset( $object( $ap_held )['error'] ), 'ActivityPub: no object while federation is held back' );
		hmr_check( \Activitypub\is_post_disabled( $ap_held ), 'ActivityPub: post disabled while held back' );
		update_post_meta( $gps_image, '_hejmicroblog_gps_status', 'removed' );
		hmr_check( ! \Activitypub\is_post_disabled( $ap_held ), 'ActivityPub: post enabled after cleaning' );
		hmr_same( 'Note', $object( $ap_held )['type'] ?? null, 'ActivityPub: object after cleaning' );
	}

	$ap_support( $ap_had_support );
} else {
	WP_CLI::log( '  (ActivityPub not loaded: federation checks skipped)' );
}

hmr_section( 'Admin list: column "Format"' );
$columns = \HejChris\HejMicroblog\Admin\PostList::add_column( array( 'cb' => '<input type="checkbox" />', 'title' => 'Title', 'author' => 'Author', 'date' => 'Date' ) );
hmr_same( array( 'cb', 'hejmicroblog_format', 'title', 'author', 'date' ), array_keys( $columns ), 'Column "Format" right before the title' );
hmr_same( 'Format', $columns['hejmicroblog_format'] ?? null, 'Column label' );
$list_image    = hmr_post( '<!-- wp:paragraph --><p>Admin list image</p><!-- /wp:paragraph -->', 'image' );
$list_status   = hmr_post( '<!-- wp:paragraph --><p>Admin list status</p><!-- /wp:paragraph -->', 'status' );
$list_standard = hmr_post( '<!-- wp:paragraph --><p>Admin list standard</p><!-- /wp:paragraph -->' );
set_post_format( $list_standard->ID, '' );
$list_draft = hmr_post( '<!-- wp:paragraph --><p>Admin list standard draft</p><!-- /wp:paragraph -->' );
set_post_format( $list_draft->ID, '' );
wp_update_post( array( 'ID' => $list_draft->ID, 'post_status' => 'draft' ) );
$list_ids = array( $list_image->ID, $list_status->ID, $list_standard->ID, $list_draft->ID );

$cell = \HejChris\HejMicroblog\Admin\PostList::column_html( get_post( $list_image->ID ) );
hmr_check( 1 === preg_match( '#^<a [^>]*href="[^"]*post_type=hejmicroblog[^"]*"#', $cell ) && str_contains( $cell, 'post_format=image' ), 'Column: link to the list of the format', $cell );
hmr_check( 1 === preg_match( '#<svg\b[^>]*aria-hidden="true"#', $cell ), 'Column: format icon (inline SVG, aria-hidden)', $cell );
hmr_contains( '<span class="hej-microblog-format-column__label">Image</span>', $cell, 'Column: label' );
$cell = \HejChris\HejMicroblog\Admin\PostList::column_html( get_post( $list_standard->ID ) );
hmr_contains( '>Standard</span>', $cell, 'Column: "Standard" without format' );
hmr_contains( 'post_format=standard', $cell, 'Column: link to the posts without format' );
hmr_contains( '<svg', $cell, 'Column: icon of "Standard"' );
hmr_contains( 'post_status=draft', \HejChris\HejMicroblog\Admin\PostList::column_html( get_post( $list_draft->ID ), 'draft' ), 'Column: link keeps the status view' );

hmr_section( 'Admin list: filter by format' );
hmr_same( true, \HejChris\HejMicroblog\Admin\PostList::disable_core_dropdown( false, 'hejmicroblog' ), 'Core format drop-down hidden for micro posts' );
hmr_same( false, \HejChris\HejMicroblog\Admin\PostList::disable_core_dropdown( false, 'post' ), 'Core format drop-down unchanged for posts' );
$filter = \HejChris\HejMicroblog\Admin\PostList::filter_html( 'standard' );
hmr_contains( 'name="post_format"', $filter, 'Filter: core query var post_format' );
hmr_contains( '<option value="">All formats</option>', $filter, 'Filter: "All formats"' );
hmr_contains( '<option value="standard" selected=\'selected\'>Standard</option>', $filter, 'Filter: "Standard" selected' );
foreach ( \HejChris\HejMicroblog\Formats::available() as $format ) {
	hmr_contains( '<option value="' . $format . '">', $filter, 'Filter: format ' . $format );
}
hmr_contains( 'for="hej-microblog-filter-by-format"', $filter, 'Filter: label' );

$list_query = static function ( array $args ) use ( $list_ids ): WP_Query {
	add_action( 'pre_get_posts', array( \HejChris\HejMicroblog\Admin\PostList::class, 'apply_format_filter' ) );
	$query = new WP_Query( $args + array( 'post_type' => 'hejmicroblog', 'post_status' => array( 'publish', 'draft' ), 'post__in' => $list_ids, 'orderby' => 'ID', 'order' => 'ASC', 'posts_per_page' => 10 ) );
	remove_action( 'pre_get_posts', array( \HejChris\HejMicroblog\Admin\PostList::class, 'apply_format_filter' ) );
	return $query;
};
$list_found = static fn( array $args ): array => array_map( 'intval', wp_list_pluck( $list_query( $args )->posts, 'ID' ) );
hmr_same( array( $list_standard->ID, $list_draft->ID ), $list_found( array( 'post_format' => 'standard' ) ), 'Filter "Standard": posts without format term' );
hmr_same( array( $list_standard->ID, $list_draft->ID ), $list_found( array( 'post_format' => 'post-format-standard' ) ), 'Filter "Standard" as core passes it (post-format-standard)' );
hmr_same( array( $list_image->ID ), $list_found( array( 'post_format' => 'image' ) ), 'Filter "Image"' );
hmr_same( array( $list_image->ID ), $list_found( array( 'post_format' => 'post-format-image' ) ), 'Filter "Image" as core passes it' );
hmr_same( $list_ids, $list_found( array() ), 'No filter: all formats' );
hmr_same( array( $list_draft->ID ), $list_found( array( 'post_format' => 'standard', 'post_status' => 'draft' ) ), 'Filter combined with the status view' );
hmr_same( array( $list_draft->ID ), $list_found( array( 'post_format' => 'standard', 's' => 'draft' ) ), 'Filter combined with the search' );
hmr_same( array( $list_status->ID ), $list_found( array( 'post_format' => 'status', 'posts_per_page' => 1, 'paged' => 1 ) ), 'Filter on a page of the list' );

// Arrays as URL parameters: like not set, without a PHP warning.
$list_warnings = array();
set_error_handler( static function ( int $errno, string $message ) use ( &$list_warnings ): bool {
	$list_warnings[] = $message;
	return true;
} );
$list_get = $_GET;
foreach ( array( 'current_format' => 'post_format', 'current_status' => 'post_status' ) as $method => $parameter ) {
	$current = new ReflectionMethod( \HejChris\HejMicroblog\Admin\PostList::class, $method );
	$_GET    = array( $parameter => array( 'image', 'draft' ) );
	hmr_same( '', $current->invoke( null ), 'Array as ' . $parameter . ': like not set' );
	$_GET = array( $parameter => 'post_format' === $parameter ? 'image' : 'draft' );
	hmr_same( $_GET[ $parameter ], $current->invoke( null ), 'String as ' . $parameter . ': used' );
}
$_GET = $list_get;
restore_error_handler();
hmr_same( array(), $list_warnings, 'Array as URL parameter: no PHP warning' );

global $wpdb;
// Empty format cache for the rows: WP_Query primes post_format itself (the
// plugin registers it for hejmicroblog), so the cache is cleared after the query.
$rows = $list_query( array() )->posts;
foreach ( $list_ids as $list_id ) {
	wp_cache_delete( $list_id, 'post_format_relationships' );
}
$before = $wpdb->num_queries;
\HejChris\HejMicroblog\Admin\PostList::prime_formats( $rows );
hmr_same( $before + 1, $wpdb->num_queries, 'Format terms of all rows in one query' );
// The first row may warm caches once (options, icons); further rows must not query.
\HejChris\HejMicroblog\Admin\PostList::column_html( array_shift( $rows ) );
$before = $wpdb->num_queries;
foreach ( $rows as $row ) {
	\HejChris\HejMicroblog\Admin\PostList::column_html( $row );
}
hmr_same( $before, $wpdb->num_queries, 'Column: no query per row (' . count( $rows ) . ' rows)' );

hmr_section( 'Comments' );
$comments_post = hmr_post( '<!-- wp:paragraph --><p>Comment me</p><!-- /wp:paragraph -->', 'status' );
wp_update_post( array( 'ID' => $comments_post->ID, 'comment_status' => 'open' ) );
$comments_post = get_post( $comments_post->ID );
$permalink     = get_permalink( $comments_post );
hmr_same( $permalink . '#respond', hejmicroblog_get_comments_url( $comments_post ), 'Comments URL without comments: #respond' );
hmr_same( 'Write a comment', hejmicroblog_get_comments_label( $comments_post ), 'Comments label without comments' );
$html = hmr_render( $comments_post, '<!-- wp:hej-microblog/comments-link /-->' );
hmr_contains( '<div class="hej-microblog-comments-link hej-microblog-comments-link--no-comments wp-block-hej-microblog-comments-link">', $html, 'Comments link block without comments: wrapper' );
hmr_contains( '<a class="hej-microblog-comments-link__link" href="' . esc_url( $permalink . '#respond' ) . '"><span class="hej-microblog-comments-link__label">Write a comment</span></a>', $html, 'Comments link block without comments: #respond, "Write a comment"' );
hmr_not_contains( '<svg', $html, 'Comments link block: no icon by default' );
$html = hmr_render( $comments_post, '<!-- wp:hej-microblog/comments-link {"showIcon":true} /-->' );
hmr_check( 1 === preg_match( '#<span class="hej-microblog-comments-link__icon"><svg(?=[^>]*aria-hidden="true")[^>]*viewBox="0 0 24 24"#', $html ), 'Comments link block with showIcon: inline icon, aria-hidden', $html );
$comment_ids = array();
$comment_ids[] = wp_insert_comment( array( 'comment_post_ID' => $comments_post->ID, 'comment_content' => 'First', 'comment_approved' => 1, 'comment_author' => 'First commenter' ) );
$comments_post = get_post( $comments_post->ID );
hmr_same( $permalink . '#comments', hejmicroblog_get_comments_url( $comments_post ), 'Comments URL with comments: #comments' );
hmr_same( '1 comment', hejmicroblog_get_comments_label( $comments_post ), 'Comments label: 1 comment' );
$html = hmr_render( $comments_post, '<!-- wp:hej-microblog/comments-link /-->' );
hmr_contains( 'hej-microblog-comments-link--has-comments', $html, 'Comments link block with 1 comment: state class' );
hmr_contains( 'href="' . esc_url( $permalink . '#comments' ) . '"><span class="hej-microblog-comments-link__label">1 comment</span>', $html, 'Comments link block with 1 comment: #comments, "1 comment"' );
$comment_ids[] = wp_insert_comment( array( 'comment_post_ID' => $comments_post->ID, 'comment_content' => 'Second', 'comment_approved' => 1, 'comment_author' => 'Second commenter' ) );
$comments_post = get_post( $comments_post->ID );
hmr_same( '2 comments', hejmicroblog_get_comments_label( $comments_post ), 'Comments label: 2 comments' );
hmr_contains( 'href="' . esc_url( $permalink . '#comments' ) . '"><span class="hej-microblog-comments-link__label">2 comments</span>', hmr_render( $comments_post, '<!-- wp:hej-microblog/comments-link /-->' ), 'Comments link block with 2 comments: "2 comments"' );
$closed_post = hmr_post( 'Closed', 'status' );
wp_update_post( array( 'ID' => $closed_post->ID, 'comment_status' => 'closed' ) );
$closed_post = get_post( $closed_post->ID );
hmr_same( '', hejmicroblog_get_comments_url( $closed_post ), 'Comments URL: empty if closed without comments' );
hmr_same( '', hejmicroblog_get_comments_label( $closed_post ), 'Comments label: empty if closed without comments' );
hmr_same( '', hejmicroblog_get_comments_url( $regular_post ), 'Comments URL: empty for regular posts' );
hmr_same( '', trim( hmr_render( $closed_post, '<!-- wp:hej-microblog/comments-link {"showIcon":true} /-->' ) ), 'Comments link block: nothing if closed without comments' );
hmr_same( '', trim( hmr_render( $regular_post, '<!-- wp:hej-microblog/comments-link /-->' ) ), 'Comments link block: nothing for regular posts' );
$closed_with_comments = hmr_post( 'Closed later', 'status' );
$comment_ids[]        = wp_insert_comment( array( 'comment_post_ID' => $closed_with_comments->ID, 'comment_content' => 'Before closing', 'comment_approved' => 1, 'comment_author' => 'Third commenter' ) );
wp_update_post( array( 'ID' => $closed_with_comments->ID, 'comment_status' => 'closed' ) );
$closed_with_comments = get_post( $closed_with_comments->ID );
hmr_contains( 'href="' . esc_url( get_permalink( $closed_with_comments ) . '#comments' ) . '"><span class="hej-microblog-comments-link__label">1 comment</span>', hmr_render( $closed_with_comments, '<!-- wp:hej-microblog/comments-link /-->' ), 'Comments link block: closed with comments still links to #comments' );

if ( defined( 'BRICKS_VERSION' ) && function_exists( 'bricks_render_dynamic_data' ) ) {
	hmr_same( esc_url( $permalink . '#comments' ), (string) bricks_render_dynamic_data( '{hejmicroblog_comments_url}', $comments_post->ID ), 'Bricks {hejmicroblog_comments_url}' );
	hmr_same( esc_url_raw( $permalink . '#comments' ), (string) bricks_render_dynamic_data( '{hejmicroblog_comments_url}', $comments_post->ID, 'link' ), 'Bricks {hejmicroblog_comments_url} as link' );
	hmr_same( '2 comments', (string) bricks_render_dynamic_data( '{hejmicroblog_comments_label}', $comments_post->ID ), 'Bricks {hejmicroblog_comments_label}' );
}

if ( $fse ) {
	$home = (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH );
	$GLOBALS['hmr_context'] = null;
	hmr_request( substr( (string) wp_parse_url( $permalink, PHP_URL_PATH ), strlen( $home ) ) );
	$GLOBALS['_wp_current_template_id'] = null;
	get_single_template();
	the_post();
	$html = get_the_block_template_html();
	hmr_contains( 'wp-block-comments', $html, 'Single template: comments block' );
	hmr_contains( 'id="respond"', $html, 'Single template: comment form' );
	hmr_check( 1 === preg_match( '/class="[^"]*\bp-comment\b/', $html ), 'Single template: replies as p-comment', $html );
	hmr_check( 1 === preg_match( '/<time[^>]*class="[^"]*\bdt-published\b|<time(?=[^>]*\bdt-published\b)/', substr( $html, (int) strpos( $html, 'wp-block-comments' ) ) ), 'Single template: dt-published on the comment date' );
	hmr_contains( 'Second commenter', $html, 'Single template: comments listed' );
	$template_content = (string) get_block_template( (string) $GLOBALS['_wp_current_template_id'] )->content;
	hmr_not_contains( '{{reactions}}', $template_content, 'Single template: placeholder of the reactions replaced' );
	if ( $ap_had_support && WP_Block_Type_Registry::get_instance()->is_registered( 'activitypub/reactions' ) ) {
		hmr_same( 1, substr_count( $template_content, 'wp:activitypub/reactions' ), 'Single template: Fediverse reactions block exactly once (block hook of ActivityPub removed)' );
	} else {
		hmr_not_contains( 'activitypub/reactions', $template_content, 'Single template: no reactions block without federated micro posts' );
	}
	hmr_request( get_option( 'hejmicroblog_slug', 'micro' ) . '/' );
	$GLOBALS['_wp_current_template_id'] = null;
	get_post_type_archive_template();
	hmr_not_contains( 'wp-block-comments', get_the_block_template_html(), 'Archive template: no comments' );

	// Archive with exactly the comment test posts (independent of other posts of the site).
	$archive_ids   = array( $comments_post->ID, $closed_post->ID, $closed_with_comments->ID );
	$limit_archive = static function ( WP_Query $query ) use ( $archive_ids ): void {
		if ( $query->is_main_query() ) {
			$query->set( 'post__in', $archive_ids );
		}
	};
	add_action( 'pre_get_posts', $limit_archive );
	hmr_request( get_option( 'hejmicroblog_slug', 'micro' ) . '/' );
	remove_action( 'pre_get_posts', $limit_archive );
	$GLOBALS['_wp_current_template_id'] = null;
	get_post_type_archive_template();
	$html    = get_the_block_template_html();
	$entries = array();
	foreach ( $archive_ids as $archive_id ) {
		$entries[ $archive_id ] = 1 === preg_match( '#<li[^>]*\bpost-' . $archive_id . '\b.*?</li>#s', $html, $match ) ? $match[0] : '';
		hmr_check( '' !== $entries[ $archive_id ], 'Archive template: entry of post ' . $archive_id, $html );
	}
	hmr_check( 1 === preg_match( '#e-content.*hej-microblog-comments-link--has-comments#s', $entries[ $comments_post->ID ] ), 'Archive template: comments link below the content', $entries[ $comments_post->ID ] );
	hmr_contains( 'href="' . esc_url( $permalink . '#comments' ) . '"><span class="hej-microblog-comments-link__icon"><svg', $entries[ $comments_post->ID ], 'Archive template: comments link with icon to #comments' );
	hmr_contains( '>2 comments</span></a>', $entries[ $comments_post->ID ], 'Archive template: "2 comments"' );
	hmr_contains( '>1 comment</span></a>', $entries[ $closed_with_comments->ID ], 'Archive template: "1 comment" (closed with comments)' );
	hmr_not_contains( 'hej-microblog-comments-link', $entries[ $closed_post->ID ], 'Archive template: no comments link if closed without comments' );
	$GLOBALS['hmr_context'] = Display::CONTEXT_SINGLE;
	hmr_request( '' );
}

foreach ( $comment_ids as $comment_id ) {
	wp_delete_comment( (int) $comment_id, true );
}
wp_set_current_user( 0 );

/*
 * German output (site locale).
 */
restore_previous_locale();
if ( str_starts_with( $site_locale, 'de_' ) ) {
	hmr_section( 'German (' . $site_locale . ')' );
	switch_to_locale( $site_locale );
	CameraData::flush();
	hmr_same( 'Pocketlens P15 · 6,8 mm (24 mm KB) · f/1,8 · 1/121 s · ISO 50', CameraData::line( $cam_phone ), 'German camera line' );
	hmr_contains( 'aria-label="Galerie, 3 Bilder"', hmr_render( $gallery_post ), 'German slider label' );
	restore_previous_locale();
}

$failures = (int) $GLOBALS['hmr_failures'];
$passes   = (int) $GLOBALS['hmr_passes'];

if ( $failures > 0 ) {
	WP_CLI::error( sprintf( '%d of %d checks failed.', $failures, $failures + $passes ), false );
	// Cleanup runs on shutdown.
	exit( 1 );
}

WP_CLI::success( sprintf( 'All %d checks passed (%s).', $passes, $fse ? 'block theme ' . get_stylesheet() : ( defined( 'BRICKS_VERSION' ) ? 'Bricks' : get_stylesheet() ) ) );
