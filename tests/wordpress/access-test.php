<?php
/**
 * Access tests of HEJ Microblog with WordPress: who may read and change what.
 *
 * - private meta of attachments and the meta of micro posts (capabilities, XML-RPC),
 * - micro posts with a password: camera data, titles, descriptions, social images, card titles,
 * - admin lists: location data status of the media library, titles in the list of micro posts,
 * - notices of the system status per screen, activation, uploads folder (missing, not writable, a file),
 * - bundled German translations of PHP and JavaScript (German site only).
 *
 * With an administrator, authors and a contributor, and posts of other users.
 *
 * Runs only in the throwaway WordPress Playground of tests/wordpress/run.sh
 * (composer test:playground), never on a site with real data: without the constant
 * HEJMICROBLOG_TESTS_PLAYGROUND and the SQLite database of the Playground it refuses to start.
 *
 * @package hej-microblog
 * @since   1.0.0-rc.1
 */

// No strict_types: wp eval-file runs this file through eval().

// phpcs:disable -- Test script, never shipped (.distignore).

use HejChris\HejMicroblog\Admin\MediaLibrary;
use HejChris\HejMicroblog\Admin\SystemStatus;
use HejChris\HejMicroblog\Bricks\DynamicTags;
use HejChris\HejMicroblog\Display;
use HejChris\HejMicroblog\FallbackTitle;
use HejChris\HejMicroblog\Fediverse\ActivityPub;
use HejChris\HejMicroblog\Fediverse\FederationGate;
use HejChris\HejMicroblog\Lifecycle;
use HejChris\HejMicroblog\Media\AttachmentGps;
use HejChris\HejMicroblog\Media\AttachmentMeta;
use HejChris\HejMicroblog\Output\PostData;
use HejChris\HejMicroblog\Seo\Description;
use HejChris\HejMicroblog\Seo\ImageSocialiser;
use HejChris\HejMicroblog\Seo\SeoPress;
use HejChris\HejMicroblog\Seo\SocialImage;

if ( ! defined( 'WP_CLI' ) || ! defined( 'HEJMICROBLOG_VERSION' ) ) {
	fwrite( STDERR, "Run with WP-CLI (wp eval-file) with HEJ Microblog active.\n" );
	exit( 1 );
}

if ( ! defined( 'HEJMICROBLOG_TESTS_PLAYGROUND' ) || ! ( defined( 'SQLITE_DB_DROPIN_VERSION' ) || ( defined( 'DB_ENGINE' ) && 'sqlite' === DB_ENGINE ) ) ) {
	fwrite( STDERR, "The access tests run only in the WordPress Playground of tests/wordpress/run.sh (composer test:playground).\n" );
	exit( 1 );
}

require_once ABSPATH . 'wp-admin/includes/admin.php';
require_once ABSPATH . WPINC . '/class-IXR.php';
require_once ABSPATH . WPINC . '/class-wp-xmlrpc-server.php';

$GLOBALS['hma_failures'] = 0;
$GLOBALS['hma_passes']   = 0;

function hma_check( bool $condition, string $message, string $detail = '' ): void {
	if ( $condition ) {
		++$GLOBALS['hma_passes'];
		return;
	}
	++$GLOBALS['hma_failures'];
	WP_CLI::warning( 'FAIL: ' . $message . ( '' === $detail ? '' : "\n  " . substr( $detail, 0, 600 ) ) );
}

function hma_same( $expected, $actual, string $message ): void {
	hma_check( $expected === $actual, $message, 'expected ' . var_export( $expected, true ) . ', got ' . var_export( $actual, true ) );
}

function hma_section( string $title ): void {
	WP_CLI::log( '— ' . $title );
}

function hma_user( string $role ): array {
	$pass = wp_generate_password( 20, false );
	$name = 'hma_' . $role . '_' . strtolower( wp_generate_password( 6, false ) );
	$id   = wp_insert_user( array( 'user_login' => $name, 'user_pass' => $pass, 'role' => $role, 'user_email' => $name . '@example.org' ) );

	return array( 'id' => (int) $id, 'login' => $name, 'pass' => $pass );
}

function hma_post( int $author, string $content, array $extra = array() ): WP_Post {
	$id = wp_insert_post( wp_slash( $extra + array( 'post_type' => 'hejmicroblog', 'post_status' => 'publish', 'post_author' => $author, 'post_title' => '', 'post_content' => $content ) ) );

	return get_post( $id );
}

function hma_attachment( int $author, string $name, int $parent = 0 ): int {
	$id = wp_insert_attachment( array( 'post_title' => $name, 'post_mime_type' => 'image/jpeg', 'post_status' => 'inherit', 'post_author' => $author, 'post_parent' => $parent ) );
	update_post_meta( $id, '_wp_attached_file', '2026/12/' . $name . '-scaled.jpg' );
	wp_update_attachment_metadata(
		$id,
		array(
			'width'          => 1200,
			'height'         => 800,
			'file'           => '2026/12/' . $name . '-scaled.jpg',
			'original_image' => $name . '.jpg',
			'sizes'          => array( 'medium' => array( 'file' => $name . '-300x200.jpg', 'width' => 300, 'height' => 200, 'mime-type' => 'image/jpeg' ) ),
			'image_meta'     => array( 'make' => 'Lumora', 'camera' => 'Lumora R7', 'focal_length' => '50', 'aperture' => '4', 'iso' => '100', 'shutter_speed' => '2' ),
		)
	);

	return $id;
}

function hma_image( int $id ): string {
	return '<!-- wp:image {"id":' . $id . '} --><figure class="wp-block-image"><img src="https://example.org/' . $id . '.jpg" alt="" class="wp-image-' . $id . '"/></figure><!-- /wp:image -->';
}

function hma_date_title( WP_Post $post ): string {
	$time = get_post_timestamp( $post );

	return sprintf( __( 'Micro post from %1$s, %2$s', 'hej-microblog' ), wp_date( get_option( 'date_format' ), $time ), wp_date( get_option( 'time_format' ), $time ) );
}

/** Makes a micro post the queried object of a frontend request. */
function hma_visit( WP_Post $post ): void {
	unset( $GLOBALS['current_screen'] );
	$GLOBALS['wp_query']     = new WP_Query( array( 'p' => $post->ID, 'post_type' => $post->post_type ) );
	$GLOBALS['wp_the_query'] = $GLOBALS['wp_query'];
	$GLOBALS['post']         = $post;
}

// Attachments without files: the removal itself is checked in media-test.php.
remove_action( 'add_attachment', array( AttachmentGps::class, 'on_add_attachment' ), 1 );
remove_filter( 'wp_generate_attachment_metadata', array( AttachmentGps::class, 'on_generate_metadata' ), 1 );
remove_action( 'save_post_hejmicroblog', array( AttachmentGps::class, 'on_save_micro' ), 5 );
add_filter( 'hejmicroblog_details_context', static fn() => Display::CONTEXT_SINGLE, 100 );
add_filter( 'pre_option_hejmicroblog_show_exif', static fn() => '1' );

$seed   = is_readable( '/output/seed' ) ? (int) trim( (string) file_get_contents( '/output/seed' ) ) : random_int( 1, 2147483647 );
$random = new \Random\Randomizer( new \Random\Engine\Mt19937( $seed ) );
WP_CLI::log( sprintf( 'Access tests – seed %d, WordPress %s, %s', $seed, get_bloginfo( 'version' ), determine_locale() ) );

$admin       = hma_user( 'administrator' );
$author      = hma_user( 'author' );
$other       = hma_user( 'author' );
$contributor = hma_user( 'contributor' );

/*
 * 1. Private meta of attachments.
 */
hma_section( 'Private meta of attachments' );
$latitude = $random->getInt( 100000, 599999 ) / 10000;
$gps_keys = array( AttachmentMeta::GPS, AttachmentMeta::STATUS, AttachmentMeta::REPORT );
$photo    = hma_attachment( $author['id'], 'hma-photo' );
$fill     = static function () use ( $photo, $latitude ): void {
	delete_post_meta( $photo, AttachmentMeta::GPS );
	update_post_meta( $photo, AttachmentMeta::GPS, array( 'latitude' => $latitude, 'longitude' => $latitude ) );
	AttachmentMeta::set_status( $photo, AttachmentMeta::STATUS_FAILED, 'write_failed', array( 'hma-photo.jpg' ) );
};
$fill();
hma_same( array( 'latitude' => $latitude, 'longitude' => $latitude ), AttachmentMeta::get_location( $photo ), 'The plugin itself stores and reads the location' );
hma_same( AttachmentMeta::STATUS_FAILED, AttachmentMeta::get_status( $photo ), 'The plugin itself stores and reads the status' );

foreach ( array( 'administrator' => $admin, 'author (own photo)' => $author, 'other author' => $other, 'contributor' => $contributor ) as $role => $user ) {
	foreach ( $gps_keys as $key ) {
		foreach ( array( 'edit_post_meta', 'add_post_meta', 'delete_post_meta' ) as $cap ) {
			hma_check( ! user_can( $user['id'], $cap, $photo, $key ), "$role: no $cap for $key" );
		}
	}
}
hma_check( user_can( $author['id'], 'edit_post', $photo ), 'The author may still edit the photo itself' );

add_filter( 'xmlrpc_enabled', '__return_true', PHP_INT_MAX );
$xmlrpc = new wp_xmlrpc_server();
foreach ( array( 'administrator' => $admin, 'author (own photo)' => $author ) as $role => $user ) {
	$fill();
	$answer = $xmlrpc->wp_getPost( array( 1, $user['login'], $user['pass'], $photo, array( 'post', 'custom_fields' ) ) );
	hma_check( is_array( $answer ) && (int) ( $answer['post_id'] ?? 0 ) === $photo, "XML-RPC, $role: wp.getPost answers", $answer instanceof IXR_Error ? $answer->message : '' );
	$keys = is_array( $answer ) ? array_column( $answer['custom_fields'] ?? array(), 'key' ) : array();
	hma_same( array(), array_values( array_intersect( $gps_keys, $keys ) ), "XML-RPC, $role: wp.getPost shows no private field" );

	foreach ( $gps_keys as $key ) {
		$before = get_post_meta( $photo, $key, true );
		$row    = array_values( array_filter( has_meta( $photo ), static fn( array $meta ): bool => $key === $meta['meta_key'] ) )[0];
		$edit   = static fn( array $field ) => $xmlrpc->wp_editPost( array( 1, $user['login'], $user['pass'], $photo, array( 'custom_fields' => array( $field ) ) ) );
		$result = $edit( array( 'id' => $row['meta_id'], 'key' => $key, 'value' => 'removed' ) );
		hma_check( true === $result, "XML-RPC, $role: wp.editPost answers", $result instanceof IXR_Error ? $result->message : '' );
		wp_cache_delete( $photo, 'post_meta' );
		hma_same( $before, get_post_meta( $photo, $key, true ), "XML-RPC, $role: $key cannot be changed" );
		$fill();
		$row = array_values( array_filter( has_meta( $photo ), static fn( array $meta ): bool => $key === $meta['meta_key'] ) )[0];
		$edit( array( 'id' => $row['meta_id'] ) );
		wp_cache_delete( $photo, 'post_meta' );
		hma_check( metadata_exists( 'post', $photo, $key ), "XML-RPC, $role: $key cannot be deleted" );
		$fill();
		$edit( array( 'key' => $key, 'value' => 'none' ) );
		wp_cache_delete( $photo, 'post_meta' );
		hma_same( 1, count( get_post_meta( $photo, $key, false ) ), "XML-RPC, $role: no second $key can be added" );
		$fill();
	}
}

$gate_post = hma_post( $author['id'], hma_image( $photo ) );
$xmlrpc->wp_editPost( array( 1, $author['login'], $author['pass'], $photo, array( 'custom_fields' => array( array( 'key' => AttachmentMeta::STATUS, 'value' => 'removed' ) ) ) ) );
$row = array_values( array_filter( has_meta( $photo ), static fn( array $meta ): bool => AttachmentMeta::STATUS === $meta['meta_key'] ) )[0];
$xmlrpc->wp_editPost( array( 1, $author['login'], $author['pass'], $photo, array( 'custom_fields' => array( array( 'id' => $row['meta_id'], 'key' => AttachmentMeta::STATUS, 'value' => 'removed' ) ) ) ) );
wp_cache_delete( $photo, 'post_meta' );
hma_same( array( $photo ), FederationGate::unclean_images( $gate_post ), 'The federation gate still sees the photo after an XML-RPC attack' );
$fill();

hma_section( 'Meta of micro posts: the given user counts' );
$own = hma_post( $author['id'], 'Own post' );
foreach ( array( '_hejmicroblog_show_exif', '_hejmicroblog_robots', 'geo_latitude', 'geo_longitude', 'geo_address', 'geo_public' ) as $key ) {
	wp_set_current_user( $admin['id'] );
	hma_check( ! user_can( $other['id'], 'edit_post_meta', $own->ID, $key ), "$key: other author refused while an administrator is logged in" );
	hma_check( ! user_can( $contributor['id'], 'edit_post_meta', $own->ID, $key ), "$key: contributor refused while an administrator is logged in" );
	wp_set_current_user( $contributor['id'] );
	hma_check( user_can( $author['id'], 'edit_post_meta', $own->ID, $key ), "$key: post author allowed while a contributor is logged in" );
	hma_check( user_can( $admin['id'], 'edit_post_meta', $own->ID, $key ), "$key: administrator allowed while a contributor is logged in" );
}
$callback = array( \HejChris\HejMicroblog\PostMeta::class, 'can_edit' );
wp_set_current_user( $admin['id'] );
hma_same( false, $callback( false, 'x', $own->ID, $other['id'] ), 'can_edit(): checks the given user, not the current one' );
wp_set_current_user( $contributor['id'] );
hma_same( true, $callback( false, 'x', $own->ID, $author['id'] ), 'can_edit(): the given user may' );

/*
 * 2. Micro posts with a password.
 */
hma_section( 'Password: camera data, title, description' );
wp_set_current_user( 0 );
$secret  = 'Secretword inside of the protected text';
$image   = hma_attachment( $author['id'], 'hma-secret' );
$locked  = hma_post( $author['id'], '<!-- wp:paragraph --><p>' . $secret . '</p><!-- /wp:paragraph -->' . hma_image( $image ), array( 'post_excerpt' => 'Secretword excerpt' ) );
$attached = hma_attachment( $author['id'], 'hma-attached', $locked->ID );
set_post_thumbnail( $locked, $image );

hma_check( '' !== PostData::camera( $locked ), 'Without a password: camera data' );
hma_check( str_starts_with( FallbackTitle::get( $locked ), 'Secretword' ), 'Without a password: title from the text' );
hma_same( 'Secretword excerpt', Description::for_post( $locked ), 'Without a password: description' );
wp_update_post( array( 'ID' => $locked->ID, 'post_password' => 'example' ) );
$locked = get_post( $locked->ID );

$camera_output = static fn(): array => array(
	'camera()'                       => PostData::camera( $locked ),
	'camera( body )'                 => PostData::camera( $locked, 'body' ),
	'camera_attachment()'            => 0 === PostData::camera_attachment( $locked ) ? '' : 'attachment',
	'image_camera()'                 => PostData::image_camera( $locked, $image ),
	'hejmicroblog_get_camera_data()' => hejmicroblog_get_camera_data( $image, $locked ),
	'… without post'                 => hejmicroblog_get_camera_data( $attached ),
	'{hejmicroblog_camera}'          => DynamicTags::value( 'hejmicroblog_camera', $locked ),
	'{hejmicroblog_camera_body}'     => DynamicTags::value( 'hejmicroblog_camera_body', $locked ),
	'{hejmicroblog_camera_exposure}' => DynamicTags::value( 'hejmicroblog_camera_exposure', $locked ),
);
foreach ( $camera_output() as $name => $value ) {
	hma_same( '', $value, "Password required: $name empty" );
}
$GLOBALS['post'] = $locked;
setup_postdata( $locked );
hma_same( '', trim( do_blocks( '<!-- wp:hej-microblog/camera-data /-->' ) ), 'Password required: camera data block empty' );
hma_check( ! str_contains( do_blocks( $locked->post_content ), 'hej-microblog-camera' ), 'Password required: no camera line below images' );

$locked_titles = static function ( string $when ) use ( $locked ): void {
	hma_same( hma_date_title( $locked ), FallbackTitle::get( $locked ), "$when: fallback title is the date" );
	hma_same( hma_date_title( $locked ), hejmicroblog_get_fallback_title( $locked ), "$when: hejmicroblog_get_fallback_title()" );
	hma_same( hma_date_title( $locked ), html_entity_decode( DynamicTags::value( 'hejmicroblog_title', $locked ) ), "$when: {hejmicroblog_title}" );
	hma_same( '', Description::for_post( $locked ), "$when: no description, also not the excerpt" );
	hma_visit( $locked );
	hma_same( hma_date_title( $locked ), FallbackTitle::filter_document_title( array( 'title' => '' ) )['title'], "$when: document title" );
	hma_check( ! str_contains( (string) SeoPress::filter_title( '' ), 'Secretword' ), "$when: SEOPress title" );
	hma_check( ! str_contains( (string) SeoPress::filter_description( '' ), 'Secretword' ), "$when: SEOPress description" );
	SeoPress::capture_variables( array( '%%post_title%%', '%%post_excerpt%%' ) );
	hma_check( ! str_contains( implode( ' ', SeoPress::filter_replacements( array( '', '' ) ) ), 'Secretword' ), "$when: SEOPress variables" );
	hma_check( ! str_contains( (string) ImageSocialiser::filter_text( '', 'title', $locked ), 'Secretword' ), "$when: card text of Image Socialiser" );
};
$locked_titles( 'Password required' );
// The cookie of one visitor must not decide what ends up in caches.
add_filter( 'post_password_required', '__return_false' );
$locked_titles( 'Password entered' );
hma_check( '' !== PostData::camera( $locked ) && '' !== PostData::image_camera( $locked, $image ), 'Password entered: camera data' );
if ( ActivityPub::is_active() ) {
	add_post_type_support( 'hejmicroblog', 'activitypub' );
	ActivityPub::remember_post( null, $locked );
	hma_same( array(), ActivityPub::image_exif( array( 'x' ) ), 'ActivityPub: no camera data of a post with a password' );
	ActivityPub::remember_post( null, null );
}
remove_filter( 'post_password_required', '__return_false' );

hma_section( 'Password: social image' );
$upload   = wp_get_upload_dir()['baseurl'] . '/2026/12/';
$tag      = static fn( string $url, string $network = 'og' ): string => 'og' === $network ? '<meta property="og:image" content="' . esc_url( $url ) . '">' : '<meta name="twitter:image" content="' . esc_url( $url ) . '">';
$default  = 'https://example.org/site-default.jpg';
$networks = array( 'og' => 'seopress_social_og_thumb', 'twitter' => 'seopress_social_twitter_card_thumb' );
hma_visit( $locked );
hma_same( null, SeoPress::social_image( $locked ), 'Password: no first image' );
foreach ( array( 'first_image_then_plugin', 'first_image', 'plugin' ) as $setting ) {
	$option = static fn() => $setting;
	add_filter( 'pre_option_hejmicroblog_social_image', $option );
	add_filter( 'hejmicroblog_image_socialiser_available', '__return_true' );
	foreach ( $networks as $network => $hook ) {
		hma_same( SocialImage::SEOPRESS, SocialImage::source( $locked, $network ), "$setting, $network: source is the SEOPress value" );
		hma_same( $tag( $default, $network ), apply_filters( $hook, $tag( $default, $network ) ), "$setting, $network: the default image of SEOPress stays" );
		hma_same( $default, apply_filters( $hook, $default ), "$setting, $network: … also as URL (SEOPress services)" );
		foreach ( array( 'hma-secret-scaled.jpg', 'hma-secret.jpg', 'hma-secret-300x200.jpg' ) as $file ) {
			hma_same( '', apply_filters( $hook, $tag( $upload . $file, $network ) ), "$setting, $network: photo of the post dropped ($file)" );
		}
		hma_same( '', apply_filters( $hook, $upload . 'hma-secret-scaled.jpg' ), "$setting, $network: photo of the post dropped (URL)" );
		$card = static fn(): string => $tag( 'https://example.org/card.png', $network );
		add_filter( $hook, $card, 10 );
		hma_same( $tag( $default, $network ), apply_filters( $hook, $tag( $default, $network ) ), "$setting, $network: generated card of another plugin dropped" );
		remove_filter( $hook, $card, 10 );
	}
	remove_filter( 'hejmicroblog_image_socialiser_available', '__return_true' );
	remove_filter( 'pre_option_hejmicroblog_social_image', $option );
}
update_post_meta( $locked->ID, '_seopress_social_fb_img', 'https://example.org/own.jpg' );
hma_same( $tag( 'https://example.org/own.jpg' ), apply_filters( $networks['og'], $tag( 'https://example.org/own.jpg' ) ), 'Password: another image set in SEOPress stays' );
update_post_meta( $locked->ID, '_seopress_social_fb_img', $upload . 'hma-secret.jpg' );
hma_same( '', apply_filters( $networks['og'], $tag( $upload . 'hma-secret.jpg' ) ), 'Password: a photo of the post set in SEOPress is dropped' );
delete_post_meta( $locked->ID, '_seopress_social_fb_img' );
foreach ( array( '__return_true', '__return_false' ) as $available ) {
	add_filter( 'hejmicroblog_image_socialiser_available', $available );
	hma_same( null, apply_filters( 'image_socialiser_resolved_image', array( 'url' => 'https://example.org/card.png' ), $locked ), "Password: no image from Image Socialiser (available: $available)" );
	remove_filter( 'hejmicroblog_image_socialiser_available', $available );
}
$open_post = hma_post( $author['id'], 'Open' . hma_image( $image ) );
hma_visit( $open_post );
hma_check( str_contains( (string) apply_filters( $networks['og'], $tag( $default ) ), 'hma-secret' ), 'Without a password: first image as before' );

hma_section( 'Password: card title of Image Socialiser' );
$sync = static fn() => $GLOBALS['hma_sync'];
add_filter( 'hejmicroblog_image_socialiser_sync_title', $sync );
foreach ( array( true, false ) as $GLOBALS['hma_later'] ) {
	$label               = $GLOBALS['hma_later'] ? 'sync on' : 'sync switched off later';
	$GLOBALS['hma_sync'] = true;
	$card_post           = hma_post( $author['id'], $secret );
	hma_check( str_starts_with( (string) get_post_meta( $card_post->ID, ImageSocialiser::TITLE_META, true ), 'Secretword' ), "$label: card title from the text" );
	$GLOBALS['hma_sync'] = $GLOBALS['hma_later'];
	wp_update_post( array( 'ID' => $card_post->ID, 'post_password' => 'example' ) );
	$card_post = get_post( $card_post->ID );
	hma_same( hma_date_title( $card_post ), get_post_meta( $card_post->ID, ImageSocialiser::TITLE_META, true ), "$label: password set later, stored card title replaced" );
	hma_same( hma_date_title( $card_post ), get_post_meta( $card_post->ID, ImageSocialiser::OUR_TITLE_META, true ), "$label: … and remembered as ours" );
}
$GLOBALS['hma_sync'] = true;
$own_card            = hma_post( $author['id'], $secret, array( 'meta_input' => array( ImageSocialiser::TITLE_META => 'Own title' ) ) );
wp_update_post( array( 'ID' => $own_card->ID, 'post_password' => 'example' ) );
hma_same( 'Own title', get_post_meta( $own_card->ID, ImageSocialiser::TITLE_META, true ), 'A card title set by hand stays' );
$GLOBALS['hma_sync'] = false;
$never               = hma_post( $author['id'], $secret, array( 'post_password' => 'example' ) );
hma_same( '', get_post_meta( $never->ID, ImageSocialiser::TITLE_META, true ), 'Sync off, nothing stored: nothing written' );
remove_filter( 'hejmicroblog_image_socialiser_sync_title', $sync );

/*
 * 3. Admin lists.
 */
hma_section( 'Media library: status only for media the user may edit' );
AttachmentMeta::set_status( $photo, AttachmentMeta::STATUS_REMOVED );
$column = static function () use ( $photo ): string {
	ob_start();
	MediaLibrary::render_column( 'hejmicroblog_gps', $photo );
	return (string) ob_get_clean();
};
foreach ( array( array( 'administrator', $admin, true ), array( 'author (own photo)', $author, true ), array( 'other author', $other, false ), array( 'contributor', $contributor, false ) ) as list( $role, $user, $allowed ) ) {
	wp_set_current_user( $user['id'] );
	$html   = $column();
	$fields = MediaLibrary::add_field( array(), get_post( $photo ) );
	hma_same( $allowed, str_contains( $html, 'hej-microblog-gps--removed' ), "$role: column " . ( $allowed ? 'with' : 'without' ) . ' status' );
	hma_same( $allowed, isset( $fields['hejmicroblog_gps'] ), "$role: field " . ( $allowed ? 'shown' : 'not shown' ) );
	if ( ! $allowed ) {
		hma_same( '<span aria-hidden="true">—</span>', $html, "$role: column shows a dash" );
	}
}

hma_section( 'List of micro posts: title from the text only for readers' );
set_current_screen( 'edit-hejmicroblog' );
hma_check( is_admin(), 'Admin screen simulated' );
$posts = array(
	// Post => who sees the text (administrator, author of the post, other author, contributor).
	'published'     => array( hma_post( $author['id'], $secret ), array( true, true, true, true ) ),
	'draft'         => array( hma_post( $author['id'], $secret, array( 'post_status' => 'draft' ) ), array( true, true, false, false ) ),
	'pending'       => array( hma_post( $author['id'], $secret, array( 'post_status' => 'pending' ) ), array( true, true, false, false ) ),
	'private'       => array( hma_post( $author['id'], $secret, array( 'post_status' => 'private' ) ), array( true, true, false, false ) ),
	'password'      => array( hma_post( $author['id'], $secret, array( 'post_password' => 'example' ) ), array( true, true, false, false ) ),
	'draft of contributor' => array( hma_post( $contributor['id'], $secret, array( 'post_status' => 'draft' ) ), array( true, false, false, true ) ),
);
foreach ( $posts as $name => list( $list_post, $expected ) ) {
	foreach ( array( 'administrator' => $admin, 'author' => $author, 'other author' => $other, 'contributor' => $contributor ) as $role => $user ) {
		$sees = array_shift( $expected );
		wp_set_current_user( $user['id'] );
		$title = get_the_title( $list_post );
		hma_check( $sees ? str_contains( $title, 'Secretword' ) : html_entity_decode( $title ) === hma_date_title( $list_post ), "$name, $role: " . ( $sees ? 'title from the text' : 'date only' ), $title );
	}
}
wp_set_current_user( $admin['id'] );
hma_same( 'Own title', FallbackTitle::filter_admin_title( 'Own title', $posts['draft'][0]->ID ), 'A stored title stays' );

/*
 * 4. Notices.
 */
hma_section( 'Notices of the system status' );
$missing = static function ( array $checks ): array {
	$checks['uploads']['ok'] = false;
	return $checks;
};
add_filter( 'hejmicroblog_system_status', $missing );
$notice = static function ( string $screen ): string {
	set_current_screen( $screen );
	ob_start();
	SystemStatus::render_notices();
	return (string) ob_get_clean();
};
wp_set_current_user( $admin['id'] );
ob_start();
Lifecycle::activate( false );
hma_same( '', (string) ob_get_clean(), 'Activation prints nothing' );
hma_same( false, get_transient( 'hejmicroblog_activation_check' ), 'Activation leaves no transient' );
// Also a transient left by an earlier version must not bring the notice back.
set_transient( 'hejmicroblog_activation_check', 1, HOUR_IN_SECONDS );
foreach ( array( 'plugins', 'dashboard', 'upload', 'edit-post', 'post', 'options-general', 'attachment' ) as $screen ) {
	hma_same( '', $notice( $screen ), "Administrator: no notice on $screen" );
}
delete_transient( 'hejmicroblog_activation_check' );
foreach ( array( 'edit-hejmicroblog', 'hejmicroblog', 'settings_page_hej-microblog' ) as $screen ) {
	hma_check( str_contains( $notice( $screen ), 'notice-error' ), "Administrator: notice on $screen" );
}
wp_set_current_user( $author['id'] );
hma_check( str_contains( $notice( 'edit-hejmicroblog' ), 'notice-error' ), 'Author: notice on the micro posts' );
hma_same( '', $notice( 'upload' ), 'Author: no notice in the media library' );
wp_set_current_user( $contributor['id'] );
hma_same( '', $notice( 'edit-hejmicroblog' ), 'Contributor (cannot upload): no notice' );
remove_filter( 'hejmicroblog_system_status', $missing );
wp_set_current_user( $admin['id'] );
hma_same( '', $notice( 'edit-hejmicroblog' ), 'Nothing missing: no notice' );

hma_section( 'System status: uploads folder' );
$base = untrailingslashit( get_temp_dir() ) . '/hma-uploads-' . strtolower( wp_generate_password( 8, false ) );
mkdir( $base . '/existing', 0755, true );
mkdir( $base . '/locked', 0755 );
file_put_contents( $base . '/file', 'x' );
symlink( $base . '/nowhere', $base . '/broken-link' );
chmod( $base . '/locked', 0555 );
clearstatcache();
hma_check( ! wp_is_writable( $base . '/locked' ), 'Setup: the locked folder is not writable in the Playground' );

$text_ok      = __( 'Cleaned files can replace the originals.', 'hej-microblog' );
$text_missing = __( 'WordPress creates the folder with the first upload. Cleaned files can then replace the originals.', 'hej-microblog' );
$text_failed  = __( 'Location data cannot be removed: cleaned files cannot be written. Images and videos keep their location data.', 'hej-microblog' );
$cases        = array(
	// Case => uploads folder, error of wp_upload_dir(), passed, message.
	'folder writable'                       => array( $base . '/existing', false, true, $text_ok ),
	'folder missing'                        => array( $base . '/existing/uploads', false, true, $text_missing ),
	'folder missing, trailing slash'        => array( $base . '/existing/uploads/', false, true, $text_missing ),
	'folder missing, several levels'        => array( $base . '/existing/uploads/sites/7', false, true, $text_missing ),
	'folder not writable'                   => array( $base . '/locked', false, false, $text_failed ),
	'folder missing, parent not writable'   => array( $base . '/locked/uploads', false, false, $text_failed ),
	'folder missing, levels, not writable'  => array( $base . '/locked/uploads/sites/7', false, false, $text_failed ),
	'file instead of the folder'            => array( $base . '/file', false, false, $text_failed ),
	'file instead of the folder, slash'     => array( $base . '/file/', false, false, $text_failed ),
	'file instead of a parent'              => array( $base . '/file/uploads', false, false, $text_failed ),
	'broken link instead of the folder'     => array( $base . '/broken-link', false, false, $text_failed ),
	'empty path'                            => array( '', false, false, $text_failed ),
	'path is no string'                     => array( false, false, false, $text_failed ),
	'error of wp_upload_dir()'              => array( $base . '/existing', 'Example error', false, $text_failed ),
);
foreach ( $cases as $name => list( $basedir, $error, $passed, $message ) ) {
	$uploads = static function ( array $dirs ) use ( $basedir, $error ): array {
		return array( 'basedir' => $basedir, 'error' => $error ) + $dirs;
	};
	add_filter( 'upload_dir', $uploads, PHP_INT_MAX );
	$check = SystemStatus::checks()['uploads'];
	$shown = $notice( 'edit-hejmicroblog' );
	remove_filter( 'upload_dir', $uploads, PHP_INT_MAX );
	hma_same( $passed, $check['ok'], "Uploads, $name: " . ( $passed ? 'passed' : 'not passed' ) );
	hma_same( $message, $check['message'], "Uploads, $name: message" );
	hma_check( $passed ? '' === $shown : str_contains( $shown, 'notice-error' ), "Uploads, $name: " . ( $passed ? 'no notice' : 'notice' ), $shown );
}
clearstatcache();
hma_same( array( '.', '..' ), scandir( $base . '/existing' ), 'Uploads: the check creates nothing' );
hma_same( array( '.', '..' ), scandir( $base . '/locked' ), 'Uploads: nothing in the locked folder' );
// Paths without an existing parent: the search ends (otherwise the pass would hang here).
foreach ( array( 'hma-missing', 'hma-missing/uploads', './hma-missing/uploads', 'C:\\hma-missing\\uploads', 'C:/hma-missing/uploads', '\\\\server\\share\\uploads', 'hma://missing/uploads', $base . '/existing/hma-missing/../uploads', '/', '\\' ) as $path ) {
	$result = SystemStatus::uploads_writable( $path );
	hma_same( '/' === $path ? wp_is_writable( '/' ) : false, $result, "Uploads, path $path" );
}
if ( str_starts_with( get_locale(), 'de_' ) ) {
	hma_check( str_starts_with( $text_missing, 'WordPress legt den Ordner' ), 'Uploads: German text for the missing folder', $text_missing );
}
chmod( $base . '/locked', 0755 );
unlink( $base . '/broken-link' );
unlink( $base . '/file' );
rmdir( $base . '/locked' );
rmdir( $base . '/existing' );
rmdir( $base );

/*
 * 5. Translations: loaded by WordPress itself (header "Domain Path").
 */
if ( str_starts_with( get_locale(), 'de_' ) ) {
	hma_section( 'German texts of PHP and JavaScript' );
	hma_same( 'Ortsdaten', __( 'Location data', 'hej-microblog' ), 'PHP: translated' );
	hma_check( str_contains( FallbackTitle::get( $posts['password'][0] ), 'Micro-Post vom' ), 'PHP: fallback title', FallbackTitle::get( $posts['password'][0] ) );
	switch_to_locale( 'en_US' );
	hma_same( 'Location data', __( 'Location data', 'hej-microblog' ), 'PHP: English after a locale switch' );
	restore_previous_locale();
	hma_same( 'Ortsdaten', __( 'Location data', 'hej-microblog' ), 'PHP: German again after switching back' );

	set_current_screen( 'hejmicroblog' );
	get_current_screen()->is_block_editor( true );
	do_action( 'enqueue_block_editor_assets' );
	MediaLibrary::enqueue();
	$found = array();
	foreach ( wp_scripts()->registered as $handle => $script ) {
		if ( ! is_string( $script->src ) || 1 !== preg_match( '#/hej-microblog/assets/js/(editor|blocks|media)\.js#', $script->src, $match ) ) {
			continue;
		}
		$json                = json_decode( (string) load_script_textdomain( $handle, 'hej-microblog', HEJMICROBLOG_DIR . '/languages' ), true );
		$messages            = $json['locale_data']['messages'] ?? array();
		$found[ $match[1] ]  = count( $messages );
		hma_same( 'hej-microblog', $script->textdomain ?? null, "JavaScript: $match[1].js has the text domain" );
		hma_same( 'de_DE', $messages['']['lang'] ?? null, "JavaScript: $match[1].js has German texts" );
		hma_check( str_contains( (string) wp_scripts()->print_translations( $handle, false ), 'setLocaleData' ), "JavaScript: the page gets the texts of $match[1].js" );
	}
	ksort( $found );
	hma_same( array( 'blocks', 'editor', 'media' ), array_keys( $found ), 'JavaScript: every translated script checked' );
}

$failures = (int) $GLOBALS['hma_failures'];
$passes   = (int) $GLOBALS['hma_passes'];

if ( $failures > 0 ) {
	WP_CLI::error( sprintf( '%d of %d checks failed.', $failures, $failures + $passes ), false );
	exit( 1 );
}

WP_CLI::success( sprintf( 'All %d checks passed (access).', $passes ) );
