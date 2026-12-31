<?php
/**
 * Upload tests of HEJ Microblog with WordPress: location data of videos and
 * motion photos uploaded to micro posts, with the real hooks (add_attachment,
 * wp_generate_attachment_metadata, save_post_hejmicroblog), the stored
 * coordinates, the federation gate, REST and the parts that must not change
 * (social image, camera data).
 *
 * Runs only in the throwaway WordPress Playground of tests/wordpress/run.sh
 * (composer test:playground), never on a site with real data: without the
 * constant HEJMICROBLOG_TESTS_PLAYGROUND and the SQLite database of the
 * Playground it refuses to start. Unlike render-test.php it writes real
 * files into the uploads folder of that site; everything is deleted again.
 *
 * Files are built at runtime (tests/fixtures, mounted as /fixtures); the
 * coordinates come from the seed in /output/seed (HEJ_TESTS_SEED of run.sh).
 *
 * @package hej-microblog
 * @since   1.0.0-rc.1
 */

// No strict_types: wp eval-file runs this file through eval().

// phpcs:disable -- Test script, never shipped (.distignore).

use HejChris\HejMicroblog\Fediverse\FederationGate;
use HejChris\HejMicroblog\Gps\FileProcessor;
use HejChris\HejMicroblog\Media\AttachmentGps;
use HejChris\HejMicroblog\Media\AttachmentMeta;
use HejChris\HejMicroblog\Media\PostImages;

if ( ! defined( 'WP_CLI' ) || ! defined( 'HEJMICROBLOG_VERSION' ) ) {
	fwrite( STDERR, "Run with WP-CLI (wp eval-file) with HEJ Microblog active.\n" );
	exit( 1 );
}

if ( ! defined( 'HEJMICROBLOG_TESTS_PLAYGROUND' ) || ! ( defined( 'SQLITE_DB_DROPIN_VERSION' ) || ( defined( 'DB_ENGINE' ) && 'sqlite' === DB_ENGINE ) ) ) {
	fwrite( STDERR, "The upload tests run only in the WordPress Playground of tests/wordpress/run.sh (composer test:playground).\n" );
	exit( 1 );
}

require '/fixtures/images.php';
require '/fixtures/movie.php';
require_once ABSPATH . 'wp-admin/includes/file.php';
require_once ABSPATH . 'wp-admin/includes/media.php';
require_once ABSPATH . 'wp-admin/includes/image.php';

$GLOBALS['hmm_failures'] = 0;
$GLOBALS['hmm_passes']   = 0;
$GLOBALS['hmm_cleanup']  = array();

function hmm_check( bool $condition, string $message, string $detail = '' ): void {
	if ( $condition ) {
		++$GLOBALS['hmm_passes'];
		return;
	}
	++$GLOBALS['hmm_failures'];
	WP_CLI::warning( 'FAIL: ' . $message . ( '' === $detail ? '' : "\n  " . substr( $detail, 0, 1500 ) ) );
}

function hmm_same( $expected, $actual, string $message ): void {
	hmm_check( $expected === $actual, $message, 'expected ' . var_export( $expected, true ) . ', got ' . var_export( $actual, true ) );
}

function hmm_section( string $title ): void {
	WP_CLI::log( '— ' . $title );
}

register_shutdown_function(
	static function (): void {
		foreach ( array_reverse( $GLOBALS['hmm_cleanup'] ) as $id ) {
			if ( 'attachment' === get_post_type( $id ) ) {
				wp_delete_attachment( $id, true );
			} else {
				wp_delete_post( $id, true );
			}
		}
	}
);

$seed_file = '/output/seed';
$seed      = is_readable( $seed_file ) ? (int) trim( (string) file_get_contents( $seed_file ) ) : 0;
$seed      = $seed > 0 ? $seed : random_int( 1, 2147483647 );
$random    = new \Random\Randomizer( new \Random\Engine\Mt19937( $seed + 1 ) );
WP_CLI::log( sprintf( 'Upload tests – seed %d', $seed ) );

$GLOBALS['lat']          = $random->getInt( -600000, 600000 ) / 10000;
$GLOBALS['lng']          = $random->getInt( -1700000, 1700000 ) / 10000;
$GLOBALS['embedded_lat'] = $random->getInt( -600000, 600000 ) / 10000;
$GLOBALS['embedded_lng'] = $random->getInt( -1700000, 1700000 ) / 10000;
$lat                     = $GLOBALS['lat'];
$lng                     = $GLOBALS['lng'];
$iso                     = mov_iso6709( $lat, $lng );

wp_set_current_user( 1 );

function hmm_post( string $content, string $status = 'publish' ): WP_Post {
	$id = wp_insert_post(
		array(
			'post_type'    => 'hejmicroblog',
			'post_status'  => $status,
			'post_content' => $content,
		)
	);
	$GLOBALS['hmm_cleanup'][] = $id;
	return get_post( $id );
}

/**
 * Uploads a file like the media library does (sideload: add_attachment, then the metadata).
 */
function hmm_upload( string $name, string $bytes, int $parent ): int {
	$tmp = wp_tempnam( $name );
	file_put_contents( $tmp, $bytes );
	$id = media_handle_sideload(
		array(
			'name'     => $name,
			'tmp_name' => $tmp,
		),
		$parent
	);
	if ( is_wp_error( $id ) ) {
		hmm_check( false, 'upload ' . $name, $id->get_error_message() );
		return 0;
	}
	$GLOBALS['hmm_cleanup'][] = $id;
	return (int) $id;
}

function hmm_video_block( int $id ): string {
	return '<!-- wp:video {"id":' . $id . '} --><figure class="wp-block-video"><video controls src="' . esc_url( (string) wp_get_attachment_url( $id ) ) . '"></video></figure><!-- /wp:video -->';
}

function hmm_image_block( int $id ): string {
	return '<!-- wp:image {"id":' . $id . '} --><figure class="wp-block-image"><img src="' . esc_url( (string) wp_get_attachment_url( $id ) ) . '" alt="Test" class="wp-image-' . $id . '"/></figure><!-- /wp:image -->';
}

// ---------------------------------------------------------------------------

hmm_section( 'Video upload to a micro post' );
$micro   = hmm_post( '<!-- wp:paragraph --><p>Video test</p><!-- /wp:paragraph -->', 'draft' );
$apple   = mov_keys_meta(
	array(
		array( 'com.apple.quicktime.location.ISO6709', 1, $iso ),
		array( 'com.apple.quicktime.make', 1, 'Northlight' ),
		array( 'com.apple.quicktime.model', 1, 'Northlight NL-2' ),
	)
);
$video   = hmm_upload( 'hej-test-clip.mov', mov_movie( $apple, null, false, mov_ftyp( 'qt  ', array( 'qt  ' ) ) ), $micro->ID );
$file    = (string) get_attached_file( $video );
$gps     = AttachmentMeta::get_location( $video ) ?? array();
$meta    = wp_get_attachment_metadata( $video );
hmm_same( 'video/quicktime', get_post_mime_type( $video ), 'MIME type video/quicktime' );
hmm_check( AttachmentGps::is_supported( $video ) && AttachmentGps::is_video( $video ), 'video is supported' );
hmm_same( AttachmentMeta::STATUS_REMOVED, AttachmentMeta::get_status( $video ), 'status removed after upload' );
hmm_check( abs( (float) ( $gps['latitude'] ?? 999 ) - $lat ) < 0.0001 && abs( (float) ( $gps['longitude'] ?? 999 ) - $lng ) < 0.0001, 'coordinates stored privately' );
hmm_check( in_array( 'quicktime', (array) ( $gps['sources'] ?? array() ), true ), 'source quicktime stored' );
hmm_check( ! ( new FileProcessor() )->inspect( $file )->has_location(), 'file without location data' );
hmm_check( ! str_contains( (string) file_get_contents( $file ), $iso ), 'value gone from the file' );
hmm_check( is_array( $meta ) && ! isset( $meta['image_meta'] ), 'no image_meta added to the video', wp_json_encode( $meta ) );
hmm_check( ! preg_match( '/latitude|longitude|gps|iso6709/i', (string) wp_json_encode( $meta ) ), 'no location in the attachment metadata', wp_json_encode( $meta ) );
hmm_same( (float) $lat, (float) ( \HejChris\HejMicroblog\Location\HejLocation::attachment_gps( null, $video )['lat'] ?? 0 ), 'HEJ Location answer for the video' );

hmm_section( 'Video in the micro post: REST, location from the video' );
$micro_content = hmm_video_block( $video );
wp_update_post(
	array(
		'ID'           => $micro->ID,
		'post_content' => $micro_content,
		'post_status'  => 'publish',
	)
);
$micro = get_post( $micro->ID );
hmm_check( in_array( $video, PostImages::media_ids( $micro ), true ), 'media_ids() lists the video block' );
hmm_check( ! in_array( $video, PostImages::ids( $micro ), true ), 'ids() (images) leaves the video out' );
$request = new WP_REST_Request( 'GET', '/hej-microblog/v1/images' );
$request->set_param( 'ids', (string) $video );
$items = (array) rest_do_request( $request )->get_data();
$item  = (array) ( $items[0] ?? array() );
hmm_same( true, $item['supported'] ?? null, 'REST: video supported' );
hmm_same( 'removed', $item['status'] ?? null, 'REST: status removed' );
hmm_same( true, $item['has_coordinates'] ?? null, 'REST: video has coordinates' );
hmm_check( ! str_contains( (string) wp_json_encode( $items ), substr( (string) abs( $lat ), 0, 5 ) ) || 0 === (int) abs( $lat ), 'REST: no coordinates in the response' );
$request = new WP_REST_Request( 'POST', '/hej-microblog/v1/posts/' . $micro->ID . '/location-from-image' );
$request->set_param( 'attachment_id', $video );
$response = rest_do_request( $request );
hmm_same( 200, $response->get_status(), 'Location from video: 200' );
hmm_check( abs( (float) get_post_meta( $micro->ID, 'geo_latitude', true ) - $lat ) < 0.0001, 'Location from video: geo_latitude written' );
hmm_same( '0', (string) get_post_meta( $micro->ID, 'geo_public', true ), 'Location from video: private by default' );

hmm_section( 'Video with a GPS track' );
$track  = hmm_upload( 'hej-test-action.mp4', mov_movie( mov_box( 'udta', mov_qt_text( "\xA9xyz", $iso ) ), array( mov_video_trak(), mov_trak( 'meta', array( mov_entry( 'gpmd' ) ) ) ) ), $micro->ID );
$track_file = (string) get_attached_file( $track );
$before     = md5_file( $track_file );
hmm_same( AttachmentMeta::STATUS_FAILED, AttachmentMeta::get_status( $track ), 'status failed' );
hmm_same( 'location_track', AttachmentMeta::get_report( $track )['reason'], 'reason location_track' );
hmm_check( '' !== AttachmentMeta::reason_message( 'location_track' ) && 'Unknown error.' !== AttachmentMeta::reason_message( 'location_track' ), 'reason message' );
hmm_check( str_contains( (string) file_get_contents( $track_file ), $iso ), 'original kept unchanged' );
$request = new WP_REST_Request( 'POST', '/hej-microblog/v1/images/' . $track . '/strip' );
$data    = (array) rest_do_request( $request )->get_data();
hmm_same( 'failed', $data['status'] ?? null, 'REST strip: still failed' );
hmm_same( $before, md5_file( $track_file ), 'REST strip: file untouched' );

hmm_section( 'Video with coordinates no rule recognizes, motion photo metadata track' );
// An ilst item whose index points to no key: only the search for ISO 6709 text finds it.
$orphan  = mov_box( 'meta', mov_hdlr( 'mdta' ) . mov_full( 'keys', pack( 'N', 1 ) . pack( 'N', 8 + 24 ) . 'mdta' . 'com.apple.quicktime.make' ) . mov_box( 'ilst', mov_box( pack( 'N', 5 ), mov_data( 1, $iso ) ) ) );
$residue = hmm_upload( 'hej-test-residue.mp4', mov_movie( $orphan ), $micro->ID );
hmm_same( AttachmentMeta::STATUS_FAILED, AttachmentMeta::get_status( $residue ), 'status failed' );
hmm_same( 'residual_location', AttachmentMeta::get_report( $residue )['reason'], 'reason residual_location' );
hmm_check( str_contains( (string) file_get_contents( (string) get_attached_file( $residue ) ), $iso ), 'original kept unchanged' );
$motion_meta = hmm_upload( 'hej-test-motion-meta.mp4', mov_movie_with_sample( array( mov_mett( 'application/motionphoto-image-meta' ) ), mp_metadata_sample(), mov_box( 'udta', mov_qt_text( "\xA9xyz", $iso ) ) ), $micro->ID );
hmm_same( AttachmentMeta::STATUS_REMOVED, AttachmentMeta::get_status( $motion_meta ), 'motion photo metadata track: location removed' );
foreach ( array( 'compressed_movie', 'residual_location', 'unexpected_error' ) as $reason ) {
	hmm_check( '' !== AttachmentMeta::reason_message( $reason ) && 'Unknown error.' !== AttachmentMeta::reason_message( $reason ), "reason message {$reason}" );
}

hmm_section( 'Federation gate' );
$held_post = hmm_post( hmm_video_block( $track ) );
hmm_check( in_array( $track, FederationGate::unclean_images( $held_post ), true ), 'failed video is unclean' );
$webm = wp_insert_attachment(
	array(
		'post_title'     => 'hej-test webm',
		'post_mime_type' => 'video/webm',
		'post_status'    => 'inherit',
	)
);
$GLOBALS['hmm_cleanup'][] = $webm;
$webm_post = hmm_post( hmm_video_block( $webm ) );
hmm_check( ! AttachmentGps::is_supported( $webm ), 'WebM not supported' );
hmm_same( array(), FederationGate::unclean_images( $webm_post ), 'WebM does not hold back federation' );
$request = new WP_REST_Request( 'GET', '/hej-microblog/v1/images' );
$request->set_param( 'ids', (string) $webm );
$items = (array) rest_do_request( $request )->get_data();
hmm_same( false, ( (array) ( $items[0] ?? array() ) )['supported'] ?? null, 'REST: WebM unsupported (editor shows a note)' );
if ( \HejChris\HejMicroblog\Fediverse\ActivityPub::is_active() ) {
	$had = post_type_supports( 'hejmicroblog', 'activitypub' );
	add_post_type_support( 'hejmicroblog', 'activitypub' );
	hmm_same( true, (bool) apply_filters( 'activitypub_is_post_disabled', false, $held_post ), 'ActivityPub: post with a failed video is held back' );
	hmm_same( false, (bool) apply_filters( 'activitypub_is_post_disabled', false, $webm_post ), 'ActivityPub: post with a WebM video federates' );
	hmm_same( false, (bool) apply_filters( 'activitypub_is_post_disabled', false, $micro ), 'ActivityPub: post with a clean video federates' );
	if ( ! $had ) {
		remove_post_type_support( 'hejmicroblog', 'activitypub' );
	}
} else {
	hmm_same( false, hejmicroblog_is_federation_held( $held_post ), 'Without ActivityPub nothing is held back' );
	WP_CLI::log( '  (ActivityPub not active: the filter checks run in the pass integrations)' );
}

hmm_section( 'Save of a micro post with an unchecked video' );
$loose = hmm_upload( 'hej-test-loose.mp4', mov_movie( mov_box( 'udta', mov_qt_text( "\xA9xyz", $iso ) ), null, true ), 0 );
hmm_same( '', AttachmentMeta::get_status( $loose ), 'upload outside a micro post is not touched' );
hmm_check( str_contains( (string) file_get_contents( (string) get_attached_file( $loose ) ), $iso ), 'its file still has the location' );
$saved = hmm_post( hmm_video_block( $loose ) );
hmm_same( AttachmentMeta::STATUS_REMOVED, AttachmentMeta::get_status( $loose ), 'save_post_hejmicroblog cleans it' );
hmm_check( ! str_contains( (string) file_get_contents( (string) get_attached_file( $loose ) ), $iso ), 'value gone after save' );

hmm_section( 'Motion photo (JPEG with appended MP4)' );
$motion_iso = mov_iso6709( $GLOBALS['embedded_lat'], $GLOBALS['embedded_lng'] );
$motion     = hmm_upload( 'hej-test-motion.jpg', sample_jpeg() . mov_movie( mov_box( 'udta', mov_qt_text( "\xA9xyz", $motion_iso ) ), null, false, mov_ftyp( 'mp42', array( 'isom', 'mp42' ) ) ), $micro->ID );
$motion_gps = AttachmentMeta::get_location( $motion ) ?? array();
hmm_same( AttachmentMeta::STATUS_REMOVED, AttachmentMeta::get_status( $motion ), 'status removed' );
hmm_check( abs( (float) ( $motion_gps['latitude'] ?? 999 ) - $lat ) < 0.0001, 'coordinates of the photo stored (EXIF first)' );
hmm_check( in_array( 'quicktime', (array) ( $motion_gps['sources'] ?? array() ), true ), 'video of the motion photo recorded as source' );
foreach ( array_keys( AttachmentGps::files( $motion, (array) wp_get_attachment_metadata( $motion ) ) ) as $path ) {
	hmm_check( ! str_contains( (string) file_get_contents( $path ), $motion_iso ) && ! ( new FileProcessor() )->inspect( $path )->has_location(), 'no location in ' . wp_basename( $path ) );
}

hmm_section( 'Social image and camera data unchanged' );
$photo = wp_insert_attachment(
	array(
		'post_title'     => 'hej-test photo',
		'post_mime_type' => 'image/jpeg',
		'post_status'    => 'inherit',
	)
);
$GLOBALS['hmm_cleanup'][] = $photo;
wp_update_attachment_metadata( $photo, array( 'width' => 1200, 'height' => 800, 'image_meta' => array( 'make' => 'NORTHLIGHT', 'camera' => 'NL-X200', 'focal_length' => '23', 'aperture' => '2.8', 'iso' => '400' ) ) );
update_post_meta( $photo, '_hejmicroblog_gps_status', 'none' );
$only_photo = hmm_post( hmm_image_block( $photo ) );
$with_video = hmm_post( hmm_video_block( $video ) . hmm_image_block( $photo ) );
update_post_meta( $only_photo->ID, '_hejmicroblog_show_exif', 'show' );
update_post_meta( $with_video->ID, '_hejmicroblog_show_exif', 'show' );
hmm_same( PostImages::ids( $only_photo ), PostImages::ids( $with_video ), 'image list (SEO, social image) without the video' );
hmm_same( \HejChris\HejMicroblog\Seo\SocialImage::source( $only_photo ), \HejChris\HejMicroblog\Seo\SocialImage::source( $with_video ), 'social image source unchanged' );
hmm_same( \HejChris\HejMicroblog\Output\PostData::camera_attachment( $only_photo ), \HejChris\HejMicroblog\Output\PostData::camera_attachment( $with_video ), 'camera data from the same image' );
hmm_same( \HejChris\HejMicroblog\Output\PostData::camera( $only_photo ), \HejChris\HejMicroblog\Output\PostData::camera( $with_video ), 'camera line unchanged' );
hmm_same( array(), \HejChris\HejMicroblog\Output\CameraData::parts( $video ), 'the video has no camera line' );

$failures = (int) $GLOBALS['hmm_failures'];
$passes   = (int) $GLOBALS['hmm_passes'];

if ( $failures > 0 ) {
	WP_CLI::error( sprintf( '%d of %d upload checks failed (seed %d).', $failures, $failures + $passes, $seed ), false );
	exit( 1 );
}

WP_CLI::success( sprintf( 'All %d checks passed (uploads, seed %d).', $passes, $seed ) );
