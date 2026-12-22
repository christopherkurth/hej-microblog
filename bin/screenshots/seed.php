<?php
/**
 * Demo content for the WordPress.org screenshots.
 *
 * Runs only in the WordPress Playground started by bin/screenshots/run.sh (blueprint.json):
 *     wp --exec='define( "HEJ_MICROBLOG_SCREENSHOTS_PLAYGROUND", true );' eval-file /screenshots/seed.php --use-include
 *
 * Invented micro posts in several formats by an invented author, with the photos from /photos
 * (illustrations or photos from .cache/screenshots/photos/, both carrying invented camera and GPS
 * data). The photos are uploaded to their micro post the normal way, so the plugin really removes
 * their location data on upload.
 *
 * Refuses to run anywhere but in a throwaway Playground: it needs the constant above and the SQLite
 * database of the Playground, so it can never touch a MySQL site.
 *
 * @package hej-microblog
 */

declare(strict_types=1);

defined( 'ABSPATH' ) || exit;

use HejChris\Microblog\Media\AttachmentMeta;
use HejChris\Microblog\Options;
use HejChris\Microblog\PostType;

if ( ! class_exists( 'WP_CLI' ) ) {
	exit;
}

$hej_microblog_seed_sqlite = defined( 'SQLITE_DB_DROPIN_VERSION' ) || ( defined( 'DB_ENGINE' ) && 'sqlite' === DB_ENGINE );

if ( ! defined( 'HEJ_MICROBLOG_SCREENSHOTS_PLAYGROUND' ) || ! $hej_microblog_seed_sqlite ) {
	WP_CLI::error( 'The seed runs only in the WordPress Playground of bin/screenshots/run.sh.' );
}

if ( ! class_exists( PostType::class ) ) {
	WP_CLI::error( 'HEJ Microblog is not active.' );
}

const HEJ_MICROBLOG_SEED_PHOTOS = '/photos';

// Belt and braces for this process: no mail and no outgoing HTTP even without the guard.
add_filter( 'pre_wp_mail', '__return_false', PHP_INT_MAX );
add_filter(
	'pre_http_request',
	static function () {
		return new WP_Error( 'hej_micro_seed', 'No external requests while seeding.' );
	},
	PHP_INT_MAX
);
remove_action( 'do_pings', 'do_all_pings' );

require_once ABSPATH . 'wp-admin/includes/file.php';
require_once ABSPATH . 'wp-admin/includes/media.php';
require_once ABSPATH . 'wp-admin/includes/image.php';

// Site and author.
update_option( 'blogname', 'Small Hours' );
update_option( 'blogdescription', 'Notes and photos, now and then' );
update_option( 'permalink_structure', '/%postname%/' );
update_option( 'date_format', 'F j, Y' );
update_option( 'time_format', 'g:i a' );
update_option( 'timezone_string', 'UTC' );
update_option( 'blog_public', '0' );
update_option( 'default_pingback_flag', '0' );
update_option( 'default_ping_status', 'closed' );
// Avatars would load from an external service.
update_option( 'show_avatars', '0' );

$hej_microblog_seed_user = get_current_user_id();
wp_update_user(
	array(
		'ID'           => $hej_microblog_seed_user,
		'display_name' => 'Alex',
		'first_name'   => 'Alex',
		'nickname'     => 'Alex',
	)
);
// The admin bar on the front end and the welcome guide of the block editor are not the subject.
update_user_meta( $hej_microblog_seed_user, 'show_admin_bar_front', 'false' );

// Plugin settings: camera data shown by default (screenshot of a single image post).
update_option( Options::SHOW_EXIF, '1' );

// The default content of a new site.
foreach ( get_posts(
	array(
		'post_type'      => array( 'post', 'page' ),
		'post_status'    => 'any',
		'posts_per_page' => -1,
		'fields'         => 'ids',
	)
) as $hej_microblog_seed_id ) {
	wp_delete_post( $hej_microblog_seed_id, true );
}

/**
 * Uploads a photo to a micro post, as the media library would (add_attachment and
 * wp_generate_attachment_metadata run, so the plugin removes the location data).
 *
 * @param string $name    File name in /photos without the extension.
 * @param string $alt     Alternative text.
 * @param int    $post_id Micro post.
 * @return int Attachment ID, 0 on failure.
 */
function hej_microblog_seed_photo( string $name, string $alt, int $post_id ): int {
	$source = HEJ_MICROBLOG_SEED_PHOTOS . '/' . $name . '.jpg';

	if ( ! is_readable( $source ) ) {
		WP_CLI::warning( "Missing photo {$source}." );
		return 0;
	}

	// media_handle_sideload() moves the file: give it a copy.
	$tmp = wp_tempnam( $name . '.jpg' );
	copy( $source, $tmp );

	$id = media_handle_sideload(
		array(
			'name'     => $name . '.jpg',
			'tmp_name' => $tmp,
		),
		$post_id,
		null,
		array( 'post_title' => ucfirst( str_replace( '-', ' ', $name ) ) )
	);

	if ( is_wp_error( $id ) ) {
		WP_CLI::warning( $id->get_error_message() );
		return 0;
	}

	update_post_meta( $id, '_wp_attachment_image_alt', $alt );

	return $id;
}

/**
 * Block markup of an image.
 *
 * @param int $id Attachment ID.
 * @return string
 */
function hej_microblog_seed_image_block( int $id ): string {
	$url = (string) wp_get_attachment_image_url( $id, 'large' );
	$alt = (string) get_post_meta( $id, '_wp_attachment_image_alt', true );

	return '<!-- wp:image {"id":' . $id . ',"sizeSlug":"large","linkDestination":"none"} -->' . "\n"
		. '<figure class="wp-block-image size-large"><img src="' . esc_url( $url ) . '" alt="' . esc_attr( $alt ) . '" class="wp-image-' . $id . '"/></figure>' . "\n"
		. '<!-- /wp:image -->';
}

/**
 * Block markup of a paragraph.
 *
 * @param string $html Inline HTML.
 * @return string
 */
function hej_microblog_seed_paragraph( string $html ): string {
	return "<!-- wp:paragraph -->\n<p>{$html}</p>\n<!-- /wp:paragraph -->";
}

/*
 * Micro posts, newest first: format, hours ago, text, photos (file name => alternative text),
 * comments. All invented. Only a post that is not shown on its own page gets a comment: the core
 * block "Comments title" names the post title, which micro posts do not have.
 */
$hej_microblog_seed_posts = array(
	array(
		'status',
		2,
		'Rain all night, sun all morning. The tomatoes are confused.',
		array(),
		array( array( 'Sam', 'Same here. Mine gave up on summer weeks ago.' ) ),
	),
	array(
		'image',
		7,
		'The lake was perfectly still at seven. Ten minutes later the first rowing boat came by.',
		array( 'lake-morning' => 'A calm lake below blue hills in the soft light of the morning' ),
		array(),
	),
	array(
		'link',
		26,
		'Worth reading, on paper notebooks: <a href="https://example.com/notebook">example.com/notebook</a>',
		array(),
		array(),
	),
	array(
		'gallery',
		50,
		'Three days on the coast path. Wind, salt and far too many photos of the same bay.',
		array(
			'coast-cliffs'  => 'Open sea under a pale sky with a low island on the horizon',
			'coast-dunes'   => 'Sand dunes in front of a strip of blue sea',
			'coast-harbour' => 'Green hills around a quiet bay',
			'coast-evening' => 'The sun setting behind low hills over the sea',
		),
		array(),
	),
	array(
		'quote',
		74,
		'The best time to plant a tree was twenty years ago. The second best time is now.',
		array(),
		array(),
	),
	array(
		'status',
		98,
		'Fixed the bike light with tape and optimism. Works for now.',
		array(),
		array(),
	),
	array(
		'image',
		123,
		'First real hike since spring. The legs remember, the lungs complain.',
		array( 'forest-hills' => 'Rolling green hills with a row of pine trees in front' ),
		array(),
	),
	array(
		'aside',
		146,
		'Note to self: the good coffee is in the blue tin, not the red one.',
		array(),
		array(),
	),
	array(
		'image',
		170,
		'Evening in the valley. Somewhere a dog was very excited about something.',
		array( 'valley-dusk' => 'Purple hills in the dusk below a fading sky' ),
		array(),
	),
	array(
		'status',
		195,
		'New notebook, first page. Always the hardest one.',
		array(),
		array(),
	),
	array(
		'image',
		220,
		'Snow on the high peaks already. Down here it is still t-shirt weather.',
		array( 'snow-peaks' => 'Pale mountain peaks above blue ridges and dark pine trees' ),
		array(),
	),
);

foreach ( $hej_microblog_seed_posts as $hej_microblog_seed_row ) {
	list( $hej_microblog_seed_format, $hej_microblog_seed_hours, $hej_microblog_seed_text, $hej_microblog_seed_photos, $hej_microblog_seed_comments ) = $hej_microblog_seed_row;

	$hej_microblog_seed_date = gmdate( 'Y-m-d H:i:s', time() - $hej_microblog_seed_hours * HOUR_IN_SECONDS );

	// A draft first: the photos need a parent to be treated as images of a micro post.
	$hej_microblog_seed_post = wp_insert_post(
		array(
			'post_type'      => PostType::NAME,
			'post_status'    => 'draft',
			'post_author'    => $hej_microblog_seed_user,
			'post_content'   => '',
			'comment_status' => array() === $hej_microblog_seed_comments ? 'closed' : 'open',
			'ping_status'    => 'closed',
		),
		true
	);

	if ( is_wp_error( $hej_microblog_seed_post ) ) {
		WP_CLI::warning( $hej_microblog_seed_post->get_error_message() );
		continue;
	}

	set_post_format( $hej_microblog_seed_post, $hej_microblog_seed_format );

	$hej_microblog_seed_ids = array();
	foreach ( $hej_microblog_seed_photos as $hej_microblog_seed_name => $hej_microblog_seed_alt ) {
		$hej_microblog_seed_id = hej_microblog_seed_photo( $hej_microblog_seed_name, $hej_microblog_seed_alt, $hej_microblog_seed_post );
		if ( $hej_microblog_seed_id > 0 ) {
			$hej_microblog_seed_ids[] = $hej_microblog_seed_id;
		}
	}

	$hej_microblog_seed_blocks = array();

	if ( 'quote' === $hej_microblog_seed_format ) {
		$hej_microblog_seed_blocks[] = "<!-- wp:quote -->\n<blockquote class=\"wp-block-quote\">" . hej_microblog_seed_paragraph( $hej_microblog_seed_text ) . "<cite>Proverb</cite></blockquote>\n<!-- /wp:quote -->";
	} elseif ( 'gallery' === $hej_microblog_seed_format ) {
		$hej_microblog_seed_blocks[] = "<!-- wp:gallery {\"linkTo\":\"none\"} -->\n<figure class=\"wp-block-gallery has-nested-images columns-default is-cropped\">"
			. implode( "\n", array_map( 'hej_microblog_seed_image_block', $hej_microblog_seed_ids ) )
			. "</figure>\n<!-- /wp:gallery -->";
		$hej_microblog_seed_blocks[] = hej_microblog_seed_paragraph( $hej_microblog_seed_text );
	} elseif ( 'image' === $hej_microblog_seed_format ) {
		$hej_microblog_seed_blocks   = array_map( 'hej_microblog_seed_image_block', $hej_microblog_seed_ids );
		$hej_microblog_seed_blocks[] = hej_microblog_seed_paragraph( $hej_microblog_seed_text );
	} else {
		$hej_microblog_seed_blocks[] = hej_microblog_seed_paragraph( $hej_microblog_seed_text );
	}

	// Publishing sets the timestamp slug and runs save_post_hej_micro (the second GPS pass).
	wp_update_post(
		array(
			'ID'            => $hej_microblog_seed_post,
			'post_status'   => 'publish',
			'post_content'  => implode( "\n\n", $hej_microblog_seed_blocks ),
			'post_date'     => get_date_from_gmt( $hej_microblog_seed_date ),
			'post_date_gmt' => $hej_microblog_seed_date,
			// Without it, WordPress gives a draft that is published the current time.
			'edit_date'     => true,
		)
	);

	foreach ( $hej_microblog_seed_comments as $hej_microblog_seed_i => $hej_microblog_seed_comment ) {
		wp_insert_comment(
			array(
				'comment_post_ID'      => $hej_microblog_seed_post,
				'comment_author'       => $hej_microblog_seed_comment[0],
				'comment_author_email' => strtolower( $hej_microblog_seed_comment[0] ) . '@example.invalid',
				'comment_content'      => $hej_microblog_seed_comment[1],
				'comment_approved'     => 1,
				'comment_date_gmt'     => gmdate( 'Y-m-d H:i:s', time() - ( $hej_microblog_seed_hours - 1 - $hej_microblog_seed_i ) * HOUR_IN_SECONDS ),
			)
		);
	}

	$hej_microblog_seed_status = array();
	foreach ( $hej_microblog_seed_ids as $hej_microblog_seed_id ) {
		$hej_microblog_seed_status[] = AttachmentMeta::get_status( $hej_microblog_seed_id );
	}

	WP_CLI::log(
		sprintf(
			'%-8s %d %s%s',
			$hej_microblog_seed_format,
			$hej_microblog_seed_post,
			(string) get_post_field( 'post_name', $hej_microblog_seed_post ),
			array() === $hej_microblog_seed_status ? '' : ' (images: ' . implode( ', ', $hej_microblog_seed_status ) . ')'
		)
	);
}

// A plain footer: the one of Twenty Twenty-Five links to placeholder pages (Shop, Patterns …).
$hej_microblog_seed_footer         = get_posts(
	array(
		'post_type'      => 'wp_template_part',
		'name'           => 'footer',
		'posts_per_page' => 1,
		'post_status'    => 'any',
	)
);
$hej_microblog_seed_footer_content = '<!-- wp:group {"align":"full","style":{"spacing":{"padding":{"top":"var:preset|spacing|50","bottom":"var:preset|spacing|50"}}},"layout":{"type":"constrained"}} -->' . "\n"
	. '<div class="wp-block-group alignfull" style="padding-top:var(--wp--preset--spacing--50);padding-bottom:var(--wp--preset--spacing--50)"><!-- wp:group {"align":"wide","layout":{"type":"flex","justifyContent":"space-between"}} -->' . "\n"
	. '<div class="wp-block-group alignwide"><!-- wp:site-title {"level":0,"fontSize":"medium"} /-->' . "\n\n"
	. '<!-- wp:site-tagline {"fontSize":"small"} /--></div>' . "\n"
	. '<!-- /wp:group --></div>' . "\n"
	. '<!-- /wp:group -->';
$hej_microblog_seed_footer_id      = wp_insert_post(
	array(
		'ID'           => array() === $hej_microblog_seed_footer ? 0 : $hej_microblog_seed_footer[0]->ID,
		'post_type'    => 'wp_template_part',
		'post_status'  => 'publish',
		'post_name'    => 'footer',
		'post_title'   => 'Footer',
		'post_content' => $hej_microblog_seed_footer_content,
	)
);
if ( is_int( $hej_microblog_seed_footer_id ) && $hej_microblog_seed_footer_id > 0 ) {
	wp_set_object_terms( $hej_microblog_seed_footer_id, get_stylesheet(), 'wp_theme' );
	wp_set_object_terms( $hej_microblog_seed_footer_id, 'footer', 'wp_template_part_area' );
}

flush_rewrite_rules( false );

WP_CLI::success( 'Seeded.' );
